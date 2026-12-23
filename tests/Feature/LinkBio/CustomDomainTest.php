<?php

namespace Tests\Feature\LinkBio;

use App\Actions\LinkBio\Domains\AddProfileDomain;
use App\Actions\LinkBio\Domains\ModerateProfileDomain;
use App\Actions\LinkBio\Domains\RecheckProfileDomains;
use App\Actions\LinkBio\Domains\VerifyProfileDomain;
use App\Actions\LinkBio\EditLinks;
use App\Actions\LinkBio\PublishProfile;
use App\Actions\LinkBio\UnpublishProfile;
use App\Enums\Role;
use App\Models\DailyMetric;
use App\Models\Profile;
use App\Models\ProfileDomain;
use App\Models\User;
use App\Models\Workspace;
use App\Support\LinkBio\Dns\DnsResolver;
use App\Support\LinkBio\Dns\FakeDnsResolver;
use Illuminate\Http\Request;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;

/** Custom domains: DNS TXT ownership check, what a verified host serves, rechecks and operator suspension. */
class CustomDomainTest extends LinkBioTestCase
{
    private FakeDnsResolver $dns;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dns = new FakeDnsResolver;
        $this->app->instance(DnsResolver::class, $this->dns);
    }

    private function publishRecord(ProfileDomain $domain): void
    {
        $this->dns->set($domain->recordName(), ['v=spf1 -all', '"'.$domain->recordValue().'"']);
    }

    private function verifiedDomain(Profile $profile, string $host = 'links.mira.example'): ProfileDomain
    {
        $domain = app(AddProfileDomain::class)->handle($profile->workspace->owner, $profile, $host);
        $this->publishRecord($domain);

        return app(VerifyProfileDomain::class)->handle($profile->workspace->owner, $domain);
    }

    /**
     * A request on a custom host. Afterwards the URL generator is pointed back
     * at the site's own address, so relative paths and route() in the next
     * step do not silently stay on the custom host.
     */
    private function onHost(string $path, string $host = 'links.mira.example', string $method = 'get'): TestResponse
    {
        $response = $this->{$method}('http://'.$host.$path);
        $this->app['url']->setRequest(Request::create(config('app.url')));

        return $response;
    }

    private function operator(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_operator' => true])->save();

        return $user;
    }

    public function test_a_manager_adds_a_domain_and_sees_the_txt_record_to_publish(): void
    {
        $profile = $this->profile('mira');

        $this->actingAs($this->manager)->post($this->route('profiles.domain.store', $profile), ['hostname' => ' https://Links.Mira.Example/ '])
            ->assertRedirect($this->route('profiles.domain', $profile));

        $domain = ProfileDomain::query()->sole();
        $this->assertSame('links.mira.example', $domain->hostname);
        $this->assertSame($profile->id, $domain->profile_id);
        $this->assertFalse($domain->isVerified());

        $this->actingAs($this->manager)->get($this->route('profiles.domain', $profile))->assertOk()
            ->assertSee('_linkbio-challenge.links.mira.example')
            ->assertSee('linkbio-verification='.$domain->verification_token)
            ->assertSee('Waiting for DNS');
    }

    public function test_members_cannot_see_or_manage_domains(): void
    {
        $profile = $this->profile('mira');

        $this->actingAs($this->member)->get($this->route('profiles.edit', $profile))->assertOk()->assertDontSee('>Domain<', false);
        $this->actingAs($this->member)->get($this->route('profiles.domain', $profile))->assertForbidden();
        $this->actingAs($this->member)->post($this->route('profiles.domain.store', $profile), ['hostname' => 'links.mira.example'])->assertForbidden();
        $this->assertDatabaseCount('profile_domains', 0);
    }

    public function test_bad_hostnames_are_refused(): void
    {
        $profile = $this->profile('mira');

        foreach (['', 'localhost', 'links.mira.example/path', 'links.mira.example:8080', '192.168.1.10', 'user@links.mira.example', 'bad_host.example', '-x.example', 'example'] as $bad) {
            $this->actingAs($this->manager)->post($this->route('profiles.domain.store', $profile), ['hostname' => $bad])->assertSessionHasErrors('hostname');
        }
        $this->assertDatabaseCount('profile_domains', 0);
    }

    public function test_the_sites_own_host_and_a_second_domain_for_the_same_profile_are_refused(): void
    {
        config(['app.url' => 'https://bio.example.org']);
        $profile = $this->profile('mira');

        $this->actingAs($this->manager)->post($this->route('profiles.domain.store', $profile), ['hostname' => 'bio.example.org'])->assertSessionHasErrors('hostname');

        app(AddProfileDomain::class)->handle($this->manager, $profile, 'links.mira.example');
        $this->actingAs($this->manager)->post($this->route('profiles.domain.store', $profile), ['hostname' => 'other.mira.example'])
            ->assertSessionHasErrors(['hostname' => 'This profile already has a domain. Remove it first.']);
    }

    public function test_verification_needs_the_exact_txt_record(): void
    {
        $profile = $this->profile('mira');
        $domain = app(AddProfileDomain::class)->handle($this->manager, $profile, 'links.mira.example');

        $this->actingAs($this->manager)->post($this->route('profiles.domain.verify', $profile))->assertSessionHasErrors('verify');
        $this->dns->set($domain->recordName(), ['linkbio-verification=wrong']);
        $this->actingAs($this->manager)->post($this->route('profiles.domain.verify', $profile))->assertSessionHasErrors('verify');
        $this->dns->set($domain->recordName(), null); // lookup failed
        $this->actingAs($this->manager)->post($this->route('profiles.domain.verify', $profile))
            ->assertSessionHasErrors(['verify' => 'DNS could not be checked just now. Try again in a minute.']);
        $this->assertFalse($domain->refresh()->isVerified());

        $this->publishRecord($domain);
        $this->actingAs($this->manager)->post($this->route('profiles.domain.verify', $profile))->assertSessionHasNoErrors();
        $this->assertTrue($domain->refresh()->isVerified());
        $this->assertContains('_linkbio-challenge.links.mira.example', $this->dns->asked);
        $this->assertDatabaseHas('activity_logs', ['event' => 'domain.verified', 'workspace_id' => $this->workspace->id]);
    }

    public function test_a_verified_domain_shows_the_published_page_its_links_and_avatar_only(): void
    {
        $profile = $this->profile('mira', ['Booking' => 'https://book.example/mira'], publish: true);
        $this->verifiedDomain($profile);
        $key = $this->keyOf($profile, 'Booking');

        $this->onHost('/')->assertOk()
            ->assertSee('Mira')->assertSee('href="/go/'.$key.'"', false)
            ->assertSee('<link rel="canonical" href="http://links.mira.example/">', false)
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertCookieMissing(config('session.cookie'));
        $this->onHost("/go/$key")->assertRedirect('https://book.example/mira');

        foreach (['/login', '/dashboard', '/p/mira', '/install', '/w/studio/profiles', '/go/nokey123', '/avatar/aaaaaaaaaaaa.png'] as $path) {
            $this->onHost($path)->assertNotFound();
        }
        $this->onHost('/', method: 'post')->assertNotFound();

        // Views and clicks on the domain count for the profile.
        $this->assertSame(1, (int) $profile->metrics()->where('event_type', DailyMetric::VIEW)->sum('count'));
        $this->assertSame(1, (int) $profile->metrics()->where('event_type', DailyMetric::CLICK)->sum('count'));

        // The /p/ address keeps working and names the domain as canonical.
        $this->get('/p/mira')->assertOk()->assertSee('<link rel="canonical" href="http://links.mira.example/">', false);
    }

    public function test_the_domain_follows_publishing_and_never_shows_a_draft(): void
    {
        $profile = $this->profile('mira', ['Booking' => 'https://old.example/book'], publish: true);
        $this->verifiedDomain($profile);
        $key = $this->keyOf($profile, 'Booking');

        app(EditLinks::class)->update($this->member, $profile, $key, ['label' => 'Booking', 'destination' => 'https://new.example/book']);
        $this->onHost("/go/$key")->assertRedirect('https://old.example/book');

        app(PublishProfile::class)->handle($this->manager, $profile);
        $this->onHost("/go/$key")->assertRedirect('https://new.example/book');

        app(UnpublishProfile::class)->handle($this->manager, $profile);
        $this->onHost('/')->assertNotFound();
        $this->onHost("/go/$key")->assertNotFound();
    }

    public function test_an_unverified_claim_serves_nothing_and_unknown_hosts_are_untouched(): void
    {
        $profile = $this->profile('mira', ['Booking' => 'https://book.example'], publish: true);
        app(AddProfileDomain::class)->handle($this->manager, $profile, 'links.mira.example');

        $this->onHost('/')->assertNotFound();
        $this->onHost('/login')->assertNotFound();
        $this->onHost('/login', 'unclaimed.example')->assertOk();
    }

    public function test_the_first_workspace_to_verify_a_host_wins(): void
    {
        $other = Workspace::factory()->create();
        $mine = $this->profile('mira');
        $theirs = $this->profile('impostor', workspace: $other);

        $myClaim = app(AddProfileDomain::class)->handle($this->manager, $mine, 'links.mira.example');
        $theirClaim = app(AddProfileDomain::class)->handle($other->owner, $theirs, 'links.mira.example');

        $this->publishRecord($myClaim);
        app(VerifyProfileDomain::class)->handle($this->manager, $myClaim);

        // Their record is published too, but the host already serves another workspace.
        $this->publishRecord($theirClaim);
        try {
            app(VerifyProfileDomain::class)->handle($other->owner, $theirClaim);
            $this->fail('A second workspace verified a host that already serves another.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('verify', $e->errors());
        }
        $this->assertFalse($theirClaim->refresh()->isVerified());

        // And nobody else can start a new claim on it.
        $this->expectException(ValidationException::class);
        app(AddProfileDomain::class)->handle($other->owner, $this->profile('third', workspace: $other), 'links.mira.example');
    }

    public function test_the_daily_recheck_stops_a_domain_after_three_missing_records(): void
    {
        $profile = $this->profile('mira', publish: true);
        $domain = $this->verifiedDomain($profile);
        $this->dns->set($domain->recordName(), []);

        app(RecheckProfileDomains::class)->handle();
        app(RecheckProfileDomains::class)->handle();
        $this->assertTrue($domain->refresh()->isVerified());
        $this->onHost('/')->assertOk();

        // A failed lookup does not count.
        $this->dns->set($domain->recordName(), null);
        app(RecheckProfileDomains::class)->handle();
        $this->assertSame(2, $domain->refresh()->failed_checks);

        $this->dns->set($domain->recordName(), []);
        $this->artisan('domains:recheck')->expectsOutputToContain('1 stopped serving')->assertSuccessful();
        $this->assertFalse($domain->refresh()->isVerified());
        $this->onHost('/')->assertNotFound();

        $this->actingAs($this->manager)->get($this->route('profiles.domain', $profile))->assertSee('stopped serving because its TXT record went missing');
    }

    public function test_a_record_that_comes_back_resets_the_count(): void
    {
        $profile = $this->profile('mira');
        $domain = $this->verifiedDomain($profile);
        $this->dns->set($domain->recordName(), []);
        app(RecheckProfileDomains::class)->handle();
        $this->publishRecord($domain);
        app(RecheckProfileDomains::class)->handle();

        $this->assertSame(0, $domain->refresh()->failed_checks);
    }

    public function test_an_operator_suspends_and_restores_a_domain(): void
    {
        $profile = $this->profile('mira', ['Booking' => 'https://book.example'], publish: true);
        $domain = $this->verifiedDomain($profile);
        $operator = $this->operator();

        $this->actingAs($operator)->get('/operator/domains')->assertOk()->assertSee('links.mira.example')->assertSee('/p/mira');
        $this->actingAs($operator)->get('/operator/domains?q=nothing')->assertOk()->assertSee('No domain matches.');
        $this->actingAs($operator)->post("/operator/domains/{$domain->id}/suspend", ['reason' => 'Phishing'])->assertStatus(303);

        $this->onHost('/')->assertStatus(410);
        $this->get('/p/mira')->assertOk();

        // The workspace can neither remove nor re-verify it meanwhile.
        $this->actingAs($this->manager)->get($this->route('profiles.domain', $profile))->assertSee('Suspended by the site operator: Phishing');
        $this->expectsRemovalRefused($profile);

        $this->actingAs($operator)->post("/operator/domains/{$domain->id}/restore")->assertStatus(303);
        $this->onHost('/')->assertOk();
    }

    private function expectsRemovalRefused(Profile $profile): void
    {
        $this->actingAs($this->manager)->delete($this->route('profiles.domain.destroy', $profile), ['confirm_hostname' => 'links.mira.example'])
            ->assertSessionHasErrors('remove');
        $this->assertDatabaseCount('profile_domains', 1);
    }

    public function test_non_operators_cannot_review_domains(): void
    {
        $domain = $this->verifiedDomain($this->profile('mira'));

        $this->actingAs($this->manager)->get('/operator/domains')->assertNotFound();
        $this->actingAs($this->manager)->post("/operator/domains/{$domain->id}/suspend", ['reason' => 'Mine now'])->assertNotFound();
        $this->assertFalse($domain->refresh()->isSuspended());
    }

    public function test_a_suspended_claim_cannot_be_verified(): void
    {
        $profile = $this->profile('mira');
        $domain = app(AddProfileDomain::class)->handle($this->manager, $profile, 'links.mira.example');
        app(ModerateProfileDomain::class)->suspend($this->operator(), $domain, 'Held for review');
        $this->publishRecord($domain);

        $this->actingAs($this->manager)->post($this->route('profiles.domain.verify', $profile))->assertSessionHasErrors('verify');
        $this->assertFalse($domain->refresh()->isVerified());
    }

    public function test_removing_needs_the_hostname_typed_and_keeps_the_handle_address(): void
    {
        $profile = $this->profile('mira', publish: true);
        $this->verifiedDomain($profile);

        $this->actingAs($this->manager)->delete($this->route('profiles.domain.destroy', $profile), ['confirm_hostname' => 'nope'])
            ->assertSessionHasErrors('confirm_hostname');
        $this->assertDatabaseCount('profile_domains', 1);

        $this->actingAs($this->manager)->delete($this->route('profiles.domain.destroy', $profile), ['confirm_hostname' => 'links.mira.example'])
            ->assertRedirect($this->route('profiles.domain', $profile));
        $this->assertDatabaseCount('profile_domains', 0);
        $this->onHost('/')->assertOk(); // an unknown host again
        $this->get('/p/mira')->assertOk()->assertSee('<link rel="canonical" href="http://localhost/p/mira">', false);
    }

    public function test_deleting_the_profile_or_workspace_removes_its_domain(): void
    {
        $profile = $this->profile('mira');
        $this->verifiedDomain($profile);

        $this->actingAs($this->manager)->delete($this->route('profiles.destroy', $profile), ['confirm_handle' => 'mira'])->assertStatus(303);
        $this->assertDatabaseCount('profile_domains', 0);
    }

    public function test_the_share_page_offers_the_domain_address_and_its_qr_code(): void
    {
        $profile = $this->profile('mira', publish: true);

        $this->actingAs($this->member)->get($this->route('profiles.share', $profile))->assertOk()->assertDontSee('Address on your domain');
        $this->actingAs($this->member)->get($this->route('profiles.qr', $profile, ['svg', 'address' => 'domain']))->assertNotFound();

        $this->verifiedDomain($profile);
        $this->actingAs($this->member)->get($this->route('profiles.share', $profile))->assertOk()
            ->assertSee('Address on your domain')->assertSee('http://links.mira.example/');
        $this->actingAs($this->member)->get($this->route('profiles.qr', $profile, ['svg', 'address' => 'domain']))->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="linkbio-mira-domain-qr.svg"');
    }

    public function test_a_workspace_can_hold_only_the_configured_number_of_domains(): void
    {
        config(['linkbio.domains.max_per_workspace' => 1]);
        app(AddProfileDomain::class)->handle($this->manager, $this->profile('mira'), 'links.mira.example');

        $this->expectException(ValidationException::class);
        app(AddProfileDomain::class)->handle($this->manager, $this->profile('other'), 'links.other.example');
    }

    public function test_a_manager_of_another_workspace_cannot_reach_the_domain_screen(): void
    {
        $profile = $this->profile('mira');
        $other = Workspace::factory()->create();
        $stranger = $this->memberOf($other, Role::Manager);

        $this->actingAs($stranger)->get($this->route('profiles.domain', $profile))->assertNotFound();
    }
}
