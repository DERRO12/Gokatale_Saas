<?php

namespace App\Services;

use App\Models\Company;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes a business in two steps. trash() closes it at once but keeps everything for WAIT_DAYS, so restore()
 * brings it back as it was. After that (or sooner, when the super admin asks) eraseDue() removes its records and
 * files for good. Only the subscription payments, the account history and one row in gk_deleted_businesses stay.
 *
 * Which records belong to a business is read from the database itself: every table with company_id, every table
 * with outlet_id, and the CHILDREN below. A new table that fits none of these must be added here or to PLATFORM;
 * DeleteBusinessTest fails until it is.
 */
class BusinessEraser
{
    public const WAIT_DAYS = 30;

    private const CHUNK = 1000;

    /** Tables without company_id or outlet_id: column => the table it points to. */
    private const CHILDREN = [
        'gk_acc_lines' => ['entry_id', 'gk_acc_entries'],
        'gk_booking_extras' => ['booking_id', 'gk_bookings'],
        'gk_booking_rooms' => ['booking_id', 'gk_bookings'],
        'gk_doc_items' => ['doc_id', 'gk_docs'],
        'gk_password_resets' => ['user_id', 'tbl_users'],
        'tbl_customer_address' => ['customer_id', 'tbl_customers'],
        'tbl_role_access' => ['role_id', 'tbl_roles'],
        'tbl_running_orders' => ['user_id', 'tbl_users'],
        'tbl_transfer_ingredients' => ['from_outlet_id', 'tbl_outlets'],
        'tbl_transfer_received_ingredients' => ['from_outlet_id', 'tbl_outlets'],
        'tbl_user_menu_access' => ['user_id', 'tbl_users'],
    ];

    /** Kept when a business is erased: the platform's own income, history and visitor figures. */
    public const KEPT = ['tbl_payment_histories', 'gk_account_events', 'gk_deleted_businesses', 'gk_leads', 'gk_api_tokens'];

    /** Tables that hold nothing of a business. */
    public const PLATFORM = ['gk_announcements', 'gk_app_releases', 'gk_blog_posts', 'gk_custom_requests', 'gk_login_attempts', 'gk_migrations', 'gk_platform_settings',
        'gk_site_slides', 'payments', 'tbl_access', 'tbl_main_modules', 'tbl_pricing_plans', 'tbl_sessions', 'tbl_time_zone',
        'cache', 'cache_locks', 'failed_jobs', 'job_batches', 'jobs', 'migrations', 'password_reset_tokens', 'sessions', 'users'];

    /** Pictures by table and column, with the folder they are in (under legacy/). */
    public const PICTURES = [
        'tbl_food_menus' => ['photo', 'images'],
        'tbl_delivery_partners' => ['logo', 'images'],
        'tbl_companies' => ['invoice_logo', 'images'],
        'tbl_food_menu_categories' => ['category_image', 'uploads/category'],
        'tbl_galleries' => ['photo', 'uploads/photo_gallery'],
    ];

    private int $files = 0;

    private int $fileBytes = 0;

    /** @var list<string> files whose records are gone; flushFiles() removes them, after the database change is certain */
    private array $pending = [];

    /** @var array<int, list<string>>|null invoice PDFs made for a sale, by sale id */
    private ?array $invoicePdfs = null;

    public function trash(Company $c, ?string $reason, ?int $adminId): void
    {
        DB::transaction(function () use ($c, $reason, $adminId) {
            $row = Company::tenants()->lockForUpdate()->findOrFail($c->id);
            DB::table('gk_deleted_businesses')->insert([
                'company_id' => $row->id, 'business_name' => $row->business_name, 'slug' => $row->slug,
                'reason' => $reason ? mb_substr($reason, 0, 255) : null, 'was_blocked' => $row->is_block_all_user,
                'deleted_by' => $adminId, 'deleted_at' => now(), 'purge_at' => now()->addDays(self::WAIT_DAYS),
            ]);
            // Blocked as well, so every older check that only knows "blocked" keeps its people out too.
            $row->forceFill(['del_status' => 'Deleted', 'is_block_all_user' => 'Yes'])->save();
            $this->event($row->id, 'deleted', $reason, $adminId);
        });
        $c->refresh();
    }

