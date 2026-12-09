<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A message in a support ticket, from the restaurant or from platform staff. */
class SupportMessage extends Model
{
    protected $table = 'gk_support_messages';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['is_staff' => 'boolean', 'created_at' => 'datetime'];

    public function ticket()
    {
        return $this->belongsTo(SupportTicket::class, 'ticket_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
