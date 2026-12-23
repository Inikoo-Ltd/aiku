<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 26 Jul 2026 14:40:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Masters\MasterAsset\Hydrators;

use App\Actions\Helpers\CurrencyExchange\GetCurrencyExchange;
use App\Enums\GoodsIn\StockDelivery\StockDeliveryStateEnum;
use App\Enums\Helpers\TimeSeries\TimeSeriesFrequencyEnum;
use App\Models\Catalogue\Shop;
use App\Models\Inventory\OrgStock;
use App\Models\Masters\MasterAsset;
use App\Models\Masters\MasterShop;
use App\Models\Production\Artefact;
use App\Models\Production\ManufacturePayBand;
use App\Models\SysAdmin\Organisation;
use Illuminate\Console\Command;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Computes master_assets.effective_cost: the cost of one outer in group currency. One rule for every product
 * (HELP-5366): each trade unit counts every organisation with a shop of the master shop, each at its own cost, weighted
 * by its sales of the product to outside customers there over the last 12 months, so what a sister company buys to
 * resell to us does not weigh. A product with few sales takes the organisations' shares of the whole master shop.
 * Per-org cost: stock value (FIFO) per SKO, or last purchase price, or current supplier cost,
 * / packed_in * trade unit quantity, org → group currency; of a product the organisation makes it is never under
 * what its own recipe costs today. A value above the price and over 3x the cheapest organisation is left out;
 * organisations over 3x apart are flagged. The per-org breakdown is kept in data.effective_cost_breakdown for the Cost price hover on the pricing page (HELP-5221).
 */
class MasterAssetHydrateEffectiveCost implements ShouldBeUnique
{
    use AsAction;

    /** Outside sales of a product in 12 months, group currency, from which they say who sells it */
    public const float MINIMUM_OUTSIDE_SALES = 100;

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

    /** @var array<int, array<int, float>> outside sales by master asset and organisation */
    private array $productSales = [];

    /** @var array<int, array<int, float>> outside sales by master shop and organisation */
    private array $masterShopSales = [];

    /** @var array<string, bool> */
    private array $made = [];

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
     * One outer in group currency: each trade unit at the average unit cost of the organisations selling it, weighted
     * by their outside sales, times its quantity in the outer. Null when no trade unit has a cost.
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
        $sellingIds           = $this->sellingOrganisationIds((int) $masterAsset->master_shop_id);

        $this->loadProductSales([$masterAsset->id]);
        $productSales = $this->productSales[$masterAsset->id];

        foreach ($masterAsset->tradeUnits as $tradeUnit) {
            $quantity = (float) $tradeUnit->pivot->quantity;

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
                    'sales'           => round($productSales[$orgStock->organisation_id] ?? 0, 2),
                    'unit_cost'       => null,
                    'cost'            => null,
                    'share'           => 0.0,
                    'excluded'        => null,
                ];

                if (!$rate || $skuCost <= 0) {
                    $line['excluded'] = 'no_cost';
                } else {
                    if ($repricedStockId !== null && $orgStock->stock_id === $repricedStockId) {
                        $skuCost *= $priceRatio;
                    }
                    $unitCost          = $skuCost / $packedIn * $rate;
                    $line['unit_cost'] = $unitCost;
                    $line['cost']      = round($unitCost * $quantity, 4);
                }

