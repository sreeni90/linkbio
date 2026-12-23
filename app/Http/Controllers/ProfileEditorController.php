<?php

namespace App\Http\Controllers;

use App\Actions\LinkBio\CreateProfile;
use App\Actions\LinkBio\DeleteProfile;
use App\Actions\LinkBio\EditLinks;
use App\Actions\LinkBio\PublishProfile;
use App\Actions\LinkBio\UnpublishProfile;
use App\Actions\LinkBio\UpdateProfile;
use App\Models\Profile;
use App\Support\CurrentWorkspace;
use App\Support\LinkBio\AgencyCredit;
use App\Support\LinkBio\Avatar;
use App\Support\LinkBio\Schedule;
use App\Support\LinkBio\Snapshot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** The creator side of LinkBio. Every profile is loaded through the current workspace. */
class ProfileEditorController extends Controller
{
    public function index(CurrentWorkspace $current): View
    {
        $this->authorize('view', $current->workspace);

        return view('profiles.index', [
            'workspace' => $current->workspace,
            'role' => $current->role,
            'profiles' => $current->workspace->profiles()->withCount('links')->orderBy('handle')->get(),
        ]);
    }

    public function store(Request $request, CurrentWorkspace $current, CreateProfile $create): RedirectResponse
    {
        $this->authorize('createProfile', $current->workspace);
        $request->validate([
            'handle' => ['required', 'string', 'max:64'],
            'display_name' => ['required', 'string', 'max:80'],
        ]);

        $profile = $create->handle($request->user(), $current->workspace, [
            'handle' => $request->string('handle')->toString(),
            'display_name' => $request->string('display_name')->toString(),
            'reclaim' => $request->boolean('reclaim'),
        ]);

        return $this->back($current, $profile, 'Profile created. Add links, then publish when ready.');
    }

    public function edit(CurrentWorkspace $current, string $profile): View
    {
        $record = $this->profile($current, $profile);
        $this->authorize('view', $record);

        return view('profiles.edit', [
            'workspace' => $current->workspace,
            'role' => $current->role,
            'profile' => $record,
            'themes' => config('linkbio.themes'),
            'avatarSupported' => Avatar::supported(),
            'branding' => $current->workspace->branding,
        ]);
    }

    public function details(Request $request, CurrentWorkspace $current, UpdateProfile $update, string $profile): RedirectResponse
    {
        $record = $this->profile($current, $profile);
        $this->authorize('update', $record);
        $request->validate(['display_name' => ['required', 'string', 'max:80'], 'bio' => ['nullable', 'string', 'max:160']]);

        $update->details($request->user(), $record, $request->only(['display_name', 'bio']));

        return $this->back($current, $record, 'Details saved to the draft.');
    }

    public function appearance(Request $request, CurrentWorkspace $current, UpdateProfile $update, string $profile): RedirectResponse
    {
        $record = $this->profile($current, $profile);
        $this->authorize('update', $record);
        $request->validate(['theme_key' => ['required', 'string'], 'colors' => ['nullable', 'array']]);

        // Only the preset key and the four named colours are read; any CSS or extra field is ignored.
        $update->appearance($request->user(), $record, [
            'theme_key' => $request->string('theme_key')->toString(),
            'colors' => $request->boolean('custom_colors') ? (array) $request->input('colors', []) : [],
            'agency_credit' => $request->has('agency_credit') ? $request->boolean('agency_credit') : null,
        ]);

        return $this->back($current, $record, 'Appearance saved to the draft.');
    }

    public function avatar(Request $request, CurrentWorkspace $current, UpdateProfile $update, string $profile): RedirectResponse
    {
        $record = $this->profile($current, $profile);
        $this->authorize('update', $record);

        if ($request->boolean('remove')) {
            $update->removeAvatar($request->user(), $record);

            return $this->back($current, $record, 'Avatar removed from the draft.');
        }

        $request->validate([
            'avatar' => ['required', 'file', 'max:'.(int) config('linkbio.avatar.max_kilobytes'), 'extensions:png,jpg,jpeg,webp,gif'],
            'crop_x' => ['nullable', 'numeric', 'between:0,100'],
            'crop_y' => ['nullable', 'numeric', 'between:0,100'],
            'zoom' => ['nullable', 'numeric', 'between:1,3'],
        ]);

        $update->avatar($request->user(), $record, $request->file('avatar'), [
            'x' => (float) $request->input('crop_x', 50) / 100,
            'y' => (float) $request->input('crop_y', 50) / 100,
            'zoom' => (float) $request->input('zoom', 1),
        ]);

        return $this->back($current, $record, 'Avatar saved to the draft.');
    }

