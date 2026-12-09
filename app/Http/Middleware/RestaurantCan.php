<?php

namespace App\Http\Middleware;

use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Route guard for a Restora right, e.g. ->middleware('restaurant.can:upload_food_menu,234'). */
class RestaurantCan
{
    public function handle(Request $request, Closure $next, string $function, string $module): Response
    {
        abort_unless(app(Tenant::class)->can($function, $module), 403, 'Your role does not allow this. Ask the restaurant owner to give you access.');

        return $next($request);
    }
}
