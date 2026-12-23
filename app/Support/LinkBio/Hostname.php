<?php

namespace App\Support\LinkBio;

use App\Models\ProfileDomain;

/** Checks a hostname someone wants to use as a custom domain. */
class Hostname
{
    private const PATTERN = '/^(?=.{4,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+(?:[a-z]{2,63}|xn--[a-z0-9-]{1,59})$/';

    /** The lower-case ASCII hostname, or null with a reason in $problem. */
    public static function normalize(string $value, ?string &$problem = null): ?string
    {
        $value = mb_strtolower(trim($value));
        // People paste addresses; take the host out of one, but nothing else.
        if (preg_match('#^https?://#', $value)) {
            $value = (string) parse_url($value, PHP_URL_HOST);
        }
        $value = rtrim($value, '.');

        if ($value === '') {
            $problem = 'Enter a domain such as links.example.com.';

            return null;
        }

        if (preg_match('#[/:@?\#\s\\\\]#u', $value)) {
            $problem = 'Enter the domain only, such as links.example.com, without a path or port.';

            return null;
        }

        if (filter_var(trim($value, '[]'), FILTER_VALIDATE_IP)) {
            $problem = 'Enter a domain name, such as links.example.com. IP addresses are not accepted.';

            return null;
        }

        if (preg_match('/[^\x00-\x7f]/', $value)) {
            $ascii = function_exists('idn_to_ascii') ? idn_to_ascii($value, IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46) : false;
            if ($ascii === false) {
                $problem = 'Enter the domain in its ASCII form (starting with xn--).';

                return null;
            }
            $value = strtolower($ascii);
        }

        if (! preg_match(self::PATTERN, $value)) {
            $problem = 'Enter a valid domain name, such as links.example.com.';

            return null;
        }

        if (strlen($value) > 191 - strlen(ProfileDomain::RECORD_PREFIX.'.')) {
            $problem = 'That domain is too long.';

            return null;
        }

        $appHost = strtolower(rtrim((string) parse_url((string) config('app.url'), PHP_URL_HOST), '.'));
        if ($appHost !== '' && $value === $appHost) {
            $problem = 'This is the site\'s own address. Pages already use it.';

            return null;
        }

        return $value;
    }
}
