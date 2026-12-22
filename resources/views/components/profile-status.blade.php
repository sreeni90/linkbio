@props(['profile'])
@php
    [$label, $classes] = match (true) {
        $profile->isPublished() && $profile->hasUnpublishedChanges() => ['Live, with unpublished changes', 'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-100'],
        $profile->isPublished() => ['Live', 'border-green-300 bg-green-50 text-green-900 dark:border-green-700 dark:bg-green-950 dark:text-green-100'],
        $profile->status === \App\Models\Profile::UNPUBLISHED => ['Unpublished', 'border-zinc-300 bg-zinc-100 text-zinc-800 dark:border-zinc-600 dark:bg-zinc-700 dark:text-zinc-100'],
        default => ['Draft', 'border-zinc-300 bg-zinc-100 text-zinc-800 dark:border-zinc-600 dark:bg-zinc-700 dark:text-zinc-100'],
    };
@endphp
<span {{ $attributes->merge(['class' => "inline-block rounded-full border px-3 py-1 text-sm font-medium $classes"]) }}>{{ $label }}</span>
