<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\GoodsIn\StockDeliveryClaim;

use App\Actions\Dispatching\DeliveryNote\StoreReplacementDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\UpdateState\CancelDeliveryNote;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteTypeEnum;
use App\Enums\Dispatching\DeliveryNoteItem\DeliveryNoteItemReplacementReasonEnum;
use App\Enums\GoodsIn\StockDeliveryClaimStateEnum;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Dispatching\DeliveryNoteItem;
use App\Models\GoodsIn\StockDeliveryClaim;
use App\Models\SysAdmin\User;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * HELP-5060. A claim on a delivery from a partner organisation in aiku needs no negotiation: the partner is asked for the
 * missing stock with a replacement delivery note on its order, the claim is sent at once, closes as replaced when the
 * replacement is dispatched and opens again if the partner cancels it. Deliveries not mirrored from a partner note stay manual.
 */
class RequestPartnerClaimReplacement
{
    use AsAction;

    public function handle(StockDeliveryClaim $claim): ?DeliveryNote
    {
        $sellerDeliveryNote = DeliveryNote::find($claim->stockDelivery->delivery_note_id);
        $order              = $sellerDeliveryNote?->orders()->first();
        $stockId            = $claim->stockDeliveryItem->stock_id;

        if (!$order || $claim->stockDelivery->parent_type !== 'OrgPartner' || $sellerDeliveryNote->type === DeliveryNoteTypeEnum::REPLACEMENT || !$stockId) {
            return null;
        }

        $lines = $sellerDeliveryNote->deliveryNoteItems()
            ->with('orgStock')
            ->whereHas('orgStock', fn ($query) => $query->where('stock_id', $stockId))
            ->get();

        $items = $this->allocate($lines, (float) $claim->quantity);
        if (!$items) {
            return null;
        }

        try {
            $replacement = StoreReplacementDeliveryNote::make()->action($order, ['delivery_note_items' => $items], strict: false);
        } catch (ValidationException $e) {
            $claim->update(['notes' => trim($claim->notes."\n".__('The partner replacement could not be created: :reason', ['reason' => collect($e->errors())->flatten()->implode(' ')]))]);

            return null;
        }

        $claim->update([
            'state'                        => StockDeliveryClaimStateEnum::SENT,
            'sent_at'                      => now(),
            'replacement_delivery_note_id' => $replacement->id,
        ]);

        return $replacement;
    }

    /**
     * Claimed units become seller SKOs, taken from the lines of that stock in order up to what each sent.
     *
     * @param \Illuminate\Support\Collection<int, DeliveryNoteItem> $lines
     *
     * @return array<int, array{id: int, quantity: float, reason: string}>
     */
    public function allocate($lines, float $units): array
    {
        $items = [];
        foreach ($lines as $index => $line) {
            $packedIn  = (float) ($line->orgStock->packed_in ?: 1);
            $sentSkos  = (float) ($line->quantity_dispatched ?: $line->quantity_required);
            $skos      = $index === $lines->keys()->last() ? $units / $packedIn : min($units / $packedIn, $sentSkos);
            if ($skos <= 0) {
                break;
            }
            $items[] = ['id' => $line->id, 'quantity' => round($skos, 6), 'reason' => DeliveryNoteItemReplacementReasonEnum::MISSING_FROM_PARCEL->value];
            $units  -= $skos * $packedIn;
        }

        return $items;
    }

    public static function closeOnDispatch(DeliveryNote $deliveryNote): void
    {
        $claims = StockDeliveryClaim::where('replacement_delivery_note_id', $deliveryNote->id)
            ->where('state', StockDeliveryClaimStateEnum::SENT)
            ->get();
        if ($claims->isEmpty()) {
            return;
        }

        $dispatchedUnits = (float) $deliveryNote->deliveryNoteItems()->with('orgStock')->get()
            ->sum(fn (DeliveryNoteItem $item) => (float) $item->quantity_dispatched * (float) ($item->orgStock?->packed_in ?: 1));

        foreach ($claims as $claim) {
            if ($dispatchedUnits + 0.0001 >= (float) $claim->quantity) {
                UpdateStockDeliveryClaim::make()->handle($claim, ['state' => StockDeliveryClaimStateEnum::REPLACED->value]);
            } else {
                $claim->update([
                    'state'   => StockDeliveryClaimStateEnum::OPEN,
                    'sent_at' => null,
                    'notes'   => trim($claim->notes."\n".__('The partner replacement :reference sent :sent of :claimed units', [
                        'reference' => $deliveryNote->reference,
                        'sent'      => round($dispatchedUnits, 4),
                        'claimed'   => round((float) $claim->quantity, 4),
                    ])),
                ]);
            }
        }
    }

    /**
     * A claim closed by hand settles it without the partner: a replacement nobody has started picking is cancelled,
     * one already in handling stays for the partner's warehouse to deal with.
     */
    public static function withdrawOnManualClose(StockDeliveryClaim $claim, ?User $user): void
    {
        $replacement = $claim->replacementDeliveryNote;
        if (!$claim->state->isClosed() || !$replacement || !in_array($replacement->state, [DeliveryNoteStateEnum::UNASSIGNED, DeliveryNoteStateEnum::QUEUED])) {
            return;
        }

        CancelDeliveryNote::make()->action($replacement, $user, false);
        $claim->update(['replacement_delivery_note_id' => null]);
    }

    public static function reopenOnCancel(DeliveryNote $deliveryNote): void
    {
        StockDeliveryClaim::where('replacement_delivery_note_id', $deliveryNote->id)
            ->where('state', StockDeliveryClaimStateEnum::SENT)
            ->get()
            ->each(fn (StockDeliveryClaim $claim) => $claim->update(['state' => StockDeliveryClaimStateEnum::OPEN, 'sent_at' => null, 'replacement_delivery_note_id' => null]));
    }
}
