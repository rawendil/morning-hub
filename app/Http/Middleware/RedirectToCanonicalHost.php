<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RedirectToCanonicalHost
{
    /**
     * Send page requests made on a subdomain of the application URL to the application URL itself.
     *
     * Wildcard DNS makes the application answer on every subdomain, where the TLS certificate
     * may not match and session cookies are not shared with the OAuth callback host.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $canonicalUrl = rtrim((string) config('app.url'), '/');
        $canonicalHost = parse_url($canonicalUrl, PHP_URL_HOST);

        if (
            ! is_string($canonicalHost)
            || ! $request->isMethodSafe()
            || ! str_ends_with($request->getHost(), '.'.strtolower($canonicalHost))
        ) {
            return $next($request);
        }

        return redirect()->away($canonicalUrl.$request->getRequestUri(), Response::HTTP_MOVED_PERMANENTLY);
    }
}
