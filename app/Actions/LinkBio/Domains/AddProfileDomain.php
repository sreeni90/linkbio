<?php

namespace App\Actions\LinkBio\Domains;

use App\Models\Profile;
use App\Models\ProfileDomain;
use App\Models\User;
use App\Support\ActivityLogger;
use App\Support\LinkBio\Hostname;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Claims a hostname for a profile. The claim serves nothing until a manager
 * proves control with a DNS TXT record (VerifyProfileDomain). Several
 * workspaces may wait on the same host; the first to verify wins.
 */
class AddProfileDomain
{
    public function handle(User $actor, Profile $profile, string $input): ProfileDomain
    {
        $host = Hostname::normalize($input, $problem);
        if ($host === null) {
            throw ValidationException::withMessages(['hostname' => $problem]);
        }

        if ($profile->domain()->exists()) {
            throw ValidationException::withMessages(['hostname' => 'This profile already has a domain. Remove it first.']);
        }

        $workspace = $profile->workspace;
        $max = (int) config('linkbio.domains.max_per_workspace');
        if (ProfileDomain::query()->where('workspace_id', $workspace->getKey())->count() >= $max) {
            throw ValidationException::withMessages(['hostname' => "A workspace can have up to $max custom domains. Remove one first."]);
        }

        // A domain held by the operator, or already serving another workspace, cannot be claimed.
        $held = ProfileDomain::query()->where('hostname', $host)
            ->where(fn ($q) => $q->whereNotNull('suspended_at')->orWhereNotNull('verified_hostname'))
            ->where('workspace_id', '!=', $workspace->getKey())
            ->exists();
        if ($held) {
            throw ValidationException::withMessages(['hostname' => 'This domain is already in use on this site.']);
        }

        try {
            $domain = ProfileDomain::query()->create([
                'workspace_id' => $workspace->getKey(),
                'profile_id' => $profile->getKey(),
                'hostname' => $host,
                'verification_token' => Str::lower(Str::random(32)),
                'created_by' => $actor->getKey(),
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['hostname' => 'Another profile in this workspace already uses that domain.']);
        }

        ActivityLogger::record($workspace, $actor, 'domain.added', $profile, ['name' => $host]);

        return $domain;
    }
}
