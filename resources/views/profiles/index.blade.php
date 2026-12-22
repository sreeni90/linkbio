<x-layouts.app title="Profiles">
    <section class="card mb-6" aria-labelledby="new-profile-heading">
        <h2 id="new-profile-heading" class="mb-2 text-lg font-semibold">Reserve a handle</h2>
        <p class="mb-4 text-sm text-zinc-700 dark:text-zinc-300">The handle becomes the page address, {{ url('/p') }}/<em>handle</em>. It cannot be changed later, so printed QR codes keep working.</p>
        <form method="POST" action="{{ route('profiles.store', $workspace->slug) }}" class="grid gap-x-4 sm:grid-cols-2">
            @csrf
            <x-field name="handle" label="Handle" required minlength="3" maxlength="30" autocomplete="off" autocapitalize="none" spellcheck="false"
                pattern="[A-Za-z0-9-]{3,30}" help="3 to 30 lowercase letters, digits or hyphens." />
            <x-field name="display_name" label="Display name" required maxlength="80" />
            @if (str_contains($errors->first('handle'), 'Reuse this handle'))
                <div class="mb-4 sm:col-span-2">
                    <label class="inline-flex items-center gap-2 text-sm"><input type="checkbox" name="reclaim" value="1"> Reuse this handle</label>
                </div>
            @endif
            <div class="sm:col-span-2"><button class="btn-primary">Create profile</button></div>
        </form>
    </section>

    <section class="card" aria-labelledby="profiles-heading">
        <h2 id="profiles-heading" class="mb-4 text-lg font-semibold">Profiles in this workspace</h2>
        @if ($profiles->isEmpty())
            <p>No profiles yet. Reserve a handle above to start.</p>
        @else
            <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @foreach ($profiles as $profile)
                    <li class="flex flex-wrap items-center gap-3 py-3">
                        <div class="min-w-0 flex-1">
                            <a class="link break-all" href="{{ route('profiles.edit', [$workspace->slug, $profile->id]) }}">{{ $profile->display_name }}</a>
                            <p class="text-sm text-zinc-600 dark:text-zinc-400">/p/{{ $profile->handle }} · {{ $profile->links_count }} {{ Str::plural('link', $profile->links_count) }}</p>
                        </div>
                        <x-profile-status :profile="$profile" />
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</x-layouts.app>
