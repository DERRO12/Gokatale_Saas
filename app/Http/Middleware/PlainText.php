<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\TransformsRequest;

/**
 * Forms anyone on the internet can fill in (orders, room requests, sign-up): what they type is shown to staff in many places,
 * the older POS scripts too, so < and > are taken out and nobody can send a script in a name or a note.
 */
class PlainText extends TransformsRequest
{
    protected function transform($key, $value)
    {
        return is_string($value) && ! str_contains($key, 'password') ? str_replace(['<', '>'], '', $value) : $value;
    }
}
