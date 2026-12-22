<?php

namespace App\Support\LinkBio;

use App\Models\DailyMetric;
use App\Models\Profile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Counts page views and outbound clicks as daily aggregates. Nothing about
 * the visitor (IP address, user agent, referrer, cookie) is stored. A failed
 * write is logged and swallowed, so a valid redirect always happens.
 */
class Metrics
{
    public static function record(Profile $profile, string $type, string $linkKey = DailyMetric::VIEW_KEY): void
    {
        try {
            $count = DB::getQueryGrammar()->wrap('count');
            DB::table('daily_metrics')->upsert(
                [[
                    'profile_id' => $profile->getKey(),
                    'day_utc' => now('UTC')->toDateString(),
                    'event_type' => $type,
                    'link_key' => $linkKey,
                    'count' => 1,
                ]],
                ['profile_id', 'day_utc', 'event_type', 'link_key'],
                ['count' => DB::raw($count.' + 1')],
            );
        } catch (\Throwable $e) {
            Log::warning('linkbio.metrics_write_failed', ['profile_id' => $profile->getKey(), 'type' => $type, 'error' => $e::class]);
        }
    }

    /** Browser prefetches and previews are not visits. */
    public static function shouldCount(Request $request): bool
    {
        if (! $request->isMethod('GET')) {
            return false;
        }

        $purpose = strtolower((string) ($request->header('Sec-Purpose') ?? $request->header('Purpose') ?? $request->header('X-Moz') ?? ''));

        return ! str_contains($purpose, 'prefetch') && ! str_contains($purpose, 'prerender');
    }
}
