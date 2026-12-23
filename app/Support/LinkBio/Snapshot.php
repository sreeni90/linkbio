<?php

namespace App\Support\LinkBio;

use App\Models\Profile;

/** Builds the immutable page snapshot that publishing writes. */
class Snapshot
{
    public static function fromDraft(Profile $profile): array
    {
        $links = $profile->links()->where('enabled', true)->get();

        return [
            'handle' => $profile->handle,
            'display_name' => $profile->display_name,
            'bio' => $profile->bio,
            'avatar' => $profile->avatar_path ? ['path' => $profile->avatar_path, 'hash' => substr(sha1($profile->avatar_path), 0, 12)] : null,
            'theme' => ['key' => $profile->theme_key, 'colors' => $profile->colors()],
            // Whether the page shows the agency's "Page by" credit (see AgencyCredit).
            'agency_credit' => (bool) $profile->show_agency_credit,
            'links' => $links->map(fn ($link) => [
                'key' => $link->stable_key,
                'kind' => $link->kind,
                'label' => $link->label,
                'destination' => $link->destination,
                // Visibility between these times is worked out on every visit.
                'starts_at' => $link->starts_at?->utc()->toIso8601ZuluString(),
                'ends_at' => $link->ends_at?->utc()->toIso8601ZuluString(),
            ])->values()->all(),
        ];
    }
}
