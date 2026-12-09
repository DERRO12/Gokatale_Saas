<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A restaurant's staff role; its permissions are rows in tbl_role_access. */
class Role extends Model
{
    protected $table = 'tbl_roles';

    public $timestamps = false;

    protected $guarded = ['id'];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }
}
