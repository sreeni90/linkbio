<?php

namespace Tests\Feature\LinkBio;

use App\Actions\LinkBio\EditLinks;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;

/** A01-05: the QR code encodes the stable public URL, which survives reordering and republishing. */
class ShareTest extends LinkBioTestCase
{
    public function test_the_share_screen_shows_the_canonical_url_and_the_handle_warning(): void
    {
        $profile = $this->profile('mira', ['A' => 'https://a.example'], publish: true);

        $this->actingAs($this->member)->get($this->route('profiles.share', $profile))->assertOk()
            ->assertSee(url('/p/mira'))
            ->assertSee('Printed codes keep working as long as this profile keeps the handle', false)
            ->assertSee('<svg', false);
    }

    public function test_qr_downloads_encode_the_stable_public_url(): void
    {
        $profile = $this->profile('mira', ['A' => 'https://a.example'], publish: true);
        $this->actingAs($this->member);

        $png = $this->get($this->route('profiles.qr', $profile, ['format' => 'png']))->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Content-Disposition', 'attachment; filename="linkbio-mira-qr.png"');
        $this->get($this->route('profiles.qr', $profile, ['format' => 'svg']))->assertOk()->assertHeader('Content-Type', 'image/svg+xml');

        // The PNG is the same matrix the encoder produces for the canonical URL.
        $matrix = Encoder::encode(url('/p/mira'), ErrorCorrectionLevel::M(), 'UTF-8')->getMatrix();
        [$width] = getimagesizefromstring($png->getContent());
        $this->assertSame(($matrix->getWidth() + 8) * 12, $width);

        // Decode with zbar where it is installed (development machines and the release check).
        $zbar = trim((string) shell_exec('command -v zbarimg'));
        if ($zbar === '') {
            $this->markTestIncomplete('zbarimg is not installed; the encoded matrix was checked instead.');
        }
        $file = tempnam(sys_get_temp_dir(), 'qr').'.png';
        file_put_contents($file, $png->getContent());
        $decoded = trim((string) shell_exec(escapeshellcmd($zbar).' --quiet --raw '.escapeshellarg($file)));
        @unlink($file);
        $this->assertSame(url('/p/mira'), $decoded);
    }

    public function test_the_qr_uses_the_configured_address_not_the_request_host(): void
    {
        config(['app.url' => 'https://links.example.org']);
        $profile = $this->profile('mira', ['A' => 'https://a.example'], publish: true);

        $this->actingAs($this->member)->withHeader('Host', 'evil.example')
            ->get($this->route('profiles.share', $profile))->assertSee('https://links.example.org/p/mira')->assertDontSee('evil.example');
        $png = $this->get($this->route('profiles.qr', $profile, ['format' => 'png']))->getContent();
        $expected = Encoder::encode('https://links.example.org/p/mira', ErrorCorrectionLevel::M(), 'UTF-8')->getMatrix()->getWidth();
        $this->assertSame(($expected + 8) * 12, getimagesizefromstring($png)[0]);
    }

    public function test_the_same_qr_shows_the_new_order_after_republishing(): void
    {
        $profile = $this->profile('mira', ['Portfolio' => 'https://a.example', 'Booking' => 'https://b.example'], publish: true);
        $this->actingAs($this->manager);
        $before = $this->get($this->route('profiles.qr', $profile, ['format' => 'png']))->getContent();

        app(EditLinks::class)->move($this->manager, $profile, $this->keyOf($profile, 'Booking'), 0);
        $this->post($this->route('profiles.publish', $profile));
        $after = $this->get($this->route('profiles.qr', $profile, ['format' => 'png']))->getContent();

        $this->assertSame($before, $after);
        $this->app['auth']->forgetGuards();
        $this->get(url('/p/mira'))->assertSeeInOrder(['Booking', 'Portfolio']);
    }
}
