<?php

namespace App\Services;

use App\Exceptions\BackupException;
use App\Models\Company;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The backup of one business: all its records and pictures in one file, and putting them back.
 *
 * The file is encrypted with a key made from APP_KEY, so only this platform can read it: a lost file shows nobody the
 * customers or passwords in it, and a file that was changed, cut short or made elsewhere is refused before anything is
 * touched. Inside: gzipped lines of JSON: {"about"}, {"t": table, "r": rows}..., {"f": path, "d": base64}..., {"end": counts}.
 *
 * A migration that rewrites old records does not run on an older backup when it is put back; keep that in mind for one.
 */
class BusinessBackup
{
    public const DIR = 'business-backups';

    public const EXT = 'gkbackup';

    public const KEEP_DAYS = 30;

    private const MAGIC = "GKBACKUP1\n";

    /** Logs and platform conversations: not in a backup, and left alone when one is put back. */
    private const SKIP = ['gk_activity', 'gk_impersonations', 'gk_messages', 'gk_password_resets', 'gk_support_messages', 'gk_support_tickets', 'tbl_user_sessions'];

    /** The plan and its dates follow what was paid, not the backup. The web address stays the current one too. */
    private const PLAN = ['plan_id', 'monthly_cost', 'number_of_maximum_users', 'number_of_maximum_outlets', 'number_of_maximum_invoices', 'outlet_qty',
        'access_day', 'payment_clear', 'is_block_all_user', 'is_active', 'del_status', 'subscription_status', 'subscription_ends_at', 'billing_interval',
        'gk_suspended_at', 'gk_suspend_reason', 'gk_status_before_suspend', 'gk_referred_by', 'gk_referral_rewarded', 'slug', 'last_activity_at'];

    public function __construct(private BusinessEraser $eraser) {}

    /** One change or backup of a business at a time. */
    public static function alone(int $id, callable $do): mixed
    {
        set_time_limit(0);
        ignore_user_abort(true);   // a closed browser tab must not stop it halfway
        $lock = Cache::lock("business-data:$id", 1800);
        if (! $lock->get()) {
            throw new BackupException('Another change to this business is still running. Wait a moment and try again.');
        }
        try {
            return $do();
        } finally {
            $lock->release();
        }
    }

    public function fileName(Company $c): string
    {
        return preg_replace('/[^a-z0-9-]+/', '-', strtolower((string) $c->slug)).'-'.now()->format('Y-m-d-Hi').'.'.self::EXT;
    }

    /** Writes the backup piece by piece, so a big business does not fill the server's memory. */
    public function write(Company $c, callable $out): void
    {
        [$state, $head] = sodium_crypto_secretstream_xchacha20poly1305_init_push($this->key());
        $out(self::MAGIC.$head);
        $gz = deflate_init(ZLIB_ENCODING_GZIP, ['level' => 6]);
        $seal = function (string $plain, bool $last = false) use (&$state, $out) {
            if ($plain === '' && ! $last) {
                return;
            }
            $box = sodium_crypto_secretstream_xchacha20poly1305_push($state, $plain, '', $last ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE);
            $out(pack('N', strlen($box)).$box);
        };
        $line = fn (array $x) => $seal(deflate_add($gz, json_encode($x, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION)."\n", ZLIB_NO_FLUSH));

        // One transaction: every table is read as it was at the same moment, while the business goes on selling.
        DB::transaction(function () use ($c, $line) {
            $line(['about' => ['company_id' => $c->id, 'name' => $c->business_name, 'code' => $c->slug, 'made_at' => now()->toDateTimeString()]]);
            $line(['t' => 'tbl_companies', 'r' => [(array) DB::table('tbl_companies')->where('id', $c->id)->first()]]);
            $counts = ['tbl_companies' => 1];
            foreach ($this->scopes($c->id) as $table => $scope) {
                $counts[$table] = 0;
                $keyed = isset($this->eraser->columns()[$table]['id']);
                for ($after = 0; ; ) {
                    $rows = $keyed ? $scope()->where('id', '>', $after)->orderBy('id')->limit(500)->get() : $scope()->get();
                    if ($rows->isEmpty()) {
                        break;
                    }
                    $line(['t' => $table, 'r' => $rows->all()]);
                    $counts[$table] += $rows->count();
                    if (! $keyed) {
                        break;
                    }
                    $after = $rows->last()->id;
                }
            }
            $files = 0;
            foreach ($this->files($c->id) as $name => $path) {
                $line(['f' => $name, 'd' => base64_encode((string) file_get_contents($path))]);
                $files++;
            }
            $line(['end' => $counts, 'files' => $files]);
        });
        $seal(deflate_add($gz, '', ZLIB_FINISH), true);
    }

