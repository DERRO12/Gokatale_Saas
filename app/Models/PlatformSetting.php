<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

/** Platform-wide settings set by the super admin (support WhatsApp, currency, trial days...). */
class PlatformSetting extends Model
{
    protected $table = 'gk_platform_settings';

    protected $primaryKey = 'setting_key';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $guarded = [];

    public const DEFAULTS = [
        'platform_name' => 'Gokatale POS',
        'support_whatsapp' => '',
        'support_email' => '',
        'support_phone' => '',
        'currency' => 'UGX',
        'default_trial_days' => '14',
        'grace_days' => '3',
        'signup_enabled' => '1',
        'desktop_github_repo' => 'DERRO12/rojey-desktop',
    ];

    public static function cached(): array
    {
        return Cache::remember('gk.settings', 60, fn () => static::query()->pluck('setting_value', 'setting_key')->all());
    }

    public static function read(string $key, ?string $default = null): ?string
    {
        $v = static::cached()[$key] ?? null;

        return $v !== null && $v !== '' ? $v : ($default ?? (self::DEFAULTS[$key] ?? null));
    }

    public static function write(string $key, ?string $value): void
    {
        static::query()->updateOrInsert(['setting_key' => $key], ['setting_value' => (string) $value, 'updated_at' => now()]);
        Cache::forget('gk.settings');
    }

    /** Passwords and API keys: stored encrypted with APP_KEY, never shown back in the admin panel. */
    public static function writeSecret(string $key, string $value): void
    {
        static::write($key, $value === '' ? '' : Crypt::encryptString($value));
    }

    public static function readSecret(string $key): string
    {
        $v = static::read($key, '');
        try {
            return $v === '' ? '' : Crypt::decryptString($v);
        } catch (DecryptException) {
            return '';   // APP_KEY changed: the secret has to be entered again
        }
    }
}
