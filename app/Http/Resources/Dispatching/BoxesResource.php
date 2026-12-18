<?php

/*
 * author Arya Permana - Kirin
 * created on 10-07-2025-16h-32m
 * github: https://github.com/KirinZero0
 * copyright 2025
*/

namespace App\Http\Resources\Dispatching;

use Illuminate\Http\Resources\Json\JsonResource;

class BoxesResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'                  => $this->id,
            'slug'                => $this->slug,
            'name'                => $this->name,
            'stock'               => $this->stock,
            'dimension'           => $this->width.' × '.$this->depth.' × '.$this->height.' cm',
            'height'              => $this->height,
            'width'               => $this->width,
            'depth'               => $this->depth,
            'edit_route'          => [
                'name'       => 'grp.org.warehouses.show.dispatching.boxes.edit',
                'parameters' => [...array_values(request()->route()?->originalParameters() ?? []), $this->slug],
            ],
            'delete_route'        => [
                'name'       => 'grp.models.org.boxes.delete',
                'parameters' => [$this->organisation_id, $this->id],
                'method'     => 'delete',
            ],
        ];
    }
}