    /** A copy on the server before a big change, kept KEEP_DAYS, so the change can be taken back. */
    public function keepCopy(Company $c, string $before): string
    {
        $disk = Storage::disk('local');
        $name = self::DIR.'/'.$c->id.'/'.now()->format('Ymd-His').'-'.str_replace('_', '-', $before).'-'.bin2hex(random_bytes(3)).'.'.self::EXT;
        $disk->makeDirectory(dirname($name));
        $path = $disk->path($name);
        $h = fopen("$path.part", 'wb');
        if (! $h) {
            throw new BackupException('The server could not save a copy first, so nothing was changed.');
        }
        try {
            $this->write($c, function (string $s) use ($h) {
                if (fwrite($h, $s) !== strlen($s)) {   // the disk is full
                    throw new BackupException('The server has no room to save a copy first, so nothing was changed.');
                }
            });
            fclose($h);
            rename("$path.part", $path);
        } catch (\Throwable $e) {
            @unlink("$path.part");
            throw $e;
        }

        return basename($name);
    }

    /** @return list<array{name: string, at: \Illuminate\Support\Carbon, before: string, size: int}> newest first */
    public function copies(int $id): array
    {
        $out = [];
        foreach (Storage::disk('local')->files(self::DIR.'/'.$id) as $f) {
            if (preg_match('/^(\d{8}-\d{6})-([a-z-]+)-[0-9a-f]{6}\.'.self::EXT.'$/', basename($f), $m)) {
                $out[] = ['name' => basename($f), 'at' => \Illuminate\Support\Carbon::createFromFormat('Ymd-His', $m[1]), 'before' => $m[2], 'size' => Storage::disk('local')->size($f)];
            }
        }
        usort($out, fn ($a, $b) => $b['name'] <=> $a['name']);

        return $out;
    }

    public function copyPath(int $id, string $name): string
    {
        abort_unless(in_array($name, array_column($this->copies($id), 'name'), true), 404);

        return Storage::disk('local')->path(self::DIR.'/'.$id.'/'.$name);
    }

    public function dropOldCopies(): void
    {
        $disk = Storage::disk('local');
        foreach ($disk->allFiles(self::DIR) as $f) {
            if ($disk->lastModified($f) < now()->subDays(self::KEEP_DAYS)->timestamp) {
                $disk->delete($f);
            }
        }
    }

    /** Reads the whole file and checks it. @return array{company_id: int, name: string, code: string, made_at: string} */
    public function check(string $path): array
    {
        $about = null;
        $counts = [];
        $end = null;
        foreach ($this->read($path) as $x) {
            if (isset($x['about'])) {
                $about = $x['about'];
            } elseif (isset($x['t'])) {
                $counts[$x['t']] = ($counts[$x['t']] ?? 0) + count($x['r']);
            } elseif (isset($x['end'])) {
                $end = $x['end'];
            }
        }
        if (! $about || $end === null || array_filter($end) != $counts || (int) $about['company_id'] <= Company::PLATFORM_ID) {
            throw new BackupException('This backup file is not complete.');
        }

        return $about;
    }

