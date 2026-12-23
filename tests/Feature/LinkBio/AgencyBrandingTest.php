<?php

namespace Tests\Feature\LinkBio;

use App\Actions\LinkBio\Domains\AddProfileDomain;
use App\Actions\LinkBio\Domains\VerifyProfileDomain;
use App\Actions\LinkBio\PublishProfile;
use App\Actions\LinkBio\UpdateBranding;
use App\Models\Workspace;
use App\Models\WorkspaceBranding;
use App\Support\LinkBio\Dns\DnsResolver;
use App\Support\LinkBio\Dns\FakeDnsResolver;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** Agency branding: name, logo and colour in the app, and a "Page by" credit on public pages. */
class AgencyBrandingTest extends LinkBioTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function png(int $width, int $height): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 200, 30, 30));
        ob_start();
        imagepng($image);

        return UploadedFile::fake()->createWithContent('logo.png', (string) ob_get_clean());
    }

    private function brand(array $data = []): WorkspaceBranding
    {
        return app(UpdateBranding::class)->details($this->manager, $this->workspace, $data + [
            'agency_name' => 'Northwind Studio', 'website' => 'https://northwind.example', 'accent_color' => '#1d4ed8',
        ]);
    }

    public function test_a_manager_brands_the_workspace_and_members_see_it_in_the_header(): void
    {
        $this->actingAs($this->manager)->put(route('branding.update', 'studio'), [
            'agency_name' => '  Northwind Studio ', 'website' => 'https://northwind.example', 'use_accent' => '1', 'accent_color' => '#1D4ED8',
        ])->assertRedirect(route('branding.edit', 'studio'));

        $branding = $this->workspace->branding()->sole();
        $this->assertSame('Northwind Studio', $branding->agency_name);
        $this->assertSame('#1d4ed8', $branding->accent_color);
        $this->assertDatabaseHas('activity_logs', ['event' => 'branding.updated', 'workspace_id' => $this->workspace->id]);

        $this->actingAs($this->member)->get(route('profiles.index', 'studio'))->assertOk()
            ->assertSee('Northwind Studio')->assertSee('background-color: #1d4ed8', false)
            ->assertDontSee(route('branding.edit', 'studio')); // members get no Branding link

        $this->actingAs($this->manager)->get(route('branding.edit', 'studio'))->assertOk()
            ->assertSee('value="Northwind Studio"', false)->assertSee('Remove branding')
            ->assertSee('0 profiles in this workspace have it switched on');
    }

    public function test_members_cannot_change_branding(): void
    {
        $this->actingAs($this->member)->get(route('branding.edit', 'studio'))->assertForbidden();
        $this->actingAs($this->member)->put(route('branding.update', 'studio'), ['agency_name' => 'Mine'])->assertForbidden();
        $this->actingAs($this->member)->post(route('branding.logo.store', 'studio'), ['logo' => $this->png(100, 40)])->assertForbidden();
        $this->actingAs($this->member)->delete(route('branding.destroy', 'studio'))->assertForbidden();
        $this->assertDatabaseCount('workspace_brandings', 0);
    }

    public function test_bad_values_are_refused(): void
    {
        $cases = [
            ['agency_name' => '', 'field' => 'agency_name'],
            ['agency_name' => str_repeat('a', 61), 'field' => 'agency_name'],
            ['agency_name' => 'A', 'website' => 'javascript:alert(1)', 'field' => 'website'],
            ['agency_name' => 'A', 'website' => 'https://user:pass@agency.example', 'field' => 'website'],
            ['agency_name' => 'A', 'use_accent' => '1', 'accent_color' => '#ffff00', 'field' => 'accent_color'], // white text unreadable
            ['agency_name' => 'A', 'use_accent' => '1', 'accent_color' => 'red; background:url(x)', 'field' => 'accent_color'],
        ];
        foreach ($cases as $case) {
            $field = $case['field'];
            unset($case['field']);
            $this->actingAs($this->manager)->put(route('branding.update', 'studio'), $case)->assertSessionHasErrors($field);
        }
        $this->assertDatabaseCount('workspace_brandings', 0);
    }

    public function test_the_accent_colour_is_optional(): void
    {
        $this->actingAs($this->manager)->put(route('branding.update', 'studio'), ['agency_name' => 'Northwind', 'accent_color' => '#ffff00'])
            ->assertSessionHasNoErrors();
        $this->assertNull($this->workspace->branding()->sole()->accent_color);
    }

    public function test_a_logo_is_scaled_re_encoded_and_shown_to_members_only(): void
    {
        $this->actingAs($this->manager)->post(route('branding.logo.store', 'studio'), ['logo' => $this->png(100, 40)])->assertSessionHasErrors('logo');

        $this->brand();
        $this->actingAs($this->manager)->post(route('branding.logo.store', 'studio'), ['logo' => $this->png(1000, 200)])->assertSessionHasNoErrors();

        $branding = $this->workspace->branding()->sole();
        $this->assertStringStartsWith('workspaces/'.$this->workspace->id.'/branding/', $branding->logo_path);
        [$width, $height] = getimagesizefromstring(Storage::disk('local')->get($branding->logo_path));
        $this->assertSame([320, 64], [$width, $height]);

        $this->actingAs($this->member)->get(route('branding.logo', 'studio'))->assertOk()->assertHeader('Content-Type', 'image/png');
        $outsider = $this->memberOf(Workspace::factory()->create());
        $this->actingAs($outsider)->get(route('branding.logo', 'studio'))->assertNotFound();

        // Replacing deletes the old file.
        $old = $branding->logo_path;
        $this->actingAs($this->manager)->post(route('branding.logo.store', 'studio'), ['logo' => $this->png(64, 64)]);
        Storage::disk('local')->assertMissing($old);

        $this->actingAs($this->manager)->post(route('branding.logo.store', 'studio'), ['remove' => '1'])->assertSessionHasNoErrors();
        $this->assertNull($branding->refresh()->logo_path);
    }

    public function test_files_that_are_not_images_are_refused(): void
    {
        $this->brand();
        foreach ([
            UploadedFile::fake()->createWithContent('logo.png', '<?php system($_GET["c"]); ?>'),
            UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
        ] as $file) {
            $this->actingAs($this->manager)->post(route('branding.logo.store', 'studio'), ['logo' => $file])->assertSessionHasErrors('logo');
        }
        $this->assertNull($this->workspace->branding()->sole()->logo_path);
    }

    public function test_published_pages_show_the_credit_with_a_live_name_link_and_logo(): void
    {
        $this->brand();
        app(UpdateBranding::class)->logo($this->manager, $this->workspace, $this->png(200, 50));
        $profile = $this->profile('mira', ['Booking' => 'https://book.example'], publish: true);
        $hash = $this->workspace->branding()->sole()->logoHash();

        $this->get('/p/mira')->assertOk()
            ->assertSee('Page by')->assertSee('href="https://northwind.example"', false)
            ->assertSee(route('public.credit', ['mira', $hash]), false);
        $this->get(route('public.credit', ['mira', $hash]))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get(route('public.credit', ['mira', 'aaaaaaaaaaaa']))->assertNotFound();

        // A rename shows at once, without publishing again.
        $this->brand(['agency_name' => 'Northwind & Co']);
        $this->get('/p/mira')->assertSee('Northwind &amp; Co', false);
    }

    public function test_a_profile_can_switch_the_credit_off_through_its_draft(): void
    {
        $this->brand();
        $profile = $this->profile('mira', ['Booking' => 'https://book.example'], publish: true);

        $this->actingAs($this->member)->get($this->route('profiles.edit', $profile))->assertSee('Show "Page by Northwind Studio"', false);
        $this->actingAs($this->member)->put($this->route('profiles.appearance', $profile), ['theme_key' => 'paper', 'agency_credit' => '0'])
            ->assertSessionHasNoErrors();
        $this->assertFalse($profile->refresh()->show_agency_credit);

        // Visitors keep the published version until a manager publishes.
        $this->get('/p/mira')->assertSee('Page by');
        $this->actingAs($this->member)->get($this->route('profiles.preview', $profile))->assertDontSee('Page by');
        app(PublishProfile::class)->handle($this->manager, $profile);
        $this->get('/p/mira')->assertDontSee('Page by');

        // With the credit off, the logo is not served for that page either.
        app(UpdateBranding::class)->logo($this->manager, $this->workspace, $this->png(64, 64));
        $this->get(route('public.credit', ['mira', $this->workspace->branding()->sole()->logoHash()]))->assertNotFound();
    }

    public function test_saving_appearance_without_branding_keeps_the_credit_choice(): void
    {
        $profile = $this->profile('mira');
        $profile->forceFill(['show_agency_credit' => false])->save();

        $this->actingAs($this->member)->get($this->route('profiles.edit', $profile))->assertDontSee('Agency credit');
        $this->actingAs($this->member)->put($this->route('profiles.appearance', $profile), ['theme_key' => 'ocean'])->assertSessionHasNoErrors();
        $this->assertFalse($profile->refresh()->show_agency_credit);
    }

    public function test_without_branding_pages_show_no_credit(): void
    {
        $this->profile('mira', ['Booking' => 'https://book.example'], publish: true);

        $this->get('/p/mira')->assertOk()->assertDontSee('Page by');
    }

    public function test_the_credit_shows_on_a_custom_domain_too(): void
    {
        $dns = new FakeDnsResolver;
        $this->app->instance(DnsResolver::class, $dns);
        $this->brand();
        app(UpdateBranding::class)->logo($this->manager, $this->workspace, $this->png(64, 64));
        $profile = $this->profile('mira', publish: true);
        $domain = app(AddProfileDomain::class)->handle($this->manager, $profile, 'links.mira.example');
        $dns->set($domain->recordName(), [$domain->recordValue()]);
        app(VerifyProfileDomain::class)->handle($this->manager, $domain);
        $hash = $this->workspace->branding()->sole()->logoHash();

        $this->get('http://links.mira.example/')->assertOk()->assertSee('Page by')->assertSee('src="/credit/'.$hash.'.png"', false);
        $this->get('http://links.mira.example/credit/'.$hash.'.png')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->app['url']->setRequest(Request::create(config('app.url')));
    }

    public function test_removing_branding_clears_the_header_credit_and_logo_file(): void
    {
        $this->brand();
        app(UpdateBranding::class)->logo($this->manager, $this->workspace, $this->png(64, 64));
        $logo = $this->workspace->branding()->sole()->logo_path;
        $this->profile('mira', publish: true);

        $this->actingAs($this->manager)->delete(route('branding.destroy', 'studio'))->assertRedirect(route('branding.edit', 'studio'));

        $this->assertDatabaseCount('workspace_brandings', 0);
        Storage::disk('local')->assertMissing($logo);
        $this->get('/p/mira')->assertDontSee('Page by');
        $this->actingAs($this->member)->get(route('profiles.index', 'studio'))->assertDontSee('Northwind');
    }
}
