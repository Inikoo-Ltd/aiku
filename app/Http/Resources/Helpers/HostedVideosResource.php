<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026 23:55:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Http\Resources\Helpers;

use App\Actions\Helpers\Video\StoreHostedVideo;
use App\Models\Helpers\HostedVideo;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property HostedVideo $resource
 */
class HostedVideosResource extends JsonResource
{
    public function toArray($request): array
    {
        $url = StoreHostedVideo::publicUrl($this->resource->key);

        return [
            'id'         => $this->resource->id,
            'url'        => $url,
            'poster'     => StoreHostedVideo::posterUrl($url),
            'title'      => $this->resource->title,
            'vimeo_id'   => $this->resource->vimeo_id,
            'size'       => $this->resource->size,
            'created_at' => $this->resource->created_at,
        ];
    }
}
