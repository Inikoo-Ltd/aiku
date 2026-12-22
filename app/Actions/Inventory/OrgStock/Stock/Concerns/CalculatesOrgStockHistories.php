<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 01 Apr 2026 15:54:55 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Inventory\OrgStock\Stock\Concerns;

use App\Actions\Inventory\LocationOrgStock\GetLocationOrgStockQuantity;
use App\Actions\Inventory\OrganisationStockHistory\Hydrators\OrganisationStockHistoryHydrateFromOrgStockHistories;
use App\Models\Inventory\GroupStockHistory;
use App\Models\Inventory\Location;
use App\Models\Inventory\LocationOrgStockHistory;
use App\Models\Inventory\OrgStock;
use App\Models\Inventory\OrgStockHistory;
use App\Models\Inventory\OrganisationStockHistory;
use App\Models\Inventory\OrgStockMovement;
use App\Enums\Inventory\OrgStock\OrgStockValuationMethodEnum;
use App\Enums\Inventory\OrgStockMovement\OrgStockMovementClassEnum;
use App\Enums\Inventory\OrgStockMovement\OrgStockMovementReasonEnum;
use App\Enums\Inventory\OrgStockMovement\OrgStockMovementTypeEnum;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

trait CalculatesOrgStockHistories
{
    /** @var array<int, Collection<int, OrgStockMovement>>|null */
    protected ?array $packingConversions = null;

    public function getLppPerSku(OrgStock $orgStock, Carbon $date): float
    {
        return $this->lppPerSkuAt($orgStock, $date->copy()->endOfDay());
    }

    protected function lppPerSkuAt(OrgStock $orgStock, Carbon $at): float
    {
        $moment = $at->format('Y-m-d H:i:s.u');

        $purchase = $this->lastPricedPurchase($orgStock, fn ($query) => $query->where('date', '<=', $moment)->orderBy('date', 'desc')->orderBy('id', 'desc'));
        if ($purchase !== null) {
            return $this->purchaseCostPerSkuAt($orgStock, $purchase, $at);
        }

        $purchase = $this->lastPricedPurchase($orgStock, fn ($query) => $query->where('date', '>', $moment)->orderBy('date')->orderBy('id'));
        if ($purchase !== null) {
            return $this->purchaseCostPerSku($purchase);
        }

        return (float)($orgStock->current_supplier_sku_cost ?? 0);
    }

    private function lastPricedPurchase(OrgStock $orgStock, callable $window): ?object
    {
        return $this->firstPricedPurchase($window(
            OrgStockMovement::on('aiku_no_sticky')->select(['cost_per_sku', 'org_amount', 'quantity', 'date'])
                ->where('org_stock_id', $orgStock->id)
                ->where($this->pricesStock(...))
        )->limit(20)->get());
    }

    /**
     * What the last purchase says one SKO costs at $at, in the packing the SKO has then. A revaluation booked after
     * a conversion states the cost in the present packing, so it replaces the purchase scaled by that conversion:
     * EID-27 was converted from 1 to 12 while its shelf was already counted in packs, then recounted and revalued
     * at 2.54, and its last purchase price stayed at 30.53. A revaluation with no conversion before it corrects
     * what the stock on hand is worth, not the price paid (the Indonesia local costs, INI-751), so it is left out.
     * The revaluation scales only by what the conversions after it add: one that reaches its last location once the
     * stock is revalued is still the same conversion.
     */
    protected function purchaseCostPerSkuAt(OrgStock $orgStock, object $purchase, Carbon $at): float
    {
        $purchasedAt = Carbon::parse($purchase->date);
        $scale       = $this->packingCostScaleBetween($orgStock, $purchasedAt, $at);

        $revaluation = $this->packingConversionsAndRevaluations($orgStock)
            ->filter(fn (OrgStockMovement $movement) => Carbon::parse($movement->date)->gt($purchasedAt) && Carbon::parse($movement->date)->lte($at))
            ->skipUntil(fn (OrgStockMovement $movement) => $movement->reason == OrgStockMovementReasonEnum::UOM)
            ->last(fn (OrgStockMovement $movement) => $movement->reason == OrgStockMovementReasonEnum::REVALUATION);

        if ($revaluation) {
            return (float)$revaluation->cost_per_sku * $scale / $this->packingCostScaleBetween($orgStock, $purchasedAt, Carbon::parse($revaluation->date));
        }

        return $this->purchaseCostPerSku($purchase) * $scale;
    }

