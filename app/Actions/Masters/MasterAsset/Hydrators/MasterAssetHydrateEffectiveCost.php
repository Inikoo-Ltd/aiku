<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 26 Jul 2026 14:40:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Masters\MasterAsset\Hydrators;

use App\Actions\Helpers\CurrencyExchange\GetCurrencyExchange;
use App\Models\Catalogue\Shop;
use App\Models\Inventory\OrgStock;
use App\Models\Masters\MasterAsset;
use App\Models\Masters\MasterShop;
use App\Models\Production\Artefact;
use App\Models\Production\ManufacturePayBand;
use App\Models\SysAdmin\Organisation;
use Illuminate\Console\Command;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Computes master_assets.effective_cost: the cost of one outer in group currency, each trade unit
 * averaged across the organisations that stock it, weighted by their available stock
 * (sales are served where the stock is). Falls back to a simple average when nothing
 * is in stock anywhere. A trade unit made in-house counts only the organisations making it; on a master shop
 * its maker does not sell in, it counts only the organisations selling there, at what they paid (HELP-5366).
 * Per-org cost: stock value (FIFO) per SKO, or last purchase price, or current supplier cost,
 * / packed_in * trade unit quantity, org → group currency. A value above the price and over 3x the cheapest
 * organisation is left out; organisations over 3x apart are flagged. The per-org breakdown is kept in
 * data.effective_cost_breakdown for the Cost price hover on the pricing page (HELP-5221).
 */
class MasterAssetHydrateEffectiveCost implements ShouldBeUnique
{
    use AsAction;

    public string $jobQueue = 'low-priority';

    public string $commandSignature = 'master_assets:hydrate_effective_cost {master_shop? : master shop slug, all if omitted} {--dry_run : report what would change and the biggest movers, save nothing}';

    /** @var array<int, float|null> */
    private array $orgToGroupRate = [];

    /** @var array<string, float|null> */
    private array $productionUnitCosts = [];

    /** @var array<int, string|null> */
    private array $organisationCodes = [];

    /** @var array<int, array<int, int>> */
    private array $sellingOrganisationIds = [];

    public function getJobUniqueId(MasterAsset $masterAsset): string
    {
        return (string) $masterAsset->id;
    }

    /**
     * Any change to an org stock's cost inputs invalidates the effective cost of every
     * master asset built from its trade units, so re-hydrate them instead of waiting
     * for the nightly sweep.
     */
    public static function dispatchForOrgStock(OrgStock $orgStock): void
    {
        $tradeUnitIds = $orgStock->tradeUnits()->pluck('trade_units.id');

        if ($tradeUnitIds->isEmpty()) {
            return;
        }

        MasterAsset::where('status', true)
            ->where('is_main', true)
            ->whereIn('id', DB::table('model_has_trade_units')
                ->where('model_type', 'MasterAsset')
                ->whereIn('trade_unit_id', $tradeUnitIds)
                ->pluck('model_id'))
            ->each(fn (MasterAsset $masterAsset) => self::dispatch($masterAsset));
    }

    public function handle(MasterAsset $masterAsset): void
    {
        [$cost, $breakdown] = $this->calculate($masterAsset);

        $effectiveCost = $cost === null ? null : round($cost, 4);
        $data          = $masterAsset->data ?? [];
        $changes       = [];

        if (($masterAsset->effective_cost === null ? null : (float) $masterAsset->effective_cost) !== $effectiveCost) {
            $changes['effective_cost'] = $effectiveCost;
        }

        if (($data['effective_cost_breakdown'] ?? null) != $breakdown) {
            if ($breakdown === null) {
                unset($data['effective_cost_breakdown']);
            } else {
                $data['effective_cost_breakdown'] = $breakdown;
            }
            $changes['data'] = $data;
        }

        if ($changes) {
            $masterAsset->timestamps = array_key_exists('effective_cost', $changes);
            $masterAsset->updateQuietly($changes);
            $masterAsset->timestamps = true;
        }
    }

    /**
     * The effective cost once one stock is bought at a new price: its share of the cost moves by
     * the price change and the rest stays, so a bundle moves by that component's part only.
     */
    public function costWithStockPriceChange(MasterAsset $masterAsset, int $stockId, float $priceRatio): ?float
    {
        if ($masterAsset->effective_cost === null) {
            return null;
        }

        $currentCost = $this->calculate($masterAsset)[0];
        $newCost     = $this->calculate($masterAsset, $stockId, $priceRatio)[0];

        if (!$currentCost || $newCost === null) {
            return null;
        }

        return round((float) $masterAsset->effective_cost * $newCost / $currentCost, 4);
    }

