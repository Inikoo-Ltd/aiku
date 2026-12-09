<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 08 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Http\Resources\CRM;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property mixed $id
 * @property mixed $slug
 * @property mixed $code
 * @property mixed $name
 * @property mixed $state
 * @property mixed $price
 * @property mixed $currency_code
 * @property mixed $quantity_sold
 * @property mixed $average_price
 * @property mixed $is_made
 * @property mixed $cost
 * @property mixed $cost_gaps
 * @property mixed $cost_breakdown
 * @property mixed $margin
 */
class CustomerBespokeProductsResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'            => $this->id,
            'slug'          => $this->slug,
            'code'          => $this->code,
            'name'          => $this->name,
            'state'         => $this->state,
            'currency_code' => $this->currency_code,
            'price'         => (float) $this->price,
            'quantity_sold' => $this->quantity_sold === null ? null : (float) $this->quantity_sold,
            'average_price' => $this->average_price === null ? null : round((float) $this->average_price, 4),
            'is_made'       => $this->is_made,
            'cost'          => $this->cost,
            'cost_gaps'     => $this->cost_gaps ?? [],
            'cost_breakdown' => $this->cost_breakdown,
            'margin'        => $this->margin,
        ];
    }
}
