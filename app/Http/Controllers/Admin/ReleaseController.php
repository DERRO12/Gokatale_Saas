<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppRelease;
use App\Models\PlatformSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Versions of the Windows till and the mobile apps. Devices ask /api/v1/app/update, which
 * applies the channel, staged rollout and forced-update rules set here.
 */
class ReleaseController extends Controller
{
    private const VERSION = 'regex:/^\d+(\.\d+){0,3}$/';

    public function index(): View
    {
        return view('admin.releases', [
            'rows' => AppRelease::orderBy('platform')->orderByDesc('version_code')->get(),
            'githubRepo' => PlatformSetting::read('desktop_github_repo'),
            'uploadLimit' => ini_get('upload_max_filesize'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'platform' => ['required', Rule::in(['windows', 'android', 'ios'])],
            'channel' => ['required', Rule::in(['stable', 'beta'])],
            'version' => ['required', self::VERSION],
            'package' => ['nullable', 'file', 'extensions:exe,msi,apk,aab,zip', 'required_without:download_url'],
            'download_url' => ['nullable', 'url', 'required_without:package'],
            'sha256' => ['nullable', 'regex:/^[a-fA-F0-9]{64}$/'],
            'notes' => ['nullable', 'string', 'max:4000'],
            'min_supported_version' => ['nullable', self::VERSION],
            'rollout_percent' => ['required', 'integer', 'min:1', 'max:100'],
        ], ['version.regex' => 'Enter the version like 1.3.2.']);

        $source = 'link';
        $url = $d['download_url'] ?? null;
        $sha = isset($d['sha256']) ? strtolower($d['sha256']) : null;
        $size = null;
        if ($request->hasFile('package')) {
            // Stored on the public disk and served from this server; size and SHA-256 are measured.
            $file = $request->file('package');
            // The number must be the one inside the app, or every device installs the same file again and again.
            $trim = fn (string $v) => preg_replace('/(\.0+)+$/', '', $v);
            if (preg_match('/(\d+(?:\.\d+){1,3})/', $file->getClientOriginalName(), $m) && $trim($m[1]) !== $trim($d['version'])) {
                return back()->withInput()->withErrors(['version' => "This file is version {$m[1]}, but you typed {$d['version']}. Type {$m[1]}, or the apps would keep updating over and over."]);
            }
            $name = "{$d['platform']}-{$d['version']}-".Str::lower(Str::random(8)).'.'.$file->getClientOriginalExtension();
            $path = $file->storeAs('releases', $name, 'public');
            $full = \Illuminate\Support\Facades\Storage::disk('public')->path($path);
            $sha = hash_file('sha256', $full);
            $size = filesize($full);
            $url = asset('storage/'.$path);
            $source = 'upload';
        }

        $this->publish($d['platform'], $d['channel'], $d['version'], $url, $source, $sha, $size, $d['notes'] ?? '',
            $request->boolean('is_mandatory'), (int) $d['rollout_percent'], $d['min_supported_version'] ?? null);

        return back()->with('ok', "Version {$d['version']} published for ".ucfirst($d['platform']).'. Apps pick it up on their next check.');
    }

    public function importFromGithub(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'github_repo' => ['required', 'regex:/^[A-Za-z0-9_.\-]+\/[A-Za-z0-9_.\-]+$/'],
            'channel' => ['required', Rule::in(['stable', 'beta'])],
            'rollout_percent' => ['required', 'integer', 'min:1', 'max:100'],
        ]);
        PlatformSetting::write('desktop_github_repo', $d['github_repo']);

        $res = Http::withHeaders(['Accept' => 'application/vnd.github+json', 'User-Agent' => 'GokatalePOS'])
            ->when(config('services.github.token'), fn ($h, $t) => $h->withToken($t))
            ->timeout(20)->get("https://api.github.com/repos/{$d['github_repo']}/releases/latest");
        if (! $res->ok() || ! $res->json('tag_name')) {
            return back()->withErrors(['github_repo' => "Could not read the latest release of {$d['github_repo']} from GitHub."]);
        }
        $asset = collect($res->json('assets'))->first(fn ($a) => preg_match('/Setup.*\.exe$/i', $a['name']));
        if (! $asset) {
            return back()->withErrors(['github_repo' => 'That GitHub release has no Setup .exe file.']);
        }
        $version = ltrim($res->json('tag_name'), 'vV');
        preg_match('/sha256:([a-f0-9]{64})/i', (string) ($asset['digest'] ?? ''), $m);

        $this->publish('windows', $d['channel'], $version, $asset['browser_download_url'], 'github', isset($m[1]) ? strtolower($m[1]) : null,
            (int) $asset['size'], mb_substr((string) $res->json('body'), 0, 4000), $request->boolean('is_mandatory'), (int) $d['rollout_percent'], null);

        return back()->with('ok', "Version $version published for Windows. Tills pick it up on their next check.");
    }

    public function rollout(Request $request, AppRelease $release): RedirectResponse
    {
        $pct = (int) $request->validate(['rollout_percent' => ['required', 'integer', 'min:1', 'max:100']])['rollout_percent'];
        $release->forceFill(['rollout_percent' => $pct, 'is_published' => 1])->save();

        return back()->with('ok', "Rollout set to $pct%.");
    }

    public function unpublish(AppRelease $release): RedirectResponse
    {
        $release->forceFill(['is_published' => 0])->save();

        return back()->with('ok', 'Release unpublished. Apps stop offering it on their next check.');
    }

    /** Remove a version from the list, and its file from this server. Devices that have it installed keep working. */
    public function delete(AppRelease $release): RedirectResponse
    {
        $this->erase($release);

        return back()->with('ok', 'Version '.$release->version.' for '.ucfirst($release->platform).' deleted.');
    }

    /** Keep only the newest live version of each app and channel. An app with no live version is left alone. */
    public function deleteOld(): RedirectResponse
    {
        $gone = [];
        foreach (AppRelease::orderByDesc('version_code')->orderByDesc('id')->get()->groupBy(fn ($r) => $r->platform.' '.$r->channel) as $rows) {
            $keep = $rows->firstWhere('is_published', true);
            foreach ($keep ? $rows->where('id', '!=', $keep->id) : [] as $r) {
                $this->erase($r);
                $gone[] = ucfirst($r->platform).' '.$r->version;
            }
        }

        return back()->with('ok', $gone ? 'Deleted: '.implode(', ', $gone).'.' : 'There are no old versions to delete.');
    }

    private function erase(AppRelease $release): void
    {
        $release->delete();
        $file = basename((string) parse_url((string) $release->download_url, PHP_URL_PATH));
        if ($release->source === 'upload' && $file !== '' && ! AppRelease::where('download_url', $release->download_url)->exists()) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete('releases/'.$file);
        }
    }

    private function publish(string $platform, string $channel, string $version, string $url, string $source, ?string $sha, ?int $size,
        string $notes, bool $mandatory, int $rollout, ?string $minVersion): void
    {
        AppRelease::updateOrCreate(
            ['platform' => $platform, 'channel' => $channel, 'version' => $version],
            ['version_code' => AppRelease::versionCode($version), 'download_url' => $url, 'source' => $source, 'sha256' => $sha,
                'file_size' => $size, 'notes' => $notes, 'is_mandatory' => $mandatory, 'rollout_percent' => $rollout,
                'min_supported_version' => $minVersion, 'is_published' => 1, 'created_at' => now()],
        );
    }
}
