<?php

namespace App\View\Composers;

use App\Models\PlatformSetting;
use Illuminate\View\View;

/** Gives the website and admin layouts the platform's name, contacts and currency. */
class PlatformComposer
{
    public function compose(View $view): void
    {
        $view->with('platform', [
            'name' => PlatformSetting::read('platform_name'),
            'currency' => PlatformSetting::read('currency'),
            'support_email' => PlatformSetting::read('support_email'),
            'support_phone' => PlatformSetting::read('support_phone'),
            'whatsapp' => preg_replace('/\D/', '', (string) PlatformSetting::read('support_whatsapp')),
            'login_url' => url('Authentication/index'),   // restaurant login is still in legacy/
        ]);
    }
}
