<?php

namespace App\Support\LinkBio;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * QR codes for the canonical public address. They encode /p/{handle} only,
 * never a version, so reordering or republishing does not break print.
 */
class QrCode
{
    public static function svg(string $url, int $size = 512): string
    {
        $renderer = new ImageRenderer(new RendererStyle($size, 4), new SvgImageBackEnd);

        return (new Writer($renderer))->writeString($url, 'UTF-8', ErrorCorrectionLevel::M());
    }

    /** PNG drawn with GD from the QR matrix, so no Imagick is needed. */
    public static function png(string $url, int $scale = 12, int $margin = 4): string
    {
        $matrix = Encoder::encode($url, ErrorCorrectionLevel::M(), 'UTF-8')->getMatrix();
        $modules = $matrix->getWidth();
        $pixels = ($modules + 2 * $margin) * $scale;

        $image = imagecreate($pixels, $pixels);
        $white = imagecolorallocate($image, 255, 255, 255);
        $black = imagecolorallocate($image, 0, 0, 0);
        imagefill($image, 0, 0, $white);

        for ($y = 0; $y < $modules; $y++) {
            for ($x = 0; $x < $modules; $x++) {
                if ($matrix->get($x, $y) === 1) {
                    $x0 = ($x + $margin) * $scale;
                    $y0 = ($y + $margin) * $scale;
                    imagefilledrectangle($image, $x0, $y0, $x0 + $scale - 1, $y0 + $scale - 1, $black);
                }
            }
        }

        ob_start();
        imagepng($image);
        imagedestroy($image);

        return (string) ob_get_clean();
    }
}