    /**
     * One outer in group currency: each trade unit at the average unit cost of the organisations costing it,
     * weighted by the units each has available (sales are served where the stock is), or a plain average when
     * none has stock, times its quantity in the outer. Null when no trade unit has a cost.
     *
     * Each organisation's value is its stock value (FIFO), or its last purchase price, or the current supplier
     * cost when it has none (HELP-5221). Values that must be a units/packs mix-up are left out (see leaveOutOutliers);
     * a cost at or above the price is flagged. The breakdown says, per trade unit and organisation, which value
     * was used, its share of the average and the alternatives, so the pricing page can show where the cost comes from.
     *
     * @return array{0: float|null, 1: array|null}
     */
    private function calculate(MasterAsset $masterAsset, ?int $repricedStockId = null, float $priceRatio = 1): array
    {
        $total      = 0.0;
        $costed     = false;
        $flagged    = false;
        $tradeUnits = [];
        $toGroup    = fn (int $organisationId) => $this->getOrgToGroupRate($organisationId);
        $priceInGroupCurrency = self::priceInGroupCurrency($masterAsset);

        foreach ($masterAsset->tradeUnits as $tradeUnit) {
            $quantity    = (float) $tradeUnit->pivot->quantity;
            $sellingIds  = $this->sellingOrganisationIds((int) $masterAsset->master_shop_id);
            $orgStocks   = self::costingOrgStocks($tradeUnit->orgStocks, $toGroup, $sellingIds);
            $makersOnly  = $orgStocks->every(fn (OrgStock $orgStock) => $orgStock->is_made_in_house)
                && $orgStocks->count() < $tradeUnit->orgStocks->count();
            $buyerMax    = $tradeUnit->orgStocks->reject(fn (OrgStock $orgStock) => $orgStock->is_made_in_house)
                ->map(fn (OrgStock $orgStock) => self::skuCost($orgStock) / (float) ($orgStock->packed_in ?: 1) * (float) $toGroup($orgStock->organisation_id))
                ->max();
            $costingIds  = $orgStocks->pluck('id')->all();

            $lines = [];
            foreach ($tradeUnit->orgStocks as $orgStock) {
                $rate     = $toGroup($orgStock->organisation_id);
                $packedIn = (float) ($orgStock->packed_in ?: 1);
                $perOuter = fn ($skuCost) => $rate && (float) $skuCost > 0 ? round((float) $skuCost / $packedIn * $rate * $quantity, 4) : null;
                [$source, $skuCost] = self::skuCostWithSource($orgStock);

                $line = [
                    'organisation_id' => $orgStock->organisation_id,
                    'organisation'    => $this->organisationCode($orgStock->organisation_id),
                    'org_stock_id'    => $orgStock->id,
                    'org_stock'       => $orgStock->code,
                    'source'          => $source,
                    'packed_in'       => $packedIn,
                    'available'       => max(0, (float) $orgStock->quantity_available),
                    'fifo'            => $perOuter($orgStock->sku_value),
                    'lpp'             => $perOuter($orgStock->lpp_per_sku),
                    'supplier'        => $perOuter($orgStock->current_supplier_sku_cost),
                    'unit_cost'       => null,
                    'cost'            => null,
                    'share'           => 0.0,
                    'excluded'        => null,
                ];

                if (!in_array($orgStock->id, $costingIds, true)) {
                    $line['excluded'] = $orgStock->is_made_in_house && !in_array($orgStock->organisation_id, $sellingIds) ? 'maker' : 'buys_from_maker';
                } elseif (!$rate || $skuCost <= 0) {
                    $line['excluded'] = 'no_cost';
                } else {
                    if ($repricedStockId !== null && $orgStock->stock_id === $repricedStockId) {
                        $skuCost *= $priceRatio;
                    }
                    $unitCost = $skuCost / $packedIn * $rate;
                    if ($makersOnly) {
                        $floor    = ($this->productionUnitCost($orgStock->organisation_id, $tradeUnit->id) ?? 0) * $rate;
                        $floored  = max($unitCost, $buyerMax ? min($floor, $buyerMax) : $floor);
                        if ($floored > $unitCost) {
                            $line['source'] = 'production';
                        }
                        $unitCost = $floored;
                    }
                    $line['unit_cost'] = $unitCost;
                    $line['cost']      = round($unitCost * $quantity, 4);
                }

                $lines[] = $line;
            }

            [$lines, $outlierFlag, $disagree] = self::leaveOutOutliers($lines, $priceInGroupCurrency);
            $flagged = $flagged || $outlierFlag;

            $counted = array_filter($lines, fn (array $line) => $line['excluded'] === null);
            if (!$counted) {
                $tradeUnits[] = ['code' => $tradeUnit->code, 'quantity' => $quantity, 'weighted' => false, 'disagree' => $disagree, 'cost' => null, 'organisations' => $this->stripUnitCost($lines)];
                continue;
            }

            $weights  = array_sum(array_map(fn (array $line) => $line['available'], $counted));
            $weighted = $weights > 0;
            $unitCost = 0.0;
            foreach ($counted as $key => $line) {
                $share                 = $weighted ? $line['available'] / $weights : 1 / count($counted);
                $lines[$key]['share']  = round($share, 4);
                $unitCost             += $line['unit_cost'] * $share;
            }

            $costed       = true;
            $total       += $unitCost * $quantity;
            $tradeUnits[] = ['code' => $tradeUnit->code, 'quantity' => $quantity, 'weighted' => $weighted, 'disagree' => $disagree, 'cost' => round($unitCost * $quantity, 4), 'organisations' => $this->stripUnitCost($lines)];
        }

        if (!$tradeUnits) {
            return [null, null];
        }

        $abovePrice = $costed && $priceInGroupCurrency > 0 && $total >= $priceInGroupCurrency;

        return [$costed ? $total : null, ['flagged' => $flagged || $abovePrice, 'above_price' => $abovePrice, 'trade_units' => $tradeUnits]];
    }

