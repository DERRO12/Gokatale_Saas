<?php

namespace App\Http\Middleware;

use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/** Records page visits and saved changes for Super admin > Logs (see bootstrap/legacy.php activityRow). */
class LogActivity
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        try {
            $who = [];
            if (app()->bound(Tenant::class)) {
                $t = app(Tenant::class);
                $who = ['user_id' => $t->user->id, 'user_name' => $t->user->full_name, 'company_id' => $t->company->id];
            } elseif ($u = $request->user()) {
                $who = ['user_id' => $u->id, 'user_name' => $u->full_name ?? $u->name ?? $u->email_address ?? null, 'company_id' => $u->company_id ?? null];
            }
            $legacy = require base_path('bootstrap/legacy.php');
            $row = $legacy::activityRow($request->method(), $request->path(), $response->getStatusCode(), $who);
            if ($row) DB::insert(...$legacy::activityInsert($row));
            if (random_int(1, 500) === 1) {   // keep 90 days
                DB::table('gk_activity')->where('created_at', '<', now()->subDays(90))->limit(5000)->delete();
            }
        } catch (\Throwable) {
            // logging must never break a page
        }
    }
}
