<?php

namespace Tests\Feature\LinkBio;

use App\Actions\LinkBio\EditLinks;
use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Link;
use App\Models\Profile;
use App\Models\Workspace;

/** The shared release cases (S-T02, S-T03, S-T04, S-T08) applied to the LinkBio screens. */
class SharedChecksTest extends LinkBioTestCase
{
    public function test_s_t02_replayed_profile_requests_from_another_workspace_return_404_and_change_nothing(): void
    {
        $theirs = Workspace::factory()->create(['slug' => 'studio-2']);
        $profile = $this->profile('nora', ['Shop' => 'https://nora.example'], publish: true, workspace: $theirs);
        $key = $this->keyOf($profile, 'Shop');
        $before = [
            'profile' => $profile->refresh()->toArray(),
            'links' => $profile->links()->get()->toArray(),
            'versions' => $profile->versions()->count(),
            'logs' => ActivityLog::query()->where('workspace_id', $theirs->id)->count(),
        ];

        $this->actingAs($this->manager);
        foreach (['studio', 'studio-2'] as $ws) {
            $args = [$ws, $profile->id];
            $this->get(route('profiles.edit', $args))->assertNotFound();
            $this->get(route('profiles.preview', $args))->assertNotFound();
            $this->get(route('profiles.share', $args))->assertNotFound();
            $this->get(route('profiles.stats', $args))->assertNotFound();
            $this->get(route('profiles.avatar', $args))->assertNotFound();
            $this->get(route('profiles.qr', [...$args, 'png']))->assertNotFound();
            $this->put(route('profiles.details', $args), ['display_name' => 'Hijacked'])->assertNotFound();
            $this->put(route('profiles.appearance', $args), ['theme_key' => 'midnight'])->assertNotFound();
            $this->put(route('profiles.links', $args), ['links' => [['key' => $key, 'label' => 'X', 'destination' => 'https://evil.example']]])->assertNotFound();
            $this->post(route('profiles.publish', $args))->assertNotFound();
            $this->post(route('profiles.unpublish', $args))->assertNotFound();
            $this->delete(route('profiles.destroy', $args), ['confirm_handle' => 'nora'])->assertNotFound();
            $this->get(route('profiles.domain', $args))->assertNotFound();
            $this->post(route('profiles.domain.store', $args), ['hostname' => 'nora.attacker.example'])->assertNotFound();
            $this->post(route('profiles.domain.verify', $args))->assertNotFound();
            $this->delete(route('profiles.domain.destroy', $args), ['confirm_hostname' => 'x'])->assertNotFound();
        }
        $this->get(route('profiles.index', 'studio-2'))->assertNotFound();
        $this->put(route('branding.update', 'studio-2'), ['agency_name' => 'Hijacked'])->assertNotFound();
        $this->get(route('branding.logo', 'studio-2'))->assertNotFound();
        $this->assertDatabaseCount('profile_domains', 0);
        $this->assertDatabaseCount('workspace_brandings', 0);
        $this->post(route('profiles.store', 'studio-2'), ['handle' => 'sneaky', 'display_name' => 'X'])->assertNotFound();

        $this->assertEquals($before, [
            'profile' => $profile->refresh()->toArray(),
            'links' => $profile->links()->get()->toArray(),
            'versions' => $profile->versions()->count(),
            'logs' => ActivityLog::query()->where('workspace_id', $theirs->id)->count(),
        ]);
        $this->assertFalse(Profile::query()->where('handle', 'sneaky')->exists());
    }

    public function test_s_t03_a_removed_member_loses_the_editor_and_publishing_at_once(): void
    {
        $profile = $this->profile('mira', ['A' => 'https://a.example']);
        $manager = $this->memberOf($this->workspace, Role::Manager);
        $this->workspace->memberships()->where('user_id', $manager->id)->update(['revoked_at' => now()]);

        $this->actingAs($manager)->get($this->route('profiles.edit', $profile))->assertNotFound();
        $this->post($this->route('profiles.publish', $profile))->assertNotFound();
        $this->assertFalse($profile->refresh()->isPublished());
    }

    public function test_s_t04_hidden_fields_cannot_move_links_or_change_keys(): void
    {
        $profile = $this->profile('mira', ['A' => 'https://a.example']);
        $other = $this->profile('nora');
        $key = $this->keyOf($profile, 'A');

        $this->actingAs($this->member)->putJson($this->route('profiles.links', $profile), ['links' => [
            ['key' => $key, 'label' => 'A', 'destination' => 'https://a.example', 'profile_id' => $other->id, 'stable_key' => 'chosen', 'position' => 99, 'id' => 1],
        ]])->assertOk();

        $link = Link::query()->where('stable_key', $key)->firstOrFail();
        $this->assertSame($profile->id, $link->profile_id);
        $this->assertSame(0, $link->position);
        $this->assertSame(0, $other->links()->count());

        app(EditLinks::class)->add($this->member, $profile, ['label' => 'B', 'destination' => 'https://b.example', 'stable_key' => 'chosen', 'position' => 7]);
        $this->assertFalse(Link::query()->where('stable_key', 'chosen')->exists());
    }

    public function test_s_t08_linkbio_screens_are_labelled_and_handle_long_text(): void
    {
        $profile = $this->profile('mira', ['An extraordinarily long link label that keeps going and going for a while' => 'https://a.example/'.str_repeat('segment/', 30)], publish: true);
        $profile->forceFill(['display_name' => str_repeat('Long name ', 8), 'bio' => str_repeat('word ', 30)])->save();

        $this->actingAs($this->manager);
        foreach (['profiles.edit', 'profiles.share', 'profiles.stats', 'profiles.domain'] as $name) {
            $html = $this->get($this->route($name, $profile))->assertOk()->getContent();
            $this->assertLabelled($html, $name);
            $this->assertStringContainsString('aria-current="page"', $html);
        }
        $this->assertLabelled($this->get(route('profiles.index', 'studio'))->getContent(), 'profiles.index');
        $this->assertLabelled($this->get(route('branding.edit', 'studio'))->getContent(), 'branding.edit');

        $public = $this->get(route('public.profile', 'mira'))->assertOk()->getContent();
        $this->assertStringContainsString('name="viewport" content="width=device-width, initial-scale=1"', $public);
        $this->assertStringContainsString('break-words', $public);
        $this->assertStringContainsString('min-h-12', $public, 'link buttons have a large touch target');
    }

    private function assertLabelled(string $html, string $page): void
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML($html);
        $xpath = new \DOMXPath($dom);
        foreach ($xpath->query('//input[not(@type="hidden") and not(@type="submit")] | //select | //textarea') as $control) {
            $id = $control->getAttribute('id');
            $wrapped = $xpath->query('ancestor::label', $control)->length > 0;
            $labelled = $wrapped || ($id !== '' && $xpath->query("//label[@for='$id']")->length > 0) || $control->hasAttribute('aria-label');
            $this->assertTrue($labelled, "$page: control {$control->getAttribute('name')}{$control->getAttribute('wire:model')} has a label");
        }
        foreach ($xpath->query('//button') as $button) {
            $this->assertNotSame('', trim($button->textContent), "$page: buttons have visible text");
        }
        $this->assertStringContainsString('href="#main"', $html);
    }
}
