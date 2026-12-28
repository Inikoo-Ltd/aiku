<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 15 Dec 2026 17:30:00 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\DeliveryNote;

use App\Actions\Dispatching\DeliveryNoteItem\DeleteDeliveryNoteItem;
use App\Actions\Dispatching\DeliveryNoteItem\StoreDeliveryNoteItem;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Models\Billables\Packaging;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Dispatching\DeliveryNoteItem;
use App\Models\Ordering\Transaction;
use App\Notifications\Work\WorkNotifier;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * A packaging linked to a SKO is picked like any other line, one per delivery note, so its stock
 * goes down when the box is taken from the shelf. The line follows the packaging the warehouse
 * settles on: a swap to a box of another SKO takes the old line off (putting back what was picked)
 * and puts the new one on.
 */
class SyncDeliveryNotePackagingItem
{
    use AsAction;
    use WithDeliveryNoteQuantitySync;

    public int $hydratorsDelay = 0;

    public function handle(DeliveryNote $deliveryNote): void
    {
        if (!$deliveryNote->shop?->hasPackagingAndInserts()) {
            return;
        }

        $transaction = $deliveryNote->orders()->first()?->transactions()->where('model_type', 'Packaging')->first();
        $orgStockId  = $this->orgStockIdToPick($deliveryNote, $transaction);

        $kept = null;
        foreach ($this->packagingItems($deliveryNote) as $deliveryNoteItem) {
            if (!$kept && $orgStockId && $deliveryNoteItem->org_stock_id === $orgStockId) {
                $kept = $deliveryNoteItem;
                if ($deliveryNoteItem->transaction_id !== $transaction->id) {
                    $deliveryNoteItem->update([
                        'transaction_id' => $transaction->id,
                        'data'           => array_merge($deliveryNoteItem->data ?? [], ['packaging_id' => $transaction->model_id]),
                    ]);
                }

                continue;
            }

            DeleteDeliveryNoteItem::run($deliveryNoteItem);
        }

        if ($kept || !$orgStockId) {
            return;
        }

        StoreDeliveryNoteItem::make()->action($deliveryNote, [
            'org_stock_id'               => $orgStockId,
            'transaction_id'             => $transaction->id,
            'quantity_required'          => 1,
            'original_quantity_required' => 1,
        ])->update(['data' => ['packaging_id' => $transaction->model_id]]);

        $deliveryNote->refresh();
        if ($deliveryNote->state === DeliveryNoteStateEnum::UNASSIGNED) {
            return;
        }

        WorkNotifier::modified($deliveryNote, 'lines');
        $this->walkDeliveryNoteBackToPicking($deliveryNote, true, null);
    }

    private function orgStockIdToPick(DeliveryNote $deliveryNote, ?Transaction $transaction): ?int
    {
        $packaging = $transaction?->model;
        if (!$packaging instanceof Packaging || !$packaging->org_stock_id) {
            return null;
        }

        return $packaging->orgStock?->organisation_id === $deliveryNote->organisation_id
            ? $packaging->org_stock_id
            : null;
    }

    /** @return \Illuminate\Support\Collection<int, DeliveryNoteItem> */
    private function packagingItems(DeliveryNote $deliveryNote): \Illuminate\Support\Collection
    {
        return $deliveryNote->deliveryNoteItems()->whereNotNull('data->packaging_id')->orderBy('id')->get();
    }
}
