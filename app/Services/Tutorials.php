<?php

namespace App\Services;

use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Http;

/**
 * The lesson videos on /tutorials. Texts come from config/gokatale_tutorials.php; the videos are on YouTube.
 * Every hour the channel's public feed is read, so a lesson that goes public on YouTube gets its page here
 * without a new release. What was found is kept in the platform setting "tutorial_videos".
 */
class Tutorials
{
    /** Lessons that can be watched now, by lesson number. */
    public static function live(): array
    {
        $found = self::found();
        $out = [];
        foreach (config('gokatale_tutorials.lessons', []) as $n => $l) {
            $l['youtube'] = $found[$n]['id'] ?? $l['youtube'] ?? null;
            if (! $l['youtube']) {
                continue;
            }
            $l['published'] = $found[$n]['published'] ?? $l['published'] ?? null;
            $l['n'] = $n;
            $l['url'] = route('tutorials.show', $l['slug']);
            $l['image'] = asset('assets/gokatale/tutorials/'.$l['picture'].'.jpg');
            $l['embed'] = 'https://www.youtube.com/embed/'.$l['youtube'];
            $out[$n] = $l;
        }

        return $out;
    }

    public static function bySlug(string $slug): ?array
    {
        return collect(self::live())->firstWhere('slug', $slug);
    }

    /** @return array<int, array{id: string, published: string}> */
    private static function found(): array
    {
        return json_decode((string) PlatformSetting::read('tutorial_videos', ''), true) ?: [];
    }

    /** Reads the channel's newest public videos. Returns the lesson numbers that are new or changed. */
    public static function sync(): array
    {
        $before = self::found();
        $channel = config('gokatale_tutorials.channel');
        try {
            $seen = self::pick(Http::timeout(20)->retry(2, 2000)->get('https://www.youtube.com/feeds/videos.xml', ['channel_id' => $channel])->body());
        } catch (\Throwable) {
            // The feed is down at times (503 or 404 for hours); the channel's own page lists the same videos, without exact dates.
            $seen = self::pickPage(Http::timeout(30)->withHeaders(['Accept-Language' => 'en'])->get("https://www.youtube.com/channel/$channel/videos")->throw()->body());
            foreach ($seen as $n => $v) {
                $known = $before[$n] ?? ['id' => config("gokatale_tutorials.lessons.$n.youtube"), 'published' => config("gokatale_tutorials.lessons.$n.published")];
                $seen[$n]['published'] = $known['id'] === $v['id'] ? $known['published'] : date('c');
            }
        }
        $found = $seen + $before;
        ksort($found);
        $new = array_keys(array_filter($found, fn ($v, $n) => $v !== ($before[$n] ?? null), ARRAY_FILTER_USE_BOTH));
        if ($new) {
            PlatformSetting::write('tutorial_videos', json_encode($found));
        }

        return $new;
    }

    /** The lessons on the channel's "Videos" page, by number, newest first. */
    public static function pickPage(string $html): array
    {
        $data = preg_match('/var ytInitialData = (\{.*?\});<\/script>/s', $html, $m) ? json_decode($m[1], true) : null;
        if (! $data) {
            throw new \RuntimeException('YouTube did not send a list of videos.');
        }
        $out = [];
        $walk = function (array $node) use (&$walk, &$out) {
            $id = $node['contentId'] ?? null;
            $title = $node['metadata']['lockupMetadataViewModel']['title']['content'] ?? null;
            if (is_string($id) && is_string($title) && preg_match('/lesson (\d+)\)\s*$/i', $title, $m) && preg_match('/^[\w-]{11}$/', $id)) {
                $out[(int) $m[1]] ??= ['id' => $id];
            }
            foreach ($node as $v) {
                if (is_array($v)) $walk($v);
            }
        };
        $walk($data);
        if (! $out) {
            throw new \RuntimeException('No lessons were found on the channel page.');
        }

        return $out;
    }

    /** The lessons in a channel feed, by number. The feed starts with the newest, so a lesson recorded again wins. */
    public static function pick(string $xml): array
    {
        $feed = @simplexml_load_string($xml, options: LIBXML_NONET);
        if (! $feed) {
            throw new \RuntimeException('YouTube did not send a list of videos.');
        }
        $out = [];
        foreach ($feed->entry as $e) {
            $id = (string) $e->children('http://www.youtube.com/xml/schemas/2015')->videoId;
            $date = strtotime((string) $e->published);
            if (preg_match('/lesson (\d+)\)\s*$/i', (string) $e->title, $m) && preg_match('/^[\w-]{11}$/', $id) && $date) {
                $out[(int) $m[1]] ??= ['id' => $id, 'published' => date('c', $date)];
            }
        }

        return $out;
    }

    /** Google rich results: the video, its picture, its words and its chapters (key moments). */
    public static function schema(array $l): array
    {
        $clips = [];
        foreach ($l['chapters'] as $i => [$start, $name]) {
            $clips[] = ['@type' => 'Clip', 'name' => $name, 'startOffset' => $start, 'endOffset' => $l['chapters'][$i + 1][0] ?? $l['seconds'], 'url' => $l['url'].'?t='.$start];
        }

        return array_filter(['@context' => 'https://schema.org', '@type' => 'VideoObject', '@id' => $l['url'].'#video', 'name' => $l['title'], 'description' => $l['about'],
            'thumbnailUrl' => [$l['image']], 'uploadDate' => $l['published'], 'duration' => 'PT'.intdiv($l['seconds'], 60).'M'.($l['seconds'] % 60).'S',
            'embedUrl' => $l['embed'], 'url' => $l['url'], 'sameAs' => 'https://www.youtube.com/watch?v='.$l['youtube'], 'inLanguage' => 'en', 'isFamilyFriendly' => true,
            'transcript' => $l['transcript'], 'publisher' => ['@id' => url('/').'#org'], 'hasPart' => $clips]);
    }

    /** The video part of a page's entry in the sitemap. */
    public static function sitemapVideo(array $l): string
    {
        return '<video:video><video:thumbnail_loc>'.e($l['image']).'</video:thumbnail_loc><video:title>'.e($l['title']).'</video:title><video:description>'.e($l['about']).'</video:description>'
            .'<video:player_loc>'.e($l['embed']).'</video:player_loc><video:duration>'.$l['seconds'].'</video:duration>'
            .($l['published'] ? '<video:publication_date>'.e($l['published']).'</video:publication_date>' : '').'<video:family_friendly>yes</video:family_friendly></video:video>';
    }

    public static function clock(int $seconds): string
    {
        return intdiv($seconds, 60).':'.str_pad((string) ($seconds % 60), 2, '0', STR_PAD_LEFT);
    }
}
