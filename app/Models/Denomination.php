<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Cash notes used when counting the drawer. */
class Denomination extends Model
{
    protected $table = 'tbl_denominations';

    public $timestamps = false;

    protected $guarded = ['id'];
}
