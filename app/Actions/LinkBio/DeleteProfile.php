<?php

namespace App\Actions\LinkBio;

use App\Models\Profile;
use App\Models\RetiredHandle;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes a profile with its links, versions and counts. The handle is
 * retired, not recycled, so nobody else can take over printed codes.
 */
class DeleteProfile
{
    public function handle(User $actor, Profile $profile): void
    {
        $paths = DB::transaction(function () use ($actor, $profile) {
            $locked = Profile::query()->lockForUpdate()->findOrFail($profile->getKey());
            $paths = $locked->versions()->get()
                ->map(fn ($version) => $version->snapshot()['avatar']['path'] ?? null)
                ->push($locked->avatar_path)->filter()->unique()->values()->all();

            RetiredHandle::query()->create([
                'handle' => $locked->handle,
                'workspace_id' => $locked->workspace_id,
                'retired_at' => now(),
            ]);
            ActivityLogger::record($locked->workspace, $actor, 'profile.deleted', null, ['handle' => $locked->handle]);
            $locked->delete();

            return $paths;
        });

        Storage::disk('local')->delete($paths);
    }
}
