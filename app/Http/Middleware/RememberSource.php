<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Remembers where a website visitor first came from: the utm_source and utm_campaign of the link they clicked
 * (gokatale.tech/start?utm_source=tiktok), else the site that sent them. Shown in Super admin > What visitors need.
 */
class RememberSource
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') && $request->hasSession() && ! $request->session()->has('gk_source')) {
            $clean = fn ($v) => is_string($v) ? mb_substr(preg_replace('/[^a-z0-9._ -]/', '', mb_strtolower($v)), 0, 55) : '';
            $source = $clean($request->query('utm_source'));
            if ($source !== '') {
                $campaign = $clean($request->query('utm_campaign'));
                $source .= $campaign !== '' ? ' / '.$campaign : '';
            } else {
                $host = preg_replace('/^www\./', '', mb_strtolower((string) parse_url((string) $request->headers->get('referer'), PHP_URL_HOST)));
                $source = $host !== preg_replace('/^www\./', '', mb_strtolower($request->getHost())) ? $clean($host) : '';
            }
            if ($source !== '') {
                $request->session()->put('gk_source', $source);
            }
        }

        return $next($request);
    }
}