    /** False when its data is already being erased. */
    public function restore(Company $c, ?int $adminId): bool
    {
        return DB::transaction(function () use ($c, $adminId) {
            $d = DB::table('gk_deleted_businesses')->where('company_id', $c->id)->lockForUpdate()->first();
            if (! $d || $d->started_at) {
                return false;
            }
            $c->forceFill(['del_status' => 'Live', 'is_block_all_user' => $d->was_blocked ?: 'No'])->save();
            DB::table('gk_deleted_businesses')->where('id', $d->id)->delete();
            $this->event($c->id, 'restored', null, $adminId);

            return true;
        });
    }

    /** Erase at the next run of the scheduler (within a minute) instead of after the waiting time. */
    public function eraseSoon(Company $c): void
    {
        DB::table('gk_deleted_businesses')->where('company_id', $c->id)->whereNull('started_at')->update(['purge_at' => now()]);
    }

    /** @return array<string, int> records erased, by business name */
    public function eraseDue(): array
    {
        $done = [];
        foreach (DB::table('gk_deleted_businesses')->whereNull('erased_at')->where('purge_at', '<=', now())->orderBy('id')->pluck('company_id') as $id) {
            if (($n = $this->erase((int) $id)) !== null) {
                $done[DB::table('gk_deleted_businesses')->where('company_id', $id)->value('business_name').' #'.$id] = $n;
            }
        }

        return $done;
    }

    /**
     * Removes the records in small steps, so tills of other businesses never wait. If it is cut short, the next run goes on
     * where it stopped: records go before the ones they point to, and the business itself goes last.
     */
    private function erase(int $id): ?int
    {
        if ($id <= Company::PLATFORM_ID) {
            return null;
        }
        // From here on it cannot be restored. Taken under a lock, so that it never crosses a restore.
        $ok = DB::transaction(function () use ($id) {
            $d = DB::table('gk_deleted_businesses')->where('company_id', $id)->whereNull('erased_at')->where('purge_at', '<=', now())->lockForUpdate()->first();
            if (! $d || Company::whereKey($id)->where('del_status', 'Live')->exists()) {
                return false;
            }
            DB::table('gk_deleted_businesses')->where('id', $d->id)->whereNull('started_at')->update(['started_at' => now()]);

            return true;
        });
        if (! $ok) {
            return null;
        }

        $sizes = $this->rowSizes();
        $total = 0;
        do {   // again until nothing is left, in case a till was still sending something
            $round = 0;
            foreach ($this->scopes($id) as $table => $scope) {
                $round += $n = $this->wipe($table, $scope);
                $this->count($id, $n, $n * ($sizes[$table] ?? 0));
            }
            $total += $round;
        } while ($round > 0);

        foreach (['shop/', 'shops/', 'support/'] as $dir) {
            foreach (Storage::disk('public')->allFiles($dir.$id) as $f) {
                $this->files++;
                $this->fileBytes += Storage::disk('public')->size($f);
            }
            Storage::disk('public')->deleteDirectory($dir.$id);
        }
        Storage::disk('local')->deleteDirectory(BusinessBackup::DIR.'/'.$id);
        // Kept rows lose what is personal. The device sign-ins stay so that a till can say what happened.
        DB::table('gk_api_tokens')->where('company_id', $id)->update(['device_name' => null, 'ip_address' => null]);
        DB::table('gk_leads')->where('company_id', $id)->update(['contact_name' => null, 'contact_phone' => null]);
        DB::table('tbl_companies')->where('gk_referred_by', $id)->update(['gk_referred_by' => null]);
        $this->wipe('tbl_companies', fn () => DB::table('tbl_companies')->where('id', $id)->where('id', '>', Company::PLATFORM_ID)->where('del_status', '!=', 'Live'));
        $this->count($id, 1, $sizes['tbl_companies'] ?? 0);
        DB::table('gk_deleted_businesses')->where('company_id', $id)->update(['erased_at' => now()]);
        $this->event($id, 'erased', null, null);

        return $total + 1;
    }

