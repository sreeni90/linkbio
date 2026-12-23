<?php

namespace App\Actions\LinkBio\Domains;

use App\Models\ProfileDomain;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Validation\ValidationException;

/** Removes a custom domain. The page stays at its /p/handle address. Refused while an operator holds it. */
class RemoveProfileDomain
{
    public function handle(User $actor, ProfileDomain $domain): void
    {
        if ($domain->isSuspended()) {
            throw ValidationException::withMessages(['remove' => 'The site operator suspended this domain, so it stays until they restore it.']);
        }

        ActivityLogger::record($domain->workspace, $actor, 'domain.removed', $domain->profile, ['name' => $domain->hostname]);
        $domain->delete();
    }
}
