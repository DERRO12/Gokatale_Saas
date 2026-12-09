<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A device sign-in (desktop till, phone app). Only the SHA-256 of the token is stored. */
class ApiToken extends Model
{
    protected $table = 'gk_api_tokens';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['last_used_at' => 'datetime', 'expires_at' => 'datetime', 'revoked_at' => 'datetime', 'created_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function company()
    {
        return $this->belongsTo(Company::class);
    }
}
