<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A support ticket raised by a restaurant. */
class SupportTicket extends Model
{
    protected $table = 'gk_support_tickets';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['last_reply_at' => 'datetime', 'created_at' => 'datetime', 'updated_at' => 'datetime'];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function messages()
    {
        return $this->hasMany(SupportMessage::class, 'ticket_id')->orderBy('id');
    }
}