    /**
     * @return Collection<int, OrgStockMovement>
     */
    private function packingConversionsAndRevaluations(OrgStock $orgStock): Collection
    {
        $this->packingConversions ??= [];

        return $this->packingConversions[$orgStock->id] ??= OrgStockMovement::on('aiku_no_sticky')
            ->select(['date', 'reason', 'quantity', 'audited_quantity', 'cost_per_sku', 'location_id'])
            ->where('org_stock_id', $orgStock->id)
            ->where(fn ($query) => $query
                ->where(fn ($query) => $query->where('reason', OrgStockMovementReasonEnum::UOM->value)->whereNotNull('audited_quantity'))
                ->orWhere(fn ($query) => $query->where('reason', OrgStockMovementReasonEnum::REVALUATION->value)->where('cost_per_sku', '>', 0)))
            ->orderBy('date')->orderBy('id')
            ->get();
    }

    /**
     * A packing converted after the purchase recounts the same goods in a new unit, so the purchase's cost per
     * SKO scales the other way, as the FIFO layers do (applyPackingChangeToValuation): FGDB-05 in SK kept a
     * last purchase price of 0.11 per single bottle while its SKO had become a box of 192 (HELP-5221). Each
     * change is its UOM rows on different locations within a day, at the ratio of all new counts over all old.
     */
    protected function packingCostScaleBetween(OrgStock $orgStock, Carbon $from, Carbon $to): float
    {
        $conversions = $this->packingConversionsAndRevaluations($orgStock)
            ->filter(fn (OrgStockMovement $movement) => $movement->reason == OrgStockMovementReasonEnum::UOM);

        $scale  = 1.0;
        $change = null;
        $close  = function () use (&$change, &$scale) {
            if ($change && $change['from'] > 0.000001 && $change['to'] > 0.000001) {
                $scale *= $change['from'] / $change['to'];
            }
            $change = null;
        };

        foreach ($conversions as $conversion) {
            $date = Carbon::parse($conversion->date);
            if ($date->lte($from) || $date->gt($to)) {
                continue;
            }
            $locationKey = $conversion->location_id ?? 'none';
            $previous    = abs((float)$conversion->audited_quantity - (float)$conversion->quantity);
            $rowRatio    = $previous > 0.000001 ? abs((float)$conversion->audited_quantity) / $previous : null;
            if ($change && (isset($change['locations'][$locationKey])
                || ($date->gt($change['startedAt']->copy()->addDay()) && !$this->continuesPackingChange($rowRatio, $change['from'] > 0.000001 ? $change['to'] / $change['from'] : 1.0)))) {
                $close();
            }
            $change ??= ['startedAt' => $date, 'from' => 0.0, 'to' => 0.0, 'locations' => []];
            $change['locations'][$locationKey] = true;
            $change['from'] += abs((float)$conversion->audited_quantity - (float)$conversion->quantity);
            $change['to']   += abs((float)$conversion->audited_quantity);
        }
        $close();

        return $scale;
    }

    /**
     * The movements that bring a cost into the stock: purchases, and goods received from production at their
     * recipe cost (INI-633). A production receipt without a cost takes the one the stock already had.
     */
    protected function pricesStock($query): void
    {
        $query->where('type', OrgStockMovementTypeEnum::PURCHASE->value)
            ->orWhere(fn ($query) => $query->where('type', OrgStockMovementTypeEnum::PRODUCTION->value)->where('quantity', '>', 0)->where('cost_per_sku', '>', 0));
    }

    protected function bringsCost(object $movement): bool
    {
        return $movement->type == OrgStockMovementTypeEnum::PURCHASE
            || ($movement->type == OrgStockMovementTypeEnum::PRODUCTION && $movement->quantity > 0 && $movement->cost_per_sku > 0);
    }

