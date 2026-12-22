<?php

namespace Tests\Feature\LinkBio;

use App\Actions\LinkBio\CreateProfile;
use App\Actions\LinkBio\EditLinks;
use App\Actions\LinkBio\PublishProfile;
use App\Enums\Role;
use App\Models\Profile;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

abstract class LinkBioTestCase extends TestCase
{
    use RefreshDatabase;

    protected Workspace $workspace;

    protected User $manager;

    protected User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = Workspace::factory()->create(['slug' => 'studio']);
        $this->manager = $this->workspace->owner;
        $this->member = $this->memberOf($this->workspace, Role::Member);
    }

    /** A profile with the given links (label => destination), optionally published. */
    protected function profile(string $handle = 'mira', array $links = [], bool $publish = false, ?Workspace $workspace = null): Profile
    {
        $workspace ??= $this->workspace;
        $owner = $workspace->owner;
        $profile = app(CreateProfile::class)->handle($owner, $workspace, ['handle' => $handle, 'display_name' => ucfirst($handle)]);
        foreach ($links as $label => $destination) {
            app(EditLinks::class)->add($owner, $profile, ['label' => $label, 'destination' => $destination]);
        }
        if ($publish) {
            app(PublishProfile::class)->handle($owner, $profile);
        }

        return $profile->refresh();
    }

    protected function keyOf(Profile $profile, string $label): string
    {
        return $profile->links()->where('label', $label)->value('stable_key');
    }

    protected function route(string $name, Profile $profile, array $extra = []): string
    {
        return route($name, array_merge([$profile->workspace->slug, $profile->id], $extra));
    }
}
