<?php

namespace App\Support\LinkBio;

use App\Models\Profile;
use Closure;

/**
 * The "Page by" line at the foot of a public page. Shown when the published
 * snapshot asks for it and the workspace has agency branding. The agency's
 * name, link and logo are read live, so a rebrand needs no republishing.
 */
class AgencyCredit
{
    /**
     * @param  Closure(string): string  $logoUrl  Builds the logo address from its hash.
     * @return array{name: string, url: ?string, logo: ?string}|null
     */
    public static function for(Profile $profile, array $page, Closure $logoUrl): ?array
    {
        if (! ($page['agency_credit'] ?? false)) {
            return null;
        }

        $branding = $profile->workspace->branding;
        if (! $branding) {
            return null;
        }

        return [
            'name' => $branding->agency_name,
            'url' => $branding->website && Destination::isSafe($branding->website) ? $branding->website : null,
            'logo' => $branding->logoHash() ? $logoUrl($branding->logoHash()) : null,
        ];
    }
}
