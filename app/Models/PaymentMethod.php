<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Cash, mobile money, card and so on, per restaurant. */
class PaymentMethod extends Model
{
    protected $table = 'tbl_payment_methods';

    public $timestamps = false;

    protected $guarded = ['id'];
}