                $lines[] = $line;
            }

            $possible = self::leaveOutOutliers($lines, $priceInGroupCurrency);
            $lines    = self::keepSellers($possible, $sellingIds);
            $counted  = array_filter($lines, fn (array $line) => $line['excluded'] === null);
            $disagree = self::areFarApart(array_column($counted, 'unit_cost'));
            $flagged  = $flagged || $disagree || in_array('above_price', array_column($lines, 'excluded'), true);

            if (!$counted) {
                $tradeUnits[] = ['code' => $tradeUnit->code, 'quantity' => $quantity, 'weight' => null, 'disagree' => $disagree, 'cost' => null, 'organisations' => $this->stripUnitCost($lines)];
                continue;
            }

            [$weight, $shares] = self::shares(array_map(fn (array $line) => $line['organisation_id'], $counted), $productSales, $this->masterShopSales((int) $masterAsset->master_shop_id));
            $unitCost          = 0.0;
            foreach ($counted as $key => $line) {
                $lines[$key]['share'] = round($shares[$key], 4);

                $recipeCost = $this->recipeUnitCost($line, $tradeUnit->id, $possible, (float) $toGroup($line['organisation_id']));
                if ($recipeCost > $line['unit_cost']) {
                    $lines[$key]['source'] = 'production';
                    $lines[$key]['cost']   = round($recipeCost * $quantity, 4);
                }

                $unitCost += max($line['unit_cost'], $recipeCost) * $shares[$key];
            }

            $costed       = true;
            $total       += $unitCost * $quantity;
            $tradeUnits[] = ['code' => $tradeUnit->code, 'quantity' => $quantity, 'weight' => $weight, 'disagree' => $disagree, 'cost' => round($unitCost * $quantity, 4), 'organisations' => $this->stripUnitCost($lines)];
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
     * SK, ES and Aroma cost one box of 255 as one unit, £1,581 to £2,366 against a £43.70 price). Every organisation is
     * compared, selling there or not, so a master shop with one seller still sees that its packing is wrong. Values that
     * merely disagree are kept and flagged: which organisation has the packing wrong is for staff to judge from
     * the breakdown (ACTC-13 on prod: two organisations about £2 an outer, two about £12; even supplier costs sit on
     * different bases after a recount). Lines need cost (per outer) and excluded.
     */
    public static function leaveOutOutliers(array $lines, float $price): array
    {
        $priced = array_filter($lines, fn (array $line) => $line['excluded'] === null);
        $under  = array_filter($priced, fn (array $line) => $line['cost'] <= $price);

        if ($price <= 0 || !$under) {
            return $lines;
        }

        $cheapest = min(array_column($under, 'cost'));
        foreach ($priced as $key => $line) {
            if ($line['cost'] > $price && $line['cost'] > $cheapest * 3) {
                $lines[$key]['excluded'] = 'above_price';
            }
        }

        return $lines;
    }

    /**
     * Counts the organisations selling the master shop, whoever makes or supplies the product; every organisation left
     * when no seller has a cost that can be right.
     *
     * @param  array<int, int>  $sellingOrganisationIds
     */
    public static function keepSellers(array $lines, array $sellingOrganisationIds): array
    {
        $sells = fn (array $line) => in_array($line['organisation_id'], $sellingOrganisationIds);

        if (!array_filter($lines, fn (array $line) => $line['excluded'] === null && $sells($line))) {
            return $lines;
        }

        return array_map(fn (array $line) => $sells($line) ? $line : [...$line, 'excluded' => 'not_selling'], $lines);
    }

    /**
     * @param  array<int, float>  $unitCosts
     */
    public static function areFarApart(array $unitCosts): bool
    {
        return count($unitCosts) >= 2 && max($unitCosts) > min($unitCosts) * 3;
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
     * How much each line counts: by its organisation's sales of the product, or with too few of those by its sales of
     * the whole master shop, or all the same with none. An organisation's lines (it may hold a trade unit as two SKOs)
     * split its share.
     *
     * @param  array<int, int>  $organisationIds  organisation of each line counted
     * @param  array<int, float>  $productSales  by organisation
     * @param  array<int, float>  $masterShopSales  by organisation
     * @return array{0: string, 1: array<int, float>} what they are weighted by, and the share of each line
     */
    public static function shares(array $organisationIds, array $productSales, array $masterShopSales): array
    {
        $linesOf = array_count_values($organisationIds);

        $weighings = [
            'product'     => [$productSales, self::MINIMUM_OUTSIDE_SALES],
            'master_shop' => [$masterShopSales, 1],
            'equal'       => [array_fill_keys($organisationIds, 1), 0],
        ];

        foreach ($weighings as $weight => [$sales, $minimum]) {
            $weights = array_map(fn (int $organisationId) => max(0, $sales[$organisationId] ?? 0) / $linesOf[$organisationId], $organisationIds);
            $total   = array_sum($weights);

            if ($total >= $minimum) {
                break;
            }
        }

        return [$weight, array_map(fn (float $value) => $value / $total, $weights)];
    }

    /**
     * Sales to outside customers; those to sister companies are kept apart in the same records.
     *
     * @param  array<int, int>  $masterAssetIds
     */
    private function loadProductSales(array $masterAssetIds): void
    {
        $missing = array_diff($masterAssetIds, array_keys($this->productSales));
        if (!$missing) {
            return;
        }

        $this->productSales += array_fill_keys($missing, []);

        DB::table('assets')
            ->join('asset_time_series as series', 'series.asset_id', '=', 'assets.id')
            ->join('asset_time_series_records as records', 'records.asset_time_series_id', '=', 'series.id')
            ->whereIn('assets.master_asset_id', $missing)
            ->tap(fn (Builder $query) => self::lastTwelveMonths($query))
            ->groupBy('assets.master_asset_id', 'assets.organisation_id')
            ->selectRaw('assets.master_asset_id, assets.organisation_id, sum(records.sales_grp_currency_external) as sales')
            ->get()
            ->each(function (object $row) {
                $this->productSales[$row->master_asset_id][$row->organisation_id] = (float) $row->sales;
            });
    }

    /**
     * @return array<int, float> by organisation
     */
    private function masterShopSales(int $masterShopId): array
    {
        return $this->masterShopSales[$masterShopId] ??= DB::table('shops')
            ->join('shop_time_series as series', 'series.shop_id', '=', 'shops.id')
            ->join('shop_time_series_records as records', 'records.shop_time_series_id', '=', 'series.id')
            ->where('shops.master_shop_id', $masterShopId)
            ->tap(fn (Builder $query) => self::lastTwelveMonths($query))
            ->groupBy('shops.organisation_id')
            ->selectRaw('shops.organisation_id, sum(records.sales_grp_currency_external) as sales')
            ->pluck('sales', 'organisation_id')
            ->map(fn ($sales) => (float) $sales)
            ->all();
    }

    private static function lastTwelveMonths(Builder $query): void
    {
        $query->where('series.frequency', TimeSeriesFrequencyEnum::MONTHLY->value)
            ->where('records.frequency', TimeSeriesFrequencyEnum::MONTHLY->singleLetter())
            ->where('records.from', '>=', now()->startOfMonth()->subMonths(11));
    }

    /**
     * What the organisation's own recipe costs per unit, group currency: a floor under the stock cost of what it makes,
     * which may be an old estimate (INI-567), itself at most the dearest cost of the other organisations. 0 without a
     * recipe, or when the organisation only buys the product: what it paid is its cost.
     *
     * @param  array  $lines  every organisation's, those with an impossible cost left out
     */
    private function recipeUnitCost(array $line, int $tradeUnitId, array $lines, float $rate): float
    {
        $recipeCost = ($this->productionUnitCost($line['organisation_id'], $tradeUnitId) ?? 0) * $rate;
        if ($recipeCost <= $line['unit_cost'] || !$this->isMade($line['organisation_id'], $line['org_stock_id'], $tradeUnitId)) {
            return 0;
        }

        $others = array_filter($lines, fn (array $other) => $other['excluded'] === null && $other['organisation_id'] !== $line['organisation_id']);

        return $others ? min($recipeCost, max(array_column($others, 'unit_cost'))) : $recipeCost;
    }

    /**
     * Made: it has had a production order, or no delivery of it was ever placed. A recipe alone says nothing, many of
     * AW, SK and ES have never been run (HELP-5366).
     */
    private function isMade(int $organisationId, int $orgStockId, int $tradeUnitId): bool
    {
        return $this->made[$orgStockId.'-'.$tradeUnitId] ??= DB::table('job_order_items')
            ->join('artefacts', 'artefacts.id', '=', 'job_order_items.artefact_id')
            ->where('artefacts.organisation_id', $organisationId)
            ->where('artefacts.trade_unit_id', $tradeUnitId)
            ->whereNull('job_order_items.deleted_at')
            ->exists()
            || DB::table('stock_delivery_items')
                ->join('stock_deliveries', 'stock_deliveries.id', '=', 'stock_delivery_items.stock_delivery_id')
                ->where('stock_delivery_items.org_stock_id', $orgStockId)
                ->whereNull('stock_delivery_items.deleted_at')
                ->whereNull('stock_deliveries.deleted_at')
                ->where('stock_deliveries.state', StockDeliveryStateEnum::PLACED->value)
                ->whereIn('stock_deliveries.parent_type', ['OrgSupplier', 'OrgAgent', 'OrgPartner'])
                ->doesntExist();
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
                $this->loadProductSales($masterAssets->modelKeys());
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
