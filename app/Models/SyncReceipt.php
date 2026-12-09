<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Remembers each sale a device pushed, so a retry is answered as a duplicate. */
class SyncReceipt extends Model
{
    protected $table = 'gk_sync_receipts';

    public $timestamps = false;

    protected $guarded = ['id'];
}