    /**
     * A purchase priced only by its org_amount still carries a cost: the FIFO walk reads it that
     * way, so the last purchase price has to agree or the two valuations disagree on the same row.
     */
    protected function firstPurchaseCostPerSku(iterable $purchases): ?float
    {
        $purchase = $this->firstPricedPurchase($purchases);

        return $purchase ? $this->purchaseCostPerSku($purchase) : null;
    }

    protected function firstPricedPurchase(iterable $purchases): ?object
    {
        foreach ($purchases as $purchase) {
            if ($purchase->cost_per_sku > 0 || ($purchase->org_amount > 0 && $purchase->quantity > 0)) {
                return $purchase;
            }
        }

        return null;
    }

    protected function purchaseCostPerSku(object $purchase): float
    {
        return $purchase->cost_per_sku > 0 ? (float)$purchase->cost_per_sku : (float)$purchase->org_amount / (float)$purchase->quantity;
    }

    /**
     * The official per-SKU valuation used for sku_value, margins, product cost and dashboards.
     * FIFO is the chosen method; change it here (and the UI legends) if the official method ever changes.
     *
     * @param array{wac: ?float, fifo: ?float}|null $valuation already computed for the same stock and date
     */
    public function getOfficialPerSku(OrgStock $orgStock, Carbon $date, ?array $valuation = null): float
    {
        $valuation ??= $this->getValuationPerSku($orgStock, $date);

        $officialPerSku = match (OrgStockValuationMethodEnum::official()) {
            OrgStockValuationMethodEnum::FIFO => $valuation['fifo'],
            OrgStockValuationMethodEnum::WAC  => $valuation['wac'],
            OrgStockValuationMethodEnum::LPP  => $this->getLppPerSku($orgStock, $date),
        };

        return $officialPerSku > 0 ? $officialPerSku : $this->getLppPerSku($orgStock, $date);
    }

    public function getWacPerSku(OrgStock $orgStock, Carbon $date): ?float
    {
        return $this->getValuationPerSku($orgStock, $date)['wac'];
    }

    public function getFifoPerSku(OrgStock $orgStock, Carbon $date): ?float
    {
        return $this->getValuationPerSku($orgStock, $date)['fifo'];
    }

    /**
     * The replayed valuation state at $date, or null when the organisation has no WAC
     * start date (no valuation basis). One full movement walk: callers that need both a
     * pre-movement cost and post-movement running values should walk once with this and
     * apply the new movement to the returned state instead of walking twice.
     *
     * @return array{onHand: float, wac: ?float, layers: array<int, array{0: float, 1: float}>, packingChange?: true, packingRatio?: float, packingFrom?: float, packingTo?: float, packingLocations?: array<int|string, true>, packingStartedAt?: string}|null
     */
    public function getValuationState(OrgStock $orgStock, Carbon $date): ?array
    {
        $wacStartDate = $orgStock->organisation->wac_calculations_start_date;
        if (!$wacStartDate) {
            return null;
        }
        $wacStartDate = Carbon::parse($wacStartDate);
        if ($date->copy()->endOfDay()->lt($wacStartDate)) {
            return null;
        }

        $state = $this->initValuationState($orgStock, $wacStartDate);

        $movements = OrgStockMovement::on('aiku_no_sticky')
            ->select(['type', 'reason', 'location_id', 'quantity', 'audited_quantity', 'cost_per_sku', 'org_amount', 'date', 'source_id'])
            ->where('org_stock_id', $orgStock->id)
            ->where('date', '>=', $wacStartDate->copy()->startOfDay()->format('Y-m-d H:i:s.u'))
            ->where('date', '<=', $date->copy()->endOfDay()->format('Y-m-d H:i:s.u'))
            ->orderBy('date')
            ->orderBy('id')
            ->get();

        foreach ($movements as $movement) {
            $this->applyMovementToValuation($state, $movement, $orgStock);
        }

        return $state;
    }

    /**
     * @return array{wac: ?float, fifo: ?float}
     */
    public function valuationFromState(?array $state, OrgStock $orgStock, Carbon $date): array
    {
        if ($state === null) {
            return ['wac' => null, 'fifo' => null];
        }

        $wac  = $state['wac'];
        $fifo = $this->fifoPerSkuFromLayers($state['layers']);
        if ($wac === null || $fifo === null) {
            $lastPurchasePrice = $this->getLppPerSku($orgStock, $date);
        }

        return [
            'wac'  => $wac ?? $lastPurchasePrice,
            'fifo' => $fifo ?? $lastPurchasePrice,
        ];
    }

