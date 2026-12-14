<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 09 Aug 2026 10:00:00 Central European Summer Time, Mijas, Spain
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Http\Resources\Production;

use App\Enums\Production\JobOrder\JobOrderStateEnum;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property int $id
 * @property string $slug
 * @property string $reference
 * @property string|null $artisan
 * @property JobOrderStateEnum $state
 * @property string|null $date
 * @property string|null $products
 * @property int $number_tasks
 * @property int $number_tasks_done
 * @property string|null $hold_reason
 * @property int|null $done_not_received_days
 */
class JobOrdersResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'                => $this->id,
            'slug'              => $this->slug,
            'reference'         => $this->reference,
            'artisan'           => $this->artisan,
            'state'             => $this->state,
            'state_label'       => JobOrderStateEnum::labels()[$this->state->value] ?? $this->state->value,
            'date'              => $this->date,
            'products'          => $this->products,
            'number_tasks'      => (int)$this->number_tasks,
            'number_tasks_done' => (int)$this->number_tasks_done,
            'hold_reason'       => $this->hold_reason,
            'done_not_received_days' => $this->done_not_received_days,
        ];
    }
}
