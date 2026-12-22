<?php

namespace Tests\Feature\LinkBio;

use App\Models\DailyMetric;
use App\Support\LinkBio\Metrics;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A01-04 and A01-T06: daily aggregate counters, no visitor data, previews never counted. */
class MetricsTest extends LinkBioTestCase
{
    private function events(string $type, string $key = DailyMetric::VIEW_KEY): int
    {
        return (int) DailyMetric::query()->where('event_type', $type)->where('link_key', $key)->sum('count');
    }

    public function test_views_and_clicks_increment_daily_counters(): void
    {
        $profile = $this->profile('mira', ['Booking' => 'https://a.example', 'Shop' => 'https://b.example'], publish: true);
        $booking = $this->keyOf($profile, 'Booking');

        $this->get(route('public.profile', 'mira'))->assertOk();
        $this->get(route('public.profile', 'mira'))->assertOk();
        $this->get(route('public.go', ['mira', $booking]))->assertStatus(302);
        $this->get(route('public.go', ['mira', $booking]))->assertStatus(302);
        $this->get(route('public.go', ['mira', $this->keyOf($profile, 'Shop')]))->assertStatus(302);

        $this->assertSame(2, $this->events('view'));
        $this->assertSame(2, $this->events('click', $booking));
        $this->assertSame(1, DailyMetric::query()->where('event_type', 'view')->count(), 'one row per day and key');
        $this->assertSame(now('UTC')->toDateString(), DailyMetric::query()->first()->day_utc->toDateString());
    }

    public function test_no_raw_ip_address_or_visitor_detail_is_retained(): void
    {
        $profile = $this->profile('mira', ['Booking' => 'https://a.example'], publish: true);
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.77'])
            ->withHeaders(['User-Agent' => 'UniqueAgent/9.9', 'Referer' => 'https://referrer.example/secret'])
            ->get(route('public.go', ['mira', $this->keyOf($profile, 'Booking')]));

        $this->assertSame(['id', 'profile_id', 'day_utc', 'event_type', 'link_key', 'count'], Schema::getColumnListing('daily_metrics'));
        foreach (['daily_metrics', 'activity_logs', 'profiles', 'profile_versions', 'links', 'sessions'] as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $dump = json_encode(DB::table($table)->get());
            $this->assertStringNotContainsString('203.0.113.77', $dump, $table);
            $this->assertStringNotContainsString('UniqueAgent', $dump, $table);
            $this->assertStringNotContainsString('referrer.example', $dump, $table);
        }
    }

    public function test_a01_t06_previews_and_preview_links_leave_public_counters_unchanged(): void
    {
        $profile = $this->profile('mira', ['Booking' => 'https://a.example/book'], publish: true);

        $preview = $this->actingAs($this->member)->get($this->route('profiles.preview', $profile))->assertOk();
        // Preview links go straight to the destination, not through the counting route.
        $preview->assertSee('href="https://a.example/book"', false)->assertDontSee('/go/', false);

        $this->assertSame(0, DailyMetric::query()->sum('count'));
    }

    public function test_prefetches_and_head_requests_are_not_counted(): void
    {
        $profile = $this->profile('mira', ['Booking' => 'https://a.example'], publish: true);

        $this->withHeader('Sec-Purpose', 'prefetch')->get(route('public.profile', 'mira'))->assertOk();
        $this->withHeader('Purpose', 'prefetch')->get(route('public.go', ['mira', $this->keyOf($profile, 'Booking')]))->assertStatus(302);
        $this->call('HEAD', route('public.profile', 'mira'))->assertOk();

        $this->assertSame(0, DailyMetric::query()->sum('count'));
    }

    public function test_a_failed_metrics_write_still_redirects(): void
    {
        $profile = $this->profile('mira', ['Booking' => 'https://a.example/book'], publish: true);
        $key = $this->keyOf($profile, 'Booking');
        Schema::drop('daily_metrics');

        $this->get(route('public.go', ['mira', $key]))->assertRedirect('https://a.example/book');
        $this->get(route('public.profile', 'mira'))->assertOk();
    }

    public function test_the_stats_page_shows_7_or_30_days_in_utc_as_events(): void
    {
        $profile = $this->profile('mira', ['Booking' => 'https://a.example'], publish: true);
        $key = $this->keyOf($profile, 'Booking');
        DailyMetric::query()->insert([
            ['profile_id' => $profile->id, 'day_utc' => now('UTC')->toDateString(), 'event_type' => 'view', 'link_key' => '_', 'count' => 5],
            ['profile_id' => $profile->id, 'day_utc' => now('UTC')->subDays(10)->toDateString(), 'event_type' => 'click', 'link_key' => $key, 'count' => 3],
            ['profile_id' => $profile->id, 'day_utc' => now('UTC')->subDays(40)->toDateString(), 'event_type' => 'view', 'link_key' => '_', 'count' => 100],
        ]);

        $this->actingAs($this->member);
        $week = $this->get($this->route('profiles.stats', $profile))->assertOk()
            ->assertSee('Days are counted in UTC')->assertSee('These are events, not people');
        $this->assertSame(7, count($week->viewData('series')));
        $this->assertSame(['views' => 5, 'clicks' => 0], $week->viewData('totals'));

        $month = $this->get($this->route('profiles.stats', $profile, ['days' => 30]))->assertOk()->assertSee('Booking');
        $this->assertSame(30, count($month->viewData('series')));
        $this->assertSame(['views' => 5, 'clicks' => 3], $month->viewData('totals'));

        // Other ranges fall back to 7 days.
        $this->assertSame(7, $this->get($this->route('profiles.stats', $profile, ['days' => 3650]))->viewData('days'));
    }

    public function test_concurrent_counter_writes_use_one_row(): void
    {
        $profile = $this->profile('mira', ['A' => 'https://a.example'], publish: true);
        for ($i = 0; $i < 25; $i++) {
            Metrics::record($profile, DailyMetric::VIEW);
        }

        $this->assertSame(1, DailyMetric::query()->count());
        $this->assertSame(25, $this->events('view'));
    }
}
