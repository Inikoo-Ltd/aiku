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
 * @property string|null $department_name
 * @property int|null $number_products
 * @property mixed $created_at
 */
class CollectionFamilyWebsiteOrderResource extends JsonResource
{
    use HasSelfCall;

    public function toArray($request): array
    {
        return [
            'id'              => $this->id,
            'slug'            => $this->slug,
            'code'            => $this->code,
            'name'            => $this->name,
            'image_thumbnail' => Arr::get(is_array($this->web_images) ? $this->web_images : json_decode($this->web_images ?? '', true), 'main.thumbnail'),
            'position'        => $this->position,
            'department_name' => $this->department_name,
            'number_products' => (int) $this->number_products,
            'created_at'      => $this->created_at,
        ];
    }
}
