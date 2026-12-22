<?php

namespace Tests\Feature\LinkBio;

use App\Actions\LinkBio\EditLinks;
use App\Models\Link;
use App\Models\Profile;
use App\Models\ProfileVersion;
use Livewire\Features\SupportAutoInjectedAssets\SupportAutoInjectedAssets;
use LogicException;

/** A01-03, A01-T02 and A01-T05: drafts stay private; visitors only reach the published snapshot. */
class PublishingTest extends LinkBioTestCase
{
    public function test_only_managers_publish_and_unpublish(): void
    {
        $profile = $this->profile('mira', ['Portfolio' => 'https://mira.example']);

        $this->actingAs($this->member)->post($this->route('profiles.publish', $profile))->assertForbidden();
        $this->get(route('public.profile', 'mira'))->assertNotFound();

        $this->actingAs($this->manager)->post($this->route('profiles.publish', $profile))->assertStatus(303);
        $this->assertTrue($profile->refresh()->isPublished());
        $this->assertSame(1, $profile->versions()->count());

        $this->actingAs($this->member)->post($this->route('profiles.unpublish', $profile))->assertForbidden();
        $this->assertTrue($profile->refresh()->isPublished());
    }

    public function test_draft_edits_stay_private_on_phone_and_desktop(): void
    {
        $profile = $this->profile('mira', ['Portfolio' => 'https://mira.example'], publish: true);
        $this->actingAs($this->member)->put($this->route('profiles.details', $profile), ['display_name' => 'Secret new name', 'bio' => 'Draft bio']);
        app(EditLinks::class)->add($this->member, $profile, ['label' => 'Unreleased', 'destination' => 'https://draft.example']);
        $this->app['auth']->forgetGuards();

        $agents = [
            'phone' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148',
            'desktop' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/131.0 Safari/537.36',
        ];
        foreach ($agents as $agent) {
            $this->withHeader('User-Agent', $agent)->get(route('public.profile', 'mira'))->assertOk()
                ->assertSee('Mira')->assertSee('Portfolio')
                ->assertDontSee('Secret new name')->assertDontSee('Unreleased')->assertDontSee('draft.example');
        }

        $this->actingAs($this->member)->get($this->route('profiles.preview', $profile))->assertOk()
            ->assertSee('Secret new name')->assertSee('Unreleased')->assertSee('noindex', false);
        $this->get($this->route('profiles.edit', $profile))->assertSee('Live, with unpublished changes');
    }

    public function test_a01_t02_changing_a_url_without_publishing_keeps_the_prior_destination(): void
    {
        $profile = $this->profile('mira', ['Booking' => 'https://old.example/book'], publish: true);
        $key = $this->keyOf($profile, 'Booking');

        app(EditLinks::class)->update($this->member, $profile, $key, ['label' => 'Booking', 'destination' => 'https://new.example/book']);

        $this->get(route('public.go', ['mira', $key]))->assertRedirect('https://old.example/book');
        // Query-string overrides are ignored.
        $this->get(route('public.go', ['mira', $key, 'to' => 'https://evil.example', 'destination' => 'https://evil.example']))
            ->assertRedirect('https://old.example/book');

        $this->actingAs($this->manager)->post($this->route('profiles.publish', $profile));
        $this->app['auth']->forgetGuards();
        $this->get(route('public.go', ['mira', $key]))->assertStatus(302)->assertRedirect('https://new.example/book');
    }

    public function test_a01_t05_unpublishing_hides_the_page_and_saved_click_links(): void
    {
        $profile = $this->profile('mira', ['Booking' => 'https://mira.example/book'], publish: true);
        $saved = route('public.go', ['mira', $this->keyOf($profile, 'Booking')]);
        $this->get($saved)->assertStatus(302);

        $this->actingAs($this->manager)->post($this->route('profiles.unpublish', $profile))->assertStatus(303);
        $this->app['auth']->forgetGuards();

        $this->get(route('public.profile', 'mira'))->assertNotFound();
        $this->get($saved)->assertNotFound();
        $this->assertSame(Profile::UNPUBLISHED, $profile->refresh()->status);
        // The handle stays with the profile.
        $this->assertTrue(Profile::query()->where('handle', 'mira')->exists());

        $this->actingAs($this->manager)->post($this->route('profiles.publish', $profile));
        $this->app['auth']->forgetGuards();
        $this->get($saved)->assertStatus(302);
        $this->assertSame(2, $profile->versions()->count());
    }

    public function test_hidden_and_removed_links_do_not_resolve(): void
    {
        $profile = $this->profile('mira', ['Shown' => 'https://a.example', 'Hidden' => 'https://b.example']);
        $hidden = $this->keyOf($profile, 'Hidden');
        app(EditLinks::class)->toggle($this->manager, $profile, $hidden);
        $this->actingAs($this->manager)->post($this->route('profiles.publish', $profile));
        $this->app['auth']->forgetGuards();

        $this->get(route('public.profile', 'mira'))->assertSee('Shown')->assertDontSee('Hidden');
        $this->get(route('public.go', ['mira', $hidden]))->assertNotFound();
        $this->get(route('public.go', ['mira', 'nokey123']))->assertNotFound();
        $this->get(route('public.go', ['nobody', 'nokey123']))->assertNotFound();
    }

    public function test_publishing_rechecks_every_visible_link(): void
    {
        $profile = $this->profile('mira', ['Good' => 'https://a.example', 'Old' => 'https://b.example']);
        // A value saved before a rule change, written straight to the table.
        Link::query()->where('label', 'Old')->update(['destination' => 'javascript:alert(1)']);

        $this->actingAs($this->manager)->post($this->route('profiles.publish', $profile))->assertSessionHasErrors('publish');
        $this->assertFalse($profile->refresh()->isPublished());
        $this->assertSame(0, $profile->versions()->count());
    }

    public function test_a_tampered_snapshot_still_cannot_redirect_to_an_unsafe_scheme(): void
    {
        $profile = $this->profile('mira', ['Good' => 'https://a.example'], publish: true);
        $key = $this->keyOf($profile, 'Good');
        $version = $profile->publishedVersion;
        $json = str_replace('https://a.example', 'javascript:alert(1)', $version->snapshot_json);
        ProfileVersion::query()->whereKey($version->id)->toBase()->update(['snapshot_json' => $json]);

        $this->get(route('public.go', ['mira', $key]))->assertNotFound();
    }

    public function test_versions_are_immutable_and_numbered(): void
    {
        $profile = $this->profile('mira', ['A' => 'https://a.example'], publish: true);
        $this->actingAs($this->manager)->post($this->route('profiles.publish', $profile));
        $this->assertSame([1, 2], $profile->versions()->orderBy('version')->pluck('version')->all());

        $this->expectException(LogicException::class);
        $profile->versions()->first()->update(['snapshot_json' => '{}']);
    }

    public function test_the_public_page_has_a_strict_policy_and_no_scripts(): void
    {
        $this->profile('mira', ['A' => 'https://a.example'], publish: true);
        // Earlier Livewire renders in this PHP process would otherwise mark the request as having a component.
        SupportAutoInjectedAssets::$hasRenderedAComponentThisRequest = false;

        $response = $this->get(route('public.profile', 'mira'))->assertOk();
        $this->assertStringContainsString("default-src 'none'", $response->headers->get('Content-Security-Policy'));
        $this->assertStringNotContainsString('<script', $response->getContent());
        $response->assertSee('rel="canonical"', false);
    }

    public function test_handles_are_matched_case_insensitively(): void
    {
        $this->profile('mira', ['A' => 'https://a.example'], publish: true);
        $this->get('/p/Mira')->assertOk();
    }
}
