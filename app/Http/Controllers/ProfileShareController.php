<?php

namespace App\Http\Controllers;

use App\Models\DailyMetric;
use App\Models\Profile;
use App\Support\CurrentWorkspace;
use App\Support\LinkBio\QrCode;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Sharing (canonical URL and QR) and analytics for a profile. */
class ProfileShareController extends Controller
{
    public function share(CurrentWorkspace $current, string $profile): View
    {
        $record = $this->profile($current, $profile);
        $this->authorize('view', $record);

        return view('profiles.share', [
            'workspace' => $current->workspace,
            'profile' => $record,
            'url' => $record->publicUrl(),
            'qrSvg' => QrCode::svg($record->publicUrl(), 240),
            'domainUrl' => $record->domainUrl(),
            'domainQrSvg' => $record->domainUrl() ? QrCode::svg($record->domainUrl(), 240) : null,
        ]);
    }

    public function qr(Request $request, CurrentWorkspace $current, string $profile, string $format): Response
    {
        $record = $this->profile($current, $profile);
        $this->authorize('view', $record);

        abort_if($format === 'png' && ! function_exists('imagepng'), 404);

        // ?address=domain gives a code for the custom domain, while it is active.
        $forDomain = $request->query('address') === 'domain';
        $url = $forDomain ? ($record->domainUrl() ?? abort(404)) : $record->publicUrl();

        $name = 'linkbio-'.$record->handle.($forDomain ? '-domain' : '').'-qr.'.$format;
        $body = $format === 'svg' ? QrCode::svg($url, 1024) : QrCode::png($url);

        return response($body, 200, [
            'Content-Type' => $format === 'svg' ? 'image/svg+xml' : 'image/png',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function stats(Request $request, CurrentWorkspace $current, string $profile): View
    {
        $record = $this->profile($current, $profile);
        $this->authorize('viewStats', $record);

        $ranges = config('linkbio.stats_ranges');
        $days = in_array((int) $request->query('days'), $ranges, true) ? (int) $request->query('days') : $ranges[0];
        $end = CarbonImmutable::now('UTC')->startOfDay();
        $start = $end->subDays($days - 1);

        $rows = $record->metrics()
            ->whereBetween('day_utc', [$start->toDateString(), $end->toDateString()])
            ->get(['day_utc', 'event_type', 'link_key', 'count']);

        $series = [];
        for ($day = $start; $day->lte($end); $day = $day->addDay()) {
            $series[$day->toDateString()] = ['views' => 0, 'clicks' => 0];
        }
        $byLink = [];
        foreach ($rows as $row) {
            $date = $row->day_utc->toDateString();
            if ($row->event_type === DailyMetric::VIEW) {
                $series[$date]['views'] += $row->count;
            } else {
                $series[$date]['clicks'] += $row->count;
                $byLink[$row->link_key] = ($byLink[$row->link_key] ?? 0) + $row->count;
            }
        }
        arsort($byLink);

        // Label link keys with the current draft label, or note links that were removed since.
        $labels = $record->links()->pluck('label', 'stable_key');

        return view('profiles.stats', [
            'workspace' => $current->workspace,
            'profile' => $record,
            'days' => $days,
            'ranges' => $ranges,
            'series' => $series,
            'byLink' => collect($byLink)->map(fn ($count, $key) => ['label' => $labels[$key] ?? 'Removed link ('.$key.')', 'count' => $count]),
            'totals' => ['views' => array_sum(array_column($series, 'views')), 'clicks' => array_sum(array_column($series, 'clicks'))],
            'max' => max(1, ...array_values(array_map(fn ($d) => max($d['views'], $d['clicks']), $series))),
        ]);
    }

    private function profile(CurrentWorkspace $current, string $id): Profile
    {
        abort_unless(ctype_digit($id), 404);

        return $current->workspace->profiles()->whereKey($id)->firstOrFail();
    }
}
