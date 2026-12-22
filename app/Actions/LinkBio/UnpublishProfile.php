<?php

namespace App\Actions\LinkBio;

use App\Models\Profile;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;

/** Hides the page and every click link at once. The handle stays reserved. */
class UnpublishProfile
{
    public function handle(User $actor, Profile $profile): Profile
    {
        return DB::transaction(function () use ($actor, $profile) {
            $locked = Profile::query()->lockForUpdate()->findOrFail($profile->getKey());
            $locked->forceFill([
                'status' => Profile::UNPUBLISHED,
                'published_version_id' => null,
                'published_revision' => null,
            ])->save();
            ActivityLogger::record($locked->workspace, $actor, 'profile.unpublished', $locked, ['handle' => $locked->handle]);
            $profile->setRawAttributes($locked->getAttributes(), true);

            return $profile;
        });
    }
}
