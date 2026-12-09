<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An update message shown to every restaurant in the back office and the apps. */
class Announcement extends Model
{
    protected $table = 'gk_announcements';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'created_at' => 'datetime'];

    public function scopeCurrent($query)
    {
        $now = now();

        return $query->where('is_active', 1)
            ->where(fn ($w) => $w->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn ($w) => $w->whereNull('ends_at')->orWhere('ends_at', '>=', $now));
    }
}