    /** What a business holds now: records, sales and the space they take (an estimate from the average row). */
    public function size(int $id): array
    {
        $sizes = $this->rowSizes();
        $rows = 0;
        $bytes = 0;
        foreach ($this->scopes($id) as $table => $scope) {
            $n = $scope()->count();
            $rows += $n;
            $bytes += $n * ($sizes[$table] ?? 0);
        }

        return ['rows' => $rows, 'bytes' => $bytes];
    }

    /**
     * Every record of one business, in the order it may be removed.
     *
     * @return array<string, callable(): Builder>
     */
    public function scopes(int $id): array
    {
        $cols = $this->columns();
        $outlets = DB::table('tbl_outlets')->where('company_id', $id)->pluck('id')->all();
        $scopes = [];
        foreach (self::CHILDREN as $table => [$column, $parent]) {
            if (isset($cols[$table])) {
                $scopes[$table] = fn () => DB::table($table)->whereIn($column, DB::table($parent)->where('company_id', $id)->select('id'));
            }
        }
        foreach ($cols as $table => $has) {
            if (! isset($has['company_id']) && isset($has['outlet_id']) && ! isset($scopes[$table])) {
                $scopes[$table] = fn () => DB::table($table)->whereIn('outlet_id', $outlets ?: [0]);
            }
        }
        $last = ['tbl_outlets', 'tbl_users'];   // what the ones above are found by
        foreach (array_merge(array_diff(array_keys($cols), $last), $last) as $table) {
            if (isset($cols[$table]['company_id']) && $table !== 'tbl_companies' && ! in_array($table, self::KEPT, true)) {
                $scopes[$table] = fn () => DB::table($table)->where('company_id', $id);
            }
        }

        return $scopes;
    }

    /** Tables that are in none of the lists above: a developer has to say what they are. */
    public function unknownTables(): array
    {
        return array_values(array_filter(array_keys($this->columns()), fn ($t) => ! isset($this->columns()[$t]['company_id']) && ! isset($this->columns()[$t]['outlet_id'])
            && ! isset(self::CHILDREN[$t]) && ! in_array($t, self::PLATFORM, true)));
    }

