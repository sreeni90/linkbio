<x-layouts.app :title="'Domain for '.$profile->display_name">
    @include('profiles._tabs')

    @if (! $domain)
        <section class="card" aria-labelledby="add-domain-heading">
            <h2 id="add-domain-heading" class="mb-2 text-lg font-semibold">Use your own domain</h2>
            <p class="mb-4 text-sm text-zinc-700 dark:text-zinc-300">Show this page at the root of a domain you control, such as links.example.com. You prove you control it with a DNS TXT record; until then it shows nothing. The page stays at {{ $profile->publicUrl() }} as well.</p>
            <form method="POST" action="{{ route('profiles.domain.store', [$workspace->slug, $profile->id]) }}">
                @csrf
                <x-field name="hostname" label="Domain" required maxlength="255" autocapitalize="none" spellcheck="false" placeholder="links.example.com"
                    help="A subdomain works best, so the rest of your site stays where it is." />
                <button class="btn-primary">Add domain</button>
            </form>
        </section>
    @else
        <section class="card" aria-labelledby="domain-heading">
            <div class="mb-3 flex flex-wrap items-center gap-2">
                <h2 id="domain-heading" class="font-mono text-lg font-semibold break-all">{{ $domain->hostname }}</h2>
                <span class="rounded border px-2 py-0.5 text-xs font-semibold {{ $domain->isSuspended() ? 'border-red-300 bg-red-50 text-red-900 dark:border-red-700 dark:bg-red-950 dark:text-red-100' : ($domain->isVerified() ? 'border-green-300 bg-green-50 text-green-900 dark:border-green-700 dark:bg-green-950 dark:text-green-100' : 'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-100') }}">{{ $domain->statusLabel() }}</span>
            </div>

            @if ($domain->isSuspended())
                <p class="text-sm text-red-800 dark:text-red-300">Suspended by the site operator{{ $domain->suspension_reason ? ': '.$domain->suspension_reason : '' }}. The domain shows "gone" until the operator restores it. The page is still at {{ $profile->publicUrl() }}.</p>
            @elseif ($domain->isVerified())
                <p class="text-sm">Verified {{ $domain->verified_at->copy()->setTimezone($workspace->timezone ?: 'UTC')->format('j M Y, H:i') }} ({{ $workspace->timezone ?: 'UTC' }}). Visitors to <span class="font-mono break-all">{{ $domain->url() }}</span> see the published page{{ $profile->isPublished() ? '' : ' once it is published' }}.</p>
                <p class="mt-2 text-sm">Keep the TXT record in place: the domain is checked daily and stops serving after {{ \App\Models\ProfileDomain::ALLOWED_FAILED_CHECKS }} failed checks in a row.</p>
            @else
                <div class="text-sm">
                    <p class="mb-2">Publish this TXT record with your DNS provider, then choose Check DNS.</p>
                    <dl class="grid gap-1 rounded-md border border-zinc-200 bg-zinc-50 p-3 dark:border-zinc-700 dark:bg-zinc-900">
                        <dt class="font-semibold">Type</dt><dd class="font-mono">TXT</dd>
                        <dt class="font-semibold">Name</dt><dd class="font-mono break-all">{{ $domain->recordName() }}</dd>
                        <dt class="font-semibold">Value</dt><dd class="font-mono break-all">{{ $domain->recordValue() }}</dd>
                    </dl>
                    @if ($domain->failed_checks > 0 && $domain->last_checked_at)
                        <p class="mt-2 text-amber-800 dark:text-amber-300">This domain stopped serving because its TXT record went missing. Publish it again and check DNS.</p>
                    @endif
                </div>
            @endif

            @unless ($domain->isSuspended())
                <p class="mt-3 text-sm">To show the page, the domain must also reach this site: point a CNAME (or A record) at <span class="font-mono break-all">{{ $target }}</span>, and ask the site operator to add the domain to the web server with a TLS certificate (see docs/HOSTING.md).</p>
            @endunless

            @error('verify') <p class="mt-3 text-sm text-red-700 dark:text-red-300" role="alert">{{ $message }}</p> @enderror

            @unless ($domain->isVerified() || $domain->isSuspended())
                <form method="POST" action="{{ route('profiles.domain.verify', [$workspace->slug, $profile->id]) }}" class="mt-4">
                    @csrf
                    <button class="btn-primary">Check DNS</button>
                </form>
            @endunless
        </section>

        @unless ($domain->isSuspended())
            <section class="card mt-6" aria-labelledby="remove-domain-heading">
                <h2 id="remove-domain-heading" class="mb-2 text-lg font-semibold">Remove the domain</h2>
                <p class="mb-4 text-sm text-zinc-700 dark:text-zinc-300">The domain stops showing this page at once. Printed QR codes for the domain stop working; codes for {{ $profile->publicUrl() }} keep working.</p>
                <form method="POST" action="{{ route('profiles.domain.destroy', [$workspace->slug, $profile->id]) }}">
                    @csrf
                    @method('DELETE')
                    <x-field name="confirm_hostname" id="confirm-hostname" label="Type the domain to confirm" required autocapitalize="none" spellcheck="false" />
                    @error('remove') <p class="mb-3 text-sm text-red-700 dark:text-red-300" role="alert">{{ $message }}</p> @enderror
                    <button class="btn-danger">Remove domain</button>
                </form>
            </section>
        @endunless
    @endif
</x-layouts.app>
