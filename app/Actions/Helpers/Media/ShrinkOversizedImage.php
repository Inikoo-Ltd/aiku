<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026 21:40:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Helpers\Media;

use GdImage;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * imgproxy refuses originals over IMGPROXY_MAX_SRC_RESOLUTION (100 MP) with a 422, so an image
 * that big can never be shown or sent to a sales channel (HELP-5223). Such uploads are stored
 * as a copy scaled down to the limit instead; the returned path is that copy, or null when the
 * image already fits or is a format GD cannot rewrite.
 */
class ShrinkOversizedImage
{
    use AsAction;

    public const int MAX_PIXELS = 100_000_000;

    public function handle(string $path): ?string
    {
        $imageSize = @getimagesize($path);
        if (!$imageSize) {
            return null;
        }

        [$width, $height, $imageType] = $imageSize;
        if ($width * $height <= self::MAX_PIXELS || !in_array($imageType, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            return null;
        }

        $memoryLimit = ini_get('memory_limit');
        ini_set('memory_limit', '-1');

        try {
            $image = match ($imageType) {
                IMAGETYPE_JPEG => $this->orientedJpeg($path),
                IMAGETYPE_PNG  => imagecreatefrompng($path),
                IMAGETYPE_WEBP => imagecreatefromwebp($path),
            };
            if (!$image) {
                return null;
            }

            $scale     = sqrt(self::MAX_PIXELS / ($width * $height));
            $newWidth  = max(1, (int)floor(imagesx($image) * $scale));
            $newHeight = max(1, (int)floor(imagesy($image) * $scale));

            $resized = imagecreatetruecolor($newWidth, $newHeight);
            if ($imageType !== IMAGETYPE_JPEG) {
                imagealphablending($resized, false);
                imagesavealpha($resized, true);
            }
            imagecopyresampled($resized, $image, 0, 0, 0, 0, $newWidth, $newHeight, imagesx($image), imagesy($image));
            imagedestroy($image);

            $shrunkPath = sys_get_temp_dir().'/'.Str::ulid().'.'.image_type_to_extension($imageType, false);
            $saved      = match ($imageType) {
                IMAGETYPE_JPEG => imagejpeg($resized, $shrunkPath, 90),
                IMAGETYPE_PNG  => imagepng($resized, $shrunkPath),
                IMAGETYPE_WEBP => imagewebp($resized, $shrunkPath, 90),
            };
            imagedestroy($resized);

            return $saved ? $shrunkPath : null;
        } finally {
            ini_set('memory_limit', $memoryLimit);
        }
    }

    /**
     * GD drops the EXIF block, so the camera's orientation flag is applied to the pixels first.
     */
    private function orientedJpeg(string $path): GdImage|false
    {
        $image = imagecreatefromjpeg($path);
        if (!$image) {
            return false;
        }

        $orientation = (int)(@exif_read_data($path)['Orientation'] ?? 1);

        $rotation = match ($orientation) {
            3, 4    => 180,
            5, 6    => 270,
            7, 8    => 90,
            default => 0,
        };
        if ($rotation) {
            $rotated = imagerotate($image, $rotation, 0);
            imagedestroy($image);
            $image = $rotated;
        }

        if ($image && in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }

        return $image;
    }
}
