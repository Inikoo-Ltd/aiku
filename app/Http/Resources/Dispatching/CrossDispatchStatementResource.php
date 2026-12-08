<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Http\Resources\Dispatching;

use App\Models\Dispatching\CrossDispatchCharge;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CrossDispatchCharge
 */
class CrossDispatchStatementResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $organisation   = $request->route('organisation');
        $isDispatcher   = $organisation->id === $this->organisation_id;

        return [
            'id'                      => $this->id,
            'state'                   => $this->state->value,
            'dispatched_at'           => $this->dispatched_at,
            'order_reference'         => $this->order_reference,
            'delivery_note_reference' => $this->delivery_note_reference,
            'is_costed'               => $this->costed_at !== null,
            'goods_amount'            => $this->goods_amount,
            'dispatch_fee'            => $this->dispatch_fee,
            'shipping_amount'         => $this->shipping_amount,
            'credited_amount'         => (float) $this->credited_amount,
            'invoice_reference'       => $this->invoice_reference,
            'invoice_pay_status'      => $this->invoice_pay_status,
            'invoice_route'           => $this->invoice_slug && $isDispatcher ? [
                'name'       => 'grp.org.accounting.invoices.show',
                'parameters' => [$organisation->slug, $this->invoice_slug],
            ] : null,
        ];
    }
}
