<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 14 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Http\Resources\Fulfilment;

use App\Enums\Fulfilment\FulfilmentWorkSession\FulfilmentWorkSessionActivityEnum;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $employee_id
 * @property FulfilmentWorkSessionActivityEnum $activity
 * @property int|null $fulfilment_customer_id
 * @property Carbon $started_at
 * @property Carbon|null $ended_at
 * @property string|null $note
 * @property Carbon|null $left_running_at
 * @property string $employee_name
 * @property string|null $customer_name
 * @property string|null $fulfilment_customer_slug
 * @property string|null $recorded_by
 * @property int $seconds
 * @property int|null $recurring_bill_transaction_id
 * @property string|null $charged_quantity
 * @property string|null $charged_service
 */
class FulfilmentWorkSessionsResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'                       => $this->id,
            'employee_id'              => $this->employee_id,
            'employee_name'            => $this->employee_name,
            'activity'                 => $this->activity->value,
            'activity_label'           => FulfilmentWorkSessionActivityEnum::labels()[$this->activity->value],
            'fulfilment_customer_id'   => $this->fulfilment_customer_id,
            'customer_name'            => $this->customer_name,
            'fulfilment_customer_slug' => $this->fulfilment_customer_slug,
            'started_at'               => $this->started_at->toIso8601String(),
            'ended_at'                 => $this->ended_at?->toIso8601String(),
            'seconds'                  => (int) $this->seconds,
            'note'                     => $this->note,
            'recorded_by'              => $this->recorded_by,
            'left_running'             => $this->left_running_at !== null,
            'charged'                  => $this->recurring_bill_transaction_id !== null,
            'charged_quantity'         => $this->recurring_bill_transaction_id !== null ? (float) $this->charged_quantity : null,
            'charged_service'          => $this->recurring_bill_transaction_id !== null ? $this->charged_service : null,
        ];
    }
}
