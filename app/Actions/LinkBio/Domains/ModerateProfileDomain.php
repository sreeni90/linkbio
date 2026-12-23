<?php

namespace App\Actions\LinkBio\Domains;

use App\Models\ProfileDomain;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;

/**
 * Operator decisions on a custom domain. A suspended host answers 410 Gone,
 * and its workspace cannot remove or re-verify it until an operator restores
 * it. The profile's own /p/handle address is not affected.
 */
class ModerateProfileDomain
{
    public function suspend(User $operator, ProfileDomain $domain, string $reason): ProfileDomain
    {
        return DB::transaction(function () use ($operator, $domain, $reason) {
            /** @var ProfileDomain $fresh */
            $fresh = ProfileDomain::query()->whereKey($domain->getKey())->lockForUpdate()->firstOrFail();
            $fresh->forceFill(['suspended_at' => now(), 'suspension_reason' => $reason, 'suspended_by' => $operator->getKey()])->save();
            ActivityLogger::record($fresh->workspace, $operator, 'domain.suspended', $fresh->profile, ['name' => $fresh->hostname]);

            return $fresh;
        });
    }

    public function restore(User $operator, ProfileDomain $domain): ProfileDomain
    {
        return DB::transaction(function () use ($operator, $domain) {
            /** @var ProfileDomain $fresh */
            $fresh = ProfileDomain::query()->whereKey($domain->getKey())->lockForUpdate()->firstOrFail();
            if (! $fresh->isSuspended()) {
                return $fresh;
            }
            $fresh->forceFill(['suspended_at' => null, 'suspension_reason' => null, 'suspended_by' => null])->save();
            ActivityLogger::record($fresh->workspace, $operator, 'domain.restored', $fresh->profile, ['name' => $fresh->hostname]);

            return $fresh;
        });
    }
}
