<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A version of the Windows till or a mobile app that devices update to. */
class AppRelease extends Model
{
    protected $table = 'gk_app_releases';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['is_mandatory' => 'boolean', 'is_published' => 'boolean', 'created_at' => 'datetime'];

    /** The newest published stable release for a platform, for the public download buttons. */
    public static function latestFor(string $platform): ?self
    {
        return static::where('platform', $platform)->where('channel', 'stable')->where('is_published', 1)
            ->orderByDesc('version_code')->orderByDesc('id')->first();
    }

    public static function versionCode(string $version): int
    {
        $p = array_pad(array_map('intval', explode('.', $version)), 4, 0);

        return $p[0] * 1000000 + $p[1] * 10000 + $p[2] * 100 + $p[3];
    }
}
