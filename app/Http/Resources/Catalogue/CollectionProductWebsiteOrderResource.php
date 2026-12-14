<?php

/*
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Http\Resources\Catalogue;

use App\Http\Resources\HasSelfCall;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

/**
 * @property int $id
 * @property string $slug
 * @property string $code
 * @property string|null $name
 * @property mixed $web_images
 * @property int|null $position
 * @property string $link_type
 * @property string|null $family_code
 * @property float|null $available_quantity
 * @property bool $is_for_sale
 * @property mixed $created_at
 */
class CollectionProductWebsiteOrderResource extends JsonResource
{
    use HasSelfCall;

    public function toArray($request): array
    {
        return [
            'id'                 => $this->id,
            'slug'               => $this->slug,
            'code'               => $this->code,
            'name'               => $this->name,
            'image_thumbnail'    => Arr::get(is_array($this->web_images) ? $this->web_images : json_decode($this->web_images ?? '', true), 'main.thumbnail'),
            'position'           => $this->position,
            'is_direct'          => $this->link_type === 'direct',
            'family_code'        => $this->family_code,
            'available_quantity' => $this->available_quantity === null ? null : (float) $this->available_quantity,
            'is_for_sale'        => (bool) $this->is_for_sale,
            'created_at'         => $this->created_at,
        ];
    }
}
