<?php

namespace App\Actions\Traits;

use App\Models\Helpers\Media;

trait WithUploadedImagesResponse
{
    /**
     * The ids of the images just uploaded, so the media panel can put a picture dropped on a box straight into it.
     *
     * @param  array<int, Media>  $medias
     * @return array{media_ids: array<int, int>}
     */
    public function jsonResponse(array $medias): array
    {
        return ['media_ids' => array_map(fn (Media $media) => $media->id, $medias)];
    }
}
