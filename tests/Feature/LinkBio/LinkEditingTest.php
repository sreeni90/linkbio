<?php

namespace Tests\Feature\LinkBio;

use App\Enums\Role;
use App\Livewire\Profiles\Links;
use App\Models\Link;
use App\Models\Workspace;
use App\Support\LinkBio\Destination;
use Livewire\Livewire;

/** A01-02, A01-T03 and A01-T04: the ordered link list, edited only through its own profile. */
class LinkEditingTest extends LinkBioTestCase
{
    public function test_a_member_adds_edits_hides_and_removes_links_in_the_draft(): void
    {
        $profile = $this->profile('mira');
        $this->actingAs($this->member);

        $component = Livewire::test(Links::class, ['workspaceId' => $this->workspace->id, 'profileId' => $profile->id])
            ->set('label', 'Portfolio')->set('destination', 'https://mira.example/work')->call('add')->assertHasNoErrors()
            ->set('label', 'Instagram')->set('destination', 'https://instagram.example/mira')->set('kind', 'social')->call('add')->assertHasNoErrors();

        $portfolio = $this->keyOf($profile, 'Portfolio');
        $component->call('startEdit', $portfolio)
            ->set('editLabel', 'Portfolio 2026')->set('editDestination', 'https://mira.example/2026')->call('saveEdit')->assertHasNoErrors()
            ->call('toggle', $portfolio);

        $link = Link::query()->where('stable_key', $portfolio)->firstOrFail();
        $this->assertSame('Portfolio 2026', $link->label);
        $this->assertSame('https://mira.example/2026', $link->destination);
        $this->assertFalse($link->enabled);
        $this->assertSame('social', $profile->links()->where('label', 'Instagram')->value('kind'));

        $component->call('remove', $portfolio);
        $this->assertModelMissing($link);
        $this->assertSame([0], $profile->links()->pluck('position')->all());
        $this->assertGreaterThan(1, $profile->refresh()->draft_revision);
    }

    public function test_a01_t04_moving_the_last_entry_up_by_keyboard_survives_refresh_and_publication(): void
    {
        $profile = $this->profile('mira', ['Portfolio' => 'https://a.example', 'Prints' => 'https://b.example', 'Booking' => 'https://c.example']);
        $booking = $this->keyOf($profile, 'Booking');

        // The Up button is a real <button>, so Enter or Space triggers it from the keyboard.
        $this->actingAs($this->member);
        Livewire::test(Links::class, ['workspaceId' => $this->workspace->id, 'profileId' => $profile->id])
            ->assertSeeHtml('aria-label="Move Booking up"')
            ->call('moveUp', $booking)
            ->call('moveUp', $booking);

        // A fresh component (a page refresh) reads the saved order.
        Livewire::test(Links::class, ['workspaceId' => $this->workspace->id, 'profileId' => $profile->id])
            ->assertSeeInOrder(['Booking', 'Portfolio', 'Prints']);
        $this->assertSame(['Booking', 'Portfolio', 'Prints'], $profile->links()->pluck('label')->all());

        $this->actingAs($this->manager)->post($this->route('profiles.publish', $profile))->assertStatus(303);
        $this->get(route('public.profile', 'mira'))->assertOk()->assertSeeInOrder(['Booking', 'Portfolio', 'Prints']);
    }

    public function test_drag_and_drop_saves_the_new_position(): void
    {
        $profile = $this->profile('mira', ['One' => 'https://a.example', 'Two' => 'https://b.example', 'Three' => 'https://c.example']);

        $this->actingAs($this->member);
        Livewire::test(Links::class, ['workspaceId' => $this->workspace->id, 'profileId' => $profile->id])
            ->call('sort', $this->keyOf($profile, 'One'), 2);

        $this->assertSame(['Two', 'Three', 'One'], $profile->links()->pluck('label')->all());
        $this->assertSame([0, 1, 2], $profile->links()->pluck('position')->all());
    }

    public function test_a01_t03_a_script_url_and_a_foreign_link_key_both_fail_and_existing_links_stay(): void
    {
        $profile = $this->profile('mira', ['Portfolio' => 'https://mira.example']);
        $foreign = $this->profile('nora', ['Shop' => 'https://nora.example']);
        $before = $profile->links()->get(['stable_key', 'label', 'destination', 'position', 'enabled'])->toArray();
        $foreignBefore = $foreign->links()->get(['stable_key', 'label', 'destination'])->toArray();
        $this->actingAs($this->member);

        // Script URL through the editor.
        Livewire::test(Links::class, ['workspaceId' => $this->workspace->id, 'profileId' => $profile->id])
            ->set('label', 'Bad')->set('destination', 'javascript:alert(document.cookie)')->call('add')
            ->assertHasErrors('destination')
            ->call('startEdit', $this->keyOf($profile, 'Portfolio'))
            ->set('editDestination', 'javascript:alert(1)')->call('saveEdit')->assertHasErrors('editDestination');

        // Script URL through the ordered PUT.
        $this->putJson($this->route('profiles.links', $profile), ['links' => [
            ['key' => $this->keyOf($profile, 'Portfolio'), 'label' => 'Portfolio', 'destination' => 'javascript:alert(1)'],
        ]])->assertStatus(422)->assertJsonValidationErrors('links.0.destination');

        // A key that belongs to another profile (even in the same workspace).
        $this->putJson($this->route('profiles.links', $profile), ['links' => [
            ['key' => $this->keyOf($profile, 'Portfolio'), 'label' => 'Portfolio', 'destination' => 'https://mira.example'],
            ['key' => $this->keyOf($foreign, 'Shop'), 'label' => 'Stolen', 'destination' => 'https://evil.example'],
        ]])->assertStatus(422)->assertJsonValidationErrors('links.1.key');

        Livewire::test(Links::class, ['workspaceId' => $this->workspace->id, 'profileId' => $profile->id])
            ->call('toggle', $this->keyOf($foreign, 'Shop'))->assertHasErrors('links');

        $this->assertSame($before, $profile->links()->get(['stable_key', 'label', 'destination', 'position', 'enabled'])->toArray());
        $this->assertSame($foreignBefore, $foreign->links()->get(['stable_key', 'label', 'destination'])->toArray());
    }

