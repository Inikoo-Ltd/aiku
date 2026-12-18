<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026, Sanur, Bali, Indonesia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Fulfilment\PalletReturn;

use App\Actions\Dispatching\Shipment\FetchShipmentLabel;
use App\Actions\Dispatching\Shipment\StoreShipment;
use App\Actions\Fulfilment\PalletReturn\Json\GetPalletReturnsShipperPlan;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\Inventory\WithFulfilmentWarehouseEditAuthorisation;
use App\Enums\Fulfilment\PalletReturn\PalletReturnAttachmentScopeEnum;
use App\Enums\Fulfilment\PalletReturn\PalletReturnStateEnum;
use App\Enums\Fulfilment\PalletReturn\PalletReturnTypeEnum;
use App\Models\Dispatching\Shipper;
use App\Models\Fulfilment\PalletReturn;
use App\Models\Inventory\Warehouse;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

/**
 * HELP-5055. Labels for a batch of fulfilment orders. Each return goes with the API shipper staff confirmed for it, else
 * the one GetPalletReturnsShipperPlan suggests, else the batch shipper. Each return gets its own result, so one refused by
 * the carrier never stops the others, and a return that already has a label is never labelled again.
 */
class StorePalletReturnsShipments extends OrgAction
{
    use WithFulfilmentWarehouseEditAuthorisation;

    public const int MAX_RETURNS = 50;

    public const array LABELLABLE_STATES = [
        PalletReturnStateEnum::CONFIRMED,
        PalletReturnStateEnum::PICKING,
        PalletReturnStateEnum::PICKED,
    ];

    /**
     * @param  array<int, int>  $palletReturnIds
     * @param  array<int|string, int>  $shipperIdsByReturn
     * @return array<int, array{id: int, reference: string, shipper: string|null, status: string, message: string|null}>
     */
    public function handle(Warehouse $warehouse, Shipper $batchShipper, array $palletReturnIds, float $weight, array $shipperIdsByReturn = []): array
    {
        $plan        = GetPalletReturnsShipperPlan::make();
        $apiShippers = $plan->apiShippers($warehouse->organisation_id);

        return PalletReturn::query()
            ->where('warehouse_id', $warehouse->id)
            ->whereIn('id', $palletReturnIds)
            ->with(['deliveryAddress', 'fulfilment', 'fulfilmentCustomer'])
            ->orderBy('id')
            ->get()
            ->map(function (PalletReturn $palletReturn) use ($plan, $apiShippers, $batchShipper, $weight, $shipperIdsByReturn) {
                $shipper = $this->shipperFor($palletReturn, $plan, $apiShippers, $batchShipper, $weight, $shipperIdsByReturn);

                return [
                    'id'        => $palletReturn->id,
                    'reference' => $palletReturn->reference,
                    'shipper'   => $shipper->name,
                    ...$this->label($palletReturn, $shipper, $weight),
                ];
            })
            ->all();
    }

    /**
     * @param  Collection<int, Shipper>  $apiShippers
     * @param  array<int|string, int>  $shipperIdsByReturn
     */
    private function shipperFor(PalletReturn $palletReturn, GetPalletReturnsShipperPlan $plan, Collection $apiShippers, Shipper $batchShipper, float $weight, array $shipperIdsByReturn): Shipper
    {
        $chosenShipperId = Arr::get($shipperIdsByReturn, $palletReturn->id);
        if ($chosenShipperId && $apiShippers->has($chosenShipperId)) {
            return $apiShippers->get($chosenShipperId);
        }

        $suggestedShipperId = $plan->suggestShipper($palletReturn, $apiShippers, $weight)['shipper_id'];

        return $suggestedShipperId ? $apiShippers->get($suggestedShipperId) : $batchShipper;
    }

    /**
     * @return array{status: string, message: string|null}
     */
    private function label(PalletReturn $palletReturn, Shipper $shipper, float $weight): array
    {
        if ($refusal = $this->refusal($palletReturn)) {
            return ['status' => 'skipped', 'message' => $refusal];
        }

        if ($palletReturn->attachments()->wherePivot('scope', PalletReturnAttachmentScopeEnum::SHIPPING_LABEL->value)->exists()) {
            return ['status' => 'existing', 'message' => __('The customer attached their own label')];
        }

        $existingTracking = $palletReturn->shipments()->value('tracking');
        if ($existingTracking !== null) {
            return ['status' => 'existing', 'message' => __('Already has a label: :tracking', ['tracking' => $existingTracking])];
        }

        if (!$this->hasParcelWeights($palletReturn)) {
            $palletReturn->update(['parcels' => [['weight' => $weight, 'dimensions' => $palletReturn->fulfilmentCustomer->usualParcelDimensions()]]]);
        }

        try {
            $shipment = FetchShipmentLabel::run(StoreShipment::run($palletReturn, $shipper, []));
        } catch (ValidationException $e) {
            return ['status' => 'error', 'message' => implode(' ', array_unique(Arr::flatten($e->errors())))];
        }

        return ['status' => 'created', 'message' => $shipment->tracking];
    }

    private function refusal(PalletReturn $palletReturn): ?string
    {
        if ($palletReturn->type === PalletReturnTypeEnum::PALLET) {
            return __('Whole pallets go with the pallet carrier: add its tracking by hand');
        }

        if ($palletReturn->is_shipping_by_external) {
            return __('The sales channel arranges the label');
        }

        if (!in_array($palletReturn->state, self::LABELLABLE_STATES, true)) {
            return __('Only confirmed, picking or picked returns get a label');
        }

        return null;
    }

    private function hasParcelWeights(PalletReturn $palletReturn): bool
    {
        $parcels = $palletReturn->parcels;

        return is_array($parcels) && array_is_list($parcels) && $parcels !== []
            && collect($parcels)->every(fn ($parcel) => (float) Arr::get($parcel, 'weight') > 0);
    }

    public function rules(): array
    {
        return [
            'pallet_returns'   => ['required', 'array', 'min:1', 'max:'.self::MAX_RETURNS],
            'pallet_returns.*' => ['integer'],
            'weight'           => ['required', 'numeric', 'gt:0', 'max:100'],
            'shipper_id'       => [
                'required',
                'integer',
                Rule::exists(Shipper::class, 'id')
                    ->where('organisation_id', $this->organisation->id)
                    ->where('status', true)
                    ->whereNotNull('api_shipper'),
            ],
            'shippers'   => ['sometimes', 'array'],
            'shippers.*' => [
                'integer',
                Rule::exists(Shipper::class, 'id')
                    ->where('organisation_id', $this->organisation->id)
                    ->where('status', true)
                    ->whereNotNull('api_shipper'),
            ],
        ];
    }

    /**
     * @return array<int, array{id: int, reference: string, shipper: string|null, status: string, message: string|null}>
     */
    public function asController(Warehouse $warehouse, ActionRequest $request): array
    {
        $this->initialisationFromWarehouse($warehouse, $request);

        return $this->handle(
            $warehouse,
            Shipper::find($this->validatedData['shipper_id']),
            $this->validatedData['pallet_returns'],
            (float) $this->validatedData['weight'],
            $this->validatedData['shippers'] ?? []
        );
    }

    /**
     * @param  array<int, array{id: int, reference: string, shipper: string|null, status: string, message: string|null}>  $results
     * @return array{results: array<int, array{id: int, reference: string, shipper: string|null, status: string, message: string|null}>}
     */
    public function jsonResponse(array $results): array
    {
        return ['results' => $results];
    }
}
