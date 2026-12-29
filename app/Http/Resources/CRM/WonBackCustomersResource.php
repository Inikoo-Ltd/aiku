<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 24 Dec 2026 08:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Http\Resources\CRM;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WonBackCustomersResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                       => $this->id,
            'customer_name'            => $this->customer_name,
            'customer_reference'       => $this->customer_reference,
            'customer_slug'            => $this->customer_slug,
            'order_reference'          => $this->order_reference,
            'order_slug'               => $this->order_slug,
            'ordered_at'               => $this->ordered_at,
            'net_amount'               => (float) $this->net_amount,
            'previous_order_reference' => $this->previous_order_reference,
            'previous_shop_code'       => $this->previous_shop_code,
            'previous_ordered_at'      => $this->previous_ordered_at,
            'days_since_previous'      => $this->days_since_previous,
        ];
    }
}