    /**
     * Puts the business back as it was in the backup. What it has now is saved as a copy first and then replaced. Works after
     * the business was erased too. One transaction: when anything fails, nothing has changed.
     */
    public function restore(string $path, int $adminId): Company
    {
        $about = $this->check($path);
        $id = (int) $about['company_id'];

        return self::alone($id, function () use ($path, $adminId, $about, $id) {
            $now = Company::find($id);
            if ($now && $now->del_status !== 'Live') {
                throw new BackupException('This business is in the Deleted list. Restore it there first, then import the backup.');
            }
            $gone = DB::table('gk_deleted_businesses')->where('company_id', $id)->first();
            if (! $now && $gone && ! $gone->erased_at) {
                throw new BackupException('This business is still being erased. Try again in a few minutes.');
            }
            if ($now) {
                $this->keepCopy($now, 'import');
            }
            $mode = DB::selectOne('SELECT @@SESSION.sql_mode m')->m;
            DB::statement("SET SESSION sql_mode = 'NO_AUTO_VALUE_ON_ZERO'");   // old rows hold values that the strict mode refuses
            $files = [];
            try {
                DB::transaction(function () use ($path, $id, $now, $adminId, $about, &$files) {
                    $scopes = $this->scopes($id);
                    // Which sales the tills have sent is never forgotten, or a till could send one twice.
                    foreach (array_diff_key($scopes, ['gk_sync_receipts' => 1]) as $table => $scope) {
                        $this->eraser->wipe($table, $scope);
                    }
                    foreach ($this->read($path) as $x) {
                        if (isset($x['t'])) {
                            $this->insert($x['t'], $x['r'], $id, $now, isset($scopes[$x['t']]));
                        } elseif (isset($x['f'])) {
                            $files[] = $x['f'];
                        }
                    }
                    $this->emailsAreFree($id);
                    DB::table('gk_deleted_businesses')->where('company_id', $id)->delete();
                    $this->eraser->event($id, 'backup_restored', 'Backup of '.$about['made_at'], $adminId);
                });
            } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
                report($e);
                throw new BackupException('Some record numbers in this backup are now used by another business, so it cannot be put back. Nothing was changed.');
            } finally {
                DB::statement('SET SESSION sql_mode = ?', [$mode]);
            }
            $this->eraser->flushFiles();
            if ($files) {
                foreach ($this->read($path) as $x) {
                    if (isset($x['f']) && ($to = $this->place($x['f'], $id)) && ! is_file($to)) {
                        @mkdir(dirname($to), 0775, true);
                        file_put_contents($to, base64_decode($x['d']));
                    }
                }
            }

            return Company::findOrFail($id);
        });
    }

    private function insert(string $table, array $rows, int $id, ?Company $now, bool $known): void
    {
        $cols = $this->eraser->columns()[$table] ?? null;
        if ($table === 'tbl_companies') {
            $row = array_intersect_key($rows[0], $cols);
            if ((int) $row['id'] !== $id) {
                throw new BackupException('This backup file is not complete.');
            }
            if ($now) {
                DB::table($table)->where('id', $id)->update(array_diff_key($row, array_flip(self::PLAN), ['id' => 1]));
            } else {
                if (Company::where('slug', $row['slug'])->exists()) {
                    $row['slug'] = app(RestaurantProvisioner::class)->uniqueSlug($row['business_name']);
                }
                DB::table($table)->insert(['del_status' => 'Live', 'gk_referred_by' => null] + $row);
            }

            return;
        }
        if (! $cols || ! $known) {
            return;   // a table that no longer exists
        }
        // Columns dropped since the backup are left out; columns added since get their default.
        $rows = array_map(function ($r) use ($cols, $id) {
            $r = array_intersect_key($r, $cols);

            return isset($cols['company_id']) ? ['company_id' => $id] + $r : $r;
        }, $rows);
        foreach (array_chunk($rows, max(1, intdiv(20000, max(1, count($rows[0]))))) as $part) {
            $table === 'gk_sync_receipts' ? DB::table($table)->insertOrIgnore($part) : DB::table($table)->insert($part);
        }
    }

    /** Someone may have signed up again with the same email since: two accounts could then not log in. */
    private function emailsAreFree(int $id): void
    {
        $taken = DB::table('tbl_users as u')->join('tbl_users as o', 'o.email_address', '=', 'u.email_address')->where('u.company_id', $id)->where('u.del_status', 'Live')
            ->where('o.company_id', '!=', $id)->where('o.del_status', 'Live')->where('u.email_address', '!=', '')->value('u.email_address');
        if ($taken) {
            throw new BackupException("$taken now belongs to another business. Change the email there first, then import again. Nothing was changed.");
        }
    }

    /** @return array<string, callable> */
    private function scopes(int $id): array
    {
        return array_diff_key($this->eraser->scopes($id), array_flip(self::SKIP));
    }

    /** @return iterable<string, string> name in the backup => path on the server */
    private function files(int $id): iterable
    {
        foreach (BusinessEraser::PICTURES as $table => [$column, $folder]) {
            foreach (DB::table($table)->where($table === 'tbl_companies' ? 'id' : 'company_id', $id)->whereNotNull($column)->where($column, '!=', '')->distinct()->pluck($column) as $f) {
                if (($path = $this->place("legacy/$folder/$f", $id)) && is_file($path)) {
                    yield "legacy/$folder/$f" => $path;
                }
            }
        }
        foreach (['shop', 'shops'] as $dir) {
            foreach (Storage::disk('public')->allFiles("$dir/$id") as $f) {
                if ($path = $this->place("public/$f", $id)) {
                    yield "public/$f" => $path;
                }
            }
        }
    }

    /** Where a picture belongs, or null for anything that is not a picture of this business in one of its folders. */
    private function place(string $name, int $id): ?string
    {
        $file = '[A-Za-z0-9_][\w.-]*\.(?:jpe?g|png|gif|webp)';
        $folders = implode('|', array_unique(array_map(fn ($p) => preg_quote($p[1], '#'), BusinessEraser::PICTURES)));
        if (preg_match("#^legacy/(?:$folders)/$file$#iD", $name)) {
            return base_path($name);
        }

        return preg_match("#^public/(shops?/$id/$file)$#iD", $name, $m) ? Storage::disk('public')->path($m[1]) : null;
    }

    private function key(): string
    {
        return hash_hkdf('sha256', app('encrypter')->getKey(), SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES, 'gokatale business backup');
    }

    /** @return \Generator<array> the lines of a backup */
    private function read(string $path): \Generator
    {
        $bad = fn () => new BackupException('This file is not a complete backup made by this Gokatale. Nothing was changed.');
        $h = @fopen($path, 'rb') ?: throw $bad();
        try {
            $head = (string) fread($h, strlen(self::MAGIC) + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);
            if (! str_starts_with($head, self::MAGIC) || strlen($head) !== strlen(self::MAGIC) + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES) {
                throw $bad();
            }
            $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull(substr($head, strlen(self::MAGIC)), $this->key());
            $gz = inflate_init(ZLIB_ENCODING_GZIP);
            $buffer = '';
            for ($last = false; ! $last; ) {
                $n = stream_get_contents($h, 4);
                $size = strlen((string) $n) === 4 ? unpack('N', $n)[1] : 0;
                if ($size < 1 || $size > 64 * 1024 * 1024) {
                    throw $bad();
                }
                $box = (string) stream_get_contents($h, $size);
                $r = strlen($box) === $size ? sodium_crypto_secretstream_xchacha20poly1305_pull($state, $box) : false;
                if ($r === false) {
                    throw $bad();
                }
                $last = $r[1] === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL;
                $buffer .= inflate_add($gz, $r[0], $last ? ZLIB_FINISH : ZLIB_SYNC_FLUSH);
                $from = 0;
                while (($at = strpos($buffer, "\n", $from)) !== false) {
                    yield json_decode(substr($buffer, $from, $at - $from), true, 512, JSON_THROW_ON_ERROR);
                    $from = $at + 1;
                }
                $buffer = substr($buffer, $from);
            }
        } finally {
            fclose($h);
        }
    }
}
