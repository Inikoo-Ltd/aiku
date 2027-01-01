<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 01 Jan 2027 16:15:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2027, Raul A Perusquia Flores
 */

namespace App\Actions\Traits;

use App\Actions\Helpers\Media\ShrinkOversizedImage;
use App\Actions\Helpers\Media\UpdateIsAnimatedMedia;
use Closure;
use Illuminate\Http\UploadedFile;

trait WithAnimatedGifFramesRule
{
    /**
     * imgproxy adds up the pixels of every frame of an animation and answers 422 over its limit (PRE-241),
     * so such a GIF would be a broken picture on the websites, in the emails and in the data feeds.
     */
    private function animatedGifFramesRule(): Closure
    {
        return function (string $attribute, mixed $file, Closure $fail): void {
            if (!$file instanceof UploadedFile || $file->getMimeType() !== 'image/gif') {
                return;
            }

            $imageSize = @getimagesize($file->getPathname());
            if (!$imageSize || !$imageSize[0] || !$imageSize[1]) {
                return;
            }

            [$width, $height] = $imageSize;
            $frames    = UpdateIsAnimatedMedia::make()->countGifFrames($file->getPathname());
            $maxFrames = intdiv(ShrinkOversizedImage::MAX_PIXELS, $width * $height);

            if ($frames <= 1 || $frames <= $maxFrames) {
                return;
            }

            $fail(__('Animated GIF :name is too heavy to be shown: it has :frames frames of :width x :height pixels, and at that size the most is :max. Save it with fewer frames or smaller dimensions.', [
                'name'   => $file->getClientOriginalName(),
                'frames' => $frames,
                'width'  => $width,
                'height' => $height,
                'max'    => $maxFrames,
            ]));
        };
    }
}
