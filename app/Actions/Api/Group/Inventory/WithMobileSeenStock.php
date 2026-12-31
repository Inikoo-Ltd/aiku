<?php

/*
 * Author Louis Perez
 * Created on 30-12-2026-12h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Api\Group\Inventory;

use App\Models\Inventory\LocationOrgStock;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

trait WithMobileSeenStock
{
    /**
     * A count says how much stock the person saw while counting (seen_quantity). When a pick or a move changed
     * the stock since then, saving the count would put that stock back, so the line is refused and the app shows
     * the new stock. Apps before seen_quantity do not send it and are saved as before. The rows stay locked for
     * the transaction the counts are saved in.
     *
     * @param array<int, array<string, mixed>> $counts
     *
     * @throws ValidationException
     */
    protected function lockCountedStockAsSeen(array $counts): void
    {
        $links = LocationOrgStock::whereIn('id', Arr::pluck($counts, 'location_org_stock_id'))
            ->orderBy('id')
            ->lockForUpdate()
            ->with(['location', 'orgStock'])
            ->get()
            ->keyBy('id');

        $errors = [];
        foreach ($counts as $index => $count) {
            $link = $links->get((int) $count['location_org_stock_id']);
            if (!$link || !isset($count['seen_quantity'])) {
                continue;
            }

            $stock        = (float) $link->quantity;
            $hasMoved     = abs($stock - (float) $count['seen_quantity']) > AuditMobileOrgStock::SAME_QUANTITY_TOLERANCE;
            $changesStock = abs($stock - (float) $count['quantity']) > AuditMobileOrgStock::SAME_QUANTITY_TOLERANCE;

            if ($hasMoved && $changesStock) {
                $errors["counts.$index.quantity"] = __('The stock of :code in :location changed while you were counting. It is now :stock. Check your count and save again.', [
                    'code'     => $link->orgStock?->code,
                    'location' => $link->location?->code,
                    'stock'    => trimDecimalZeros($stock),
                ]);
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }
}
