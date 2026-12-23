<nav aria-label="Profile" class="mb-6 flex flex-wrap gap-1 text-sm">
    @php($tabs = [['Editor', 'profiles.edit'], ['Share', 'profiles.share'], ['Analytics', 'profiles.stats']])
    @can('manageDomain', $profile)
        @php($tabs[] = ['Domain', 'profiles.domain'])
    @endcan
    @foreach ($tabs as [$label, $name])
        @php($active = request()->routeIs($name))
        <a href="{{ route($name, [$workspace->slug, $profile->id]) }}" class="rounded px-3 py-2 {{ $active ? 'bg-zinc-200 font-semibold dark:bg-zinc-700' : 'hover:bg-zinc-100 dark:hover:bg-zinc-800' }}" @if ($active) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
    <a href="{{ route('profiles.index', $workspace->slug) }}" class="rounded px-3 py-2 hover:bg-zinc-100 dark:hover:bg-zinc-800">All profiles</a>
</nav>