    /**
     * @return array{wac: ?float, fifo: ?float}
     */
    public function getValuationPerSku(OrgStock $orgStock, Carbon $date): array
    {
        return $this->valuationFromState($this->getValuationState($orgStock, $date), $orgStock, $date);
    }

    /**
     * @return array{onHand: float, wac: ?float, layers: array<int, array{0: float, 1: float}>}
     */
    protected function initValuationState(OrgStock $orgStock, Carbon $valuationStartDate): array
    {
        $onHand = $this->openingOnHand($orgStock, $valuationStartDate);

        $openingCost = $onHand > 0 ? $this->getLppPerSku($orgStock, $valuationStartDate) : null;

        return [
            'onHand' => $onHand,
            'wac'    => $openingCost,
            'layers' => $openingCost !== null ? [[$onHand, $openingCost]] : [],
        ];
    }

    protected function openingOnHand(OrgStock $orgStock, Carbon $valuationStartDate): float
    {
        return (float)OrgStockMovement::on('aiku_no_sticky')
            ->where('org_stock_id', $orgStock->id)
            ->where('date', '<', $valuationStartDate->copy()->startOfDay()->format('Y-m-d H:i:s.u'))
            ->whereNot(fn ($query) => $query->where('type', OrgStockMovementTypeEnum::AUDIT->value)->whereNotNull('source_id'))
            ->sum('quantity');
    }

    /**
     * An Aurora audit carries the counted level, not a change: Aurora booked the difference as
     * its own adjustment rows, so counting the audit too inflates the stock and strands old layers.
     * Stock that comes back on an empty shelf takes the last purchase price of that moment: the price
     * at the end of the day already has a packing conversion booked later that day, which the
     * conversion's own row then applied a second time (CGDB-05 in Aroma, 145 GBP valued at 1.65).
     * A move between locations is an out row and an in row, in either order: the goods are the same, so
     * their layers stay as they are. Taking the oldest layers out and booking the stock back at the average
     * of the rest cost SRBL-44 in AW 2,281 GBP in one move of 168 out of 317.
     */
    protected function applyMovementToValuation(array &$state, object $movement, OrgStock $orgStock): void
    {
        if ($movement->type == OrgStockMovementTypeEnum::AUDIT && $movement->source_id !== null) {
            return;
        }

        $quantity = (float)$movement->quantity;
        if ($movement->reason == OrgStockMovementReasonEnum::UOM) {
            $this->applyPackingChangeToValuation($state, $quantity, $movement->audited_quantity, $movement->location_id ?? 'none', Carbon::parse($movement->date));

            return;
        }
        if (isset($state['packingChange'])) {
            unset($state['packingChange']);
            if ($state['onHand'] <= 0) {
                $state['layers'] = [];
            }
        }
        if ($movement->reason == OrgStockMovementReasonEnum::REVALUATION) {
            $this->applyRevaluation($state, (float)$movement->cost_per_sku);

            return;
        }
        if ($movement->type == OrgStockMovementTypeEnum::LOCATION_TRANSFER) {
            $state['onHand'] += $quantity;

            return;
        }
        if ($this->bringsCost($movement) && $quantity > 0) {
            $cost = $movement->cost_per_sku;
            if (!$cost && $movement->org_amount > 0) {
                $cost = $movement->org_amount / $quantity;
            }
            if ($cost > 0) {
                if ($state['wac'] === null || $state['onHand'] <= 0) {
                    $state['wac'] = (float)$cost;
                } else {
                    $state['wac'] = ($state['onHand'] * $state['wac'] + $quantity * $cost) / ($state['onHand'] + $quantity);
                }
                if ($state['onHand'] <= 0) {
                    $state['layers'] = [];
                }
                $state['layers'][] = [$quantity, (float)$cost];
            }
        } elseif ($quantity > 0) {
            $cost = $this->fifoPerSkuFromLayers($state['layers']) ?? $this->lppPerSkuAt($orgStock, Carbon::parse($movement->date));
            $state['layers'][] = [$quantity, $cost];
        } elseif ($quantity < 0) {
            $this->consumeFifoLayers($state['layers'], -$quantity);
        }
        $state['onHand'] += $quantity;
        if ($state['onHand'] < 0) {
            $state['layers'] = [];
        }
    }

