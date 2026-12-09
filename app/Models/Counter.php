<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A till counter inside an outlet. */
class Counter extends Model
{
    protected $table = 'tbl_counters';

    public $timestamps = false;

    protected $guarded = ['id'];
}
