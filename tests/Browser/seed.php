<?php

// Demo data with long labels for the browser pass (tests/Browser/run.mjs).
// Run after `starter:install`: php tests/Browser/seed.php
// Uses the app's own actions, so the same rules apply as in the editor.

use App\Actions\LinkBio\CreateProfile;
use App\Actions\LinkBio\EditLinks;
use App\Actions\LinkBio\PublishProfile;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$owner = User::query()->where('email', 'owner@example.org')->firstOrFail();
$workspace = $owner->workspaces()->firstOrFail();

$profile = app(CreateProfile::class)->handle($owner, $workspace, [
    'handle' => 'northern-gardeners',
    'display_name' => 'Northern Hemisphere Gardening Cooperative and Community Seed Library',
]);
foreach ([
    ['Seed swap calendar for every allotment, orchard and balcony grower in the region', 'https://example.org/calendar/seed-swaps-and-plant-exchanges-for-the-whole-season'],
    ['Volunteer sign-up', 'https://example.org/volunteer'],
    ['Instagram', 'https://example.org/instagram'],
] as [$label, $destination]) {
    app(EditLinks::class)->add($owner, $profile, ['label' => $label, 'destination' => $destination]);
}
app(PublishProfile::class)->handle($owner, $profile->fresh());

app(CreateProfile::class)->handle($owner, $workspace, [
    'handle' => 'draft-page',
    'display_name' => 'A draft profile that has not been published yet',
]);

echo "Seeded 2 profiles.\n";
