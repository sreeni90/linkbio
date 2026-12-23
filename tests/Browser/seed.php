<?php

// Demo data with long labels for the browser pass (tests/Browser/run.mjs).
// Run after `starter:install`: php tests/Browser/seed.php
// Uses the app's own actions, so the same rules apply as in the editor.

use App\Actions\LinkBio\CreateProfile;
use App\Actions\LinkBio\Domains\AddProfileDomain;
use App\Actions\LinkBio\EditLinks;
use App\Actions\LinkBio\PublishProfile;
use App\Actions\LinkBio\UpdateBranding;
use App\Actions\LinkBio\UpdateProfile;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\UploadedFile;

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
// Timed links: one waiting to start, one live with an end time.
$timezone = $workspace->timezone ?: 'UTC';
app(EditLinks::class)->add($owner, $profile, [
    'label' => 'Spring plant fair tickets (on sale next week)', 'destination' => 'https://example.org/fair',
    'starts_at' => now($timezone)->addWeek()->format('Y-m-d\TH:i'),
]);
app(EditLinks::class)->add($owner, $profile, [
    'label' => 'Winter workshop sign-up', 'destination' => 'https://example.org/workshop',
    'ends_at' => now($timezone)->addDays(10)->format('Y-m-d\TH:i'),
]);

// Agency branding with a generated logo, and the credit on the page.
app(UpdateBranding::class)->details($owner, $workspace, [
    'agency_name' => 'Evergreen Digital Agency for Community Organisations', 'website' => 'https://example.org/agency', 'accent_color' => '#166534',
]);
$logo = imagecreatetruecolor(240, 60);
imagefill($logo, 0, 0, imagecolorallocate($logo, 22, 101, 52));
imagestring($logo, 5, 12, 22, 'EVERGREEN', imagecolorallocate($logo, 255, 255, 255));
$file = tempnam(sys_get_temp_dir(), 'logo');
imagepng($logo, $file);
app(UpdateBranding::class)->logo($owner, $workspace, new UploadedFile($file, 'logo.png', 'image/png', null, true));
app(UpdateProfile::class)->appearance($owner, $profile->fresh(), ['theme_key' => 'forest', 'colors' => [], 'agency_credit' => true]);

app(PublishProfile::class)->handle($owner, $profile->fresh());

// A verified custom domain for the first profile (DNS is not asked here).
$domain = app(AddProfileDomain::class)->handle($owner, $profile->fresh(), 'links.northern-gardeners.example');
$domain->forceFill(['verified_hostname' => $domain->hostname, 'verified_at' => now(), 'last_checked_at' => now()])->save();

app(CreateProfile::class)->handle($owner, $workspace, [
    'handle' => 'draft-page',
    'display_name' => 'A draft profile that has not been published yet',
]);

// A third profile whose domain still waits for its DNS record.
$fair = app(CreateProfile::class)->handle($owner, $workspace, [
    'handle' => 'spring-fair',
    'display_name' => 'Spring Plant Fair',
]);
app(AddProfileDomain::class)->handle($owner, $fair, 'fair.northern-hemisphere-community-gardening-cooperative.example');

echo "Seeded 3 profiles, agency branding and 2 custom domains.\n";