    public function test_the_ordered_put_replaces_the_list_in_one_step(): void
    {
        $profile = $this->profile('mira', ['A' => 'https://a.example', 'B' => 'https://b.example', 'C' => 'https://c.example']);
        $a = $this->keyOf($profile, 'A');
        $c = $this->keyOf($profile, 'C');

        $this->actingAs($this->member)->putJson($this->route('profiles.links', $profile), ['links' => [
            ['key' => $c, 'label' => 'C', 'destination' => 'https://c.example', 'enabled' => false],
            ['label' => 'New', 'destination' => 'https://new.example', 'kind' => 'social'],
            ['key' => $a, 'label' => 'A renamed', 'destination' => 'https://a.example/x'],
        ]])->assertOk()->assertJsonPath('links.0.key', $c)->assertJsonPath('links.2.label', 'A renamed');

        $this->assertSame(['C', 'New', 'A renamed'], $profile->links()->pluck('label')->all());
        $this->assertFalse($profile->links()->where('stable_key', $c)->value('enabled'));
        $this->assertSame($a, $profile->links()->where('label', 'A renamed')->value('stable_key'));
        $this->assertSame(3, $profile->links()->count());
    }

    public function test_unsafe_destinations_are_refused(): void
    {
        foreach ([
            'javascript:alert(1)', 'JAVASCRIPT:alert(1)', 'data:text/html,<script>alert(1)</script>', 'vbscript:x', 'file:///etc/passwd',
            'ftp://example.com', '//example.com', 'example.com', 'https://user:pass@example.com', 'https://user@example.com',
            "https://example.com/\x00", "https://exa\nmple.com", 'https://example.com/a b', 'https:\\\\example.com', "https://example.com/\u{202E}",
            'http://', 'https://-bad-.example', 'https://'.str_repeat('a', 2050).'.com', 'https://example.com@evil.example',
        ] as $bad) {
            $this->assertNotNull(Destination::error($bad), "Accepted: $bad");
        }
        foreach (['https://example.com', 'http://example.com/path?q=1#x', 'https://sub.example.co.uk:8443/a', 'https://münchen.example/', 'https://[2001:db8::1]/'] as $good) {
            $this->assertNull(Destination::error($good), "Refused: $good");
        }
    }

    public function test_a_profile_holds_at_most_the_configured_number_of_links(): void
    {
        config(['linkbio.max_links' => 2]);
        $profile = $this->profile('mira', ['A' => 'https://a.example', 'B' => 'https://b.example']);

        $this->actingAs($this->member);
        Livewire::test(Links::class, ['workspaceId' => $this->workspace->id, 'profileId' => $profile->id])
            ->set('label', 'C')->set('destination', 'https://c.example')->call('add')->assertHasErrors('label');
        $this->putJson($this->route('profiles.links', $profile), ['links' => array_fill(0, 3, ['label' => 'X', 'destination' => 'https://x.example'])])
            ->assertStatus(422);
        $this->assertSame(2, $profile->links()->count());
    }

    public function test_the_default_limit_is_fifty(): void
    {
        $this->assertSame(50, config('linkbio.max_links'));
    }

    public function test_a_member_removed_with_the_editor_open_loses_access_on_the_next_click(): void
    {
        $profile = $this->profile('mira', ['A' => 'https://a.example']);
        $this->actingAs($this->member);
        $component = Livewire::test(Links::class, ['workspaceId' => $this->workspace->id, 'profileId' => $profile->id]);

        $this->workspace->memberships()->where('user_id', $this->member->id)->update(['revoked_at' => now()]);

        $component->call('toggle', $this->keyOf($profile, 'A'))->assertNotFound();
        $this->assertTrue($profile->links()->value('enabled'));
    }

    public function test_the_editor_cannot_be_mounted_for_another_workspaces_profile(): void
    {
        $other = Workspace::factory()->create();
        $theirs = $this->profile('nora', ['A' => 'https://a.example'], workspace: $other);
        $this->memberOf($other, Role::Member, ['email' => 'x@example.org']);

        $this->actingAs($this->member);
        Livewire::test(Links::class, ['workspaceId' => $this->workspace->id, 'profileId' => $theirs->id])->assertNotFound();
        $this->putJson(route('profiles.links', ['studio', $theirs->id]), ['links' => []])->assertNotFound();
        $this->putJson(route('profiles.links', [$other->slug, $theirs->id]), ['links' => []])->assertNotFound();
        $this->assertSame(1, $theirs->links()->count());
    }
}
