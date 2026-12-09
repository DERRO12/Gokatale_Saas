<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A paid sale. */
class Sale extends Model
{
    protected $table = 'tbl_sales';

    public $timestamps = false;

    protected $guarded = ['id'];

    public function outlet()
    {
        return $this->belongsTo(Outlet::class);
    }
}
