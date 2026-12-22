<?php

namespace App\Support\LinkBio;

use App\Models\Profile;
use App\Models\RetiredHandle;

/**
 * Handles are the shared address (/p/{handle}). They are lowercase, 3–30
 * characters, never reassigned silently and never changed after creation, so
 * printed QR codes keep working.
 */
class Handle
{
    public const PATTERN = '/^[a-z0-9](?:[a-z0-9]|-(?!-)){1,28}[a-z0-9]$/';

    public static function normalize(string $value): string
    {
        return strtolower(trim($value));
    }

    /** A format problem, or null when the handle is well-formed and not reserved. */
    public static function formatError(string $handle): ?string
    {
        if (strlen($handle) < 3 || strlen($handle) > 30) {
            return 'Use 3 to 30 characters.';
        }
        if (! preg_match(self::PATTERN, $handle)) {
            return 'Use lowercase letters, digits and single hyphens, starting and ending with a letter or digit.';
        }
        if (in_array($handle, config('linkbio.reserved_handles'), true)) {
            return 'This handle is reserved. Choose another.';
        }

        return null;
    }

    public static function isTaken(string $handle): bool
    {
        return Profile::query()->where('handle', $handle)->exists()
            || RetiredHandle::query()->where('handle', $handle)->exists();
    }

    /** A free handle close to the requested one, for the collision message. */
    public static function suggestion(string $handle): ?string
    {
        $base = substr(rtrim($handle, '-'), 0, 26);
        if (strlen($base) < 2) {
            $base = str_pad($base, 2, 'x');
        }

        for ($i = 2; $i < 100; $i++) {
            $candidate = $base.'-'.$i;
            if (self::formatError($candidate) === null && ! self::isTaken($candidate)) {
                return $candidate;
            }
        }

        return null;
    }
}