    /**
     * Leaves out only organisation values that cannot be right: above the price of the whole outer and more than
     * 3x the cheapest organisation under it (no part of an outer can cost more than the outer sells for; BLDB-01:
     * SK, ES and Aroma cost one box of 255 as one unit, £1,581 to £2,366 against a £43.70 price). Values that
     * merely disagree are kept and flagged: which organisation has the packing wrong is for staff to judge from
     * the breakdown (ACTC-13 on prod: two organisations about £2 an outer, two about £12; even supplier costs sit on
     * different bases after a recount). Lines need unit_cost (per unit), cost (per outer) and excluded.
     *
     * @return array{0: array, 1: bool, 2: bool} the lines, whether to flag the cost, whether those kept are over 3x apart
     */
    public static function leaveOutOutliers(array $lines, float $price): array
    {
        $flagged = $disagree = false;
        $priced  = array_filter($lines, fn (array $line) => $line['excluded'] === null);
        $under   = $price > 0 ? array_filter($priced, fn (array $line) => $line['cost'] <= $price) : [];

        if ($under && count($under) < count($priced)) {
            $cheapest = min(array_map(fn (array $line) => $line['cost'], $under));
            foreach ($priced as $key => $line) {
                if ($line['cost'] > $price && $line['cost'] > $cheapest * 3) {
                    $lines[$key]['excluded'] = 'above_price';
                    $flagged                 = true;
                    unset($priced[$key]);
                }
            }
        }

        if (count($priced) >= 2) {
            $costs = array_map(fn (array $line) => $line['unit_cost'], $priced);
            if (max($costs) > min($costs) * 3) {
                $disagree = $flagged = true;
            }
        }

        return [$lines, $flagged, $disagree];
    }

    /**
     * The master price in group currency, as the effective cost is: master_assets.price is in the master shop's
     * own currency (AW: euros), the group currency price is in master_prices (HELP-5221).
     */
    public static function priceInGroupCurrency(MasterAsset $masterAsset): float
    {
        return (float) (data_get($masterAsset->master_prices, $masterAsset->group->currency->code.'.value') ?? $masterAsset->price ?? 0);
    }

    private function stripUnitCost(array $lines): array
    {
        return array_values(array_map(function (array $line) {
            unset($line['unit_cost']);

            return $line;
        }, $lines));
    }

