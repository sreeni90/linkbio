<?php

namespace App\Actions\LinkBio;

use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceBranding;
use App\Support\ActivityLogger;
use App\Support\LinkBio\BrandLogo;
use App\Support\LinkBio\Contrast;
use App\Support\LinkBio\Destination;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Agency branding for a workspace. Changes show in the app and in the
 * credit on published pages straight away; they are the agency's details,
 * not part of any one page's draft.
 */
class UpdateBranding
{
    /** @param array{agency_name: ?string, website: ?string, accent_color: ?string} $data */
    public function details(User $actor, Workspace $workspace, array $data): WorkspaceBranding
    {
        $name = trim((string) ($data['agency_name'] ?? ''));
        $website = trim((string) ($data['website'] ?? ''));
        $accent = strtolower(trim((string) ($data['accent_color'] ?? '')));

        $errors = [];
        if ($name === '' || mb_strlen($name) > 60 || preg_match('/[\x00-\x1f\x7f]/', $name)) {
            $errors['agency_name'] = 'Enter an agency name of at most 60 characters.';
        }
        if ($website !== '' && ($error = Destination::error($website))) {
            $errors['website'] = $error;
        }
        if ($accent !== '') {
            if (! preg_match(Contrast::HEX, $accent)) {
                $errors['accent_color'] = 'Use a colour like #1a2b3c.';
            } elseif (Contrast::ratio($accent, '#ffffff') < (float) config('linkbio.min_contrast')) {
                $errors['accent_color'] = 'Choose a darker colour: white text on it needs a contrast of at least '.config('linkbio.min_contrast').':1.';
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $branding = WorkspaceBranding::query()->firstOrNew(['workspace_id' => $workspace->getKey()]);
        $branding->fill([
            'agency_name' => $name,
            'website' => $website === '' ? null : $website,
            'accent_color' => $accent === '' ? null : $accent,
        ])->save();

        ActivityLogger::record($workspace, $actor, 'branding.updated', null, ['name' => $name]);

        return $branding;
    }

    public function logo(User $actor, Workspace $workspace, UploadedFile $file): WorkspaceBranding
    {
        $branding = WorkspaceBranding::query()->where('workspace_id', $workspace->getKey())->first();
        if (! $branding) {
            throw ValidationException::withMessages(['logo' => 'Save the agency name first.']);
        }

        $path = BrandLogo::store($workspace, $file);
        $previous = $branding->logo_path;
        $branding->forceFill(['logo_path' => $path])->save();
        if ($previous) {
            Storage::disk('local')->delete($previous);
        }

        ActivityLogger::record($workspace, $actor, 'branding.logo_changed', null, ['name' => $branding->agency_name]);

        return $branding;
    }

    public function removeLogo(User $actor, Workspace $workspace): void
    {
        $branding = WorkspaceBranding::query()->where('workspace_id', $workspace->getKey())->first();
        if (! $branding?->logo_path) {
            return;
        }

        $previous = $branding->logo_path;
        $branding->forceFill(['logo_path' => null])->save();
        Storage::disk('local')->delete($previous);
        ActivityLogger::record($workspace, $actor, 'branding.logo_removed', null, ['name' => $branding->agency_name]);
    }

    /** Back to the plain app: no agency name, logo, colour or credit. */
    public function clear(User $actor, Workspace $workspace): void
    {
        $branding = WorkspaceBranding::query()->where('workspace_id', $workspace->getKey())->first();
        if (! $branding) {
            return;
        }

        $logo = $branding->logo_path;
        $branding->delete();
        if ($logo) {
            Storage::disk('local')->delete($logo);
        }
        ActivityLogger::record($workspace, $actor, 'branding.removed');
    }
}
