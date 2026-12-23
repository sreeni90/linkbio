<x-layouts.app title="Custom domains">
    <p class="mb-4 text-sm"><a class="underline" href="{{ route('operator.show') }}">Back to the installation page</a></p>

    <form method="GET" action="{{ route('operator.domains.index') }}" class="card mb-6 flex flex-wrap items-end gap-3" role="search">
        <div class="min-w-0 flex-1">
            <label for="q" class="block text-sm font-medium">Find a domain</label>
            <input id="q" name="q" value="{{ $search }}" class="field-input" autocapitalize="none" spellcheck="false">
        </div>
        <button class="btn-secondary">Find</button>
    </form>

    <section class="card" aria-labelledby="domains-heading">
        <h2 id="domains-heading" class="mb-2 text-lg font-semibold">Custom domains</h2>
        <p class="mb-4 text-sm text-zinc-700 dark:text-zinc-300">Suspending a domain makes it answer "gone" at once. Its workspace cannot remove or re-verify it until you restore it. The profile's own /p/ address is not affected.</p>
        @if ($domains->isEmpty())
            <p>{{ $search === '' ? 'No profile uses a custom domain yet.' : 'No domain matches.' }}</p>
        @else
            <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @foreach ($domains as $domain)
                    @php($fieldId = 'domain-reason-'.$domain->id)
                    <li class="py-4">
                        <p class="font-mono font-semibold break-all">{{ $domain->hostname }}</p>
                        <p class="text-sm break-words text-zinc-600 dark:text-zinc-400">Workspace: {{ $domain->workspace?->name }} · Profile: /p/{{ $domain->profile?->handle }} · {{ $domain->statusLabel() }}</p>
                        @if ($domain->isSuspended())
                            <p class="mt-1 text-sm break-words text-red-800 dark:text-red-300">Suspended {{ $domain->suspended_at->toDayDateTimeString() }} UTC: {{ $domain->suspension_reason }}</p>
                            <form method="POST" action="{{ route('operator.domains.restore', $domain->id) }}" class="mt-2">
                                @csrf
                                <button class="btn-secondary" aria-label="Restore {{ $domain->hostname }}">Restore domain</button>
                            </form>
                        @else
                            <form method="POST" action="{{ route('operator.domains.suspend', $domain->id) }}" class="mt-2 flex flex-wrap items-end gap-2">
                                @csrf
                                <div class="min-w-0 flex-1">
                                    <label for="{{ $fieldId }}" class="block text-sm font-medium">Reason for suspension</label>
                                    <input id="{{ $fieldId }}" name="reason" required minlength="3" maxlength="500" class="field-input">
                                </div>
                                <button class="btn-danger" aria-label="Suspend {{ $domain->hostname }}">Suspend domain</button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
            <div class="mt-4">{{ $domains->links() }}</div>
        @endif
    </section>
</x-layouts.app>
