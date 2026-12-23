<x-layouts.app :title="'Share '.$profile->display_name">
    @include('profiles._tabs')

    <section class="card mb-6" aria-labelledby="url-heading">
        <h2 id="url-heading" class="mb-2 text-lg font-semibold">Page address</h2>
        @unless ($profile->isPublished())
            <p class="mb-3 rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-100">This page is not published yet, so the address shows "not found" until a manager publishes it.</p>
        @endunless
        <div x-data="{ copied: false }" class="flex flex-wrap items-end gap-2">
            <div class="min-w-0 flex-1">
                <label for="canonical-url" class="block text-sm font-medium">Canonical URL</label>
                <input id="canonical-url" value="{{ $url }}" readonly class="field-input" x-on:focus="$el.select()">
            </div>
            <button type="button" class="btn-secondary" x-on:click="navigator.clipboard.writeText(@js($url)).then(() => copied = true)">
                <span x-text="copied ? 'Copied' : 'Copy'">Copy</span>
            </button>
        </div>
        <p class="mt-3 text-sm text-zinc-700 dark:text-zinc-300">Republishing and reordering links never change this address.</p>
    </section>

    @if ($domainUrl)
        <section class="card mb-6" aria-labelledby="domain-url-heading">
            <h2 id="domain-url-heading" class="mb-2 text-lg font-semibold">Custom domain</h2>
            <div x-data="{ copied: false }" class="flex flex-wrap items-end gap-2">
                <div class="min-w-0 flex-1">
                    <label for="domain-url" class="block text-sm font-medium">Address on your domain</label>
                    <input id="domain-url" value="{{ $domainUrl }}" readonly class="field-input" x-on:focus="$el.select()">
                </div>
                <button type="button" class="btn-secondary" x-on:click="navigator.clipboard.writeText(@js($domainUrl)).then(() => copied = true)">
                    <span x-text="copied ? 'Copied' : 'Copy'">Copy</span>
                </button>
            </div>
            <div class="mt-4 flex flex-wrap items-start gap-6">
                <div class="rounded-md bg-white p-2" role="img" aria-label="QR code for {{ $domainUrl }}">{!! $domainQrSvg !!}</div>
                <div class="min-w-0 flex-1 basis-60">
                    <p class="mb-3 break-words text-sm text-zinc-700 dark:text-zinc-300">This code opens {{ $domainUrl }}. It keeps working only while the domain stays verified and points at this site. For print that must last, the code below for the /p/ address is the safer choice.</p>
                    <div class="flex flex-wrap gap-2">
                        @if (function_exists('imagepng'))
                            <a class="btn-secondary" href="{{ route('profiles.qr', [$workspace->slug, $profile->id, 'png', 'address' => 'domain']) }}">Download PNG</a>
                        @endif
                        <a class="btn-secondary" href="{{ route('profiles.qr', [$workspace->slug, $profile->id, 'svg', 'address' => 'domain']) }}">Download SVG</a>
                    </div>
                </div>
            </div>
        </section>
    @endif

    <section class="card" aria-labelledby="qr-heading">
        <h2 id="qr-heading" class="mb-2 text-lg font-semibold">QR code</h2>
        <div class="flex flex-wrap items-start gap-6">
            <div class="rounded-md bg-white p-2" role="img" aria-label="QR code for {{ $url }}">{!! $qrSvg !!}</div>
            {{-- basis-60 makes this column drop below the code on a phone instead of squeezing beside it. --}}
            <div class="min-w-0 flex-1 basis-60">
                <p class="mb-3 break-words text-sm text-zinc-700 dark:text-zinc-300">The code opens {{ $url }}. Printed codes keep working as long as this profile keeps the handle <strong>{{ $profile->handle }}</strong>. If the profile is unpublished or deleted, the code shows "not found".</p>
                <div class="flex flex-wrap gap-2">
                    @if (function_exists('imagepng'))
                        <a class="btn-primary" href="{{ route('profiles.qr', [$workspace->slug, $profile->id, 'png']) }}">Download PNG</a>
                    @endif
                    <a class="btn-secondary" href="{{ route('profiles.qr', [$workspace->slug, $profile->id, 'svg']) }}">Download SVG (for print)</a>
                </div>
            </div>
        </div>
    </section>
</x-layouts.app>
