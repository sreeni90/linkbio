<?php

namespace App\Actions\LinkBio;

use App\Models\Profile;
use App\Models\RetiredHandle;
use App\Models\User;
use App\Models\Workspace;
use App\Support\ActivityLogger;
use App\Support\LinkBio\Handle;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateProfile
{
    /**
     * A handle retired by a deleted profile can only be taken back by the same
     * workspace, and only when the person confirms it (reclaim).
     *
     * @param  array{handle: string, display_name: string, reclaim?: bool}  $data
     */
    public function handle(User $actor, Workspace $workspace, array $data): Profile
    {
        $handle = Handle::normalize($data['handle']);
        $displayName = trim($data['display_name']);

        if ($error = Handle::formatError($handle)) {
            throw ValidationException::withMessages(['handle' => $error]);
        }
        if ($displayName === '' || mb_strlen($displayName) > 80) {
            throw ValidationException::withMessages(['display_name' => 'Enter a display name of at most 80 characters.']);
        }
        if ($workspace->profiles()->count() >= (int) config('linkbio.max_profiles')) {
            throw ValidationException::withMessages(['handle' => 'This workspace has reached its profile limit.']);
        }
        $retired = RetiredHandle::query()->where('handle', $handle)->first();
        $reclaim = $retired && (int) $retired->workspace_id === (int) $workspace->getKey() && ! empty($data['reclaim']);
        if ($retired && ! $reclaim) {
            if ((int) $retired->workspace_id === (int) $workspace->getKey()) {
                throw ValidationException::withMessages(['handle' => 'A deleted profile of this workspace used "'.$handle.'". Old QR codes and links will open the new page. Tick "Reuse this handle" to take it back.']);
            }
            $this->collision($handle);
        }
        if (Profile::query()->where('handle', $handle)->exists()) {
            $this->collision($handle);
        }

        try {
            return DB::transaction(function () use ($actor, $workspace, $handle, $displayName, $reclaim) {
                if ($reclaim) {
                    RetiredHandle::query()->where('handle', $handle)->where('workspace_id', $workspace->getKey())->delete();
                }
                $profile = Profile::query()->create([
                    'workspace_id' => $workspace->getKey(),
                    'handle' => $handle,
                    'display_name' => $displayName,
                    'theme_key' => 'paper',
                    'status' => Profile::DRAFT,
                    'created_by' => $actor->getKey(),
                ]);
                ActivityLogger::record($workspace, $actor, 'profile.created', $profile, ['handle' => $handle]);

                return $profile;
            });
        } catch (UniqueConstraintViolationException) {
            // Two people reserved the same handle at once; the database kept the first.
            $this->collision($handle);
        }
    }

    private function collision(string $handle): never
    {
        $suggestion = Handle::suggestion($handle);

        throw ValidationException::withMessages([
            'handle' => 'The handle "'.$handle.'" is taken.'.($suggestion ? ' Try "'.$suggestion.'".' : ''),
        ]);
    }
}
