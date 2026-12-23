<?php

namespace App\Http\Controllers;

use App\Actions\LinkBio\Domains\AddProfileDomain;
use App\Actions\LinkBio\Domains\RemoveProfileDomain;
use App\Actions\LinkBio\Domains\VerifyProfileDomain;
use App\Models\Profile;
use App\Support\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** A profile's custom domain: claim, verify by DNS TXT record, remove. Managers only. */
class ProfileDomainController extends Controller
{
    public function show(CurrentWorkspace $current, string $profile): View
    {
        $record = $this->profile($current, $profile);
        $this->authorize('manageDomain', $record);

        return view('profiles.domain', [
            'workspace' => $current->workspace,
            'profile' => $record,
            'domain' => $record->domain,
            'target' => config('linkbio.domains.target') ?: parse_url((string) config('app.url'), PHP_URL_HOST),
        ]);
    }

    public function store(Request $request, CurrentWorkspace $current, AddProfileDomain $add, string $profile): RedirectResponse
    {
        $record = $this->profile($current, $profile);
        $this->authorize('manageDomain', $record);
        $data = $request->validate(['hostname' => ['required', 'string', 'max:255']]);

        $domain = $add->handle($request->user(), $record, $data['hostname']);

        return $this->back($current, $record, 'Domain '.$domain->hostname.' added. Publish the TXT record shown below, then choose Check DNS.');
    }

    public function verify(Request $request, CurrentWorkspace $current, VerifyProfileDomain $verify, string $profile): RedirectResponse
    {
        $record = $this->profile($current, $profile);
        $this->authorize('manageDomain', $record);
        $domain = $record->domain ?? abort(404);

        $verify->handle($request->user(), $domain);

        return $this->back($current, $record, 'Domain '.$domain->hostname.' verified. Once it points at this site, it shows the published page.');
    }

    public function destroy(Request $request, CurrentWorkspace $current, RemoveProfileDomain $remove, string $profile): RedirectResponse
    {
        $record = $this->profile($current, $profile);
        $this->authorize('manageDomain', $record);
        $domain = $record->domain ?? abort(404);
        $request->validate(['confirm_hostname' => ['required', 'string', 'in:'.$domain->hostname]], [
            'confirm_hostname.in' => 'Type the domain exactly to confirm.',
        ]);

        $remove->handle($request->user(), $domain);

        return $this->back($current, $record, 'Domain '.$domain->hostname.' removed. The page is still at '.$record->publicUrl().'.');
    }

    private function profile(CurrentWorkspace $current, string $id): Profile
    {
        abort_unless(ctype_digit($id), 404);

        return $current->workspace->profiles()->whereKey($id)->firstOrFail();
    }

    private function back(CurrentWorkspace $current, Profile $profile, string $status): RedirectResponse
    {
        return redirect()->route('profiles.domain', [$current->workspace->slug, $profile->id])
            ->with('status', $status)->setStatusCode(303);
    }
}
