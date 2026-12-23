<?php

namespace App\Http\Controllers\Operator;

use App\Actions\LinkBio\Domains\ModerateProfileDomain;
use App\Http\Controllers\Controller;
use App\Models\ProfileDomain;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Per-domain abuse handling. Operators see every custom domain with the
 * workspace and profile that hold it and can suspend one with a reason.
 */
class DomainReviewController extends Controller
{
    public function index(Request $request): View
    {
        $search = strtolower(trim((string) $request->query('q')));

        $query = ProfileDomain::query()->with(['workspace', 'profile'])
            ->orderByRaw('suspended_at is null')->orderBy('hostname');
        if ($search !== '') {
            $query->where('hostname', 'like', '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_substr($search, 0, 100)).'%');
        }

        return view('operator.domains', [
            'domains' => $query->paginate(25)->withQueryString(),
            'search' => $search,
        ]);
    }

    public function suspend(Request $request, ModerateProfileDomain $moderate, string $domain): RedirectResponse
    {
        $record = $this->find($domain);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);
        $moderate->suspend($request->user(), $record, $data['reason']);

        return back(303, [], route('operator.domains.index'))
            ->with('status', 'Domain '.$record->hostname.' suspended. It now answers "gone".');
    }

    public function restore(Request $request, ModerateProfileDomain $moderate, string $domain): RedirectResponse
    {
        $record = $this->find($domain);
        $moderate->restore($request->user(), $record);

        return back(303, [], route('operator.domains.index'))->with('status', 'Domain '.$record->hostname.' restored.');
    }

    private function find(string $id): ProfileDomain
    {
        abort_unless(ctype_digit($id), 404);

        return ProfileDomain::query()->findOrFail((int) $id);
    }
}
