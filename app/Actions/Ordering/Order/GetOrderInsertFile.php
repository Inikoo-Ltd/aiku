<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026 23:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Ordering\Order;

use App\Models\Billables\ModelHasLeaflet;
use App\Models\Ordering\Order;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\Concerns\AsObject;

class GetOrderInsertFile
{
    use AsObject;

    /**
     * The file staff picked for this order, else the customer's default for the order's packaging.
     */
    public function handle(Order $order, int $leafletId): ?ModelHasLeaflet
    {
        return $this->chosenFile($order, $leafletId) ?? $this->defaultFile($order, $leafletId);
    }

    public function chosenFile(Order $order, int $leafletId): ?ModelHasLeaflet
    {
        $chosenId = Arr::get($order->data ?? [], "insert_files.$leafletId");

        if (!$chosenId) {
            return null;
        }

        return $this->customerFiles($order, $leafletId)->where('id', $chosenId)->first();
    }

    public function defaultFile(Order $order, int $leafletId): ?ModelHasLeaflet
    {
        $familyCode = $order->packaging?->family_code;

        return $this->customerFiles($order, $leafletId)
            ->whereNotNull('packaging_id')
            ->when($familyCode, fn ($query) => $query->whereHas('packaging', fn ($packaging) => $packaging->where('family_code', $familyCode)))
            ->orderBy('id')
            ->first();
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<ModelHasLeaflet>
     */
    private function customerFiles(Order $order, int $leafletId)
    {
        return ModelHasLeaflet::where('model_type', 'Customer')
            ->where('model_id', $order->customer_id)
            ->where('shop_id', $order->shop_id)
            ->where('leaflet_id', $leafletId)
            ->whereNotNull('media_id');
    }
}
