@php
    $c = $page['theme']['colors'];
    $buttons = collect($page['links'])->where('kind', 'link');
    $social = collect($page['links'])->where('kind', 'social');
    // Colours are validated #rrggbb values, so they are safe inside a style attribute.
    $pageStyle = "background-color: {$c['background']}; color: {$c['text']};";
    $buttonStyle = "background-color: {$c['button']}; color: {$c['button_text']};";
    $href = fn ($link) => $preview ? $link['destination'] : $goUrl($link['key']);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $page['display_name'] }}{{ $preview ? ' (preview)' : '' }}</title>
    @if ($preview)
        <meta name="robots" content="noindex, nofollow">
    @else
        <link rel="canonical" href="{{ $canonical }}">
        <meta property="og:title" content="{{ $page['display_name'] }}">
        @if ($page['bio']) <meta name="description" content="{{ $page['bio'] }}"> @endif
    @endif
    @if (app()->runningUnitTests() || is_file(public_path('hot')) || is_file(public_path('build/manifest.json')))
        @vite(['resources/css/app.css'])
    @endif
</head>
<body class="min-h-screen antialiased" style="{{ $pageStyle }}">
    @if ($preview)
        <div class="bg-amber-200 px-4 py-2 text-sm text-amber-950">
            <strong>Preview of the draft.</strong> Visitors do not see these changes until a manager publishes. Links here go straight to their address and are not counted.
            <a class="underline" href="{{ route('profiles.edit', [$workspace->slug, $profile->id]) }}">Back to the editor</a> ·
            <a class="underline" href="{{ route('profiles.preview', [$workspace->slug, $profile->id, 'width' => $width === 'wide' ? 'narrow' : 'wide']) }}">{{ $width === 'wide' ? 'Phone width' : 'Wide' }}</a>
            @if (($hiddenBySchedule ?? 0) > 0)
                <br>{{ $hiddenBySchedule }} {{ \Illuminate\Support\Str::plural('link', $hiddenBySchedule) }} hidden right now by {{ $hiddenBySchedule === 1 ? 'its' : 'their' }} schedule.
            @endif
        </div>
    @endif
    <main class="mx-auto px-4 py-10 {{ $preview && $width === 'narrow' ? 'max-w-[360px] border-x border-dashed border-current/30' : 'max-w-xl' }}">
        <header class="mb-8 text-center">
            @if ($avatarUrl)
                <img src="{{ $avatarUrl }}" alt="" width="96" height="96" class="mx-auto mb-4 h-24 w-24 rounded-full object-cover">
            @endif
            <h1 class="text-2xl font-bold break-words">{{ $page['display_name'] }}</h1>
            @if ($page['bio'])
                <p class="mt-2 break-words whitespace-pre-line">{{ $page['bio'] }}</p>
            @endif
        </header>

        @if ($buttons->isNotEmpty())
            <ul class="grid gap-3">
                @foreach ($buttons as $link)
                    <li>
                        <a href="{{ $href($link) }}" rel="noopener noreferrer nofollow" @if ($preview) target="_blank" @endif
                           class="block min-h-12 rounded-lg px-4 py-3 text-center font-semibold break-words focus-visible:outline-offset-4" style="{{ $buttonStyle }}">{{ $link['label'] }}</a>
                    </li>
                @endforeach
            </ul>
        @elseif ($social->isEmpty())
            <p class="text-center">No links yet.</p>
        @endif

        @if ($social->isNotEmpty())
            <ul class="mt-8 flex flex-wrap justify-center gap-x-4 gap-y-2" aria-label="Social links">
                @foreach ($social as $link)
                    <li><a href="{{ $href($link) }}" rel="noopener noreferrer nofollow me" @if ($preview) target="_blank" @endif class="underline underline-offset-4">{{ $link['label'] }}</a></li>
                @endforeach
            </ul>
        @endif

        @if ($credit = ($credit ?? null))
            <footer class="mt-12 flex flex-wrap items-center justify-center gap-2 text-sm opacity-80">
                @if ($credit['logo'])
                    <img src="{{ $credit['logo'] }}" alt="" class="h-6 w-auto max-w-24 object-contain">
                @endif
                <span>Page by
                    @if ($credit['url'])
                        <a href="{{ $credit['url'] }}" rel="noopener noreferrer nofollow" @if ($preview) target="_blank" @endif class="underline underline-offset-4">{{ $credit['name'] }}</a>
                    @else
                        {{ $credit['name'] }}
                    @endif
                </span>
            </footer>
        @endif
    </main>
</body>
</html>
