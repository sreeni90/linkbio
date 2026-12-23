<?php

namespace App\Http\Controllers;

use App\Actions\LinkBio\UpdateBranding;
use App\Support\CurrentWorkspace;
use App\Support\LinkBio\Avatar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Agency branding for the current workspace. Managers edit it; every member sees it. */
class BrandingController extends Controller
{
    public function edit(CurrentWorkspace $current): View
    {
        $this->authorize('manageBranding', $current->workspace);

        return view('workspaces.branding', [
            'workspace' => $current->workspace,
            'branding' => $current->workspace->branding,
            'logoSupported' => Avatar::supported(),
            'creditCount' => $current->workspace->profiles()->where('show_agency_credit', true)->count(),
        ]);
    }

    public function update(Request $request, CurrentWorkspace $current, UpdateBranding $update): RedirectResponse
    {
        $this->authorize('manageBranding', $current->workspace);
        $request->validate([
            'agency_name' => ['required', 'string', 'max:60'],
            'website' => ['nullable', 'string', 'max:2048'],
            'accent_color' => ['nullable', 'string', 'max:7'],
        ]);

        $update->details($request->user(), $current->workspace, [
            'agency_name' => $request->string('agency_name')->toString(),
            'website' => $request->string('website')->toString(),
            'accent_color' => $request->boolean('use_accent') ? $request->string('accent_color')->toString() : '',
        ]);

        return $this->back($current, 'Branding saved.');
    }

    public function logo(Request $request, CurrentWorkspace $current, UpdateBranding $update): RedirectResponse
    {
        $this->authorize('manageBranding', $current->workspace);

        if ($request->boolean('remove')) {
            $update->removeLogo($request->user(), $current->workspace);

            return $this->back($current, 'Logo removed.');
        }

        $request->validate(['logo' => ['required', 'file', 'max:2048', 'extensions:png,jpg,jpeg,webp,gif']]);
        $update->logo($request->user(), $current->workspace, $request->file('logo'));

        return $this->back($current, 'Logo saved.');
    }

    /** The logo for the app header, for any member of the workspace. */
    public function showLogo(CurrentWorkspace $current): Response
    {
        $this->authorize('view', $current->workspace);
        $branding = $current->workspace->branding;
        abort_unless($branding?->logo_path && Storage::disk('local')->exists($branding->logo_path), 404);

        return response(Storage::disk('local')->get($branding->logo_path), 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, max-age=300',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    public function destroy(Request $request, CurrentWorkspace $current, UpdateBranding $update): RedirectResponse
    {
        $this->authorize('manageBranding', $current->workspace);
        $update->clear($request->user(), $current->workspace);

        return $this->back($current, 'Branding removed. The app and pages are back to the plain look.');
    }

    private function back(CurrentWorkspace $current, string $status): RedirectResponse
    {
        return redirect()->route('branding.edit', $current->workspace->slug)->with('status', $status)->setStatusCode(303);
    }
}