    /**
     * A trade unit one of our organisations makes is costed by its makers only: the others buy it from them,
     * so their purchase price is the maker's selling price, not a cost (INI-567). The flag is set by any artefact,
     * so a maker counts only with a real purchase price that is plausible against what the others paid for it:
     * at most their dearest price and at least a fifth of their cheapest. Otherwise every organisation counts.
     *
     * On a master shop a maker does not sell in, the page shows the selling organisations' margin (HELP-5366):
     * what they paid is their cost, so only the organisations selling there are looked at, as long as one of
     * them has a cost. The rule above then runs among them.
     *
     * @param  Collection<int, OrgStock>  $orgStocks
     * @param  callable(int): (float|null)|null  $toGroupRate
     * @param  array<int, int>|null  $sellingOrganisationIds  organisations with a shop of the master shop, null to look at every organisation
     * @return Collection<int, OrgStock>
     */
    public static function costingOrgStocks(Collection $orgStocks, ?callable $toGroupRate = null, ?array $sellingOrganisationIds = null): Collection
    {
        $groupUnitCost = function (OrgStock $orgStock) use ($toGroupRate): float {
            $rate = $toGroupRate ? (float) $toGroupRate($orgStock->organisation_id) : 1.0;

            return self::skuCost($orgStock) / (float) ($orgStock->packed_in ?: 1) * $rate;
        };

        if ($sellingOrganisationIds !== null) {
            $sells   = fn (OrgStock $orgStock) => in_array($orgStock->organisation_id, $sellingOrganisationIds);
            $sellers = $orgStocks->filter($sells);

            if ($orgStocks->contains(fn (OrgStock $orgStock) => $orgStock->is_made_in_house && !$sells($orgStock))
                && $sellers->contains(fn (OrgStock $orgStock) => $groupUnitCost($orgStock) > 0)) {
                $orgStocks = $sellers;
            }
        }

        $buyerCosts = $orgStocks->reject(fn (OrgStock $orgStock) => $orgStock->is_made_in_house)
            ->map($groupUnitCost)
            ->filter(fn (float $cost) => $cost > 0);

        $makers = $orgStocks->filter(function (OrgStock $orgStock) use ($groupUnitCost, $buyerCosts) {
            if (!$orgStock->is_made_in_house || (float) $orgStock->lpp_per_sku <= 0) {
                return false;
            }
            $cost = $groupUnitCost($orgStock);

            return $cost > 0 && ($buyerCosts->isEmpty() || ($cost <= $buyerCosts->max() && $cost >= $buyerCosts->min() * 0.2));
        });

        return $makers->isNotEmpty() ? $makers : $orgStocks;
    }

    /**
     * What one trade unit costs the organisation making it today, from its artefact's recipe: raw materials at
     * their current cost plus labour at each step's target per hour paid at band 0. A floor under the maker's
     * stock cost, which may be years old (INI-567). Null without a recipe.
     */
    public function productionUnitCost(int $organisationId, int $tradeUnitId): ?float
    {
        $key = $organisationId.':'.$tradeUnitId;
        if (array_key_exists($key, $this->productionUnitCosts)) {
            return $this->productionUnitCosts[$key];
        }

        $artefact = Artefact::where('organisation_id', $organisationId)
            ->where('trade_unit_id', $tradeUnitId)
            ->orderByRaw("state = 'active' desc")
            ->orderBy('id')
            ->first(['id', 'production_id']);

        if (!$artefact) {
            return $this->productionUnitCosts[$key] = null;
        }

        $materials = (float) DB::table('artefacts_manufacture_tasks')
            ->join('recipe_step_raw_materials', 'recipe_step_raw_materials.artefact_manufacture_task_id', '=', 'artefacts_manufacture_tasks.id')
            ->join('raw_materials', 'raw_materials.id', '=', 'recipe_step_raw_materials.raw_material_id')
            ->where('artefacts_manufacture_tasks.artefact_id', $artefact->id)
            ->whereNull('raw_materials.deleted_at')
            ->sum(DB::raw('recipe_step_raw_materials.quantity_per_unit * raw_materials.unit_cost'));

        $hoursPerUnit = (float) DB::table('artefacts_manufacture_tasks')
            ->join('manufacture_tasks', 'manufacture_tasks.id', '=', 'artefacts_manufacture_tasks.manufacture_task_id')
            ->where('artefacts_manufacture_tasks.artefact_id', $artefact->id)
            ->sum(DB::raw('COALESCE(artefacts_manufacture_tasks.units_per_artefact, 1) / NULLIF(COALESCE(artefacts_manufacture_tasks.standard_rate, manufacture_tasks.standard_rate), 0)'));

        $hourlyRate = $hoursPerUnit > 0
            ? (float) ManufacturePayBand::query()->effectiveAt($artefact->production_id, now())->where('code', '0')->value('hourly_rate')
            : 0;

        $cost = $materials + $hoursPerUnit * $hourlyRate;

        return $this->productionUnitCosts[$key] = $cost > 0 ? $cost : null;
    }

