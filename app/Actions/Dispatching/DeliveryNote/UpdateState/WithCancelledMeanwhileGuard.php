<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\DeliveryNote\UpdateState;

use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Models\Dispatching\DeliveryNote;
use Illuminate\Validation\ValidationException;

/**
 * INI-484. A cancelled note is never brought back to life by a page opened before it was cancelled, because the order
 * moved to another company's warehouse or for any other reason: the order would ship from both warehouses, or a second
 * cancellation would take back the order of the new note. Called inside the action's transaction, the row lock makes it
 * wait for a cancellation under way and then see it.
 */
trait WithCancelledMeanwhileGuard
{
    /**
     * @throws ValidationException
     */
    protected function ensureNotCancelledMeanwhile(DeliveryNote $deliveryNote): void
    {
        if (DeliveryNote::whereKey($deliveryNote->id)->lockForUpdate()->first()?->state === DeliveryNoteStateEnum::CANCELLED) {
            throw ValidationException::withMessages(['message' => __('This delivery note has just been cancelled.')]);
        }
    }
}
