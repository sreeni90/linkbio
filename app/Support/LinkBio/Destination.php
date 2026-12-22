<?php

namespace App\Support\LinkBio;

/**
 * Link destinations are plain HTTP(S) addresses. Checked on save and again on
 * publish, so a rule change can never let an old unsafe value go live.
 */
class Destination
{
    public const MAX_LENGTH = 2048;

    /** The reason a destination is refused, or null when it is safe. */
    public static function error(string $value): ?string
    {
        if ($value === '') {
            return 'Enter a web address.';
        }
        if (strlen($value) > self::MAX_LENGTH) {
            return 'Use an address of at most '.self::MAX_LENGTH.' characters.';
        }
        // Control characters, spaces and backslashes are how browsers get tricked into other schemes or hosts.
        if (preg_match('/[\x00-\x20\x7f\\\\]/', $value) || preg_match('/[\x{0080}-\x{009f}\x{00ad}\x{061c}\x{180e}\x{200b}-\x{200f}\x{2028}-\x{202e}\x{2060}-\x{2069}\x{feff}]/u', $value)) {
            return 'Remove spaces and hidden characters from the address.';
        }
        if (! mb_check_encoding($value, 'UTF-8')) {
            return 'Enter a valid web address.';
        }

        $parts = parse_url($value);
        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            return 'Enter a full address starting with https:// or http://.';
        }
        if (! in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            return 'Only http and https addresses are allowed.';
        }
        if (! str_starts_with(strtolower($value), strtolower($parts['scheme']).'://')) {
            return 'Enter a full address starting with https:// or http://.';
        }
        if (isset($parts['user']) || isset($parts['pass']) || str_contains(explode('/', substr($value, strlen($parts['scheme']) + 3), 2)[0], '@')) {
            return 'Addresses with a user name or password are not allowed.';
        }

        $host = $parts['host'];
        if (str_starts_with($host, '[')) {
            return filter_var(trim($host, '[]'), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? null : 'Enter a valid web address.';
        }
        if (! preg_match('/^(?=.{1,253}$)([\p{L}\p{N}](?:[\p{L}\p{N}-]{0,61}[\p{L}\p{N}])?)(\.[\p{L}\p{N}](?:[\p{L}\p{N}-]{0,61}[\p{L}\p{N}])?)*\.?$/u', $host)) {
            return 'Enter a valid web address.';
        }

        return null;
    }

    public static function isSafe(string $value): bool
    {
        return self::error($value) === null;
    }
}