    /**
     * A packing change recounts the same shelf in a new unit: the value stays, so every layer
     * holds more or fewer SKOs at a cost scaled the other way (HELP-4307). It arrives as one
     * movement per location, each carrying the conversion as audited over the location's old
     * count. The ratio is read from the rows, not from the running count, which can differ from
     * the shelf or pass below zero part way through (a negative Production location converted
     * first, HELP-4868). One change is the rows on different locations within a day, even with
     * picks between them: whole-SKO counts give each location a slightly different ratio, so the
     * change is valued at its combined ratio (all new counts over all old counts) and never once
     * per row. A location seen again, or a ratio on the other side of 1, starts the next change (a
     * change reverted minutes later).
     * A change that leaves nothing on hand drops its layers at the next movement.
     */
    protected function applyPackingChangeToValuation(array &$state, float $quantity, mixed $auditedQuantity, int|string $locationKey, Carbon $date): void
    {
        $state['onHand']        += $quantity;
        $state['packingChange'] = true;

        $previousCount = $auditedQuantity === null ? 0.0 : (float)$auditedQuantity - $quantity;
        $countRatio    = abs($previousCount) < 0.000001 || abs((float)$auditedQuantity) < 0.000001 ? null : (float)$auditedQuantity / $previousCount;

        if (!isset($state['packingStartedAt'])
            || isset($state['packingLocations'][$locationKey])
            || ($date->gt(Carbon::parse($state['packingStartedAt'])->addDay()) && !$this->continuesPackingChange($countRatio, $state['packingRatio']))
            || ($countRatio !== null && ($countRatio - 1) * ($state['packingRatio'] - 1) < 0)) {
            $state['packingStartedAt'] = $date->toDateTimeString('microsecond');
            $state['packingRatio']     = 1.0;
            $state['packingFrom']      = 0.0;
            $state['packingTo']        = 0.0;
            $state['packingLocations'] = [];
        }
        $state['packingLocations'][$locationKey] = true;

        if ($countRatio === null || $countRatio <= 0) {
            return;
        }

        $state['packingFrom'] += abs($previousCount);
        $state['packingTo']   += abs((float)$auditedQuantity);

        $batchRatio = $state['packingTo'] / $state['packingFrom'];
        $rescale    = $batchRatio / $state['packingRatio'];

        $state['packingRatio'] = $batchRatio;
        $state['layers']       = array_map(fn ($layer) => [$layer[0] * $rescale, $layer[1] / $rescale], $state['layers']);
        if ($state['wac'] !== null) {
            $state['wac'] /= $rescale;
        }
    }

    /**
     * Warehouses recount a packing change one location at a time, sometimes days apart (TASK-9028: AWHBL-Bag-06
     * in Aroma, 4Y8 recounted in boxes of 25 the day the packing changed, 6W12 and 7Y3 left for later). A later
     * row on a location the change has not reached yet, at the change's own ratio, still belongs to it: starting
     * a new change there would rescale the stock by the same ratio a second time (PRE-217).
     */
    protected function continuesPackingChange(?float $rowRatio, float $changeRatio): bool
    {
        return $rowRatio !== null && $rowRatio > 0 && abs($changeRatio - 1) > 0.000001 && abs($rowRatio / $changeRatio - 1) < 0.15;
    }

    /**
     * A revaluation corrects what the stock on hand is worth without moving any of it: every
     * unit then costs the given price (RevalueOrgStock, HELP-4868).
     */
    protected function applyRevaluation(array &$state, float $costPerSku): void
    {
        if ($costPerSku <= 0) {
            return;
        }

        $state['layers'] = $state['onHand'] > 0 ? [[$state['onHand'], $costPerSku]] : [];
        $state['wac']    = $costPerSku;
    }

    protected function consumeFifoLayers(array &$layers, float $quantity): void
    {
        while ($quantity > 0 && $layers) {
            if ($layers[0][0] > $quantity) {
                $layers[0][0] -= $quantity;

                return;
            }
            $quantity -= $layers[0][0];
            array_shift($layers);
        }
    }

