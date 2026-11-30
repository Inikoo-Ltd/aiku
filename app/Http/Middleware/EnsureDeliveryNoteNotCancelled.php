<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Http\Middleware;

use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Models\Dispatching\DeliveryNote;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * INI-484. A page opened before a note was cancelled can not work on it any more: the order may already ship from
 * another warehouse. It is checked on the routes and not in the actions, because cancelling a note itself undoes its
 * picks and packs once it is already cancelled. What is left to do with a cancelled note stays open: putting its goods
 * back, freeing its trolleys, exporting it and editing anything on it but its state.
 */
class EnsureDeliveryNoteNotCancelled
{
    private const array OPEN_ROUTES = [
        'grp.models.delivery_note.return.process',
        'grp.models.delivery_note.customs_items.export',
        'grp.models.delivery_note.customs_items.preview',
        'grp.models.delivery_note.trolleys.detach',
    ];

    public function handle(Request $request, Closure $next)
    {
        if ($request->isMethodSafe()
            || $request->routeIs(...self::OPEN_ROUTES)
            || ($request->routeIs('grp.models.delivery_note.update') && !$request->has('state'))) {
            return $next($request);
        }

        $deliveryNote = $request->route('deliveryNote')
            ?? $request->route('deliveryNoteItem')?->deliveryNote
            ?? $request->route('picking')?->deliveryNote;

        if ($deliveryNote instanceof DeliveryNote && $deliveryNote->state === DeliveryNoteStateEnum::CANCELLED) {
            throw ValidationException::withMessages(['message' => __('This delivery note has just been cancelled.')]);
        }

        return $next($request);
    }
}
