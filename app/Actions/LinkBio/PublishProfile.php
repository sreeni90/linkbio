<?php

namespace App\Actions\LinkBio;

use App\Models\Profile;
use App\Models\ProfileVersion;
use App\Models\User;
use App\Support\ActivityLogger;
use App\Support\LinkBio\Avatar;
use App\Support\LinkBio\Destination;
use App\Support\LinkBio\Snapshot;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Checks every visible link, writes an immutable version and swaps the live
 * pointer in one transaction. Visitors see either the old or the new page.
 */
class PublishProfile
{
    public function handle(User $actor, Profile $profile): ProfileVersion
    {
        $previousAvatar = $profile->publishedVersion?->snapshot()['avatar']['path'] ?? null;

        $version = DB::transaction(function () use ($actor, $profile) {
            $locked = Profile::query()->lockForUpdate()->findOrFail($profile->getKey());

            $bad = $locked->links()->where('enabled', true)->get()
                ->filter(fn ($link) => ! Destination::isSafe($link->destination));
            if ($bad->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'publish' => 'Fix these links before publishing: '.$bad->pluck('label')->implode(', ').'.',
                ]);
            }

            $next = (int) $locked->versions()->max('version') + 1;
            $version = $locked->versions()->create([
                'version' => $next,
                'snapshot_json' => json_encode(Snapshot::fromDraft($locked), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'published_by' => $actor->getKey(),
                'published_at' => now(),
            ]);

            $locked->forceFill([
                'published_version_id' => $version->getKey(),
                'published_revision' => $locked->draft_revision,
                'status' => Profile::PUBLISHED,
            ])->save();

            ActivityLogger::record($locked->workspace, $actor, 'profile.published', $locked, ['version' => $next]);
            $profile->setRawAttributes($locked->getAttributes(), true);
            $profile->unsetRelation('publishedVersion');

            return $version;
        });

        Avatar::deleteIfUnused($profile, $previousAvatar);

        return $version;
    }
}
