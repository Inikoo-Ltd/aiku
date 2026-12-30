<?php

/*
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\Wix\Traits;

use App\Models\Catalogue\Product;
use App\Models\Dropshipping\Portfolio;

trait WithWixStockLevel
{
    /** Wix refuses an inventory quantity above this. */
    public const int WIX_MAX_QUANTITY = 99999;

    /**
     * The quantity to advertise on Wix: what is actually available, zeroed when the product is
     * off sale, and capped at what Wix accepts and at what the channel allows to advertise.
     */
    public function wixStockLevel(Portfolio $portfolio): int
    {
        $item = $portfolio->item;

        if (!$item instanceof Product) {
            return 0;
        }

        if (!$item->isSellableThroughSalesChannels()) {
            return 0;
        }

        $availableQuantity = (int) ($item->available_quantity ?? 0);

        $maxToAdvertise = (int) ($portfolio->customerSalesChannel?->max_quantity_advertise ?? 0);

        if ($maxToAdvertise > 0) {
            $availableQuantity = min($availableQuantity, $maxToAdvertise);
        }

        return min(max($availableQuantity, 0), self::WIX_MAX_QUANTITY);
    }
}
