<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Http\Resources\Inventory;

use Illuminate\Http\Resources\Json\JsonResource;

class OrgStockFifoChangesResource extends JsonResource
{
    public function toArray($request): array
    {
        $previous = $this->previous_fifo_per_sku === null ? null : (float)$this->previous_fifo_per_sku;
        $current  = (float)$this->fifo_per_sku;

        return [
            'date'                  => $this->date_key,
            'previous_fifo_per_sku' => $previous,
            'fifo_per_sku'          => $current,
            'change_percentage'     => !$previous ? null : round(($current - $previous) / $previous * 100, 2),
            'quantity_in_locations' => (float)$this->quantity_in_locations,
            'org_stock_fifo_value'  => $this->org_stock_fifo_value === null ? null : (float)$this->org_stock_fifo_value,
            'currency_code'         => $this->currency_code,
            'reasons'               => $this->reasons,
        ];
    }
}
