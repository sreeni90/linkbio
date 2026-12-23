@php($canPublish = $role->atLeast(\App\Enums\Role::Manager))
@php($colors = $profile->colors())
<x-layouts.app :title="$profile->display_name">
    @include('profiles._tabs')

    <section class="card mb-6" aria-labelledby="publish-heading">
        <div class="flex flex-wrap items-center gap-3">
            <h2 id="publish-heading" class="mr-auto text-lg font-semibold">/p/{{ $profile->handle }}</h2>
            <x-profile-status :profile="$profile" />
        </div>
        <p class="mt-2 text-sm text-zinc-700 dark:text-zinc-300">
            Edits are saved to a private draft. Visitors keep seeing the last published version until a manager publishes again.
        </p>
        <div class="mt-4 flex flex-wrap gap-2">
            <a class="btn-secondary" href="{{ route('profiles.preview', [$workspace->slug, $profile->id]) }}">Preview on a phone</a>
            <a class="btn-secondary" href="{{ route('profiles.preview', [$workspace->slug, $profile->id, 'width' => 'wide']) }}">Preview wide</a>
            @if ($canPublish)
                <form method="POST" action="{{ route('profiles.publish', [$workspace->slug, $profile->id]) }}">
                    @csrf
                    <button class="btn-primary" @disabled($profile->isPublished() && ! $profile->hasUnpublishedChanges())>Publish</button>
                </form>
                @if ($profile->isPublished())
                    <form method="POST" action="{{ route('profiles.unpublish', [$workspace->slug, $profile->id]) }}">
                        @csrf
                        <button class="btn-secondary">Unpublish</button>
                    </form>
                @endif
            @else
                <p class="self-center text-sm text-zinc-600 dark:text-zinc-400">A manager publishes your draft.</p>
            @endif
        </div>
        @error('publish') <p class="mt-3 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
    </section>

    <div class="grid gap-6">
        <section class="card" aria-labelledby="details-heading">
            <h2 id="details-heading" class="mb-4 text-lg font-semibold">Details</h2>
            <form method="POST" action="{{ route('profiles.details', [$workspace->slug, $profile->id]) }}">
                @csrf
                @method('PUT')
                <x-field name="display_name" label="Display name" :value="$profile->display_name" required maxlength="80" />
                <div class="mb-4">
                    <label for="bio" class="block text-sm font-medium">Bio</label>
                    <textarea id="bio" name="bio" rows="3" maxlength="160" class="field-input" aria-describedby="bio-help">{{ old('bio', $profile->bio) }}</textarea>
                    <p id="bio-help" class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">Up to 160 characters. Plain text only.</p>
                    @error('bio') <p class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
                </div>
                <button class="btn-primary">Save details</button>
            </form>
        </section>

        <section class="card" aria-labelledby="avatar-heading">
            <h2 id="avatar-heading" class="mb-4 text-lg font-semibold">Avatar</h2>
            @if (! $avatarSupported)
                <p class="text-sm">Avatars need the PHP GD extension, which this server does not have.</p>
            @else
                <div class="flex flex-wrap items-start gap-6">
                    @if ($profile->avatar_path)
                        <div>
                            <img src="{{ route('profiles.avatar', [$workspace->slug, $profile->id]) }}" alt="Current avatar" width="96" height="96" class="h-24 w-24 rounded-full object-cover">
                            <form method="POST" action="{{ route('profiles.avatar.store', [$workspace->slug, $profile->id]) }}" class="mt-2">
                                @csrf
                                <input type="hidden" name="remove" value="1">
                                <button class="btn-secondary">Remove</button>
                            </form>
                        </div>
                    @endif
                    <form method="POST" action="{{ route('profiles.avatar.store', [$workspace->slug, $profile->id]) }}" enctype="multipart/form-data" class="min-w-0 flex-1">
                        @csrf
                        <label for="avatar" class="block text-sm font-medium">Image</label>
                        <input id="avatar" name="avatar" type="file" accept=".png,.jpg,.jpeg,.webp,.gif" required class="field-input" aria-describedby="avatar-help">
                        <p id="avatar-help" class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">PNG, JPEG, WebP or GIF. It is cropped to a square around the point you choose and saved as a {{ config('linkbio.avatar.size') }} px PNG.</p>
                        <fieldset class="mt-3 grid gap-3 sm:grid-cols-3">
                            <legend class="mb-1 text-sm font-medium">Crop</legend>
                            <div><label for="crop_x" class="block text-sm">Horizontal centre (%)</label><input id="crop_x" name="crop_x" type="number" min="0" max="100" value="50" class="field-input"></div>
                            <div><label for="crop_y" class="block text-sm">Vertical centre (%)</label><input id="crop_y" name="crop_y" type="number" min="0" max="100" value="50" class="field-input"></div>
                            <div><label for="zoom" class="block text-sm">Zoom (1 to 3)</label><input id="zoom" name="zoom" type="number" min="1" max="3" step="0.1" value="1" class="field-input"></div>
                        </fieldset>
                        @error('avatar') <p class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
                        <button class="btn-primary mt-4">Upload avatar</button>
                    </form>
                </div>
            @endif
        </section>

        <livewire:profiles.links :workspace-id="$workspace->id" :profile-id="$profile->id" />

        <section class="card" aria-labelledby="appearance-heading">
            <h2 id="appearance-heading" class="mb-4 text-lg font-semibold">Appearance</h2>
            <form method="POST" action="{{ route('profiles.appearance', [$workspace->slug, $profile->id]) }}">
                @csrf
                @method('PUT')
                <fieldset class="mb-4">
                    <legend class="mb-2 text-sm font-medium">Theme</legend>
                    <div class="grid gap-2 sm:grid-cols-3">
                        @foreach ($themes as $key => $theme)
                            <label class="flex items-center gap-3 rounded-md border border-zinc-200 p-3 dark:border-zinc-700">
                                <input type="radio" name="theme_key" value="{{ $key }}" @checked(old('theme_key', $profile->theme_key) === $key)>
                                <span class="inline-block h-8 w-8 rounded-full border border-zinc-300" style="background: {{ $theme['background'] }}; box-shadow: inset 0 -10px 0 {{ $theme['button'] }}" aria-hidden="true"></span>
                                <span>{{ $theme['label'] }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <fieldset class="mb-4">
                    <legend class="mb-2 text-sm font-medium">Colours</legend>
                    <label class="mb-3 inline-flex items-center gap-2 text-sm"><input type="checkbox" name="custom_colors" value="1" @checked($profile->colors_json)> Use my own colours (checked for readable contrast)</label>
                    <div class="grid gap-3 sm:grid-cols-4">
                        @foreach (['background' => 'Background', 'text' => 'Text', 'button' => 'Buttons', 'button_text' => 'Button text'] as $name => $label)
                            <div>
                                <label for="color-{{ $name }}" class="block text-sm">{{ $label }}</label>
                                <input id="color-{{ $name }}" name="colors[{{ $name }}]" type="color" value="{{ old('colors.'.$name, $colors[$name]) }}" class="field-input h-11 p-1">
                                @error('colors.'.$name) <p class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
                            </div>
                        @endforeach
                    </div>
                </fieldset>
                @if ($branding)
                    <fieldset class="mb-4">
                        <legend class="mb-2 text-sm font-medium">Agency credit</legend>
                        <input type="hidden" name="agency_credit" value="0">
                        <label class="inline-flex items-center gap-2 text-sm"><input type="checkbox" name="agency_credit" value="1" @checked(old('agency_credit', $profile->show_agency_credit))> Show "Page by {{ $branding->agency_name }}" at the foot of the page</label>
                    </fieldset>
                @endif
                <button class="btn-primary">Save appearance</button>
            </form>
        </section>

        @if ($canPublish)
            <section class="card border-red-300 dark:border-red-800" aria-labelledby="delete-heading">
                <h2 id="delete-heading" class="mb-2 text-lg font-semibold">Delete profile</h2>
                <p class="mb-4 text-sm text-zinc-700 dark:text-zinc-300">This removes the page, its links, versions and counts. The handle stays retired: nobody else can take it, so old QR codes never open someone else's page.</p>
                <form method="POST" action="{{ route('profiles.destroy', [$workspace->slug, $profile->id]) }}">
                    @csrf
                    @method('DELETE')
                    <x-field name="confirm_handle" label="Type the handle ({{ $profile->handle }}) to confirm" required autocomplete="off" />
                    <button class="btn-danger">Delete profile</button>
                </form>
            </section>
        @endif
    </div>
</x-layouts.app>
