<?php

namespace App\Services;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ProductImageService
{
    private const MAX_SIDE = 800;

    private const QUALITY = 80;

    private const MAX_PIXELS = 24_000_000;

    public function store(UploadedFile $file, string $folder = 'products', string $field = 'image'): string
    {
        $contents = (string) $file->get();
        $size = @getimagesizefromstring($contents);

        if ($size === false || $size[0] < 1 || $size[1] < 1) {
            throw ValidationException::withMessages([$field => __('products.image_invalid')]);
        }

        // Cap pixels before decoding so a small compressed image cannot exhaust memory.
        if ($size[0] * $size[1] > self::MAX_PIXELS) {
            throw ValidationException::withMessages([$field => __('products.image_too_large')]);
        }

        $image = @imagecreatefromstring($contents);
        if ($image === false) {
            throw ValidationException::withMessages([$field => __('products.image_invalid')]);
        }

        if ($size[2] === IMAGETYPE_JPEG) {
            $image = $this->oriented($image, (string) $file->getRealPath());
        }

        imagepalettetotruecolor($image);
        imagealphablending($image, false);
        imagesavealpha($image, true);

        $width = imagesx($image);
        $height = imagesy($image);
        $longest = max($width, $height);

        if ($longest > self::MAX_SIDE) {
            $ratio = self::MAX_SIDE / $longest;
            $resized = @imagescale(
                $image,
                max(1, (int) round($width * $ratio)),
                max(1, (int) round($height * $ratio)),
                IMG_BICUBIC,
            );
            if ($resized === false) {
                throw ValidationException::withMessages([$field => __('products.image_invalid')]);
            }
            $image = $resized;
            imagealphablending($image, false);
            imagesavealpha($image, true);
        }

        ob_start();
        $encoded = @imagewebp($image, null, self::QUALITY);
        $bytes = (string) ob_get_clean();

        if (! $encoded || $bytes === '') {
            throw ValidationException::withMessages([$field => __('products.image_invalid')]);
        }

        $path = $folder.'/'.Str::uuid().'.webp';
        if (! Storage::disk('public')->put($path, $bytes)) {
            throw new RuntimeException('Could not store the product image.');
        }

        return $path;
    }

    public function delete(?string $path): void
    {
        if ($path !== null && $path !== '') {
            Storage::disk('public')->delete($path);
        }
    }

    /** Straighten a JPEG according to its EXIF orientation, before scaling. */
    private function oriented(GdImage $image, string $path): GdImage
    {
        if (! function_exists('exif_read_data')) {
            // shortcut: orientation ignored without ext-exif
            return $image;
        }

        $exif = @exif_read_data($path);
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

        return match ($orientation) {
            2 => $this->flipped($image, IMG_FLIP_HORIZONTAL),
            3 => imagerotate($image, 180, 0) ?: $image,
            4 => $this->flipped($image, IMG_FLIP_VERTICAL),
            5 => imagerotate($this->flipped($image, IMG_FLIP_HORIZONTAL), 90, 0) ?: $image,
            6 => imagerotate($image, -90, 0) ?: $image,
            7 => imagerotate($this->flipped($image, IMG_FLIP_HORIZONTAL), -90, 0) ?: $image,
            8 => imagerotate($image, 90, 0) ?: $image,
            default => $image,
        };
    }

    private function flipped(GdImage $image, int $mode): GdImage
    {
        imageflip($image, $mode);

        return $image;
    }
}
