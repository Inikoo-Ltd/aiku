<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 31 Aug 2024 10:38:41 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Inventory\OrgStockMovement;

use App\Actions\Helpers\CurrencyExchange\GetCurrencyExchange;
use App\Actions\Inventory\LocationOrgStock\AddToLocationOrgStockQuantity;
use App\Actions\Inventory\LocationOrgStock\CalculateValueLocationOrgStock;
use App\Actions\Inventory\LocationOrgStock\StoreLocationOrgStock;
use App\Actions\Inventory\LocationOrgStock\SyncLocationOrgStockQuantityFromMovements;
use App\Actions\Inventory\OrgStock\Stock\Concerns\CalculatesOrgStockHistories;
use App\Actions\Inventory\OrgStockMovement\Traits\WithOrgStockMovementHydrator;
use App\Actions\OrgAction;
use App\Enums\Inventory\OrgStockMovement\OrgStockMovementClassEnum;
use App\Enums\Inventory\OrgStockMovement\OrgStockMovementCostStatusEnum;
use App\Enums\Inventory\OrgStockMovement\OrgStockMovementFlowEnum;
use App\Enums\Inventory\OrgStockMovement\OrgStockMovementReasonEnum;
use App\Enums\Inventory\OrgStockMovement\OrgStockMovementTypeEnum;
use App\Events\BroadcastStockMovement;
use App\Models\Dispatching\Picking;
use App\Models\GoodsIn\Sowing;
use App\Models\Inventory\Location;
use App\Models\Inventory\LocationOrgStock;
use App\Models\Inventory\OrgStockMovement;
use App\Models\Inventory\OrgStock;
use App\Models\Production\JobOrder;
use App\Models\SysAdmin\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class StoreOrgStockMovement extends OrgAction
{
    use CalculatesOrgStockHistories;
    use WithOrgStockMovementHydrator;

    public int $jobTries = 1;

    public string $jobQueue = 'stock-control';

    private ?OrgStock $orgStock = null;

    public function handle(OrgStock $orgStock, Location $location, array $modelData, null|Picking|Sowing $process = null): OrgStockMovement
    {
        data_set($modelData, 'group_id', $location->group_id);
        data_set($modelData, 'organisation_id', $location->organisation_id);
        data_set($modelData, 'warehouse_id', $location->warehouse_id);
        data_set($modelData, 'warehouse_area_id', $location->warehouse_area_id);
        data_set($modelData, 'location_id', $location->id);

        data_set($modelData, 'date', now(), overwrite: false);

        if ($productionCostPerSku = Arr::pull($modelData, 'production_cost_per_sku')) {
            data_set($modelData, 'cost_per_sku', $productionCostPerSku);
        }


        $valuationState = null;
        if (!Arr::has($modelData, 'org_amount') && Arr::has($modelData, 'quantity')) {
            $valuationState = $this->getValuationState($orgStock, now());
            $valuation      = $this->valuationFromState($valuationState, $orgStock, now());

            $orgAmount = $modelData['quantity'] * ($productionCostPerSku ?? $this->getOfficialPerSku($orgStock, now(), $valuation));
            data_set($modelData, 'org_amount', round($orgAmount, 3));
        }

        data_set($modelData, 'grp_amount', Arr::get($modelData, 'org_amount') * GetCurrencyExchange::run($orgStock->organisation->currency, $orgStock->group->currency), overwrite: false);

        $class = OrgStockMovementClassEnum::MOVEMENT;
        if (in_array($modelData['type'], [
            OrgStockMovementTypeEnum::ASSOCIATE,
            OrgStockMovementTypeEnum::DISASSOCIATE,
            OrgStockMovementTypeEnum::AUDIT
        ])) {
            $class = OrgStockMovementClassEnum::HELPER;
        }

        data_set($modelData, 'class', $class);

        if (in_array($modelData['type'], [
            OrgStockMovementTypeEnum::AUDIT,
            OrgStockMovementTypeEnum::ASSOCIATE,
            OrgStockMovementTypeEnum::DISASSOCIATE,

        ])) {
            $flow = OrgStockMovementFlowEnum::AUDIT;
        } elseif ($modelData['quantity'] < 0) {
            $flow = OrgStockMovementFlowEnum::OUT;
        } else {
            $flow = OrgStockMovementFlowEnum::IN;
        }

        data_set($modelData, 'flow', $flow);

        if ($process) {
            $parent = null;

            if ($process instanceof Picking) {
                $parent = $process->deliveryNote;
            } elseif ($process instanceof Sowing) {
                $parent = $process->return ?? $process->stockDelivery;
            }

            if ($parent) {
                data_set($modelData, 'parent_type', class_basename($parent));
                data_set($modelData, 'parent_id', $parent->id);
            }
        }

        $batches = Arr::pull($modelData, 'batches', []);

        $runningQuantity    = null;
        $runningQuantityOrg = null;

        [$orgStockMovement, $locationOrgStock] = DB::transaction(function () use ($orgStock, $location, $modelData, $batches, $class, &$runningQuantity, &$runningQuantityOrg) {
            $locationOrgStock = LocationOrgStock::where('location_id', $location->id)->where('org_stock_id', $orgStock->id)->lockForUpdate()->first();
            if (!$locationOrgStock && $this->strict && $class === OrgStockMovementClassEnum::MOVEMENT && $modelData['quantity'] > 0) {
                $locationOrgStock = $this->relinkLocation($orgStock, $location, $modelData);
            }
            $locationOrgStock?->setRelation('orgStock', $orgStock)->setRelation('location', $location);
            if ($locationOrgStock?->organisation_id === $orgStock->organisation_id) {
                $locationOrgStock->setRelation('organisation', $orgStock->organisation);
            }

            /** @var OrgStockMovement $orgStockMovement */
            $orgStockMovement = $orgStock->orgStockMovements()->create($modelData);

            if ($locationOrgStock) {
                if ($this->strict) {
                    AllocateOrgStockMovementBatches::run($orgStockMovement, (float)$locationOrgStock->quantity, $batches);
                    $runningQuantity    = AddToLocationOrgStockQuantity::run($locationOrgStock, (float)$orgStockMovement->quantity);
                    $runningQuantityOrg = DB::table('location_org_stocks')->where('org_stock_id', $orgStock->id)->sum('quantity');
                } else {
                    SyncLocationOrgStockQuantityFromMovements::run($locationOrgStock);
                }
            }

            return [$orgStockMovement, $locationOrgStock];
        });

        if ($locationOrgStock) {
            if ($this->strict) {
                $lppPerSku = $this->getLppPerSku($orgStock, now());

                if ($valuationState !== null) {
                    $this->applyMovementToValuation($valuationState, $orgStockMovement, $orgStock);
                    $valuation = $this->valuationFromState($valuationState, $orgStock, now());
                } else {
                    $valuation = $this->getValuationPerSku($orgStock, now());
                }

                $orgStockMovement->update([
                    'running_quantity'           => $runningQuantity,
                    'running_quantity_org_stock' => $runningQuantityOrg,
                    'running_lpp_value'          => round($runningQuantityOrg * $lppPerSku, 2),
                    'running_wac_value'          => $valuation['wac'] === null ? null : round($runningQuantityOrg * $valuation['wac'], 2),
                    'running_fifo_value'         => $valuation['fifo'] === null ? null : round($runningQuantityOrg * $valuation['fifo'], 2),
                ]);


                BroadcastStockMovement::dispatch($locationOrgStock);
            }
            CalculateValueLocationOrgStock::dispatch($locationOrgStock->id);
        }

        $orgStockMovement->setRelation('orgStock', $orgStock);
        $this->hydrateOrgStockMovement($orgStockMovement);

        $process?->update(
            [
                'org_stock_movement_id' => $orgStockMovement->id,
            ]
        );

        return $orgStockMovement;
    }

    /**
     * A movement to a location the SKO was taken off (a pick cancelled after the location was
     * disassociated) would otherwise be saved without moving any stock (INI-637). The link is
     * restored dated just before the movement, since a location's level is its last helper plus
     * the movements dated after it. Only stock coming back relinks: anything taken out after the
     * disassociation was already in the stock its write-off removed.
     */
    private function relinkLocation(OrgStock $orgStock, Location $location, array $modelData): ?LocationOrgStock
    {
        OrgStock::whereKey($orgStock->id)->lockForUpdate()->first();

        $locationOrgStock = LocationOrgStock::where('location_id', $location->id)->where('org_stock_id', $orgStock->id)->lockForUpdate()->first();
        if (!$locationOrgStock) {
            $date = Carbon::parse($modelData['date']);
            // a movement dated before the disassociation (a split of an old pick) is already written off by it
            if (OrgStockMovement::where('org_stock_id', $orgStock->id)->where('location_id', $location->id)
                ->where('class', OrgStockMovementClassEnum::HELPER)->where('date', '>=', $date->format('Y-m-d H:i:s.u'))->exists()) {
                return null;
            }

            StoreLocationOrgStock::make()->action(
                $orgStock,
                $location,
                ['date' => $date->copy()->subMicrosecond()->format('Y-m-d H:i:s.u')],
                user: User::find(Arr::get($modelData, 'user_id'))
            );
            $locationOrgStock = LocationOrgStock::where('location_id', $location->id)->where('org_stock_id', $orgStock->id)->lockForUpdate()->firstOrFail();
        }

        return $locationOrgStock;
    }

    public function rules(): array
    {
        $rules = [
            'date'             => ['sometimes', 'date'],
            'quantity'         => ['sometimes', 'nullable', 'numeric'],
            'audited_quantity' => ['sometimes', 'nullable', 'numeric'],
            'org_amount'       => ['sometimes', 'numeric'],
            'data'             => ['sometimes', 'array'],
            'type'             => ['required', Rule::enum(OrgStockMovementTypeEnum::class)],
            'is_delivered'     => ['sometimes', 'boolean'],
            'is_received'      => ['sometimes', 'boolean'],
            'fixed'            => ['sometimes', 'boolean'],
            'user_id'          => ['sometimes', 'nullable', 'numeric'],
            'reason'           => ['sometimes', 'nullable', Rule::enum(OrgStockMovementReasonEnum::class)],
            'note'             => ['sometimes', 'nullable', 'string'],
            'parent_type'      => ['sometimes', 'nullable', Rule::in([class_basename(JobOrder::class)])],
            'parent_id'        => ['required_with:parent_type', 'nullable', 'integer'],
            'production_cost_per_sku' => ['sometimes', 'nullable', 'numeric', 'gt:0'],
            'batches'                 => ['sometimes', 'array'],
            'batches.*.batch_code_id' => ['required', 'integer', Rule::exists('batch_codes', 'id')->where('org_stock_id', $this->orgStock?->id)],
            'batches.*.quantity'      => ['required', 'numeric', 'gt:0'],
        ];

        if (!$this->strict) {
            $rules['note']               = ['sometimes', 'nullable', 'string', 'max:1024'];
            $rules['fetched_at']         = ['sometimes', 'date'];
            $rules['source_id']          = ['sometimes', 'string'];
            $rules['is_migration_point'] = ['sometimes', 'boolean'];
            $rules['cost_per_sku']       = ['sometimes', 'nullable', 'numeric'];
            $rules['cost_status']        = ['sometimes', 'nullable', Rule::enum(OrgStockMovementCostStatusEnum::class)];
        }

        return $rules;
    }

    public function action(OrgStock $orgStock, Location $location, array $modelData, int $hydratorsDelay = 0, bool $strict = true): OrgStockMovement
    {
        $this->asAction       = true;
        $this->hydratorsDelay = $hydratorsDelay;
        $this->strict         = $strict;
        $this->orgStock       = $orgStock;

        $this->initialisation($orgStock->organisation, $modelData);

        return $this->handle($orgStock, $location, $this->validatedData);
    }

}