    /**
     * Deleted rows leave room inside the table files that new sales use again. This gives that room back to the disk when it
     * is worth it. Only runs after a business was erased; selling goes on while a table is rebuilt.
     *
     * @return list<string>
     */
    public function shrink(): array
    {
        $last = \App\Models\PlatformSetting::read('last_shrink', '2000-01-01');
        if (! DB::table('gk_deleted_businesses')->where('erased_at', '>', $last)->exists()) {
            return [];
        }
        $start = now()->toDateTimeString();
        $done = [];
        foreach (DB::select('SELECT table_name t, data_length + index_length used, data_free free FROM information_schema.tables
            WHERE table_schema = DATABASE() AND engine = ? AND data_free > 50 * 1024 * 1024 AND data_free > (data_length + index_length) * 0.2', ['InnoDB']) as $r) {
            if (disk_free_space(base_path()) < 2 * $r->used + 500 * 1024 * 1024) {
                $done[] = "$r->t: skipped, not enough free disk to rebuild it";
                continue;
            }
            DB::select('OPTIMIZE TABLE `'.str_replace('`', '', $r->t).'`');
            $done[] = $r->t.': about '.round($r->free / 1048576).' MB given back';
        }
        \App\Models\PlatformSetting::write('last_shrink', $start);

        return $done;
    }

    /** @param  callable(): Builder  $scope */
    public function wipe(string $table, callable $scope): int
    {
        $n = 0;
        if (! isset($this->columns()[$table]['id'])) {
            while ($d = $scope()->limit(self::CHUNK)->delete()) {
                $n += $d;
            }

            return $n;
        }
        [$column, $folder] = self::PICTURES[$table] ?? [null, null];
        for ($after = 0; ; usleep(2000)) {
            // Found first and removed by id: a delete that searches by itself would lock other businesses' rows.
            $rows = $scope()->where('id', '>', $after)->orderBy('id')->limit(self::CHUNK)->get(array_filter(['id', $column]));
            if ($rows->isEmpty()) {
                return $n;
            }
            $ids = $rows->pluck('id')->all();
            $after = end($ids);
            $n += DB::table($table)->whereIn('id', $ids)->delete();
            if ($column) {
                $rows->pluck($column)->filter()->unique()->each(fn ($name) => $this->dropPicture($folder, (string) $name));
            }
            if ($table === 'tbl_sales') {
                $this->dropSaleFiles($ids);
            }
        }
    }

    /** Pictures of all businesses share a folder: one that any other record still shows stays. */
    private function dropPicture(string $folder, string $name): void
    {
        if ($name !== basename($name) || ! preg_match('/^[\w.-]+\.(jpe?g|png|gif|webp)$/i', $name)) {
            return;
        }
        foreach (self::PICTURES as $table => [$column, $f]) {
            if ($f === $folder && isset($this->columns()[$table][$column]) && DB::table($table)->where($column, $name)->exists()) {
                return;
            }
        }
        $this->pending[] = base_path("legacy/$folder/$name");
    }

    /** The QR code picture and the PDFs that were made for a sale. */
    private function dropSaleFiles(array $ids): void
    {
        if ($this->invoicePdfs === null) {
            $this->invoicePdfs = [];
            foreach (glob(base_path('legacy/assets/invoices/invoice_*')) ?: [] as $f) {
                if (preg_match('/^invoice_(\d+)_\d+\.(pdf|html)$/', basename($f), $m)) {
                    $this->invoicePdfs[(int) $m[1]][] = $f;
                }
            }
        }
        foreach ($ids as $id) {
            foreach (array_merge([base_path("legacy/qr_code/$id.png")], $this->invoicePdfs[$id] ?? []) as $f) {
                if (is_file($f)) {
                    $this->pending[] = $f;
                }
            }
        }
    }

    public function flushFiles(): void
    {
        foreach (array_unique($this->pending) as $file) {
            if (is_file($file) && ($size = File::size($file)) !== false && @unlink($file)) {
                $this->files++;
                $this->fileBytes += $size;
            }
        }
        $this->pending = [];
    }

    private function count(int $id, int $rows, int $bytes): void
    {
        $this->flushFiles();
        if ($rows || $this->files) {
            DB::table('gk_deleted_businesses')->where('company_id', $id)->incrementEach(['rows_erased' => $rows, 'files_erased' => $this->files, 'bytes_freed' => $bytes + $this->fileBytes]);
            $this->files = $this->fileBytes = 0;
        }
    }

    public function event(int $id, string $action, ?string $reason, ?int $adminId): void
    {
        DB::table('gk_account_events')->insert(['company_id' => $id, 'action' => $action, 'reason' => $reason ? mb_substr($reason, 0, 255) : null,
            'admin_user_id' => $adminId, 'created_at' => now()]);
    }

    /** @return array<string, array<string, true>> */
    public function columns(): array
    {
        static $cols = null;
        if ($cols === null) {
            $cols = [];
            foreach (DB::select("SELECT c.table_name t, c.column_name c FROM information_schema.columns c JOIN information_schema.tables b
                ON b.table_schema = c.table_schema AND b.table_name = c.table_name AND b.table_type = 'BASE TABLE' WHERE c.table_schema = DATABASE() ORDER BY 1") as $r) {
                $cols[$r->t][$r->c] = true;
            }
        }

        return $cols;
    }

    /** @return array<string, int> bytes one row takes on average, with its indexes */
    private function rowSizes(): array
    {
        return collect(DB::select("SELECT table_name t, (data_length + index_length) / GREATEST(table_rows, 1) s FROM information_schema.tables
            WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE'"))->mapWithKeys(fn ($r) => [$r->t => (int) min($r->s, 4096)])->all();
    }
}
