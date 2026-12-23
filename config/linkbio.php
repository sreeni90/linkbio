<?php

return [

    // Links (including social links) a single profile may hold.
    'max_links' => (int) env('LINKBIO_MAX_LINKS', 50),

    // Profiles a single workspace may hold.
    'max_profiles' => (int) env('LINKBIO_MAX_PROFILES', 25),

    // Analytics ranges a member may request, in days.
    'stats_ranges' => [7, 30],

    // Avatars are re-encoded as square PNGs of this size.
    'avatar' => [
        'size' => 400,
        'max_kilobytes' => 4096,
    ],

    // Handles that would collide with application paths or mislead visitors.
    'reserved_handles' => [
        'about', 'account', 'admin', 'administrator', 'api', 'app', 'assets', 'billing', 'build', 'contact',
        'dashboard', 'help', 'home', 'install', 'login', 'logout', 'me', 'official', 'operator', 'p',
        'privacy', 'profile', 'register', 'root', 'security', 'settings', 'signup', 'staff', 'static',
        'storage', 'support', 'system', 'terms', 'up', 'w', 'www',
    ],

    /*
    | Audited appearance presets. Creators pick one and may adjust the four
    | colours, which are checked for contrast. Raw CSS is never accepted.
    */
    'themes' => [
        'paper' => ['label' => 'Paper', 'background' => '#fafaf9', 'text' => '#1c1917', 'button' => '#1c1917', 'button_text' => '#fafaf9'],
        'midnight' => ['label' => 'Midnight', 'background' => '#0f172a', 'text' => '#f1f5f9', 'button' => '#f1f5f9', 'button_text' => '#0f172a'],
        'forest' => ['label' => 'Forest', 'background' => '#ecfdf5', 'text' => '#064e3b', 'button' => '#065f46', 'button_text' => '#ffffff'],
        'sunrise' => ['label' => 'Sunrise', 'background' => '#fff7ed', 'text' => '#431407', 'button' => '#c2410c', 'button_text' => '#ffffff'],
        'ocean' => ['label' => 'Ocean', 'background' => '#eff6ff', 'text' => '#172554', 'button' => '#1d4ed8', 'button_text' => '#ffffff'],
    ],

    // Minimum WCAG contrast ratio for text and buttons (AA for normal text).
    'min_contrast' => 4.5,

    'domains' => [
        // Custom domains a single workspace may hold (one per profile).
        'max_per_workspace' => (int) env('LINKBIO_MAX_DOMAINS', 25),
        // The address a custom domain's CNAME (or A record) should point at.
        // Shown on the Domain screen. Defaults to the host in APP_URL.
        'target' => env('LINKBIO_DOMAIN_TARGET'),
    ],

];
