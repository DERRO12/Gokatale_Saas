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

    /** Google rich results: the software with its plan prices. */
    public static function softwareSchema($plans, string $name, string $currency, string $description): array
    {
        $offers = [];
        foreach ($plans as $p) {
            $offers[] = ['@type' => 'Offer', 'name' => $p->plan_name, 'price' => (string) (float) $p->monthly_cost, 'priceCurrency' => $currency,
                'url' => route('signup', ['plan' => $p->id]), 'availability' => 'https://schema.org/InStock',
                'priceSpecification' => ['@type' => 'UnitPriceSpecification', 'price' => (string) (float) $p->monthly_cost, 'priceCurrency' => $currency, 'unitText' => 'MONTH']];
        }

        return ['@context' => 'https://schema.org', '@type' => 'SoftwareApplication', 'name' => $name, 'url' => url('/'),
            'applicationCategory' => 'BusinessApplication', 'applicationSubCategory' => 'Restaurant point of sale',
            'operatingSystem' => 'Web browser, Windows, Android', 'description' => $description,
            'image' => asset('assets/gokatale/og-image.png'), 'publisher' => ['@id' => url('/').'#org'],
            'featureList' => 'Orders by table, Kitchen display and kitchen printing, Inventory from recipes, Mobile money, Offline Windows till, Reports and Z report, Staff roles and rights, Online and QR ordering',
            'offers' => $offers ?: ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => $currency, 'description' => 'Free trial']];
    }

    /** @param list<array{0: string, 1: string}> $faq */
    public static function faqSchema(array $faq): array
    {
        return ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(fn ($q) => ['@type' => 'Question', 'name' => $q[0],
            'acceptedAnswer' => ['@type' => 'Answer', 'text' => $q[1]]], $faq)];
    }

    public function sitemap(): Response
    {
        $today = now()->toDateString();
        $urls = [[url('/'), '1.0', 'weekly'], [route('download'), '0.7', 'monthly'], [route('signup'), '0.8', 'monthly']];
        foreach (array_keys(config('gokatale_seo.pages')) as $slug) {
            $urls[] = [url($slug), '0.9', 'monthly'];
        }
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($urls as [$loc, $prio, $freq]) {
            $xml .= '  <url><loc>'.e($loc).'</loc><lastmod>'.$today.'</lastmod><changefreq>'.$freq.'</changefreq><priority>'.$prio.'</priority></url>'."\n";
        }

        return response($xml."</urlset>\n", 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
    }

    /** Home-screen app details; the icons follow Super admin, Website. */
    public function manifest(): \Illuminate\Http\JsonResponse
    {
        require_once resource_path("gk/brand.php");
        $i = gk_brand_icons(url("/")."/", \App\Models\PlatformSetting::read("site_icon_v"));
        $name = \App\Models\PlatformSetting::read("platform_name") ?: "Gokatale POS";

        return response()->json([
            "name" => $name, "short_name" => trim(preg_replace("/\\s*POS$/i", "", $name)) ?: $name,
            "description" => "Restaurant POS for Uganda: tables, kitchen, stock, mobile money and reports.",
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
            '/Expense/', '/FoodMenu/', '/foodMenu/', '/Customer', '/customer/', '/Outlet/', '/Desktop_api/', '/Waiter_api/', '/download/'];
        $txt = "User-agent: *\nAllow: /\nAllow: /Authentication/index\n";
        foreach ($private as $p) {
            $txt .= "Disallow: $p\n";
        }
        $txt .= "\nSitemap: ".url('sitemap.xml')."\n";

        return response($txt, 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
    }
}
