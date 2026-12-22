<x-layouts.app :title="'Analytics for '.$profile->display_name">
    @include('profiles._tabs')

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="text-sm font-medium">Range:</span>
        @foreach ($ranges as $range)
            <a href="{{ route('profiles.stats', [$workspace->slug, $profile->id, 'days' => $range]) }}" class="{{ $range === $days ? 'btn-primary' : 'btn-secondary' }}" @if ($range === $days) aria-current="page" @endif>Last {{ $range }} days</a>
        @endforeach
    </div>

    <p class="mb-4 text-sm text-zinc-700 dark:text-zinc-300">
        Days are counted in UTC. These are events, not people: one visitor can view the page or click a link many times. Previews are never counted, and no visitor data (such as IP addresses) is stored.
    </p>

    <dl class="mb-6 grid gap-4 sm:grid-cols-2">
        <div class="card"><dt class="text-sm text-zinc-600 dark:text-zinc-400">Page views</dt><dd class="text-2xl font-semibold">{{ number_format($totals['views']) }}</dd></div>
        <div class="card"><dt class="text-sm text-zinc-600 dark:text-zinc-400">Outbound clicks</dt><dd class="text-2xl font-semibold">{{ number_format($totals['clicks']) }}</dd></div>
    </dl>

    <section class="card mb-6" aria-labelledby="daily-heading">
        <h2 id="daily-heading" class="mb-4 text-lg font-semibold">Daily events (UTC)</h2>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <caption class="sr-only">Views and clicks per day</caption>
                <thead>
                    <tr class="text-left"><th scope="col" class="py-2 pr-4">Day</th><th scope="col" class="py-2 pr-4">Views</th><th scope="col" class="py-2 pr-4">Clicks</th><th scope="col" class="w-1/2 py-2"><span class="sr-only">Chart</span></th></tr>
                </thead>
                <tbody>
                    @foreach (array_reverse($series, true) as $day => $counts)
                        <tr class="border-t border-zinc-200 dark:border-zinc-700">
                            <th scope="row" class="py-2 pr-4 font-normal whitespace-nowrap">{{ $day }}</th>
                            <td class="py-2 pr-4">{{ $counts['views'] }}</td>
                            <td class="py-2 pr-4">{{ $counts['clicks'] }}</td>
                            <td class="py-2" aria-hidden="true">
                                <div class="h-2 rounded bg-indigo-600" style="width: {{ round($counts['views'] / $max * 100) }}%"></div>
                                <div class="mt-1 h-2 rounded bg-emerald-600" style="width: {{ round($counts['clicks'] / $max * 100) }}%"></div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">Bars: views (indigo), clicks (green).</p>
    </section>

    <section class="card" aria-labelledby="links-heading">
        <h2 id="links-heading" class="mb-4 text-lg font-semibold">Clicks by link</h2>
        @if ($byLink->isEmpty())
            <p>No clicks in this range yet.</p>
        @else
            <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @foreach ($byLink as $row)
                    <li class="flex justify-between gap-3 py-2"><span class="break-words">{{ $row['label'] }}</span><span class="font-semibold">{{ $row['count'] }}</span></li>
                @endforeach
            </ul>
        @endif
    </section>
</x-layouts.app>
