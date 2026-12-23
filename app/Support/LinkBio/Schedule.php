<?php

namespace App\Support\LinkBio;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeInterface;

/**
 * Timed links. A link may have a start and an end time; it is shown to
 * visitors only in between. Times are stored in UTC and entered and shown in
 * the workspace time zone. Visibility is worked out on every request from the
 * published snapshot, so a scheduled link appears and disappears on time
 * without anyone publishing again.
 */
class Schedule
{
    /** Accepts "2027-01-31T09:00", "2027-01-31 09:00", seconds, and an optional Z or ±hh:mm offset. */
    private const FORMAT = '/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2})?(Z|[+-]\d{2}:\d{2})?$/';

    /**
     * A time in UTC, or null for an empty value. A value without an offset is
     * read in $timezone. Returns false when the value is not a valid time.
     */
    public static function parse(mixed $value, string $timezone): CarbonImmutable|false|null
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof DateTimeInterface) {
            return CarbonImmutable::instance($value)->utc()->startOfMinute();
        }
        if (! is_string($value) || ! preg_match(self::FORMAT, trim($value))) {
            return false;
        }

        try {
            $time = CarbonImmutable::parse(trim($value), $timezone);
        } catch (\Throwable) {
            return false;
        }

        // Reject dates PHP silently rolled over, such as 31 February.
        if ($time->format('Y-m-d H:i') !== str_replace('T', ' ', substr(trim($value), 0, 16))) {
            return false;
        }
        if ($time->year < 2000 || $time->year > 2100) {
            return false;
        }

        return $time->utc()->startOfMinute();
    }

    /** Whether a snapshot link (with optional starts_at and ends_at strings) is shown at $now. */
    public static function isLive(array $link, ?CarbonInterface $now = null): bool
    {
        $now ??= CarbonImmutable::now();
        $start = isset($link['starts_at']) ? CarbonImmutable::parse($link['starts_at']) : null;
        $end = isset($link['ends_at']) ? CarbonImmutable::parse($link['ends_at']) : null;

        return ($start === null || $start->lte($now)) && ($end === null || $end->gt($now));
    }

    /** @param list<array> $links @return list<array> */
    public static function live(array $links, ?CarbonInterface $now = null): array
    {
        return array_values(array_filter($links, fn (array $link) => self::isLive($link, $now)));
    }

    /** For the editor: the state of a schedule, in the workspace time zone. Null for a link with no schedule. */
    public static function describe(?CarbonInterface $start, ?CarbonInterface $end, string $timezone, ?CarbonInterface $now = null): ?string
    {
        if ($start === null && $end === null) {
            return null;
        }
        $now ??= CarbonImmutable::now();
        $show = fn (CarbonInterface $time) => $time->copy()->setTimezone($timezone)->format('j M Y, H:i');

        return match (true) {
            $end !== null && $end->lte($now) => 'Ended '.$show($end),
            $start !== null && $start->gt($now) => 'Scheduled: shows from '.$show($start).($end ? ' until '.$show($end) : ''),
            default => 'Live now'.($end ? ', hides at '.$show($end) : ''),
        };
    }

    /** The value for a datetime-local input in the workspace time zone. */
    public static function inputValue(?CarbonInterface $time, string $timezone): string
    {
        return $time ? $time->copy()->setTimezone($timezone)->format('Y-m-d\TH:i') : '';
    }
}