    protected function fifoPerSkuFromLayers(array $layers): ?float
    {
        $totalQuantity = 0;
        $totalValue    = 0;
        foreach ($layers as [$layerQuantity, $layerCost]) {
            $totalQuantity += $layerQuantity;
            $totalValue    += $layerQuantity * $layerCost;
        }

        return $totalQuantity > 0 ? $totalValue / $totalQuantity : null;
    }

    public function getStockQuantity(OrgStock $orgStock, Location $location, ?Carbon $date = null): float
    {
        return GetLocationOrgStockQuantity::run($orgStock, $location, $date);
    }

    public function lastSoldDate(OrgStock $orgStock, Carbon $date): ?Carbon
    {
        $lastSoldData = OrgStockMovement::on('aiku_no_sticky')->select('date')->where('org_stock_id', $orgStock->id)
            ->where('type', OrgStockMovementTypeEnum::PICKED->value)
            ->where('date', '<=', $date->copy()->endOfDay()->format('Y-m-d H:i:s.u'))
            ->orderBy('date', 'desc')->first();
        if ($lastSoldData) {
            return Carbon::parse($lastSoldData->date);
        }

        return null;
    }

    public function nonMovingOneYear(OrgStock $orgStock, Carbon $date, float $quantityOnDate): float
    {
        $firstAssociate = OrgStockMovement::on('aiku_no_sticky')->select('date')->where('org_stock_id', $orgStock->id)
            ->where('type', OrgStockMovementTypeEnum::ASSOCIATE->value)
            ->orderBy('date')->first();

        if ($firstAssociate && Carbon::parse($firstAssociate->date)->lt($date->copy()->subYear())) {
            return 0;
        }

        $sumPickedQuantity = OrgStockMovement::on('aiku_no_sticky')->where('org_stock_id', $orgStock->id)
            ->where('type', OrgStockMovementTypeEnum::PICKED->value)
            ->where('date', '>=', $date->copy()->subYear()->startOfDay()->format('Y-m-d H:i:s.u'))
            ->where('date', '<=', $date->copy()->endOfDay()->format('Y-m-d H:i:s.u'))
            ->sum('quantity');

        $nonMovingQuantity = $quantityOnDate - $sumPickedQuantity;
        if ($nonMovingQuantity < 0) {
            return 0;
        }

        return $nonMovingQuantity;
    }

    protected function wasLocationValid(OrgStock $orgStock, Location $location, Carbon $date, ?Command $command): bool
    {
        $lastMarginalHelper = OrgStockMovement::on('aiku')->select(['type', 'date'])
            ->where('org_stock_id', $orgStock->id)
            ->where('location_id', $location->id)
            ->whereIn('type', [OrgStockMovementTypeEnum::ASSOCIATE, OrgStockMovementTypeEnum::DISASSOCIATE])
            ->where('date', '<=', $date->copy()->endOfDay()->format('Y-m-d H:i:s.u'))->orderBy('date', 'desc')->first();

        if (isset($this->debug) && $this->debug) {
            $command?->warn("{$lastMarginalHelper?->type?->value} ".($lastMarginalHelper ? Carbon::parse($lastMarginalHelper->date)->format('Y-m-d H:i:s.u') : 'N/A'));
        }
        if (!$lastMarginalHelper) {
            if (isset($this->debug) && $this->debug) {
                $command?->error('Location '.$location->slug.' has no stock movements');
            }

            return false;
        }

        if ($lastMarginalHelper->type->value == OrgStockMovementTypeEnum::ASSOCIATE->value) {
            return true;
        }
        $lastHelperDate = Carbon::parse($lastMarginalHelper->date);
        if ($lastHelperDate->lt($date->copy()->startOfDay())) {
            if (isset($this->debug) && $this->debug) {
                $command?->error('Last location is discontinued at '.$lastHelperDate->format('Y-m-d H:i:s.u'));
            }

            return false;
        }

        return true;
    }

    protected function getLocationsIds(OrgStock $orgStock, Carbon $date): array
    {
        return OrgStockMovement::on('aiku_no_sticky')->where('org_stock_id', $orgStock->id)
            ->where('class', OrgStockMovementClassEnum::HELPER)
            ->where('date', '<=', $date->copy()->endOfDay()->format('Y-m-d H:i:s.u'))
            ->distinct('location_id')
            ->pluck('location_id')->toArray();
    }

