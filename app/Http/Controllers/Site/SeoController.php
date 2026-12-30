<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** Search engine pages: one landing page per kind of business, the sitemap and robots.txt. */
class SeoController extends Controller
{
    public function businessPage(string $slug): View
    {
        $pages = config('gokatale_seo.pages');
        abort_unless(isset($pages[$slug]), 404);

        return view('site.business', [
            'slug' => $slug,
            'page' => $pages[$slug],
            'others' => collect($pages)->except($slug),
            'plans' => Plan::live()->orderBy('monthly_cost')->get(),
            'types' => config('gokatale.business_types'),
        ]);
    }

    /** Screenshots for a kind of page (see config gokatale_seo.shots), with their public URLs. */
    public static function shots(string $for = "all"): array
    {
        $out = [];
        foreach (config("gokatale_seo.shots", []) as $s) {
            if (! in_array($for, $s["for"], true) || ! is_file(public_path("assets/gokatale/shots/".$s["file"].".webp"))) {
                continue;
            }
            $out[] = $s + ["url" => asset("assets/gokatale/shots/".$s["file"].".webp"), "small" => asset("assets/gokatale/shots/".$s["file"]."-700.webp")];
        }

        return $out;
    }

    /** Google rich results: the software with its plan prices and screenshots. */
    public static function softwareSchema($plans, string $name, string $currency, string $description, string $shotsFor = "all"): array
    {
        $offers = [];
        foreach ($plans as $p) {
            $offers[] = ['@type' => 'Offer', 'name' => $p->plan_name, 'price' => (string) (float) $p->monthly_cost, 'priceCurrency' => $currency,
                'url' => route('signup', ['plan' => $p->id]), 'availability' => 'https://schema.org/InStock',
                'priceSpecification' => ['@type' => 'UnitPriceSpecification', 'price' => (string) (float) $p->monthly_cost, 'priceCurrency' => $currency, 'unitText' => 'MONTH']];
        }

        return ['@context' => 'https://schema.org', '@type' => 'SoftwareApplication', 'name' => $name, 'url' => url('/'),
            'applicationCategory' => 'BusinessApplication', 'applicationSubCategory' => 'Point of sale and business management',
            'operatingSystem' => 'Web browser, Windows, Android', 'description' => $description,
            'image' => asset('assets/gokatale/og-image.png'), 'publisher' => ['@id' => url('/').'#org'],
            'featureList' => 'Barcode sales, Stock and purchases, Online order page with WhatsApp orders, Customer credit, Orders by table, Kitchen display and kitchen printing, Inventory from recipes, Mobile money, Offline Windows till, Reports and Z report, Staff roles and rights, Online and QR ordering',
            'screenshot' => array_map(fn ($x) => self::imageObject($x['url'], $x['caption'], $x['w'], $x['h'], $name), self::shots($shotsFor)),
            'offers' => $offers ?: ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => $currency, 'description' => 'Free trial']];
    }

    /** An image described for Google Images: what it shows, who made it and who owns it. */
    public static function imageObject(string $url, ?string $caption, $w = null, $h = null, ?string $name = null): array
    {
        $owner = \App\Models\PlatformSetting::read('platform_name') ?: 'Gokatale POS';

        return array_filter(['@type' => 'ImageObject', 'contentUrl' => $url, 'url' => $url, 'name' => $name, 'caption' => $caption, 'description' => $caption,
            'width' => $w, 'height' => $h, 'creditText' => $owner, 'creator' => ['@type' => 'Organization', 'name' => $owner, 'url' => url('/')],
            'copyrightNotice' => '© '.date('Y').' '.$owner, 'copyrightHolder' => ['@id' => url('/').'#org'], 'representativeOfPage' => false]);
    }

    /** @param list<array{0: string, 1: string}> $faq */
    public static function faqSchema(array $faq): array
    {
        return ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(fn ($q) => ['@type' => 'Question', 'name' => $q[0],
            'acceptedAnswer' => ['@type' => 'Answer', 'text' => $q[1]]], $faq)];
    }

    public function sitemap(): Response
    {
        // Each page lists its screenshots, so they can show in Google Images.
        $home = array_values(array_filter(array_merge([asset('assets/gokatale/og-image.png')],
            \App\Models\SiteSlide::query()->where('is_active', 1)->get()->map(fn ($s) => $s->imageUrl())->all())));
        $urls = [[url('/'), '1.0', 'weekly', 'all', null, $home], [route('download'), '0.7', 'monthly', null], [route('start'), '0.8', 'monthly', null], [route('custom'), '0.7', 'monthly', null], [route('signup'), '0.8', 'monthly', null]];
        foreach (config('gokatale_seo.pages') as $slug => $page) {
            $urls[] = [url($slug), '0.9', 'monthly', $page['shots'] ?? (\App\Support\BusinessKind::isRetail($page['type'] ?? null) ? 'retail' : 'food')];
        }
        $urls[] = [route('blog.index'), '0.7', 'weekly', null];
        $urls[] = [route('terms'), '0.2', 'yearly', null];
        $urls[] = [route('privacy'), '0.2', 'yearly', null];
        foreach (\App\Models\BlogPost::live()->orderByDesc('published_at')->get() as $post) {
            $urls[] = [route('blog.show', $post->slug), '0.6', 'monthly', null, ($post->updated_at ?? $post->published_at)?->toDateString(), array_filter([$post->coverUrl()])];
        }
        $lessons = \App\Services\Tutorials::live();
        $urls[] = [route('tutorials.index'), '0.8', 'weekly', null];
        foreach ($lessons as $l) {
            $urls[] = [$l['url'], '0.8', 'monthly', null, $l['published'] ? substr($l['published'], 0, 10) : null, [], \App\Services\Tutorials::sitemapVideo($l)];
        }
        // Each business taking online orders has its own page (gokatale.tech/<business>): menu, photos, hours, address.
        foreach (self::shopPages() as $slug => $day) {
            $urls[] = [url($slug), '0.5', 'weekly', null, $day, self::shopImages($slug)];
        }
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1" xmlns:video="http://www.google.com/schemas/sitemap-video/1.1">'."\n";
        foreach ($urls as $u) {
            [$loc, $prio, $freq, $shots] = $u;
            $img = '';
            $pics = array_merge($u[5] ?? [], array_column($shots ? self::shots($shots) : [], 'url'));
            foreach (array_slice(array_unique($pics), 0, 1000) as $p) {
                $img .= '<image:image><image:loc>'.e($p).'</image:loc></image:image>';
            }
            $xml .= '  <url><loc>'.e($loc).'</loc>'.(($u[4] ?? null) ? '<lastmod>'.$u[4].'</lastmod>' : '').'<changefreq>'.$freq.'</changefreq><priority>'.$prio.'</priority>'.$img.($u[6] ?? '').'</url>'."\n";
        }

        return response($xml."</urlset>\n", 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
    }

    /** Live businesses with an open online order page, and the day their page or menu last changed. */
    public static function shopPages(): array
    {
        $free = require base_path('bootstrap/legacy.php');

        return \Illuminate\Support\Facades\DB::table('tbl_companies as c')
            ->join('tbl_outlets as o', fn ($j) => $j->on('o.company_id', '=', 'c.id')->where('o.del_status', 'Live')->where('o.gk_wa_enabled', 1))
            ->where('c.id', '>', 1)->where('c.del_status', 'Live')->where('c.is_active', 1)->whereNotNull('c.slug')
            ->groupBy('c.slug')->selectRaw('c.slug, MAX(DATE(c.created_date)) d')->limit(5000)->get()
            ->filter(fn ($r) => $free->shopPathFree($r->slug))->mapWithKeys(fn ($r) => [$r->slug => $r->d ?: null])->all();
    }

    /** A business page's pictures: cover, logo, photos and up to 40 menu pictures. */
    public static function shopImages(string $slug): array
    {
        $co = \Illuminate\Support\Facades\DB::table('tbl_companies')->where('slug', $slug)->first();
        if (! $co) return [];
        $look = \App\Services\WhatsAppOrders::look($co);
        $menu = \Illuminate\Support\Facades\DB::table('tbl_food_menus')->where('company_id', $co->id)->where('del_status', 'Live')
            ->whereNotNull('photo')->where('photo', '!=', '')->limit(40)->pluck('photo')
            ->map(fn ($p) => is_file(base_path('legacy/images/'.$p)) ? url('images/'.$p) : null)->filter()->all();

        return array_values(array_filter(array_merge([$look['cover'], $look['logo']], $look['photos'], $menu)));
    }

    /** Businesses that use Gokatale, as typed in Platform settings (Name | Town | kind). */
    public static function customers(): array
    {
        $out = [];
        foreach (preg_split('/\R/', (string) \App\Models\PlatformSetting::read('featured_customers', '')) as $line) {
            $p = array_map('trim', explode('|', $line));
            if (($p[0] ?? '') !== '') $out[] = ['name' => mb_substr($p[0], 0, 80), 'town' => mb_substr($p[1] ?? '', 0, 60), 'kind' => mb_substr($p[2] ?? '', 0, 60)];
        }

        return array_slice($out, 0, 30);
    }

    /**
     * /llms.txt: a plain summary of Gokatale for AI assistants (what it is, who it is for, prices, apps, pages),
     * built from the live plans, pages, articles and settings so it is never out of date.
     */
    public function llms(): Response
    {
        $p = app(\App\View\Composers\PlatformComposer::class)->data();
        $name = $p['name'];
        $cur = $p['currency'] ?? 'UGX';
        $t = "# {$name}\n\n> {$name} is point of sale (POS) and back-office software made in and for Uganda, for restaurants, bars, cafés, hotels, fast food, bakeries, supermarkets and retail shops. It runs in the browser, as a Windows till app that works offline, and as an Android app. It has a free plan with no end date.\n\n";
        $t .= "## What it does\n\n- Till for dine in, take away and delivery, with tables and waiters\n- Kitchen and bar tickets on screen and on printers\n- Mobile money (MTN MoMo, Airtel Money), cash, card and split payments\n- Stock, recipes and ingredients, purchases, suppliers, low-stock alerts, barcode selling for shops\n- Expenses, daily Z report, profit, sales by item, staff and outlet\n- Built-in accounting: cash book, profit and loss, balance sheet, quotations and invoices\n- Each business gets its own online order page and QR code; orders arrive on WhatsApp and in the POS\n- Several outlets/branches under one account, staff roles and permissions\n- Works offline on the Windows till and syncs when the internet returns\n- Gokatale AI assistant answers questions about sales and how to use the system\n\n";
        $t .= "## Prices\n\n";
        foreach (\App\Models\Plan::live()->orderBy('monthly_cost')->get() as $plan) {
            $t .= '- '.$plan->plan_name.': '.($plan->isFree() ? 'free, no end date' : $cur.' '.number_format((float) $plan->monthly_cost).' per month')."\n";
        }
        $t .= "\nPayment by mobile money or bank. No card needed to start.\n\n";
        if ($p['customers']) {
            $t .= "## Businesses using {$name}\n\n";
            foreach ($p['customers'] as $c) $t .= '- '.$c['name'].($c['town'] ? ', '.$c['town'] : '').($c['kind'] ? ' ('.$c['kind'].')' : '')."\n";
            $t .= "\n";
        }
        $t .= "## Pages\n\n- [Home]( ".url('/')." ): overview, features, prices and FAQ\n- [Find the right setup](".route('start')."): answer three questions and get the setup for your business\n- [Custom software](".route('custom')."): ask for a website, mobile app or system made for you\n- [Start free](".route('signup')."): create an account in about a minute\n- [Download the apps](".route('download')."): Windows till (offline) and Android\n";
        foreach (config('gokatale_seo.pages') as $slug => $pg) $t .= '- ['.$pg['title'].']('.url($slug).'): '.$pg['description']."\n";
        $posts = \App\Models\BlogPost::live()->orderByDesc('published_at')->limit(30)->get(['slug', 'title', 'excerpt']);
        if ($posts->isNotEmpty()) {
            $t .= "\n## Articles\n\n";
            foreach ($posts as $a) $t .= '- ['.$a->title.']('.route('blog.show', $a->slug).')'.($a->excerpt ? ': '.$a->excerpt : '')."\n";
        }
        $t .= "\n## Video tutorials\n\n- [All lessons](".route('tutorials.index')."): short free videos, step by step\n";
        foreach (\App\Services\Tutorials::live() as $l) $t .= '- ['.$l['title'].']('.$l['url'].'): '.$l['about']."\n";
        $t .= "\n## Contact\n\n- Website: ".url('/')."\n";
        if ($p['support_phone']) $t .= '- Phone: '.$p['support_phone']."\n";
        if ($p['whatsapp']) $t .= '- WhatsApp: https://wa.me/'.$p['whatsapp']."\n";
        if ($p['support_email']) $t .= '- Email: '.$p['support_email']."\n";
        $t .= '- Location: '.$p['address']."\n\n## More\n\n- [Full details for AI assistants](".url('llms-full.txt')."): every feature, question and article in one file\n";

        return response(str_replace('( '.url('/'), '('.url('/'), $t), 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
    }

    /**
     * /llms-full.txt: everything an AI assistant needs to recommend Gokatale well, in one file: the summary,
     * every feature of every kind of business, all questions and answers, and the full text of the articles.
     */
    public function llmsFull(): Response
    {
        $t = $this->llms()->getContent()."\n---\n\n# Features by kind of business\n";
        foreach (config('gokatale_seo.pages') as $slug => $pg) {
            $t .= "\n## ".$pg['title']."\n\nPage: ".url($slug)."\n\n".($pg['intro'] ?? '')."\n\n";
            foreach ($pg['features'] ?? [] as [$h, $d]) $t .= "- **{$h}:** {$d}\n";
            foreach ($pg['faq'] ?? [] as [$q, $a]) $t .= "\nQ: {$q}\nA: {$a}\n";
        }
        $t .= "\n---\n\n# Common questions\n";
        foreach (config('gokatale_seo.home_faq') as [$q, $a]) $t .= "\nQ: {$q}\nA: {$a}\n";
        $posts = \App\Models\BlogPost::live()->orderByDesc('published_at')->limit(30)->get(['slug', 'title', 'body']);
        if ($posts->isNotEmpty()) {
            $t .= "\n---\n\n# Articles\n";
            foreach ($posts as $a) $t .= "\n## ".$a->title."\n\n".route('blog.show', $a->slug)."\n\n".trim((string) $a->body)."\n";
        }

        return response($t, 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
    }

    /** The IndexNow key file: proves to Bing and others that the pings come from this site. */
    public function indexnow(): Response
    {
        return response(\App\Services\IndexNow::key(), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /** Home-screen app details; the icons follow Super admin, Website. */
    public function manifest(): \Illuminate\Http\JsonResponse
    {
        require_once resource_path("gk/brand.php");
        $i = gk_brand_icons(url("/")."/", \App\Models\PlatformSetting::read("site_icon_v"));
        $name = \App\Models\PlatformSetting::read("platform_name") ?: "Gokatale POS";

        return response()->json([
            "name" => $name, "short_name" => trim(preg_replace("/\\s*POS$/i", "", $name)) ?: $name,
            "description" => "POS for restaurants, bars and shops in Uganda: sales, stock, mobile money, online orders and reports.",
            "start_url" => "/Authentication/index", "display" => "standalone",
            "background_color" => "#f2f5f3", "theme_color" => "#065f46",
            "icons" => [
                ["src" => $i["192"], "sizes" => "192x192", "type" => "image/png"],
                ["src" => $i["512"], "sizes" => "512x512", "type" => "image/png", "purpose" => "any maskable"],
            ],
        ], 200, ["Content-Type" => "application/manifest+json", "Cache-Control" => "public, max-age=3600"], JSON_UNESCAPED_SLASHES);
    }

    public function robots(): Response
    {
        // The public site is open; the restaurant back office, POS, admin and APIs are private and not for search results.
        $private = ['/superadmin', '/setup', '/overview', '/manage', '/support', '/welcome', '/api/', '/Api', '/Authentication/', '/Sale/', '/POSChecker/',
            '/Dashboard/', '/Kitchen/', '/Waiter/', '/Report/', '/Setting/', '/setting/', '/User/', '/Role/', '/Inventory', '/Purchase/',
            '/Expense/', '/FoodMenu/', '/foodMenu/', '/Customer', '/customer/', '/Outlet/', '/Desktop_api/', '/Waiter_api/', '/download/',
            '/reset-password', '/assistant', '/start/', '/order/', '/whatsapp-orders', '/accounts', '/documents', '/plan', '/upgrade'];
        // Search engines and AI assistants (ChatGPT, Claude, Perplexity, Gemini, Copilot...) may read the public site,
        // so they can answer "which POS for my restaurant in Uganda?" with it. Each named bot gets the same rules.
        $txt = '';
        foreach (['*', 'Googlebot', 'Bingbot', 'OAI-SearchBot', 'ChatGPT-User', 'GPTBot', 'ClaudeBot', 'Claude-SearchBot', 'Claude-User', 'PerplexityBot', 'Perplexity-User', 'Google-Extended', 'Applebot', 'Applebot-Extended', 'meta-externalagent', 'DuckAssistBot'] as $bot) {
            $txt .= "User-agent: $bot\nAllow: /\nAllow: /Authentication/index\nAllow: /llms.txt\nAllow: /llms-full.txt\n";
            foreach ($private as $p) {
                $txt .= "Disallow: $p\n";
            }
            $txt .= "\n";
        }
        $txt .= "\nSitemap: ".url('sitemap.xml')."\n";

        return response($txt, 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
    }
}
