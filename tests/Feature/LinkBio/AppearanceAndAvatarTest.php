<?php

namespace Tests\Feature\LinkBio;

use App\Models\Workspace;
use App\Support\LinkBio\Contrast;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** A01-02: avatar, theme and details persist in the draft; raw CSS and scripts are refused. */
class AppearanceAndAvatarTest extends LinkBioTestCase
{
    private function png(int $width, int $height): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, intdiv($width, 2), $height, imagecolorallocate($image, 200, 30, 30));
        ob_start();
        imagepng($image);

        return UploadedFile::fake()->createWithContent('face.png', (string) ob_get_clean());
    }

    public function test_details_persist_and_stay_plain_text(): void
    {
        $profile = $this->profile('mira');

        $this->actingAs($this->member)->put($this->route('profiles.details', $profile), [
            'display_name' => 'Mira <b>Photo</b>', 'bio' => 'Weddings & portraits <script>alert(1)</script>',
        ])->assertStatus(303)->assertSessionHasNoErrors();

        $this->actingAs($this->member)->put($this->route('profiles.details', $profile), ['display_name' => 'Mira', 'bio' => str_repeat('a', 161)])
            ->assertSessionHasErrors('bio');

        $this->get($this->route('profiles.preview', $profile))->assertOk()
            ->assertSee('Mira &lt;b&gt;Photo&lt;/b&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_a_preset_and_readable_custom_colours_persist(): void
    {
        $profile = $this->profile('mira', ['Portfolio' => 'https://mira.example']);
        $this->actingAs($this->member);

        $this->put($this->route('profiles.appearance', $profile), ['theme_key' => 'midnight'])->assertSessionHasNoErrors();
        $this->assertSame('midnight', $profile->refresh()->theme_key);
        $this->assertNull($profile->colors_json);

        $this->put($this->route('profiles.appearance', $profile), ['theme_key' => 'paper', 'custom_colors' => '1', 'colors' => [
            'background' => '#FFFFFF', 'text' => '#111111', 'button' => '#7c2d12', 'button_text' => '#ffffff',
        ]])->assertSessionHasNoErrors();
        $this->assertSame(['background' => '#ffffff', 'text' => '#111111', 'button' => '#7c2d12', 'button_text' => '#ffffff'], $profile->refresh()->colors());

        $this->get($this->route('profiles.preview', $profile))->assertSee('background-color: #7c2d12; color: #ffffff;', false);
    }

    public function test_low_contrast_raw_css_and_unknown_presets_are_refused(): void
    {
        $profile = $this->profile('mira');
        $this->actingAs($this->member);

        $this->put($this->route('profiles.appearance', $profile), ['theme_key' => 'paper', 'custom_colors' => '1', 'colors' => ['background' => '#ffffff', 'text' => '#eeeeee']])
            ->assertSessionHasErrors('colors.text');
        $this->put($this->route('profiles.appearance', $profile), ['theme_key' => 'paper', 'custom_colors' => '1', 'colors' => ['button' => '#ffff00', 'button_text' => '#ffffff']])
            ->assertSessionHasErrors('colors.button_text');
        $this->put($this->route('profiles.appearance', $profile), ['theme_key' => 'paper', 'custom_colors' => '1', 'colors' => ['background' => 'red;}</style><script>alert(1)</script>']])
            ->assertSessionHasErrors('colors.background');
        $this->put($this->route('profiles.appearance', $profile), ['theme_key' => 'paper', 'custom_colors' => '1', 'colors' => ['background' => 'url(https://evil.example/x.png)']])
            ->assertSessionHasErrors('colors.background');
        $this->put($this->route('profiles.appearance', $profile), ['theme_key' => '../../etc'])->assertSessionHasErrors('theme_key');
        // Extra fields such as raw CSS are not read at all.
        $this->put($this->route('profiles.appearance', $profile), ['theme_key' => 'forest', 'css' => 'body{display:none}', 'colors' => ['font' => 'x']])->assertSessionHasNoErrors();

        $profile->refresh();
        $this->assertSame('forest', $profile->theme_key);
        $this->assertNull($profile->colors_json);
        $this->assertStringNotContainsString('display:none', json_encode($profile->getAttributes()));
    }

    public function test_every_preset_meets_the_contrast_rule(): void
    {
        foreach (config('linkbio.themes') as $key => $theme) {
            $this->assertGreaterThanOrEqual(4.5, Contrast::ratio($theme['text'], $theme['background']), $key);
            $this->assertGreaterThanOrEqual(4.5, Contrast::ratio($theme['button_text'], $theme['button']), $key);
        }
    }

    public function test_an_avatar_is_cropped_to_a_square_png_and_served_only_to_members(): void
    {
        $profile = $this->profile('mira');

        $this->actingAs($this->member)->post($this->route('profiles.avatar.store', $profile), [
            'avatar' => $this->png(800, 500), 'crop_x' => 25, 'crop_y' => 50, 'zoom' => 1.5,
        ])->assertStatus(303)->assertSessionHasNoErrors();

        $path = $profile->refresh()->avatar_path;
        $this->assertStringStartsWith('workspaces/'.$this->workspace->id.'/avatars/', $path);
        [$w, $h, $type] = getimagesizefromstring(Storage::disk('local')->get($path));
        $this->assertSame([400, 400, IMAGETYPE_PNG], [$w, $h, $type]);

        $this->get($this->route('profiles.avatar', $profile))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->actingAs(Workspace::factory()->create()->owner)->get($this->route('profiles.avatar', $profile))->assertNotFound();

        // Not public until published.
        $this->app['auth']->forgetGuards();
        $this->get(route('public.profile', 'mira'))->assertNotFound();
        $this->actingAs($this->manager)->post($this->route('profiles.publish', $profile));
        $hash = substr(sha1($path), 0, 12);
        $this->get(route('public.profile', 'mira'))->assertSee(route('public.avatar', ['mira', $hash]), false);
        $this->get(route('public.avatar', ['mira', $hash]))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get(route('public.avatar', ['mira', 'aaaaaaaaaaaa']))->assertNotFound();
    }

    public function test_replacing_an_avatar_keeps_the_live_file_until_republish(): void
    {
        $profile = $this->profile('mira');
        $this->actingAs($this->manager)->post($this->route('profiles.avatar.store', $profile), ['avatar' => $this->png(100, 100)]);
        $first = $profile->refresh()->avatar_path;
        $this->post($this->route('profiles.publish', $profile));

        $this->post($this->route('profiles.avatar.store', $profile), ['avatar' => $this->png(120, 100)]);
        $second = $profile->refresh()->avatar_path;
        Storage::disk('local')->assertExists($first); // still live
        Storage::disk('local')->assertExists($second);

        $this->post($this->route('profiles.publish', $profile));
        Storage::disk('local')->assertMissing($first);
        Storage::disk('local')->assertExists($second);
    }

    public function test_unsafe_or_fake_images_are_refused(): void
    {
        $profile = $this->profile('mira');
        $this->actingAs($this->member);

        foreach ([
            UploadedFile::fake()->createWithContent('face.png', '<?php system($_GET["c"]); ?>'),
            UploadedFile::fake()->createWithContent('face.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            UploadedFile::fake()->createWithContent('face.gif', 'GIF89a<script>alert(1)</script>'),
            $this->png(10, 10),
        ] as $file) {
            $this->post($this->route('profiles.avatar.store', $profile), ['avatar' => $file])->assertSessionHasErrors('avatar');
        }
        $this->assertNull($profile->refresh()->avatar_path);
        $this->assertSame([], Storage::disk('local')->allFiles('workspaces'));
    }
}
