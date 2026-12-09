<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 09 Dec 2026, Sanur, Bali, Indonesia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Fulfilment\PalletReturn\Json;

use App\Actions\Catalogue\PreferredShipping\WithPreferredShipperResolver;
use App\Actions\Fulfilment\PalletReturn\StorePalletReturnsShipments;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\Inventory\WithFulfilmentWarehouseEditAuthorisation;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Models\Dispatching\Shipment;
use App\Models\Dispatching\Shipper;
use App\Models\Fulfilment\PalletReturn;
use App\Models\Inventory\Warehouse;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\ActionRequest;

/**
 * HELP-5055. The carrier each return of a batch gets, before staff confirm it: the organisation's preferred shipping
 * rule for its address and weight (Settings > Preferred shipping), else the API carrier the customer's last labelled
 * return went with, else the carrier staff picked for the batch. Staff can change any row before the labels are made.
 */
class GetPalletReturnsShipperPlan extends OrgAction
{
    use WithFulfilmentWarehouseEditAuthorisation;
    use WithPreferredShipperResolver;

    /**
     * @param  array<int, int>  $palletReturnIds
     * @return array<int, array{id: int, reference: string, shipper_id: int|null, reason: string}>
     */
    public function handle(Warehouse $warehouse, array $palletReturnIds, float $weight): array
    {
        $apiShippers = $this->apiShippers($warehouse->organisation_id);

        return PalletReturn::query()
            ->where('warehouse_id', $warehouse->id)
            ->whereIn('id', $palletReturnIds)
            ->with(['deliveryAddress', 'fulfilment'])
            ->orderBy('id')
            ->get()
            ->map(fn (PalletReturn $palletReturn) => [
                'id'        => $palletReturn->id,
                'reference' => $palletReturn->reference,
                ...$this->suggestShipper($palletReturn, $apiShippers, $weight),
            ])
            ->all();
    }

    /**
     * @param  Collection<int, Shipper>  $apiShippers
     * @return array{shipper_id: int|null, reason: string}
     */
    public function suggestShipper(PalletReturn $palletReturn, Collection $apiShippers, float $weight): array
    {
        $ruleShipperId = $this->ruleShipperId($palletReturn, $weight);
        if ($ruleShipperId && $apiShippers->has($ruleShipperId)) {
            return ['shipper_id' => $ruleShipperId, 'reason' => 'rule'];
        }

        $customerShipperId = Shipment::query()
            ->join('model_has_shipments', 'model_has_shipments.shipment_id', 'shipments.id')
            ->join('pallet_returns', 'pallet_returns.id', 'model_has_shipments.model_id')
            ->where('model_has_shipments.model_type', 'PalletReturn')
            ->where('pallet_returns.fulfilment_customer_id', $palletReturn->fulfilment_customer_id)
            ->whereIn('shipments.shipper_id', $apiShippers->keys())
            ->orderByDesc('shipments.id')
            ->value('shipments.shipper_id');
        if ($customerShipperId) {
            return ['shipper_id' => $customerShipperId, 'reason' => 'customer'];
        }

        return ['shipper_id' => null, 'reason' => 'batch'];
    }

    /**
     * Fulfilment DS returns go to the end customer's buyers, so the consumer (b2c) rules apply.
     */
    private function ruleShipperId(PalletReturn $palletReturn, float $weight): ?int
    {
        $address = $palletReturn->deliveryAddress;
        if (!$address?->country_id) {
            return null;
        }

        $parcelsWeight = collect(is_array($palletReturn->parcels) ? $palletReturn->parcels : [])->sum(fn ($parcel) => (float) Arr::get($parcel, 'weight'));
        $rules         = $this->getPreferredShippingRules($palletReturn->organisation_id, $palletReturn->fulfilment?->shop_id, ShopTypeEnum::DROPSHIPPING, false);

        return $this->pickPreferredShipperId($rules, $address->country_id, (string) $address->postal_code, (int) round(($parcelsWeight ?: $weight) * 1000));
    }

    /**
     * @return Collection<int, Shipper>
     */
    public function apiShippers(int $organisationId): Collection
    {
        return Shipper::query()
            ->where('organisation_id', $organisationId)
            ->where('status', true)
            ->whereNotNull('api_shipper')
            ->servingShopType(ShopTypeEnum::FULFILMENT)
            ->orderBy('name')
            ->get()
            ->keyBy('id');
    }

    public function rules(): array
    {
        return [
            'pallet_returns'   => ['required', 'array', 'min:1', 'max:'.StorePalletReturnsShipments::MAX_RETURNS],
            'pallet_returns.*' => ['integer'],
            'weight'           => ['required', 'numeric', 'gt:0', 'max:100'],
        ];
    }

    /**
     * @return array{plan: array<int, array{id: int, reference: string, shipper_id: int|null, reason: string}>}
     */
    public function asController(Warehouse $warehouse, ActionRequest $request): array
    {
        $this->initialisationFromWarehouse($warehouse, $request);

        return ['plan' => $this->handle($warehouse, $this->validatedData['pallet_returns'], (float) $this->validatedData['weight'])];
    }
}
