<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Http\Resources\Fulfilment;

use App\Enums\Fulfilment\CourierInvoiceLine\CourierInvoiceLineStateEnum;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Staff only: it carries the courier's cost and fuel, which customers never see.
 *
 * @property int $id
 * @property string $kind
 * @property string|null $consignment
 * @property string|null $description
 * @property mixed $sent_on
 * @property string|null $your_ref
 * @property string $cost
 * @property string $fuel
 * @property string|null $recharge_amount
 * @property CourierInvoiceLineStateEnum $state
 * @property string|null $review_reason
 * @property string $invoice_number
 * @property string|null $customer_name
 * @property string|null $fulfilment_customer_slug
 * @property string|null $pallet_return_reference
 * @property string|null $pallet_return_slug
 */
class CourierInvoiceLinesResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'                       => $this->id,
            'kind'                     => $this->kind,
            'consignment'              => $this->consignment,
            'description'              => $this->description,
            'sent_on'                  => $this->sent_on?->format('Y-m-d'),
            'your_ref'                 => $this->your_ref,
            'cost'                     => $this->cost,
            'fuel'                     => $this->fuel,
            'recharge_amount'          => in_array($this->state, [CourierInvoiceLineStateEnum::NOT_RECHARGED, CourierInvoiceLineStateEnum::SKIPPED, CourierInvoiceLineStateEnum::DISPUTED], true) ? null : $this->recharge_amount,
            'state'                    => $this->state->value,
            'state_label'              => CourierInvoiceLineStateEnum::labels()[$this->state->value],
            'review_reason'            => $this->review_reason,
            'invoice_number'           => $this->invoice_number,
            'customer_name'            => $this->customer_name,
            'fulfilment_customer_slug' => $this->fulfilment_customer_slug,
            'pallet_return_reference'  => $this->pallet_return_reference,
            'pallet_return_slug'       => $this->pallet_return_slug,
        ];
    }
}
