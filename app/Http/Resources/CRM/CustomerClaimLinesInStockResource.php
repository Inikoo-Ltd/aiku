<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-17 13:17
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Http\Resources\CRM;

use App\Actions\CRM\CustomerClaim\UI\ShowCustomerClaim;
use App\Enums\CRM\CustomerClaim\CustomerClaimStateEnum;
use App\Enums\Dispatching\DeliveryNoteItem\DeliveryNoteItemReplacementReasonEnum;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property int $id
 * @property string $code
 * @property string $quantity
 * @property DeliveryNoteItemReplacementReasonEnum $reason
 * @property string $ulid
 * @property string $reference
 * @property string $state
 * @property string $resolution
 * @property mixed $created_at
 * @property string|null $customer_name
 * @property string|null $customer_slug
 * @property string|null $order_reference
 * @property string|null $order_slug
 * @property string|null $shop_code
 * @property string|null $shop_slug
 * @property string|null $organisation_slug
 * @property string|null $sko_codes
 */
class CustomerClaimLinesInStockResource extends JsonResource
{
    public function toArray($request): array
    {
        $state = CustomerClaimStateEnum::tryFrom($this->state);

        return [
            'id'                => $this->id,
            'ulid'              => $this->ulid,
            'reference'         => $this->reference,
            'state'             => $this->state,
            'state_label'       => $state?->label() ?? $this->state,
            'created_at'        => $this->created_at,
            'code'              => $this->code,
            'quantity'          => (float) $this->quantity,
            'reason'            => $this->reason?->label(),
            'resolution'        => ShowCustomerClaim::resolutionLabel($this->resolution),
            'customer_name'     => $this->customer_name,
            'customer_slug'     => $this->customer_slug,
            'order_reference'   => $this->order_reference,
            'order_slug'        => $this->order_slug,
            'shop_code'         => $this->shop_code,
            'shop_slug'         => $this->shop_slug,
            'organisation_slug' => $this->organisation_slug,
            'sko_codes'         => $this->sko_codes,
        ];
    }
}
