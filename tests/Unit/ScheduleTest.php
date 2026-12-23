<?php

namespace Tests\Unit;

use App\Support\LinkBio\Schedule;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ScheduleTest extends TestCase
{
    public function test_local_times_are_read_in_the_workspace_time_zone_and_stored_in_utc(): void
    {
        $this->assertSame('2027-01-31T03:30:00Z', Schedule::parse('2027-01-31T09:00', 'Asia/Kolkata')->toIso8601ZuluString());
        $this->assertSame('2027-07-01T16:00:00Z', Schedule::parse('2027-07-01 09:00', 'America/Los_Angeles')->toIso8601ZuluString());
        // An explicit offset wins over the workspace time zone.
        $this->assertSame('2027-01-31T09:00:00Z', Schedule::parse('2027-01-31T09:00Z', 'Asia/Kolkata')->toIso8601ZuluString());
        $this->assertSame('2027-01-31T08:00:00Z', Schedule::parse('2027-01-31T09:00:59+01:00', 'UTC')->toIso8601ZuluString());
    }

    public function test_empty_values_clear_the_time(): void
    {
        $this->assertNull(Schedule::parse(null, 'UTC'));
        $this->assertNull(Schedule::parse('', 'UTC'));
    }

    #[DataProvider('badTimes')]
    public function test_invalid_times_are_refused(mixed $value): void
    {
        $this->assertFalse(Schedule::parse($value, 'America/New_York'));
    }

    public static function badTimes(): array
    {
        return [
            'words' => ['next tuesday'],
            'date only' => ['2027-01-31'],
            'rolled over day' => ['2027-02-31T10:00'],
            'hour 24' => ['2027-01-31T24:00'],
            'in the clock change gap' => ['2027-03-14T02:30'],
            'far past' => ['1970-01-01T00:00'],
            'far future' => ['2999-01-01T00:00'],
            'array' => [['2027-01-31T09:00']],
            'trailing text' => ['2027-01-31T09:00; drop'],
        ];
    }

    public function test_a_link_is_live_only_between_its_times(): void
    {
        $link = ['starts_at' => '2027-01-01T10:00:00Z', 'ends_at' => '2027-01-02T10:00:00Z'];

        $this->assertFalse(Schedule::isLive($link, CarbonImmutable::parse('2027-01-01T09:59:00Z')));
        $this->assertTrue(Schedule::isLive($link, CarbonImmutable::parse('2027-01-01T10:00:00Z')));
        $this->assertTrue(Schedule::isLive($link, CarbonImmutable::parse('2027-01-02T09:59:00Z')));
        $this->assertFalse(Schedule::isLive($link, CarbonImmutable::parse('2027-01-02T10:00:00Z')));
    }

    public function test_open_ended_and_old_snapshot_links_are_live(): void
    {
        $now = CarbonImmutable::parse('2027-06-01T00:00:00Z');

        $this->assertTrue(Schedule::isLive([], $now));
        $this->assertTrue(Schedule::isLive(['starts_at' => null, 'ends_at' => null], $now));
        $this->assertTrue(Schedule::isLive(['starts_at' => '2027-01-01T00:00:00Z'], $now));
        $this->assertTrue(Schedule::isLive(['ends_at' => '2028-01-01T00:00:00Z'], $now));
        $this->assertSame(1, count(Schedule::live([['key' => 'a'], ['key' => 'b', 'ends_at' => '2027-01-01T00:00:00Z']], $now)));
    }

    public function test_the_editor_describes_each_state_in_the_workspace_time_zone(): void
    {
        $now = CarbonImmutable::parse('2027-01-10T12:00:00Z');
        $start = CarbonImmutable::parse('2027-01-11T03:30:00Z');
        $end = CarbonImmutable::parse('2027-01-12T03:30:00Z');

        $this->assertNull(Schedule::describe(null, null, 'UTC', $now));
        $this->assertSame('Scheduled: shows from 11 Jan 2027, 09:00 until 12 Jan 2027, 09:00', Schedule::describe($start, $end, 'Asia/Kolkata', $now));
        $this->assertSame('Live now, hides at 12 Jan 2027, 09:00', Schedule::describe(null, $end, 'Asia/Kolkata', $now));
        $this->assertSame('Live now', Schedule::describe($now->subDay(), null, 'UTC', $now));
        $this->assertSame('Ended 12 Jan 2027, 03:30', Schedule::describe($start, $end, 'UTC', $end));
        $this->assertSame('2027-01-11T09:00', Schedule::inputValue($start, 'Asia/Kolkata'));
        $this->assertSame('', Schedule::inputValue(null, 'UTC'));
    }
}
