<?php

namespace App\Http\Controllers;

use App\Models\DailyMetric;
use App\Models\Profile;
use App\Models\ProfileDomain;
use App\Models\ProfileVersion;
use App\Support\LinkBio\AgencyCredit;
use App\Support\LinkBio\Destination;
use App\Support\LinkBio\Metrics;
use App\Support\LinkBio\Schedule;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * The visitor side. Everything here reads the published snapshot only: draft
 * rows, query strings and previews never change what a visitor sees or where
 * a click goes. The same page is served at /p/{handle} on this site and at
 * the root of a verified custom domain.
 */
class PublicProfileController extends Controller
{
    public function show(Request $request, string $handle): Response
    {
        [$profile, $version] = $this->live($handle);

        return $this->page($request, $profile, $version,
            fn (string $key) => route('public.go', [$profile->handle, $key]),
            fn (string $hash) => route('public.avatar', [$profile->handle, $hash]),
            fn (string $hash) => route('public.credit', [$profile->handle, $hash]));
    }

    public function go(Request $request, string $handle, string $key): RedirectResponse
    {
        [$profile, $version] = $this->live($handle);

        return $this->redirect($request, $profile, $version, $key);
    }

    public function avatar(string $handle, string $hash): Response
    {
        [, $version] = $this->live($handle);

        return $this->avatarImage($version, $hash);
    }

    public function creditLogo(string $handle, string $hash): Response
    {
        [$profile, $version] = $this->live($handle);

        return $this->creditImage($profile, $version, $hash);
    }

    /**
     * A request on a verified custom domain. Only the page, its click links
     * and its avatar exist there: no sign-in, dashboard or other profile.
     */
    public function forDomain(Request $request, ProfileDomain $domain): Response
    {
        abort_unless($request->isMethod('GET') || $request->isMethod('HEAD'), 404);
        $profile = $domain->profile;
        abort_unless($profile && $profile->isPublished(), 404);
        $version = $profile->publishedVersion;
        abort_unless($version && (int) $version->profile_id === (int) $profile->getKey(), 404);

        $path = trim($request->path(), '/');

        if ($path === '') {
            return $this->page($request, $profile, $version, fn (string $key) => '/go/'.$key, fn (string $hash) => '/avatar/'.$hash.'.png', fn (string $hash) => '/credit/'.$hash.'.png');
        }
        if (preg_match('#^go/([a-z0-9]{1,16})$#', $path, $m)) {
            return $this->redirect($request, $profile, $version, $m[1]);
        }
        if (preg_match('#^avatar/([a-f0-9]{12})\.png$#', $path, $m)) {
            return $this->avatarImage($version, $m[1]);
        }
        if (preg_match('#^credit/([a-f0-9]{12})\.png$#', $path, $m)) {
            return $this->creditImage($profile, $version, $m[1]);
        }

        abort(404);
    }

    /**
     * @param  Closure(string): string  $goUrl
     * @param  Closure(string): string  $avatarUrl
     * @param  Closure(string): string  $creditLogoUrl
     */
    private function page(Request $request, Profile $profile, ProfileVersion $version, Closure $goUrl, Closure $avatarUrl, Closure $creditLogoUrl): Response
    {
        $page = $version->snapshot();
        // Timed links outside their window are left out for this visit.
        $page['links'] = Schedule::live($page['links'] ?? []);

        if (Metrics::shouldCount($request)) {
            Metrics::record($profile, DailyMetric::VIEW);
        }

        $response = response()->view('public.profile.show', [
            'page' => $page,
            'preview' => false,
            'width' => null,
            'goUrl' => $goUrl,
            'canonical' => $profile->canonicalAddress(),
            'avatarUrl' => $page['avatar'] ? $avatarUrl($page['avatar']['hash']) : null,
            'credit' => AgencyCredit::for($profile, $page, $creditLogoUrl),
        ]);

        return $this->publicHeaders($response);
    }

    private function redirect(Request $request, Profile $profile, ProfileVersion $version, string $key): RedirectResponse
    {
        $link = ctype_alnum($key) ? $version->linkFor($key) : null;

        // A snapshot written before a rule change is still checked before redirecting,
        // and a timed link outside its window is not found.
        abort_unless($link && Schedule::isLive($link) && Destination::isSafe($link['destination']), 404);

        if (Metrics::shouldCount($request)) {
            Metrics::record($profile, DailyMetric::CLICK, $key);
        }

        $response = redirect()->away($link['destination'], 302);
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }

    private function avatarImage(ProfileVersion $version, string $hash): Response
    {
        $avatar = $version->snapshot()['avatar'] ?? null;
        abort_unless($avatar && hash_equals($avatar['hash'], $hash) && Storage::disk('local')->exists($avatar['path']), 404);

        return response(Storage::disk('local')->get($avatar['path']), 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=86400',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    /** The agency logo, only for a published page that shows the credit. */
    private function creditImage(Profile $profile, ProfileVersion $version, string $hash): Response
    {
        $branding = $profile->workspace->branding;
        abort_unless(($version->snapshot()['agency_credit'] ?? false) && $branding?->logoHash()
            && hash_equals($branding->logoHash(), $hash) && Storage::disk('local')->exists($branding->logo_path), 404);

        return response(Storage::disk('local')->get($branding->logo_path), 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=86400',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    /** @return array{0: Profile, 1: ProfileVersion} */
    private function live(string $handle): array
    {
        $profile = Profile::query()->where('handle', strtolower($handle))->first();
        abort_unless($profile && $profile->isPublished(), 404);

        $version = $profile->publishedVersion;
        abort_unless($version && (int) $version->profile_id === (int) $profile->getKey(), 404);

        return [$profile, $version];
    }

    private function publicHeaders(Response $response): Response
    {
        $response->headers->set('Content-Security-Policy', "default-src 'none'; img-src 'self'; style-src 'self' 'unsafe-inline'; font-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
        $response->headers->set('Cache-Control', 'no-cache, private');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        return $response;
    }
}
