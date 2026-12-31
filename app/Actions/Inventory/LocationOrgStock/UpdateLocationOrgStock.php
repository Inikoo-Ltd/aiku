<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 30 Aug 2024 19:44:08 Central Indonesia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Inventory\LocationOrgStock;

use App\Actions\Inventory\Location\Hydrators\LocationHydrateOrgStocks;
use App\Actions\Inventory\OrgStock\Hydrators\OrgStockHydrateQuantityInLocations;
use App\Actions\Inventory\OrgStock\SetOrgStockPickingLocation;
use App\Actions\Inventory\OrgStock\Stock\CalculateOrgStockCurrentStockHistories;
use App\Actions\OrgAction;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\Inventory\LocationStock\LocationStockTypeEnum;
use App\Http\Resources\Inventory\LocationOrgStockResource;
use App\Models\Inventory\LocationOrgStock;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;

class UpdateLocationOrgStock extends OrgAction
{
    use WithActionUpdate;
    use WithLocationOrgStockActionAuthorisation;

    private bool $fromRequest = false;
    private LocationOrgStock $locationOrgStock;


    public function handle(LocationOrgStock $locationOrgStock, array $modelData): LocationOrgStock
    {
        if (Arr::get($modelData, 'type') == LocationStockTypeEnum::PICKING->value) {
            $this->turnOtherPickingLocationsIntoStoring($locationOrgStock);
        }


        $dropshippingPriority = Arr::pull($modelData, 'set_as_priority_dropshipping');
        if ($dropshippingPriority) {
            data_set($modelData, 'default_dropshipping_picking_location', $dropshippingPriority);

            $locationOrgStock->orgStock->locationOrgStocks()->whereNot('location_org_stocks.id', $locationOrgStock->id)->update([
                'default_dropshipping_picking_location' => false
            ]);
        }

        $wholesalePriority = Arr::pull($modelData, 'set_as_priority_wholesale', null);
        if ($wholesalePriority) {
            data_set($modelData, 'default_wholesale_picking_location', $wholesalePriority);

            $locationOrgStock->orgStock->locationOrgStocks()->whereNot('location_org_stocks.id', $locationOrgStock->id)->update([
                'default_wholesale_picking_location'    => false
            ]);
        }

        $settingKeys = ['min_stock', 'max_stock', 'replenishment_stock'];

        if (Arr::hasAny($modelData, $settingKeys)) {
            $currSettings = $locationOrgStock->settings ?? [];
            $newSettings = [];

            foreach ($settingKeys as $key) {
                $value = Arr::pull($modelData, $key, data_get($currSettings, $key));
                if (!is_null($value)) {
                    $newSettings[$key] = $value;
                }
            }

            data_set($modelData, 'settings', $newSettings);
        }

        $locationOrgStock = $this->update($locationOrgStock, $modelData, ['data']);

        if ($locationOrgStock->wasChanged('quantity')) {
            OrgStockHydrateQuantityInLocations::run($locationOrgStock->org_stock_id);
            CalculateOrgStockCurrentStockHistories::dispatch($locationOrgStock->org_stock_id);
            LocationHydrateOrgStocks::dispatch($locationOrgStock->location);
        }

        SetOrgStockPickingLocation::dispatch($locationOrgStock->org_stock_id)->delay(2);

        return $locationOrgStock;
    }

    private function turnOtherPickingLocationsIntoStoring(LocationOrgStock $locationOrgStock): void
    {
        foreach (
            LocationOrgStock::where('type', LocationStockTypeEnum::PICKING->value)->where('org_stock_id', $locationOrgStock->org_stock_id)
                ->where('id', '!=', $locationOrgStock->id)->get() as $otherLocationOrgStock
        ) {
            UpdateLocationOrgStock::make()->action($otherLocationOrgStock, ['type' => LocationStockTypeEnum::STORING->value]);
        }
    }

    public function rules(): array
    {
        $rules = [
            'data'                              => ['sometimes', 'array'],
            'settings'                          => ['sometimes', 'array'],
            'notes'                             => ['sometimes', 'nullable', 'string', 'max:255'],
            'picking_priority'                  => ['sometimes', 'integer'],
            'type'                              => ['sometimes', Rule::enum(LocationStockTypeEnum::class)],
            'min_stock'                         => ['sometimes', 'numeric', 'nullable', 'min:0'],
            'max_stock'                         => ['sometimes', 'numeric', 'nullable', 'min:0'],
            'replenishment_stock'               => ['sometimes', 'numeric', 'nullable', 'min:0'],
            'set_as_priority_dropshipping'      => ['sometimes', 'boolean'],
            'set_as_priority_wholesale'         => ['sometimes', 'boolean'],
        ];

        if (!$this->fromRequest) {
            $rules['quantity'] = ['sometimes', 'numeric'];
        }

        if (!$this->strict) {
            $rules['audited_at']      = ['date'];
            $rules['last_fetched_at'] = ['sometimes', 'date'];

            $rules['source_stock_id']    = ['sometimes', 'string', 'max:255'];
            $rules['source_location_id'] = ['sometimes', 'string', 'max:255'];
        }

        return $rules;
    }

    /**
     * Only the levels sent are checked, against the stored value of the one left out, so a row saved upside down
     * before this rule can still have its other settings changed.
     */
    public function afterValidator(Validator $validator): void
    {
        if (!$this->strict || $validator->errors()->isNotEmpty()) {
            return;
        }

        $data     = $validator->getData();
        $settings = is_array($data['settings'] ?? null) ? $data['settings'] : [];
        $sent     = Arr::only([...$settings, ...$data], ['min_stock', 'max_stock']);
        if ($sent === []) {
            return;
        }

        $levels = [...Arr::only($this->locationOrgStock->settings ?? [], ['min_stock', 'max_stock']), ...$sent];
        $min    = $levels['min_stock'] ?? null;
        $max    = $levels['max_stock'] ?? null;

        if (is_numeric($min) && is_numeric($max) && (float) $min > (float) $max) {
            $validator->errors()->add(array_key_exists('min_stock', $sent) ? 'min_stock' : 'max_stock', __('Minimum stock cannot be greater than maximum stock'));
        }
    }

    public function action(LocationOrgStock $locationOrgStock, array $modelData, int $hydratorsDelay = 0, bool $strict = true, bool $audit = true): LocationOrgStock
    {
        if (!$audit) {
            LocationOrgStock::disableAuditing();
        }
        $this->hydratorsDelay   = $hydratorsDelay;
        $this->strict           = $strict;
        $this->asAction         = true;
        $this->locationOrgStock = $locationOrgStock;
        $this->initialisation($locationOrgStock->organisation, $modelData);

        return $this->handle($locationOrgStock, $this->validatedData);
    }

    public function asController(LocationOrgStock $locationOrgStock, ActionRequest $request): LocationOrgStock
    {
        $this->fromRequest      = true;
        $this->locationOrgStock = $locationOrgStock;
        $this->initialisation($locationOrgStock->organisation, $request);

        return $this->handle($locationOrgStock, $this->validatedData);
    }

    public function jsonResponse(LocationOrgStock $locationOrgStock): LocationOrgStockResource
    {
        return new LocationOrgStockResource($locationOrgStock);
    }
}
