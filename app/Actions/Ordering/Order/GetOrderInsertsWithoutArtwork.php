<?php

/*
 * Author: Andi Ferdiawan <dev@aw-advantage.com>
 * Copyright (c) 2026, Andi Ferdiawan
 */

namespace App\Actions\Ordering\Order;

use App\Enums\Catalogue\Leaflet\LeafletTypeEnum;
use App\Models\Billables\Leaflet;
use App\Models\Ordering\Order;
use Lorisleiva\Actions\Concerns\AsAction;

class GetOrderInsertsWithoutArtwork
{
    use AsAction;

    /**
     * A personalised message is typed, not uploaded, so it is never counted as missing artwork.
     *
     * @return array<int, string> names of the inserts still missing their artwork
     */
    public function handle(Order $order): array
    {
        if (!$order->shop?->hasPackagingAndInserts()) {
            return [];
        }

        $leafletIds = array_filter((array) ($order->insert_types ?? []));

        if (!$leafletIds) {
            return [];
        }

        $missing = [];

        $leaflets = Leaflet::whereIn('id', $leafletIds)
            ->where('type', '!=', LeafletTypeEnum::PERSONALISED_MESSAGE)
            ->get();

        foreach ($leaflets as $leaflet) {
            if (!GetOrderInsertFile::run($order, $leaflet->id)) {
                $missing[] = $leaflet->name;
            }
        }

        return $missing;
    }
}
