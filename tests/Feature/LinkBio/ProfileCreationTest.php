<?php

namespace Tests\Feature\LinkBio;

use App\Actions\LinkBio\DeleteProfile;
use App\Enums\Role;
use App\Models\Profile;
use App\Models\RetiredHandle;
use App\Models\Workspace;
use Illuminate\Database\UniqueConstraintViolationException;

/** A01-01 and A01-T01: handles are unique, owned by a workspace and never recycled silently. */
class ProfileCreationTest extends LinkBioTestCase
{
    public function test_a_member_reserves_a_handle_and_gets_a_draft(): void
    {
        $this->actingAs($this->member)
            ->post(route('profiles.store', 'studio'), ['handle' => 'mira', 'display_name' => 'Mira Photo'])
            ->assertStatus(303);

        $profile = Profile::query()->where('handle', 'mira')->firstOrFail();
        $this->assertSame($this->workspace->id, $profile->workspace_id);
        $this->assertSame(Profile::DRAFT, $profile->status);
        $this->assertNull($profile->published_version_id);
        $this->get(route('public.profile', 'mira'))->assertNotFound();
    }

    public function test_a01_t01_reserving_mira_after_mira_exists_fails_without_changing_the_first(): void
    {
        $first = $this->profile('mira');
        $before = $first->only(['workspace_id', 'display_name', 'draft_revision', 'updated_at']);
        $other = Workspace::factory()->create();

        $this->actingAs($other->owner)
            ->from(route('profiles.index', $other->slug))
            ->post(route('profiles.store', $other->slug), ['handle' => 'Mira', 'display_name' => 'Someone else'])
            ->assertRedirect(route('profiles.index', $other->slug))
            ->assertSessionHasErrors(['handle' => 'The handle "mira" is taken. Try "mira-2".']);

        $this->assertSame(1, Profile::query()->where('handle', 'mira')->count());
        $this->assertEquals($before, $first->refresh()->only(['workspace_id', 'display_name', 'draft_revision', 'updated_at']));
        $this->assertSame(0, $other->profiles()->count());
    }

    public function test_the_database_refuses_a_duplicate_handle_even_without_the_check(): void
    {
        $this->profile('mira');

        $this->expectException(UniqueConstraintViolationException::class);
        Profile::query()->create(['workspace_id' => $this->workspace->id, 'handle' => 'mira', 'display_name' => 'Race', 'status' => 'draft']);
    }

    public function test_handle_format_and_reserved_words_are_enforced(): void
    {
        $this->actingAs($this->member);
        foreach (['ab', str_repeat('a', 31), '-mira', 'mira-', 'mi--ra', 'mi_ra', 'mirä', 'admin', 'login'] as $handle) {
            $this->post(route('profiles.store', 'studio'), ['handle' => $handle, 'display_name' => 'X'])
                ->assertSessionHasErrors('handle');
        }
        $this->assertSame(0, Profile::query()->count());

        $this->post(route('profiles.store', 'studio'), ['handle' => '  Mira-Studio-2 ', 'display_name' => 'X'])->assertSessionHasNoErrors();
        $this->assertTrue(Profile::query()->where('handle', 'mira-studio-2')->exists());
    }

    public function test_hidden_fields_cannot_set_the_workspace_status_or_version(): void
    {
        $other = Workspace::factory()->create();

        $this->actingAs($this->member)->post(route('profiles.store', 'studio'), [
            'handle' => 'mira', 'display_name' => 'Mira',
            'workspace_id' => $other->id, 'status' => 'published', 'published_version_id' => 99,
        ])->assertStatus(303);

        $profile = Profile::query()->where('handle', 'mira')->firstOrFail();
        $this->assertSame($this->workspace->id, $profile->workspace_id);
        $this->assertSame(Profile::DRAFT, $profile->status);
        $this->assertNull($profile->published_version_id);
    }

    public function test_non_members_cannot_create_or_see_profiles(): void
    {
        $outsider = Workspace::factory()->create()->owner;

        $this->actingAs($outsider)->post(route('profiles.store', 'studio'), ['handle' => 'mira', 'display_name' => 'X'])->assertNotFound();
        $this->actingAs($outsider)->get(route('profiles.index', 'studio'))->assertNotFound();
        $this->assertSame(0, Profile::query()->count());
    }

    public function test_deleted_handles_are_retired_not_recycled(): void
    {
        $profile = $this->profile('mira', ['Site' => 'https://example.com'], publish: true);

        $this->actingAs($this->member)->delete($this->route('profiles.destroy', $profile), ['confirm_handle' => 'mira'])->assertForbidden();
        $this->actingAs($this->manager)->delete($this->route('profiles.destroy', $profile), ['confirm_handle' => 'wrong'])->assertSessionHasErrors('confirm_handle');
        $this->actingAs($this->manager)->delete($this->route('profiles.destroy', $profile), ['confirm_handle' => 'mira'])->assertStatus(303);

        $this->assertModelMissing($profile);
        $this->assertTrue(RetiredHandle::query()->where('handle', 'mira')->exists());
        $this->get(route('public.profile', 'mira'))->assertNotFound();

        // Another workspace cannot take it.
        $other = Workspace::factory()->create();
        $this->actingAs($other->owner)->post(route('profiles.store', $other->slug), ['handle' => 'mira', 'display_name' => 'X'])
            ->assertSessionHasErrors('handle');

        // The same workspace must confirm the reuse.
        $this->actingAs($this->manager)->post(route('profiles.store', 'studio'), ['handle' => 'mira', 'display_name' => 'Mira again'])
            ->assertSessionHasErrors(['handle']);
        $this->actingAs($this->manager)->post(route('profiles.store', 'studio'), ['handle' => 'mira', 'display_name' => 'Mira again', 'reclaim' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Mira again', Profile::query()->where('handle', 'mira')->value('display_name'));
    }

    public function test_the_workspace_profile_limit_applies(): void
    {
        config(['linkbio.max_profiles' => 1]);
        $this->profile('mira');

        $this->actingAs($this->member)->post(route('profiles.store', 'studio'), ['handle' => 'second', 'display_name' => 'X'])
            ->assertSessionHasErrors('handle');
    }

    public function test_deleting_the_workspace_removes_profiles_but_keeps_handles_unavailable(): void
    {
        $profile = $this->profile('mira');
        app(DeleteProfile::class)->handle($this->manager, $profile);
        $this->workspace->delete();

        $this->assertSame(0, Profile::query()->count());
        $this->assertTrue(RetiredHandle::query()->where('handle', 'mira')->whereNull('workspace_id')->exists());
        $this->assertNotNull($this->memberOf(Workspace::factory()->create(), Role::Member));
    }
}
