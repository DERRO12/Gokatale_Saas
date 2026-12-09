<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A subscription payment and the period it paid for. */
class Payment extends Model
{
    protected $table = 'tbl_payment_histories';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['json_details' => 'array', 'period_start' => 'date', 'period_end' => 'date', 'created_at' => 'datetime'];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function plan()
    {
        return $this->belongsTo(Plan::class);
    }
}
