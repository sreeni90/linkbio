<section class="card" aria-labelledby="links-heading">
    <div class="mb-4 flex flex-wrap items-baseline justify-between gap-2">
        <h2 id="links-heading" class="text-lg font-semibold">Links</h2>
        <p class="text-sm text-zinc-600 dark:text-zinc-400">{{ $links->count() }} of {{ $max }}. Changes are saved to the draft at once.</p>
    </div>

    <div role="status" aria-live="polite" class="sr-only">{{ $status }}</div>
    @if ($status)
        <p class="mb-3 text-sm text-green-800 dark:text-green-300" aria-hidden="true">{{ $status }}</p>
    @endif
    @error('links') <p class="mb-3 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror

    @if ($links->isEmpty())
        <p class="mb-4">No links yet. Add your first one below.</p>
    @else
        <p id="order-help" class="mb-2 text-sm text-zinc-600 dark:text-zinc-400">Drag the handle, or use the Up and Down buttons, to change the order.</p>
        <ol wire:sort="sort" class="mb-6 grid gap-2" aria-describedby="order-help">
            @foreach ($links as $index => $link)
                <li wire:key="link-{{ $link->stable_key }}" wire:sort:item="{{ $link->stable_key }}"
                    class="rounded-md border border-zinc-200 p-3 dark:border-zinc-700 {{ $link->enabled ? '' : 'opacity-70' }}">
                    @if ($editing === $link->stable_key)
                        <form wire:submit="saveEdit" class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label for="edit-label-{{ $link->stable_key }}" class="block text-sm font-medium">Label</label>
                                <input id="edit-label-{{ $link->stable_key }}" wire:model="editLabel" class="field-input" maxlength="80" required>
                                @error('editLabel') <p class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label for="edit-url-{{ $link->stable_key }}" class="block text-sm font-medium">Address</label>
                                <input id="edit-url-{{ $link->stable_key }}" wire:model="editDestination" type="url" inputmode="url" class="field-input" maxlength="2048" required>
                                @error('editDestination') <p class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label for="edit-kind-{{ $link->stable_key }}" class="block text-sm font-medium">Shown as</label>
                                <select id="edit-kind-{{ $link->stable_key }}" wire:model="editKind" class="field-input">
                                    <option value="link">Button</option>
                                    <option value="social">Social link</option>
                                </select>
                            </div>
                            <fieldset class="grid gap-3 sm:col-span-2 sm:grid-cols-2" aria-describedby="schedule-help-{{ $link->stable_key }}">
                                <legend class="text-sm font-medium">Schedule (optional)</legend>
                                <p id="schedule-help-{{ $link->stable_key }}" class="text-sm text-zinc-600 sm:col-span-2 dark:text-zinc-400">Times are in {{ $timezone }}. Visitors see the link only between these times, once the page is published. Leave both empty to always show it.</p>
                                <div>
                                    <label for="edit-start-{{ $link->stable_key }}" class="block text-sm font-medium">Show from</label>
                                    <input id="edit-start-{{ $link->stable_key }}" wire:model="editStartsAt" type="datetime-local" class="field-input">
                                    @error('editStartsAt') <p class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <label for="edit-end-{{ $link->stable_key }}" class="block text-sm font-medium">Hide from</label>
                                    <input id="edit-end-{{ $link->stable_key }}" wire:model="editEndsAt" type="datetime-local" class="field-input">
                                    @error('editEndsAt') <p class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
                                </div>
                            </fieldset>
                            <div class="flex items-end gap-2">
                                <button type="submit" class="btn-primary">Save</button>
                                <button type="button" wire:click="cancelEdit" class="btn-secondary">Cancel</button>
                            </div>
                        </form>
                    @else
                        <div class="flex flex-wrap items-center gap-2">
                            <span wire:sort:handle class="cursor-grab select-none px-1 text-zinc-500" aria-hidden="true" title="Drag to reorder">⋮⋮</span>
                            <div class="min-w-0 flex-1">
                                <p class="font-medium break-words">{{ $link->label }}
                                    @if ($link->kind === 'social') <span class="text-xs font-normal text-zinc-600 dark:text-zinc-400">(social)</span> @endif
                                    @unless ($link->enabled) <span class="text-xs font-normal text-zinc-600 dark:text-zinc-400">(hidden)</span> @endunless
                                </p>
                                <p class="text-sm break-all text-zinc-600 dark:text-zinc-400">{{ $link->destination }}</p>
                                @if ($schedule = \App\Support\LinkBio\Schedule::describe($link->starts_at, $link->ends_at, $timezone))
                                    <p class="text-sm text-zinc-700 dark:text-zinc-300">{{ $schedule }} ({{ $timezone }})</p>
                                @endif
                            </div>
                            <div class="flex flex-wrap gap-1">
                                <button type="button" wire:click="moveUp('{{ $link->stable_key }}')" class="btn-secondary" @disabled($index === 0) aria-label="Move {{ $link->label }} up">Up</button>
                                <button type="button" wire:click="moveDown('{{ $link->stable_key }}')" class="btn-secondary" @disabled($index === $links->count() - 1) aria-label="Move {{ $link->label }} down">Down</button>
                                <button type="button" wire:click="toggle('{{ $link->stable_key }}')" class="btn-secondary" aria-pressed="{{ $link->enabled ? 'true' : 'false' }}" aria-label="{{ $link->enabled ? 'Hide' : 'Show' }} {{ $link->label }}">{{ $link->enabled ? 'Hide' : 'Show' }}</button>
                                <button type="button" wire:click="startEdit('{{ $link->stable_key }}')" class="btn-secondary" aria-label="Edit {{ $link->label }}">Edit</button>
                                <button type="button" wire:click="remove('{{ $link->stable_key }}')" wire:confirm="Remove this link from the draft?" class="btn-secondary" aria-label="Remove {{ $link->label }}">Remove</button>
                            </div>
                        </div>
                    @endif
                </li>
            @endforeach
        </ol>
    @endif

    @if ($links->count() < $max)
        <form wire:submit="add" class="grid gap-3 border-t border-zinc-200 pt-4 sm:grid-cols-2 dark:border-zinc-700">
            <h3 class="text-base font-semibold sm:col-span-2">Add a link</h3>
            <p class="text-sm text-zinc-600 sm:col-span-2 dark:text-zinc-400">To show a link only for a while, add it, then choose Edit to set its schedule.</p>
            <div>
                <label for="new-label" class="block text-sm font-medium">Label</label>
                <input id="new-label" wire:model="label" class="field-input" maxlength="80" required placeholder="Portfolio">
                @error('label') <p class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="new-url" class="block text-sm font-medium">Address</label>
                <input id="new-url" wire:model="destination" type="url" inputmode="url" class="field-input" maxlength="2048" required placeholder="https://example.com">
                @error('destination') <p class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="new-kind" class="block text-sm font-medium">Shown as</label>
                <select id="new-kind" wire:model="kind" class="field-input">
                    <option value="link">Button</option>
                    <option value="social">Social link</option>
                </select>
                @error('kind') <p class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
            </div>
            <div class="flex items-end">
                <button type="submit" class="btn-primary">Add link</button>
            </div>
        </form>
    @else
        <p class="text-sm">This profile has the maximum of {{ $max }} links.</p>
    @endif
</section>