    private static function skuCost(OrgStock $orgStock): float
    {
        return self::skuCostWithSource($orgStock)[1];
    }

    /**
     * An organisation's cost of one SKO: its stock value (FIFO), which follows packing and unit recounts, or its
     * last purchase price, or the current supplier cost when it has none (HELP-5221: last purchase price first
     * kept costs from before a recount, e.g. ACTC-13 at £12.75 while every organisation valued it under £2.20).
     *
     * @return array{0: string|null, 1: float}
     */
    public static function skuCostWithSource(OrgStock $orgStock): array
    {
        foreach (['fifo' => $orgStock->sku_value, 'lpp' => $orgStock->lpp_per_sku, 'supplier' => $orgStock->current_supplier_sku_cost] as $source => $cost) {
            if ((float) $cost > 0) {
                return [$source, (float) $cost];
            }
        }

        return [null, 0.0];
    }

    /**
     * @return array<int, int>
     */
    private function sellingOrganisationIds(int $masterShopId): array
    {
        return $this->sellingOrganisationIds[$masterShopId] ??= Shop::where('master_shop_id', $masterShopId)
            ->distinct()
            ->pluck('organisation_id')
            ->all();
    }

    private function organisationCode(int $organisationId): ?string
    {
        return $this->organisationCodes[$organisationId] ??= Organisation::where('id', $organisationId)->value('code');
    }

    private function getOrgToGroupRate(int $organisationId): ?float
    {
        if (!array_key_exists($organisationId, $this->orgToGroupRate)) {
            $organisation = Organisation::find($organisationId);

            $this->orgToGroupRate[$organisationId] = $organisation
                ? GetCurrencyExchange::run($organisation->currency, $organisation->group->currency)
                : null;
        }

        return $this->orgToGroupRate[$organisationId];
    }

    public function asCommand(Command $command): int
    {
        ini_set('memory_limit', '2G');
        DB::connection()->disableQueryLog();

        $query = MasterAsset::where('status', true)->where('is_main', true);

        if ($command->argument('master_shop')) {
            $masterShop = MasterShop::where('slug', $command->argument('master_shop'))->firstOrFail();
            $query->where('master_shop_id', $masterShop->id);
        }

        $dryRun  = (bool) $command->option('dry_run');
        $count   = $changed = $flagged = $abovePrice = $leftOut = $disagree = 0;
        $movers  = [];
        $query->with(['tradeUnits.orgStocks', 'group.currency'])->orderBy('id')
            ->chunkById(250, function ($masterAssets) use (&$count, &$changed, &$flagged, &$abovePrice, &$leftOut, &$disagree, &$movers, $dryRun, $command) {
                foreach ($masterAssets as $masterAsset) {
                    $count++;
                    if (!$dryRun) {
                        $this->handle($masterAsset);
                        continue;
                    }

                    [$cost, $breakdown] = $this->calculate($masterAsset);
                    $old = $masterAsset->effective_cost === null ? null : (float) $masterAsset->effective_cost;
                    $new = $cost === null ? null : round($cost, 4);
                    $flagged    += (int) ($breakdown['flagged'] ?? false);
                    $abovePrice += (int) ($breakdown['above_price'] ?? false);
                    $tradeUnits  = collect($breakdown['trade_units'] ?? []);
                    $leftOut    += (int) $tradeUnits->contains(fn (array $tradeUnit) => collect($tradeUnit['organisations'])->contains('excluded', 'above_price'));
                    $disagree   += (int) $tradeUnits->contains('disagree', true);
                    $price = self::priceInGroupCurrency($masterAsset);
                    if ($old !== $new && $price > 0) {
                        $changed++;
                        $movers[] = [$masterAsset->code, $masterAsset->masterShop?->slug, $old, $new, $price, abs(($new ?? 0) - ($old ?? 0)) / $price];
                    }
                }
                $command->getOutput()->write('.');
            });

        $command->newLine();
        if ($dryRun) {
            usort($movers, fn ($a, $b) => $b[5] <=> $a[5]);
            $command->info("Dry run: $count master assets, $changed with a price would change; $flagged flagged: $leftOut with an organisation left out as above the price, $disagree with organisations over 3x apart, $abovePrice cost at or above the price");
            $command->table(['code', 'master shop', 'old', 'new', 'price', 'move / price'], array_map(fn ($row) => [...array_slice($row, 0, 5), round($row[5], 2)], array_slice($movers, 0, 40)));

            return 0;
        }

        $command->info("Effective cost hydrated for $count master assets");

        return 0;
    }
}
