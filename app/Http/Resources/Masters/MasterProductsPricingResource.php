<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 26 Jul 2026 14:05:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Http\Resources\Masters;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

class MasterProductsPricingResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'            => $this->id,
            'slug'          => $this->slug,
            'code'          => $this->code,
            'name'          => $this->name,
            'units'         => (float) $this->units,
            'unit'          => $this->unit,
            'image_thumbnail'   => Arr::get($this->web_images, 'main.thumbnail'),
            'trade_units_label' => $this->trade_units_label,
            'price'         => $this->price,
            'rrp'           => $this->rrp,
            'currency_code'  => $this->currency_code,
            'units_review'   => $this->units_review,
            'price_review'   => $this->price_review,
            'price_outlier'  => $this->price_outlier,
            'effective_cost' => $this->effective_cost,
            'effective_cost_breakdown' => $this->effective_cost_breakdown ? json_decode($this->effective_cost_breakdown, true) : null,
            'competitor_prices' => $this->competitor_prices ? json_decode($this->competitor_prices, true) : [],
            'master_prices' => $this->master_prices ?? [],
            'master_rrps'   => $this->master_rrps ?? [],
            'used_in'         => (int) $this->used_in,
            'favourites'      => (int) $this->favourites,
            'price_rebels'    => (int) $this->price_rebels,
            'stock_min'         => $this->stock_min !== null ? (int) $this->stock_min : null,
            'stock_max'         => $this->stock_max !== null ? (int) $this->stock_max : null,
            'orgs_out_of_stock' => (int) $this->orgs_out_of_stock,
            'orgs_with_stock'   => (int) $this->orgs_with_stock,
            'stock_by_org'      => $this->stock_by_org ? json_decode($this->stock_by_org, true) : [],
            'sales'           => $this->sales,
            'sold'            => (int) $this->sold,
            'customers'       => (int) $this->customers,
            'sales_ly'        => $this->sales_ly,
            'price_tip'       => $this->price_tip,
            'partner_pricing' => $this->partner_pricing ? [...$this->partner_pricing, 'prices' => (object) $this->partner_pricing['prices']] : null,
            'price_tip_note'  => $this->price_tip_note,
            'is_dropship'     => (bool) $this->is_dropship,
            'master_family_code'     => $this->master_family_code,
            'master_family_slug'     => $this->master_family_slug,
            'master_department_slug' => $this->master_department_slug,
        ];
    }
}
