<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026 23:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Ordering\Order;

use App\Enums\Catalogue\Leaflet\LeafletStateEnum;
use App\Enums\Catalogue\Packaging\PackagingStateEnum;
use App\Models\Billables\ModelHasLeaflet;
use App\Models\Ordering\Order;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\Concerns\AsObject;

class GetOrderInsertFile
{
    use AsObject;

    /**
     * The file staff picked for this order, else the customer's default.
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
        $defaultRows = $this->customerFiles($order, $leafletId)
            ->whereNotNull('packaging_id')
            ->with('packaging')
            ->orderBy('id')
            ->get();

        return self::defaultForFamily($defaultRows, $order->packaging?->family_code);
    }

    /**
     * A default set for the box's own family wins; any other default of the customer covers the
     * boxes that have none of their own. Files on a box still sold, then files the customer has
     * ticked in their preferences, go before the ones left from an earlier choice. Every screen
     * that names the default goes through here.
     *
     * @param Collection<int, ModelHasLeaflet> $defaultRows one insert's rows with packaging and file
     */
    public static function defaultForFamily(Collection $defaultRows, ?string $familyCode): ?ModelHasLeaflet
    {
        $defaultRows = $defaultRows->sortBy(fn (ModelHasLeaflet $row) => [
            $row->packaging?->state !== PackagingStateEnum::ACTIVE,
            $row->state !== LeafletStateEnum::ACTIVE,
            $row->id,
        ]);

        return $defaultRows->first(fn (ModelHasLeaflet $row) => $familyCode && $row->packaging?->family_code === $familyCode)
            ?? $defaultRows->first();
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
