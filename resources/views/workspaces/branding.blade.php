<x-layouts.app title="Agency branding">
    <p class="mb-6 max-w-prose text-sm text-zinc-700 dark:text-zinc-300">Running pages for clients? Put your agency's name, logo and colour on this workspace. Members see them at the top of every screen, and published pages can say "Page by" your agency at the foot. Changes show at once; nobody needs to publish again.</p>

    <div class="grid gap-6">
        <section class="card" aria-labelledby="agency-heading">
            <h2 id="agency-heading" class="mb-4 text-lg font-semibold">Agency</h2>
            <form method="POST" action="{{ route('branding.update', $workspace->slug) }}">
                @csrf
                @method('PUT')
                <x-field name="agency_name" label="Agency name" :value="$branding?->agency_name" required maxlength="60" />
                <x-field name="website" label="Website (optional)" type="url" inputmode="url" :value="$branding?->website" maxlength="2048" placeholder="https://agency.example"
                    help="The credit on public pages links here. It must start with https:// or http://." />
                <fieldset class="mb-4">
                    <legend class="text-sm font-medium">Accent colour</legend>
                    <label class="mt-2 inline-flex items-center gap-2 text-sm"><input type="checkbox" name="use_accent" value="1" @checked(old('use_accent', $branding?->accent_color))> Show a coloured bar at the top of the app</label>
                    <div class="mt-2 max-w-40">
                        <label for="accent-color" class="block text-sm">Colour</label>
                        <input id="accent-color" name="accent_color" type="color" value="{{ old('accent_color', $branding?->accent_color ?? '#1d4ed8') }}" class="field-input h-11 p-1" aria-describedby="accent-help">
                    </div>
                    <p id="accent-help" class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">White text must be readable on it (contrast of at least {{ config('linkbio.min_contrast') }}:1).</p>
                    @error('accent_color') <p class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
                </fieldset>
                <button class="btn-primary">Save branding</button>
            </form>
        </section>

        <section class="card" aria-labelledby="logo-heading">
            <h2 id="logo-heading" class="mb-4 text-lg font-semibold">Logo</h2>
            @if (! $branding)
                <p class="text-sm">Save the agency name first, then add a logo.</p>
            @elseif (! $logoSupported)
                <p class="text-sm">Logos need the PHP GD extension, which this server does not have.</p>
            @else
                <div class="flex flex-wrap items-start gap-6">
                    @if ($branding->logo_path)
                        <div>
                            <img src="{{ route('branding.logo', $workspace->slug) }}" alt="Current logo" class="max-h-12 w-auto rounded bg-white p-1">
                            <form method="POST" action="{{ route('branding.logo.store', $workspace->slug) }}" class="mt-2">
                                @csrf
                                <input type="hidden" name="remove" value="1">
                                <button class="btn-secondary">Remove logo</button>
                            </form>
                        </div>
                    @endif
                    <form method="POST" action="{{ route('branding.logo.store', $workspace->slug) }}" enctype="multipart/form-data" class="min-w-0 flex-1 basis-60">
                        @csrf
                        <label for="logo" class="block text-sm font-medium">{{ $branding->logo_path ? 'Replace the logo' : 'Upload a logo' }}</label>
                        <input id="logo" name="logo" type="file" accept="image/png,image/jpeg,image/webp,image/gif" class="field-input" required aria-describedby="logo-help">
                        <p id="logo-help" class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">PNG, JPEG, WebP or GIF up to 2 MB. It is scaled to fit {{ \App\Support\LinkBio\BrandLogo::MAX_WIDTH }} × {{ \App\Support\LinkBio\BrandLogo::MAX_HEIGHT }} pixels and saved as PNG.</p>
                        @error('logo') <p class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
                        <button class="btn-primary mt-3">Upload logo</button>
                    </form>
                </div>
            @endif
        </section>

        <section class="card" aria-labelledby="credit-heading">
            <h2 id="credit-heading" class="mb-2 text-lg font-semibold">Credit on public pages</h2>
            <p class="text-sm">Each profile chooses under Appearance whether its published page shows "Page by {{ $branding?->agency_name ?? 'your agency' }}". {{ $creditCount }} {{ \Illuminate\Support\Str::plural('profile', $creditCount) }} in this workspace {{ $creditCount === 1 ? 'has' : 'have' }} it switched on.</p>
        </section>

        @if ($branding)
            <section class="card border-red-300 dark:border-red-800" aria-labelledby="clear-heading">
                <h2 id="clear-heading" class="mb-2 text-lg font-semibold">Remove branding</h2>
                <p class="mb-4 text-sm text-zinc-700 dark:text-zinc-300">The app goes back to its plain look and the credit disappears from every page. Profile settings are kept.</p>
                <form method="POST" action="{{ route('branding.destroy', $workspace->slug) }}">
                    @csrf
                    @method('DELETE')
                    <button class="btn-danger" onclick="return confirm('Remove the agency branding from this workspace?')">Remove branding</button>
                </form>
            </section>
        @endif
    </div>
</x-layouts.app>
