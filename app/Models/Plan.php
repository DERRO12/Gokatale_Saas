<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A subscription plan. monthly_cost is the monthly price; price_for_month2 is the per-month price when billed yearly. */
class Plan extends Model
{
    protected $table = 'tbl_pricing_plans';

    public $timestamps = false;

    protected $guarded = ['id'];

    public function scopeLive($query)
    {
        return $query->where('del_status', 'Live');
    }

    /** Restora's login allows access for access_day days; a free plan gets about 100 years. */
    public const FREE_ACCESS_DAYS = 36500;

    public function isFree(): bool
    {
        return (float) $this->monthly_cost <= 0;
    }

    /** The live free plan, if the platform offers one (once per request). */
    public static function free(): ?self
    {
        static $free = false;
        if ($free === false) {
            $free = static::live()->where('monthly_cost', '<=', 0)->orderBy('id')->first();
        }

        return $free;
    }

    public static function days(string $interval): int
    {
        return $interval === 'yearly' ? 365 : 30;
    }

    public function price(string $interval): float
    {
        return $interval === 'yearly' ? (float) ($this->price_for_month2 ?: $this->monthly_cost) * 12 : (float) $this->monthly_cost;
    }
}
