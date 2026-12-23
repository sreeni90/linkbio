<?php

namespace App\Http\Middleware;

use App\Http\Controllers\PublicProfileController;
use App\Models\ProfileDomain;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves a verified custom domain before routing, sessions or cookies: the
 * host only ever shows its profile's published page, click links and avatar.
 * A host that someone claimed but has not (or no longer) verified serves
 * nothing, and a host the operator suspended answers 410 Gone.
 */
class CustomDomainHost
{
    public function handle(Request $request, Closure $next): Response
    {
        $host = strtolower(rtrim($request->getHost(), '.'));
        $appHost = strtolower(rtrim((string) parse_url((string) config('app.url'), PHP_URL_HOST), '.'));

        if ($host === '' || $host === $appHost || $host === 'localhost' || filter_var(trim($host, '[]'), FILTER_VALIDATE_IP)) {
            return $next($request);
        }

        // Before setup there is no database; the request carries on to the installer as usual.
        $domain = rescue(fn () => ProfileDomain::forHost($host), null, false);
        if (! $domain) {
            $claimed = rescue(fn () => ProfileDomain::query()->where('hostname', $host)->exists(), false, false);
            abort_if($claimed, 404);

            return $next($request);
        }

        abort_if($domain->isSuspended(), 410, 'This address has been suspended by the site operator.');

        return app(SecurityHeaders::class)->handle($request, fn (Request $request) => app(PublicProfileController::class)->forDomain($request, $domain));
    }
}
