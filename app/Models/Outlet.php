<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A branch of a restaurant. */
class Outlet extends Model
{
    protected $table = 'tbl_outlets';

    public $timestamps = false;

    protected $guarded = ['id'];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }
}
