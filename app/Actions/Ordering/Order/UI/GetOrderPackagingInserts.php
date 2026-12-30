<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026 23:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Ordering\Order\UI;

use App\Actions\CRM\Customer\Inserts\GetCustomerInsertFiles;
use App\Actions\Ordering\Order\GetOrderInsertFile;
use App\Actions\Ordering\Order\UpdateOrderInserts;
use App\Actions\Traits\WithPackagingFamily;
use App\Enums\Catalogue\Leaflet\LeafletStateEnum;
use App\Enums\Catalogue\Leaflet\LeafletTypeEnum;
use App\Enums\Catalogue\Packaging\PackagingStateEnum;
use App\Enums\Dispatching\DeliveryNoteLeaflet\DeliveryNoteLeafletStateEnum;
use App\Models\Billables\Leaflet;
use App\Models\Billables\ModelHasLeaflet;
use App\Models\Billables\Packaging;
use App\Models\Dispatching\DeliveryNoteLeaflet;
use App\Models\Ordering\Order;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\Concerns\AsObject;

class GetOrderPackagingInserts
{
    use AsObject;
    use WithPackagingFamily;

    /**
     * @return array<string, mixed>|null
     */
    public function handle(Order $order, bool $canEdit): ?array
    {
        if (!$order->shop->hasPackagingAndInserts() || !$order->customer) {
            return null;
        }

        $packagings = Packaging::where('shop_id', $order->shop_id)
            ->where('state', PackagingStateEnum::ACTIVE)
            ->with('orgStock')
            ->orderBy('position')
            ->orderBy('price')
            ->get();

        $families = $packagings->groupBy('family_code');

        $selectedLeafletIds = array_values(array_map('intval', $order->insert_types ?? []));

        $leaflets = Leaflet::where('shop_id', $order->shop_id)
            ->where(fn ($query) => $query->where('state', LeafletStateEnum::ACTIVE)->orWhereIn('id', $selectedLeafletIds))
            ->orderBy('name')
            ->get();

        return [
            'can_edit'                    => $canEdit && UpdateOrderInserts::canEditInserts($order),
            'can_change_packaging'        => $canEdit && UpdateOrderInserts::canChangePackaging($order),
            'packaging_id'                => $order->packaging_id,
            'packaging_family_code'       => $order->packaging?->family_code,
            'packaging_label'             => $order->packaging?->name,
            'packaging_sku'               => $order->packaging?->orgStock?->code,
            'currency_code'               => $order->shop->currency?->code,
            'packaging_options'           => $this->packagingFamiliesToOffer($families, $order->packaging?->family_code)->map(fn (Collection $family) => [
                'label' => $this->packagingFamilyLabel($family),
                'items' => $family->map(fn (Packaging $packaging) => [
                    'value'       => $packaging->id,
                    'label'       => $packaging->name,
                    'family_code' => $packaging->family_code,
                    'sku'         => $packaging->orgStock?->code,
                    'price'       => (float) $packaging->price,
                    'in_stock'    => $packaging->isInStock(),
                ])->values()->all(),
            ])->values()->all(),
            'leaflet_options'             => $leaflets->map(fn (Leaflet $leaflet) => [
                'id'           => $leaflet->id,
                'label'        => $leaflet->name,
                'family_codes' => $leaflet->family_codes ?? [],
                'is_message'   => $leaflet->type === LeafletTypeEnum::PERSONALISED_MESSAGE,
            ])->values()->all(),
            'selected_leaflet_ids'        => $selectedLeafletIds,
            'insert_files'                => (object) Arr::get($order->data ?? [], 'insert_files', []),
            'files_in_use'                => (object) collect($selectedLeafletIds)
                ->mapWithKeys(fn (int $leafletId) => [$leafletId => GetOrderInsertFile::run($order, $leafletId)?->media_id])
                ->all(),
            'default_files'               => (object) $this->defaultFiles($order, $families->keys()),
            'customer_files'              => GetCustomerInsertFiles::run($order->customer),
            'personalised_message'        => $order->personalised_message,
            'offers_personalised_message' => $order->shop->offersPersonalisedMessage(),
            'printed'                     => DeliveryNoteLeaflet::whereIn('delivery_note_id', $order->deliveryNotes()->pluck('delivery_notes.id'))
                ->where('state', '!=', DeliveryNoteLeafletStateEnum::PENDING_PRINT)
                ->pluck('name')
                ->unique()
                ->values()
                ->all(),
            'update_route'                => [
                'name'       => 'grp.models.order.update_inserts',
                'parameters' => ['order' => $order->id],
            ],
            'store_file_route'            => [
                'name'       => 'grp.models.customer.insert_file.store',
                'parameters' => ['customer' => $order->customer_id],
            ],
        ];
    }

    /**
     * The file each insert prints by default in each box, so the dialog names the right one while
     * the box is being changed. The empty family code is an order without a box.
     *
     * @param Collection<int, string|null> $familyCodes
     *
     * @return array<int, array<string, int>>
     */
    private function defaultFiles(Order $order, Collection $familyCodes): array
    {
        $boxes = $familyCodes->push($order->packaging?->family_code, '')->filter(fn (?string $familyCode) => $familyCode !== null)->unique();

        return ModelHasLeaflet::where('model_type', 'Customer')
            ->where('model_id', $order->customer_id)
            ->where('shop_id', $order->shop_id)
            ->whereNotNull('leaflet_id')
            ->whereNotNull('packaging_id')
            ->whereNotNull('media_id')
            ->with('packaging')
            ->orderBy('id')
            ->get()
            ->groupBy('leaflet_id')
            ->map(fn (Collection $defaultRows) => $boxes
                ->mapWithKeys(fn (string $familyCode) => [$familyCode => GetOrderInsertFile::defaultForFamily($defaultRows, $familyCode)->media_id])
                ->all())
            ->all();
    }
}
