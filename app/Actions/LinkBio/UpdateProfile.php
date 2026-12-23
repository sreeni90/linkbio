<?php

namespace App\Actions\LinkBio;

use App\Models\Profile;
use App\Models\User;
use App\Support\ActivityLogger;
use App\Support\LinkBio\Avatar;
use App\Support\LinkBio\Contrast;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Draft edits to the name, bio, avatar and appearance. Visitors see none of it until publishing. */
class UpdateProfile
{
    /** @param array{display_name: string, bio: ?string} $data */
    public function details(User $actor, Profile $profile, array $data): Profile
    {
        $name = trim((string) $data['display_name']);
        $bio = trim((string) ($data['bio'] ?? ''));

        $errors = [];
        if ($name === '' || mb_strlen($name) > 80) {
            $errors['display_name'] = 'Enter a display name of at most 80 characters.';
        }
        if (mb_strlen($bio) > 160) {
            $errors['bio'] = 'Keep the bio to 160 characters.';
        }
        if (preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $name.$bio)) {
            $errors['bio'] = 'Remove hidden control characters.';
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $this->save($actor, $profile, ['display_name' => $name, 'bio' => $bio === '' ? null : $bio]);
    }

    /** @param array{theme_key: string, colors: array<string, string>, agency_credit?: ?bool} $data */
    public function appearance(User $actor, Profile $profile, array $data): Profile
    {
        $themes = config('linkbio.themes');
        $key = (string) $data['theme_key'];
        if (! isset($themes[$key])) {
            throw ValidationException::withMessages(['theme_key' => 'Choose one of the listed themes.']);
        }

        // Only four named colours, each a plain #rrggbb value. Anything else is dropped.
        $colors = [];
        foreach (['background', 'text', 'button', 'button_text'] as $name) {
            $value = strtolower(trim((string) ($data['colors'][$name] ?? $themes[$key][$name])));
            if (! preg_match(Contrast::HEX, $value)) {
                throw ValidationException::withMessages(["colors.$name" => 'Use a colour like #1a2b3c.']);
            }
            $colors[$name] = $value;
        }

        $min = (float) config('linkbio.min_contrast');
        if (Contrast::ratio($colors['text'], $colors['background']) < $min) {
            throw ValidationException::withMessages(['colors.text' => 'The text colour needs more contrast with the background (at least '.$min.':1).']);
        }
        if (Contrast::ratio($colors['button_text'], $colors['button']) < $min) {
            throw ValidationException::withMessages(['colors.button_text' => 'The button text needs more contrast with the button colour (at least '.$min.':1).']);
        }

        $overrides = array_diff_assoc($colors, array_intersect_key($themes[$key], $colors));

        $values = ['theme_key' => $key, 'colors_json' => $overrides ?: null];
        // Only sent when the workspace has agency branding; otherwise the current choice is kept.
        if (isset($data['agency_credit'])) {
            $values['show_agency_credit'] = (bool) $data['agency_credit'];
        }

        return $this->save($actor, $profile, $values);
    }

    /** @param array{x?: float, y?: float, zoom?: float} $crop */
    public function avatar(User $actor, Profile $profile, UploadedFile $file, array $crop = []): Profile
    {
        $path = Avatar::store($profile, $file, $crop);
        $previous = $profile->avatar_path;

        try {
            $this->save($actor, $profile, ['avatar_path' => $path]);
        } catch (\Throwable $e) {
            Avatar::deleteIfUnused($profile->refresh(), $path);
            throw $e;
        }

        Avatar::deleteIfUnused($profile->refresh(), $previous);

        return $profile;
    }

    public function removeAvatar(User $actor, Profile $profile): Profile
    {
        $previous = $profile->avatar_path;
        $this->save($actor, $profile, ['avatar_path' => null]);
        Avatar::deleteIfUnused($profile->refresh(), $previous);

        return $profile;
    }

    private function save(User $actor, Profile $profile, array $values): Profile
    {
        return DB::transaction(function () use ($actor, $profile, $values) {
            $locked = Profile::query()->lockForUpdate()->findOrFail($profile->getKey());
            $locked->fill($values);
            $changed = array_keys($locked->getDirty());
            if ($changed) {
                $locked->draft_revision++;
                $locked->save();
                ActivityLogger::record($locked->workspace, $actor, 'profile.updated', $locked, ['fields' => $changed]);
            }
            $profile->setRawAttributes($locked->getAttributes(), true);

            return $profile;
        });
    }
}
