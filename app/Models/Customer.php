<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A restaurant customer. */
class Customer extends Model
{
    protected $table = 'tbl_customers';

    public $timestamps = false;

    protected $guarded = ['id'];
}
