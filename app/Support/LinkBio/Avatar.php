<?php

namespace App\Support\LinkBio;

use App\Models\Profile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Avatars are decoded, cropped to a square and re-encoded as PNG with GD.
 * Re-encoding drops metadata and anything hidden in the original file.
 */
class Avatar
{
    public static function supported(): bool
    {
        return function_exists('imagecreatefromstring') && function_exists('imagepng');
    }

    /**
     * @param  array{x?: float, y?: float, zoom?: float}  $crop  Focus point (0–1) and zoom (1–3).
     */
    public static function store(Profile $profile, UploadedFile $file, array $crop = []): string
    {
        if (! self::supported()) {
            throw ValidationException::withMessages(['avatar' => 'This server cannot process images (the PHP GD extension is missing).']);
        }

        $detected = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());
        if (! in_array($detected, ['image/png', 'image/jpeg', 'image/webp', 'image/gif'], true)) {
            throw ValidationException::withMessages(['avatar' => 'Use a PNG, JPEG, WebP or GIF image.']);
        }

        $info = @getimagesize($file->getRealPath());
        if (! $info || $info[0] < 32 || $info[1] < 32 || $info[0] * $info[1] > 40_000_000) {
            throw ValidationException::withMessages(['avatar' => 'Use an image between 32 pixels and 40 megapixels.']);
        }

        $source = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if ($source === false) {
            throw ValidationException::withMessages(['avatar' => 'This image could not be read.']);
        }

        [$width, $height] = [imagesx($source), imagesy($source)];
        $zoom = max(1.0, min(3.0, (float) ($crop['zoom'] ?? 1)));
        $side = (int) floor(min($width, $height) / $zoom);
        $focusX = max(0.0, min(1.0, (float) ($crop['x'] ?? 0.5)));
        $focusY = max(0.0, min(1.0, (float) ($crop['y'] ?? 0.5)));
        $srcX = (int) round(max(0, min($width - $side, $focusX * $width - $side / 2)));
        $srcY = (int) round(max(0, min($height - $side, $focusY * $height - $side / 2)));

        $size = (int) config('linkbio.avatar.size');
        $target = imagecreatetruecolor($size, $size);
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagefill($target, 0, 0, imagecolorallocatealpha($target, 0, 0, 0, 127));
        imagecopyresampled($target, $source, 0, 0, $srcX, $srcY, $size, $size, $side, $side);

        ob_start();
        imagepng($target, null, 6);
        $png = (string) ob_get_clean();
        imagedestroy($source);
        imagedestroy($target);

        // Under the workspace folder, so starter:backup includes it.
        $path = 'workspaces/'.$profile->workspace_id.'/avatars/'.Str::uuid()->toString().'.png';
        if (! Storage::disk('local')->put($path, $png)) {
            throw ValidationException::withMessages(['avatar' => 'The image could not be saved. Try again.']);
        }

        return $path;
    }

    /** Delete an avatar file unless the draft or the live version still uses it. */
    public static function deleteIfUnused(Profile $profile, ?string $path): void
    {
        if (! $path || $path === $profile->avatar_path) {
            return;
        }
        $live = $profile->publishedVersion?->snapshot()['avatar']['path'] ?? null;
        if ($path !== $live) {
            Storage::disk('local')->delete($path);
        }
    }
}