    protected function persistOrgStockHistories(OrgStock $orgStock, Carbon $date, array $orgStockLocationData, float $costPerSku, ?Carbon $lastSoldDate, $hydratorDelay = 30, ?float $wacPerSku = null, ?float $fifoPerSku = null): void
    {
        if (empty($orgStockLocationData)) {
            LocationOrgStockHistory::where('date', $date->format('Y-m-d'))
                ->where('org_stock_id', $orgStock->id)
                ->delete();

            OrgStockHistory::where('date', $date->format('Y-m-d'))
                ->where('organisation_id', $orgStock->organisation_id)
                ->where('org_stock_id', $orgStock->id)
                ->delete();

            $organisationStockHistory = OrganisationStockHistory::where('date', $date->format('Y-m-d'))->where('organisation_id', $orgStock->organisation_id)->first();
            if ($organisationStockHistory) {
                OrganisationStockHistoryHydrateFromOrgStockHistories::dispatch($organisationStockHistory->id)->delay($hydratorDelay);
            }
        }

        $orgStockHistoryValues = $this->orgStockHistoryValues($date, $orgStockLocationData, $costPerSku, $lastSoldDate, $wacPerSku, $fifoPerSku, fn (float $quantity) => $this->nonMovingOneYear($orgStock, $date, $quantity));

        $organisationStockHistory = $this->organisationStockHistoryForDate($orgStock, $date);

        $orgStockHistory = OrgStockHistory::updateOrCreate(
            [
                'date'            => $date->format('Y-m-d'),
                'organisation_id' => $orgStock->organisation_id,
                'org_stock_id'    => $orgStock->id
            ],
            ['organisation_stock_history_id' => $organisationStockHistory->id] + $orgStockHistoryValues
        );

        foreach ($orgStockLocationData as $orgStockLocation) {
            LocationOrgStockHistory::updateOrCreate(
                [
                    'date'         => $date->format('Y-m-d'),
                    'org_stock_id' => $orgStock->id,
                    'location_id'  => $orgStockLocation['location_id'],
                ],
                [
                    'org_stock_history_id'          => $orgStockHistory->id,
                    'organisation_stock_history_id' => $orgStockHistory->organisation_stock_history_id,
                ] + $this->locationOrgStockHistoryValues($orgStockLocation, $costPerSku, $wacPerSku, $fifoPerSku)
            );
        }

        OrganisationStockHistoryHydrateFromOrgStockHistories::dispatch($organisationStockHistory->id)->delay(30);
    }

    protected function organisationStockHistoryForDate(OrgStock $orgStock, Carbon $date): OrganisationStockHistory
    {
        $groupStockHistory = GroupStockHistory::firstOrCreate(
            [
                'group_id' => $orgStock->group_id,
                'date'     => $date->format('Y-m-d'),
            ],
            [
                'is_week'                           => $date->isFriday(),
                'is_month'                          => $date->isLastOfMonth(),
                'is_year'                           => $date->isEndOfYear(),
                'number_stocks'                     => 0,
                'number_org_stocks_no_stock'        => 0,
                'number_stocks_org_stocks_no_stock' => 0,
                'number_org_stocks'                 => 0,
                'number_out_of_stock_org_stocks'    => 0,
                'number_location_org_stocks'        => 0,
            ]
        );

        return OrganisationStockHistory::firstOrCreate(
            [

                'organisation_id' => $orgStock->organisation_id,
                'date'            => $date->format('Y-m-d')
            ],
            [
                'group_id'                       => $orgStock->group_id,
                'group_stock_history_id'         => $groupStockHistory->id,
                'org_stock_lpp_value'                => 0,
                'grp_stock_lpp_value'                => 0,
                'org_stock_commercial_value'     => 0,
                'grp_stock_commercial_value'     => 0,
                'number_org_stocks'              => 0,
                'number_out_of_stock_org_stocks' => 0,
                'number_location_org_stocks'     => 0,
                'is_week'                        => $date->isFriday(),
                'is_month'                       => $date->isLastOfMonth(),
                'is_year'                        => $date->isEndOfYear(),
            ]
        );
    }