    /** The draft avatar, for the editor and preview. */
    public function draftAvatar(CurrentWorkspace $current, string $profile): Response
    {
        $record = $this->profile($current, $profile);
        $this->authorize('view', $record);
        abort_unless($record->avatar_path && Storage::disk('local')->exists($record->avatar_path), 404);

        return response(Storage::disk('local')->get($record->avatar_path), 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'no-store, private',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    /** PUT /links: the ordered keys and values of this profile only. */
    public function links(Request $request, CurrentWorkspace $current, EditLinks $edit, string $profile): RedirectResponse|JsonResponse
    {
        $record = $this->profile($current, $profile);
        $this->authorize('update', $record);
        $request->validate(['links' => ['present', 'array']]);

        $edit->replace($request->user(), $record, array_values((array) $request->input('links', [])));

        if ($request->expectsJson()) {
            return response()->json(['links' => $record->links()->get()->map(fn ($link) => [
                'key' => $link->stable_key, 'kind' => $link->kind, 'label' => $link->label,
                'destination' => $link->destination, 'enabled' => $link->enabled,
                'starts_at' => $link->starts_at?->toIso8601ZuluString(), 'ends_at' => $link->ends_at?->toIso8601ZuluString(),
            ])]);
        }

        return $this->back($current, $record, 'Links saved to the draft.');
    }

    public function preview(Request $request, CurrentWorkspace $current, string $profile): View
    {
        $record = $this->profile($current, $profile);
        $this->authorize('view', $record);

        $snapshot = Snapshot::fromDraft($record);
        // The preview shows what a visitor would see right now.
        $live = Schedule::live($snapshot['links']);
        $hidden = count($snapshot['links']) - count($live);
        $snapshot['links'] = $live;

        return view('public.profile.show', [
            'page' => $snapshot,
            'hiddenBySchedule' => $hidden,
            'preview' => true,
            'width' => $request->query('width') === 'wide' ? 'wide' : 'narrow',
            'profile' => $record,
            'workspace' => $current->workspace,
            'avatarUrl' => $snapshot['avatar'] ? route('profiles.avatar', [$current->workspace->slug, $record->id]) : null,
            'credit' => AgencyCredit::for($record, $snapshot, fn () => route('branding.logo', $current->workspace->slug)),
        ]);
    }

    public function publish(Request $request, CurrentWorkspace $current, PublishProfile $publish, string $profile): RedirectResponse
    {
        $record = $this->profile($current, $profile);
        $this->authorize('publish', $record);

        $version = $publish->handle($request->user(), $record);

        return $this->back($current, $record, 'Version '.$version->version.' is live at '.$record->publicUrl().'.');
    }

    public function unpublish(Request $request, CurrentWorkspace $current, UnpublishProfile $unpublish, string $profile): RedirectResponse
    {
        $record = $this->profile($current, $profile);
        $this->authorize('unpublish', $record);

        $unpublish->handle($request->user(), $record);

        return $this->back($current, $record, 'The page and its links are hidden. The handle stays reserved for this profile.');
    }

    public function destroy(Request $request, CurrentWorkspace $current, DeleteProfile $delete, string $profile): RedirectResponse
    {
        $record = $this->profile($current, $profile);
        $this->authorize('delete', $record);
        $request->validate(['confirm_handle' => ['required', 'string', 'in:'.$record->handle]], [
            'confirm_handle.in' => 'Type the handle exactly to confirm.',
        ]);

        $delete->handle($request->user(), $record);

        return redirect()->route('profiles.index', $current->workspace->slug)
            ->with('status', 'Profile deleted. Its handle stays retired so nobody else can take over printed codes.')
            ->setStatusCode(303);
    }

    private function profile(CurrentWorkspace $current, string $id): Profile
    {
        abort_unless(ctype_digit($id), 404);

        return $current->workspace->profiles()->whereKey($id)->firstOrFail();
    }

    private function back(CurrentWorkspace $current, Profile $profile, string $status): RedirectResponse
    {
        return redirect()->route('profiles.edit', [$current->workspace->slug, $profile->id])
            ->with('status', $status)->setStatusCode(303);
    }
}
