<?php

namespace App\Services;

use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Http;

/**
 * IndexNow: tells Bing, Yandex, Seznam, Naver and others at once that pages are new or changed, so they are
 * crawled within minutes instead of weeks. (Google does not use IndexNow; it reads the sitemap.) The key is made
 * once and served at /indexnow.txt, which proves the site is ours.
 */
class IndexNow
{
    public static function key(): string
    {
        $k = (string) PlatformSetting::read('indexnow_key', '');
        if (! preg_match('/^[a-f0-9]{32}$/', $k)) {
            $k = bin2hex(random_bytes(16));
            PlatformSetting::write('indexnow_key', $k);
        }

        return $k;
    }

    /** @param list<string> $urls absolute URLs of this site; returns null when sent, or the reason it was not */
    public static function ping(array $urls): ?string
    {
        $host = parse_url(url('/'), PHP_URL_HOST);
        if (! $host || in_array($host, ['localhost', '127.0.0.1'], true) || str_ends_with($host, '.test')) {
            return 'Search engines can only be told about the live site.';
        }
        $urls = array_values(array_unique(array_filter($urls, fn ($u) => parse_url($u, PHP_URL_HOST) === $host)));
        if (! $urls) return 'No pages to send.';
        try {
            $r = Http::timeout(15)->acceptJson()->post('https://api.indexnow.org/indexnow', [
                'host' => $host, 'key' => self::key(), 'keyLocation' => url('indexnow.txt'), 'urlList' => array_slice($urls, 0, 10000),
            ]);
            PlatformSetting::write('indexnow_last', now()->format('Y-m-d H:i').' · '.count($urls).' pages · answer '.$r->status());

            return $r->successful() ? null : 'The search engines answered '.$r->status().'.';
        } catch (\Throwable $e) {
            return 'Could not reach IndexNow: '.mb_substr($e->getMessage(), 0, 120);
        }
    }
}
