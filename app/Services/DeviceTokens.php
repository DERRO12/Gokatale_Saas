<?php

namespace App\Services;

use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Bearer tokens for the desktop till and the phone apps: "gk_" + 64 hex characters, valid 180 days.
 * Only the SHA-256 is stored. Each device gets its own token, so one login works on many devices.
 */
class DeviceTokens
{
    public function issue(User $user, ?int $outletId, ?string $deviceName, ?string $deviceType, ?string $appVersion, ?string $ip): string
    {
        $plain = 'gk_'.bin2hex(random_bytes(32));
        ApiToken::forceCreate([
            'company_id' => $user->company_id,
            'user_id' => $user->id,
            'outlet_id' => $outletId,
            'token_hash' => hash('sha256', $plain),
            'device_name' => mb_substr((string) $deviceName, 0, 100) ?: null,
            'device_type' => in_array($deviceType, ['desktop', 'android', 'ios', 'web'], true) ? $deviceType : 'web',
            'app_version' => mb_substr((string) $appVersion, 0, 30) ?: null,
            'ip_address' => $ip,
            'expires_at' => now()->addDays(180),
            'created_at' => now(),
        ]);

        return $plain;
    }

    public static function fromRequest(Request $request): string
    {
        return (string) ($request->bearerToken() ?: $request->header('X-Gokatale-Token', ''));
    }

    public function find(string $plain): ?ApiToken
    {
        return $plain === '' ? null : ApiToken::where('token_hash', hash('sha256', $plain))->first();
    }
}