    /**
     * @param callable(float): float $nonMovingOneYear
     */
    protected function orgStockHistoryValues(Carbon $date, array $orgStockLocationData, float $costPerSku, ?Carbon $lastSoldDate, ?float $wacPerSku, ?float $fifoPerSku, callable $nonMovingOneYear): array
    {
        $orgStockQuantity  = 0;
        $orgStockValue     = 0;
        $grpStockValue     = 0;
        $orgStockWacValue  = $wacPerSku === null ? null : 0;
        $grpStockWacValue  = $wacPerSku === null ? null : 0;
        $orgStockFifoValue = $fifoPerSku === null ? null : 0;
        $grpStockFifoValue = $fifoPerSku === null ? null : 0;
        foreach ($orgStockLocationData as $orgStockLocation) {
            if ($orgStockLocation['quantity'] > 0) {
                $orgStockQuantity += $orgStockLocation['quantity'];
                $orgStockValue    += $orgStockLocation['org_stock_lpp_value'];
                $grpStockValue    += $orgStockLocation['grp_stock_lpp_value'];
                if ($wacPerSku !== null) {
                    $orgStockWacValue += $orgStockLocation['org_stock_wac_value'] ?? 0;
                    $grpStockWacValue += $orgStockLocation['grp_stock_wac_value'] ?? 0;
                }
                if ($fifoPerSku !== null) {
                    $orgStockFifoValue += $orgStockLocation['org_stock_fifo_value'] ?? 0;
                    $grpStockFifoValue += $orgStockLocation['grp_stock_fifo_value'] ?? 0;
                }
            }
        }

        return [
            'quantity_in_locations'      => $orgStockQuantity,
            'number_locations'           => count($orgStockLocationData),
            'org_stock_lpp_value'        => $orgStockValue,
            'grp_stock_lpp_value'        => $grpStockValue,
            'org_stock_wac_value'        => $orgStockWacValue,
            'grp_stock_wac_value'        => $grpStockWacValue,
            'org_stock_fifo_value'       => $orgStockFifoValue,
            'grp_stock_fifo_value'       => $grpStockFifoValue,
            'org_stock_commercial_value' => 0,
            'grp_stock_commercial_value' => 0,
            'lpp_per_sku'                => $costPerSku,
            'wac_per_sku'                => $wacPerSku,
            'fifo_per_sku'               => $fifoPerSku,
            'last_sold_date'             => $lastSoldDate,
            'sold_within_1y'             => $lastSoldDate && $lastSoldDate->gte($date->copy()->subYear()),
            'non_moving_1y'              => $nonMovingOneYear((float)$orgStockQuantity),
        ];
    }

    protected function locationOrgStockHistoryValues(array $orgStockLocation, float $costPerSku, ?float $wacPerSku, ?float $fifoPerSku): array
    {
        $quantity      = max(0, $orgStockLocation['quantity']);
        $orgStockValue = max(0, $orgStockLocation['org_stock_lpp_value'] ?? $quantity * $costPerSku);
        $grpStockValue = max(0, $orgStockLocation['grp_stock_lpp_value'] ?? $quantity * $costPerSku);

        return [
            'actual_quantity_in_locations' => $orgStockLocation['quantity'],
            'quantity_in_locations'        => $quantity,
            'org_stock_lpp_value'          => $orgStockValue,
            'grp_stock_lpp_value'          => $grpStockValue,
            'org_stock_wac_value'          => $wacPerSku === null ? null : max(0, $orgStockLocation['org_stock_wac_value'] ?? $quantity * $wacPerSku),
            'grp_stock_wac_value'          => $wacPerSku === null ? null : max(0, $orgStockLocation['grp_stock_wac_value'] ?? $quantity * $wacPerSku),
            'org_stock_fifo_value'         => $fifoPerSku === null ? null : max(0, $orgStockLocation['org_stock_fifo_value'] ?? $quantity * $fifoPerSku),
            'grp_stock_fifo_value'         => $fifoPerSku === null ? null : max(0, $orgStockLocation['grp_stock_fifo_value'] ?? $quantity * $fifoPerSku),
        ];
    }
}
