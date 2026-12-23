<?php

namespace Tests\Feature\LinkBio;

use App\Actions\LinkBio\EditLinks;
use App\Actions\LinkBio\PublishProfile;
use App\Livewire\Profiles\Links;
use App\Models\DailyMetric;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/** Timed links: shown only between a start and an end time, set in the workspace time zone. */
class TimedLinksTest extends LinkBioTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->workspace->forceFill(['timezone' => 'Asia/Kolkata'])->save();
        $this->travelTo(CarbonImmutable::parse('2027-01-10T06:30:00Z')); // 12:00 in Kolkata
    }

    public function test_a_member_schedules_a_link_in_the_workspace_time_zone(): void
    {
        $profile = $this->profile('mira', ['Portfolio' => 'https://example.com', 'Sale' => 'https://shop.example.com']);
        $key = $this->keyOf($profile, 'Sale');

        $this->actingAs($this->member);
        Livewire::test(Links::class, ['workspaceId' => $this->workspace->id, 'profileId' => $profile->id])
            ->call('startEdit', $key)
            ->set('editStartsAt', '2027-01-11T09:00')
            ->set('editEndsAt', '2027-01-12T09:00')
            ->call('saveEdit')
            ->assertHasNoErrors()
            ->assertSee('Scheduled: shows from 11 Jan 2027, 09:00 until 12 Jan 2027, 09:00 (Asia/Kolkata)');

        $link = $profile->links()->where('stable_key', $key)->sole();
        $this->assertSame('2027-01-11T03:30:00Z', $link->starts_at->toIso8601ZuluString());
        $this->assertSame('2027-01-12T03:30:00Z', $link->ends_at->toIso8601ZuluString());

        // Opening the form again shows the same local times.
        Livewire::test(Links::class, ['workspaceId' => $this->workspace->id, 'profileId' => $profile->id])
            ->call('startEdit', $key)
            ->assertSet('editStartsAt', '2027-01-11T09:00')
            ->assertSet('editEndsAt', '2027-01-12T09:00');
    }

    public function test_an_end_before_the_start_or_a_bad_time_is_refused_and_nothing_changes(): void
    {
        $profile = $this->profile('mira', ['Sale' => 'https://shop.example.com']);
        $key = $this->keyOf($profile, 'Sale');
        $revision = $profile->draft_revision;

        $this->actingAs($this->member);
        Livewire::test(Links::class, ['workspaceId' => $this->workspace->id, 'profileId' => $profile->id])
            ->call('startEdit', $key)
            ->set('editStartsAt', '2027-01-12T09:00')
            ->set('editEndsAt', '2027-01-11T09:00')
            ->call('saveEdit')
            ->assertHasErrors(['editEndsAt'])
            ->set('editStartsAt', '2027-02-31T09:00')
            ->set('editEndsAt', '')
            ->call('saveEdit')
            ->assertHasErrors(['editStartsAt']);

        $link = $profile->links()->sole();
        $this->assertNull($link->starts_at);
        $this->assertNull($link->ends_at);
        $this->assertSame($revision, $profile->refresh()->draft_revision);
    }

    public function test_visitors_see_a_published_timed_link_only_inside_its_window_without_republishing(): void
    {
        $profile = $this->profile('mira', ['Portfolio' => 'https://example.com', 'Sale' => 'https://shop.example.com']);
        $key = $this->keyOf($profile, 'Sale');
        app(EditLinks::class)->update($this->manager, $profile, $key, [
            'label' => 'Sale', 'destination' => 'https://shop.example.com',
            'starts_at' => '2027-01-11T09:00', 'ends_at' => '2027-01-12T09:00',
        ]);
        app(PublishProfile::class)->handle($this->manager, $profile);

        // Before the start: hidden on the page, and its click link is not found.
        $this->get('/p/mira')->assertOk()->assertSee('Portfolio')->assertDontSee('Sale');
        $this->get("/p/mira/go/$key")->assertNotFound();

        $this->travelTo(CarbonImmutable::parse('2027-01-11T03:30:00Z'));
        $this->get('/p/mira')->assertOk()->assertSee('Sale');
        $this->get("/p/mira/go/$key")->assertRedirect('https://shop.example.com');

        $this->travelTo(CarbonImmutable::parse('2027-01-12T03:30:00Z'));
        $this->get('/p/mira')->assertOk()->assertDontSee('Sale');
        $this->get("/p/mira/go/$key")->assertNotFound();

        // Only the one click inside the window was counted.
        $this->assertSame(1, (int) $profile->metrics()->where('event_type', DailyMetric::CLICK)->sum('count'));
    }

    public function test_changing_a_schedule_without_publishing_leaves_visitors_on_the_published_one(): void
    {
        $profile = $this->profile('mira', ['Sale' => 'https://shop.example.com'], publish: true);
        $key = $this->keyOf($profile, 'Sale');

        app(EditLinks::class)->update($this->member, $profile, $key, [
            'label' => 'Sale', 'destination' => 'https://shop.example.com', 'ends_at' => '2027-01-10T11:00',
        ]);

        $this->get('/p/mira')->assertSee('Sale');
        $this->get("/p/mira/go/$key")->assertRedirect('https://shop.example.com');
    }

    public function test_the_preview_shows_what_visitors_see_now_and_says_how_many_links_wait(): void
    {
        $profile = $this->profile('mira', ['Portfolio' => 'https://example.com', 'Sale' => 'https://shop.example.com']);
        app(EditLinks::class)->update($this->member, $profile, $this->keyOf($profile, 'Sale'), [
            'label' => 'Sale', 'destination' => 'https://shop.example.com', 'starts_at' => '2027-02-01T00:00',
        ]);

        $this->actingAs($this->member)->get($this->route('profiles.preview', $profile))->assertOk()
            ->assertSee('Portfolio')->assertDontSee('>Sale<', false)
            ->assertSee('1 link hidden right now by its schedule.');
    }

    public function test_the_links_api_reads_and_writes_schedules_and_keeps_them_when_left_out(): void
    {
        $profile = $this->profile('mira', ['Sale' => 'https://shop.example.com']);
        $key = $this->keyOf($profile, 'Sale');

        $this->actingAs($this->member)->putJson($this->route('profiles.links', $profile), ['links' => [
            ['key' => $key, 'label' => 'Sale', 'destination' => 'https://shop.example.com', 'starts_at' => '2027-01-11T09:00', 'ends_at' => '2027-01-11T10:00:00Z'],
            ['label' => 'New', 'destination' => 'https://new.example.com', 'ends_at' => ''],
        ]])->assertOk()
            ->assertJsonPath('links.0.starts_at', '2027-01-11T03:30:00Z')
            ->assertJsonPath('links.0.ends_at', '2027-01-11T10:00:00Z')
            ->assertJsonPath('links.1.ends_at', null);

        // An entry without the schedule fields keeps its schedule.
        $this->actingAs($this->member)->putJson($this->route('profiles.links', $profile), ['links' => [
            ['key' => $key, 'label' => 'Sale again', 'destination' => 'https://shop.example.com'],
        ]])->assertOk()->assertJsonPath('links.0.starts_at', '2027-01-11T03:30:00Z');

        // A bad time in one entry rejects the whole list.
        $this->actingAs($this->member)->putJson($this->route('profiles.links', $profile), ['links' => [
            ['key' => $key, 'label' => 'Sale', 'destination' => 'https://shop.example.com', 'starts_at' => 'tomorrow'],
        ]])->assertUnprocessable()->assertJsonValidationErrors('links.0.starts_at');
        $this->assertSame('Sale again', $profile->links()->sole()->label);
    }

    public function test_actions_refuse_an_empty_window(): void
    {
        $profile = $this->profile('mira');

        $this->expectException(ValidationException::class);
        app(EditLinks::class)->add($this->member, $profile, [
            'label' => 'Sale', 'destination' => 'https://shop.example.com',
            'starts_at' => '2027-01-11T09:00', 'ends_at' => '2027-01-11T09:00',
        ]);
    }
}
