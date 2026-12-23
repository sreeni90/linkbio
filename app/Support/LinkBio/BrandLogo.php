<?php

namespace App\Support\LinkBio;

use App\Models\Workspace;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Agency logos are decoded, scaled to fit a 320 × 96 box and re-encoded as
 * PNG with GD. Re-encoding drops metadata and anything hidden in the file,
 * and SVG is not accepted, so a logo can never carry script.
 */
class BrandLogo
{
    public const MAX_WIDTH = 320;

    public const MAX_HEIGHT = 96;

    public static function store(Workspace $workspace, UploadedFile $file): string
    {
        if (! Avatar::supported()) {
            throw ValidationException::withMessages(['logo' => 'This server cannot process images (the PHP GD extension is missing).']);
        }

        $detected = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());
        if (! in_array($detected, ['image/png', 'image/jpeg', 'image/webp', 'image/gif'], true)) {
            throw ValidationException::withMessages(['logo' => 'Use a PNG, JPEG, WebP or GIF image.']);
        }

        $info = @getimagesize($file->getRealPath());
        if (! $info || $info[0] < 16 || $info[1] < 16 || $info[0] * $info[1] > 40_000_000) {
            throw ValidationException::withMessages(['logo' => 'Use an image between 16 pixels and 40 megapixels.']);
        }

        $source = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if ($source === false) {
            throw ValidationException::withMessages(['logo' => 'This image could not be read.']);
        }

        [$width, $height] = [imagesx($source), imagesy($source)];
        $scale = min(1, self::MAX_WIDTH / $width, self::MAX_HEIGHT / $height);
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));

        $target = imagecreatetruecolor($targetWidth, $targetHeight);
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagefill($target, 0, 0, imagecolorallocatealpha($target, 0, 0, 0, 127));
        imagecopyresampled($target, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

        ob_start();
        imagepng($target, null, 6);
        $png = (string) ob_get_clean();
        imagedestroy($source);
        imagedestroy($target);

        $path = 'workspaces/'.$workspace->getKey().'/branding/'.Str::uuid()->toString().'.png';
        if (! Storage::disk('local')->put($path, $png)) {
            throw ValidationException::withMessages(['logo' => 'The image could not be saved. Try again.']);
        }

        return $path;
    }
}
