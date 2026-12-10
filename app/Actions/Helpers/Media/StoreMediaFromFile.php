<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 09 Jun 2024 13:34:03 Central European Summer Time, Plane Abu Dhabi - Kuala Lumpur
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Helpers\Media;

use App\Actions\Helpers\Media\Hydrators\MediaHydrateDimensions;
use App\Models\Helpers\Media;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;

class StoreMediaFromFile
{
    use AsAction;

    public function handle($model, $imageData, $collection, $type = 'image'): Media
    {
        $extension = Arr::get($imageData, 'extension');
        if (!$extension) {
            $extension = pathinfo($imageData['path'], PATHINFO_EXTENSION);
        }
        $shrunkPath = $type === 'image' ? ShrinkOversizedImage::run($imageData['path']) : null;

        $media = $model->addMedia($shrunkPath ?? $imageData['path'])
            ->preservingOriginal($shrunkPath === null)
            ->withProperties(
                array_merge(
                    [
                        'checksum' => $imageData['checksum'],
                        'group_id' => group()->id,
                        'type'     => $type,
                        'ulid'     => Str::ulid(),
                        'media_scope'    => data_get($imageData, 'scope', null)
                    ],
                )
            )
            ->usingName($imageData['originalName'])
            ->usingFileName(hash('crc32b', $imageData['checksum']).'.'.$extension)
            ->toMediaCollection($collection);

        if ($type === 'image') {
            UpdateIsAnimatedMedia::run($media, $imageData['path']);
            MediaHydrateDimensions::run($media);
        }
        return $media;
    }
}
