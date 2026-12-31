<?php

namespace Tests\Feature;

use App\Models\PlatformSetting;
use App\Services\Tutorials;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Lesson videos: a page each, what Google reads about them, and new lessons found on the YouTube channel. */
class TutorialsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        PlatformSetting::write('tutorial_videos', '');
    }

    private function feed(array $videos): string
    {
        $x = '<?xml version="1.0" encoding="UTF-8"?><feed xmlns:yt="http://www.youtube.com/xml/schemas/2015" xmlns:media="http://search.yahoo.com/mrss/" xmlns="http://www.w3.org/2005/Atom"><title>derrick web</title>';
        foreach ($videos as [$id, $title]) {
            $x .= "<entry><id>yt:video:$id</id><yt:videoId>$id</yt:videoId><title>$title</title><published>2027-01-02T08:41:00+00:00</published></entry>";
        }

        return $x.'</feed>';
    }

    public function test_every_public_lesson_has_a_page_google_can_read(): void
    {
        $live = Tutorials::live();
        $this->assertNotEmpty($live);
        $this->assertSame(count($live), count(array_unique(array_column($live, 'url'))));
        foreach ($live as $l) {
            $this->assertFileExists(public_path('assets/gokatale/tutorials/'.$l['picture'].'.jpg'));
            $html = $this->get($l['url'])->assertOk()->assertSee('src="'.$l['embed'].'?rel=0"', false)->getContent();
            $this->assertStringNotContainsString('What do you need?', $html);   // nothing may cover the video
            $video = null;
            preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
            foreach ($m[1] as $json) {
                $d = json_decode($json, true);
                if ($d['@type'] === 'VideoObject') $video = $d;
            }
            foreach (['name', 'description', 'thumbnailUrl', 'uploadDate', 'duration', 'embedUrl'] as $k) $this->assertNotEmpty($video[$k] ?? null, $k);
            foreach ($video['hasPart'] as $clip) $this->assertGreaterThan($clip['startOffset'], $clip['endOffset']);
        }
        $this->get('/tutorials')->assertOk()->assertSee($live[1]['title']);
        $this->get($live[1]['url'].'?t=24')->assertOk()->assertSee('rel=0&amp;start=24', false)->assertSee('<link rel="canonical" href="'.$live[1]['url'].'">', false);
    }

    public function test_the_sitemap_lists_the_videos(): void
    {
        $xml = simplexml_load_string($this->get('/sitemap.xml')->assertOk()->getContent());
        $xml->registerXPathNamespace('v', 'http://www.google.com/schemas/sitemap-video/1.1');
        $this->assertCount(count(Tutorials::live()), $xml->xpath('//v:video/v:player_loc'));
    }

    public function test_a_lesson_appears_when_its_video_goes_public(): void
    {
        $l = config('gokatale_tutorials.lessons')[29];
        $this->get('/tutorials/'.$l['slug'])->assertNotFound();
        $this->get('/tutorials')->assertDontSee($l['title']);

        Http::fake(['www.youtube.com/*' => Http::response($this->feed([
            ['NEWCOPY_-29', 'Run many branches (Gokatale lesson 29)'], ['OLDCOPY_-29', 'Run many branches (Gokatale lesson 29)'],
            ['MAILS_-_017', 'How to set up email (lesson 17)'], ['SHORT_-_001', 'Stock goes missing? #shorts'],
        ])), '*' => Http::response('', 200)]);
        $this->artisan('gk:tutorials')->expectsOutput('New or changed lessons: 17, 29')->assertSuccessful();
        $this->get('/tutorials/'.$l['slug'])->assertOk()->assertSee('embed/NEWCOPY_-29', false);
        $this->assertNotNull(Tutorials::live()[1]);   // the ones already known stay
        $this->artisan('gk:tutorials')->expectsOutput('No new lessons.');
    }

    public function test_the_channel_page_is_used_when_the_feed_is_down(): void
    {
        $video = fn ($id, $title) => ['lockupViewModel' => ['contentId' => $id, 'metadata' => ['lockupMetadataViewModel' => ['title' => ['content' => $title]]]]];
        $known = config('gokatale_tutorials.lessons')[1];
        $page = '<script>var ytInitialData = '.json_encode(['a' => ['b' => [$video('NEWCOPY_-29', 'Many branches (Gokatale lesson 29)'), $video($known['youtube'], 'Account (Gokatale lesson 1)'), $video('OTHER_-_001', 'My app')]]]).';</script>';
        Http::fake(['www.youtube.com/feeds/*' => Http::response('Error', 503), 'www.youtube.com/channel/*' => Http::response($page), '*' => Http::response('', 200)]);
        $this->artisan('gk:tutorials')->expectsOutput('New or changed lessons: 1, 29')->assertSuccessful();
        $this->assertSame('NEWCOPY_-29', Tutorials::live()[29]['youtube']);
        $this->assertSame($known['published'], Tutorials::live()[1]['published']);
        $this->artisan('gk:tutorials')->expectsOutput('No new lessons.');
    }

    public function test_a_failing_youtube_changes_nothing(): void
    {
        $before = Tutorials::live();
        Http::fake(['www.youtube.com/*' => Http::response('<html>Sorry', 200)]);
        $this->artisan('gk:tutorials')->assertFailed();
        $this->assertSame($before, Tutorials::live());
    }
}
