<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PlatformSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public const FIELDS = [
        'platform_name' => 'Platform name',
        'support_whatsapp' => 'Support WhatsApp number (with country code)',
        'support_phone' => 'Support phone',
        'support_email' => 'Support email',
        'currency' => 'Billing currency',
        'default_trial_days' => 'Default trial days',
        'grace_days' => 'Grace days after a missed payment',
        'signup_enabled' => 'Allow self-signup (1 = yes, 0 = no)',
        'mobile_money_instructions' => 'Mobile money payment instructions shown to restaurants',
    ];

    public function edit(): View
    {
        $values = collect(self::FIELDS)->mapWithKeys(fn ($l, $k) => [$k => PlatformSetting::read($k, '')])->all();

        return view('admin.settings', ['fields' => self::FIELDS, 'values' => $values]);
    }

    public function update(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'platform_name' => ['required', 'string', 'max:60'],
            'support_whatsapp' => ['nullable', 'string', 'max:30'],
            'support_phone' => ['nullable', 'string', 'max:30'],
            'support_email' => ['nullable', 'email', 'max:100'],
            'currency' => ['required', 'string', 'max:5'],
            'default_trial_days' => ['required', 'integer', 'min:0', 'max:365'],
            'grace_days' => ['required', 'integer', 'min:0', 'max:60'],
            'signup_enabled' => ['required', 'in:0,1'],
            'mobile_money_instructions' => ['nullable', 'string', 'max:2000'],
        ]);
        foreach (array_keys(self::FIELDS) as $k) {
            PlatformSetting::write($k, trim((string) ($d[$k] ?? '')));
        }

        return back()->with('ok', 'Settings saved.');
    }
}
