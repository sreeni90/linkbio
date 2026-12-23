<?php

namespace App\Http\Controllers;

use App\Models\DailyMetric;
use App\Models\Profile;
use App\Models\ProfileVersion;
use App\Support\LinkBio\Destination;
use App\Support\LinkBio\Metrics;
use App\Support\LinkBio\Schedule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * The visitor side. Everything here reads the published snapshot only: draft
 * rows, query strings and previews never change what a visitor sees or where
 * a click goes.
 */
class PublicProfileController extends Controller
{
    public function show(Request $request, string $handle): Response
    {
        [$profile, $version] = $this->live($handle);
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
            'avatarUrl' => $page['avatar'] ? route('public.avatar', [$handle, $page['avatar']['hash']]) : null,
        ]);

        return $this->publicHeaders($response);
    }

    public function go(Request $request, string $handle, string $key): RedirectResponse
    {
        [$profile, $version] = $this->live($handle);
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

    public function avatar(string $handle, string $hash): Response
    {
        [, $version] = $this->live($handle);
        $avatar = $version->snapshot()['avatar'] ?? null;
        abort_unless($avatar && hash_equals($avatar['hash'], $hash) && Storage::disk('local')->exists($avatar['path']), 404);

        return response(Storage::disk('local')->get($avatar['path']), 200, [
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
