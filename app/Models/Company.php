<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A restaurant (tenant). Company 1 is the platform owner; its settings are the template for new
 * restaurants. subscription_ends_at is the source of truth for access (see SubscriptionService).
 */
class Company extends Model
{
    public const PLATFORM_ID = 1;

    protected $table = 'tbl_companies';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['subscription_ends_at' => 'date:Y-m-d', 'last_activity_at' => 'datetime'];

    public function scopeTenants(Builder $query): Builder
    {
        return $query->where('id', '>', self::PLATFORM_ID)->where('del_status', 'Live');
    }

    public function isPlatform(): bool
    {
        return (int) $this->id === self::PLATFORM_ID;
    }

    public function plan()
    {
        return $this->belongsTo(Plan::class);
    }

    public function outlets()
    {
        return $this->hasMany(Outlet::class)->where('del_status', 'Live');
    }

    public function users()
    {
        return $this->hasMany(User::class)->where('del_status', 'Live');
    }

    public function payments()
    {
        return $this->hasMany(Payment::class)->where('del_status', 'Live')->latest('id');
    }

    public function tokens()
    {
        return $this->hasMany(ApiToken::class);
    }

    public function tickets()
    {
        return $this->hasMany(SupportTicket::class);
    }
}
