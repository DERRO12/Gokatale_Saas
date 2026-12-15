<?php

namespace App\View\Composers;

use App\Models\PlatformSetting;
use Illuminate\View\View;

require_once resource_path('gk/brand.php');

/** Gives the website and admin layouts the platform's name, contacts and currency. */
class PlatformComposer
{
    public function compose(View $view): void
    {
        $view->with('platform', $this->data());
    }

    /** The same details for code that is not a view (llms.txt). */
    public function data(): array
    {
        return [
            'name' => PlatformSetting::read('platform_name'),
            'currency' => PlatformSetting::read('currency'),
            'support_email' => PlatformSetting::read('support_email'),
            'support_phone' => PlatformSetting::read('support_phone'),
            'whatsapp' => preg_replace('/\D/', '', (string) PlatformSetting::read('support_whatsapp')),
            'login_url' => url('Authentication/index'),   // restaurant login is still in legacy/
            'icons' => gk_brand_icons(url('/').'/', PlatformSetting::read('site_icon_v')),
            'logo_white_url' => ($lw = PlatformSetting::read('site_logo_white')) ? asset('storage/'.$lw) : null,
            'logo_url' => ($logo = PlatformSetting::read('site_logo')) ? asset('storage/'.$logo) : null,
            'banner' => PlatformSetting::read('banner_on') === '1' ? [
                'text' => PlatformSetting::read('banner_text'), 'label' => PlatformSetting::read('banner_label'),
                'url' => \App\Models\SiteSlide::link(PlatformSetting::read('banner_url')), 'style' => PlatformSetting::read('banner_style') ?: 'brand',
            ] : null,
            'seo_title' => PlatformSetting::read('seo_title'),
            'seo_description' => PlatformSetting::read('seo_description'),
            'google_verify' => PlatformSetting::read('google_site_verification'),
            'bing_verify' => PlatformSetting::read('bing_site_verification'),
            'ga_id' => PlatformSetting::read('google_analytics_id'),
            'customers' => \App\Http\Controllers\Site\SeoController::customers(),
            'address' => PlatformSetting::read('business_address') ?: config('gokatale_seo.city').', '.config('gokatale_seo.country'),
            'social' => array_values(array_filter(array_map(fn ($k) => PlatformSetting::read('social_'.$k), ['facebook', 'instagram', 'x', 'tiktok', 'youtube', 'linkedin']))),
        ];
    }
}
