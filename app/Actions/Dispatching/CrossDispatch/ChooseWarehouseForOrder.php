<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\CrossDispatch;

use App\Actions\Dispatching\CarrierRateCard\GetCarrierQuotes;
use App\Actions\Dispatching\CrossDispatch\UI\IndexCrossDispatchSettings;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Dispatching\CrossDispatch\WarehouseRouterRuleEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Models\Catalogue\Shop;
use App\Models\Dispatching\DeliveryNoteItem;
use App\Models\Ordering\Order;
use App\Models\Procurement\OrgPartner;
use App\Models\SysAdmin\Organisation;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsObject;

class ChooseWarehouseForOrder
{
    use AsObject;

    /** Where the order data keeps the last choice, for the order page and for comparing it with where the order shipped from */
    public const string DATA_KEY = 'warehouse_router';

    /**
     * INI-486. Which warehouse the shop's rules choose for a submitted dropship order, home included, and what each rule
     * did. Null when the router is off or the order always ships from home. Reads only.
     *
     * Another company's warehouse takes part only when it can ship the whole order now, after the shop's margin there,
     * by every rule of ResolveCrossDispatch, whichever rules are on. In suggest mode the warehouses of switched off pairs
     * are ranked too, apart, in `if_switched_on`: they can never be chosen. Only ids are kept, never carrier prices:
     * those are confidential.
     *
     * @return array{at: string, mode: string, home: int, candidates: list<int>, chosen: int, steps: list<array{rule: string, outcome: string, left: list<int>}>, if_switched_on: array{chosen: int, steps: list<array{rule: string, outcome: string, left: list<int>}>}|null}|null
     */
    public function handle(Order $order): ?array
    {
        $mode = $order->shop->warehouseRouterMode();
        if ($mode === Shop::WAREHOUSE_ROUTER_OFF || $order->state !== OrderStateEnum::SUBMITTED || $order->at_gate_at || $this->staysHome($order)) {
            return null;
        }

        $candidates = $this->candidates($order, withSwitchedOff: $mode === Shop::WAREHOUSE_ROUTER_SUGGEST);
        $possible   = array_filter($candidates, fn (array $candidate) => $candidate['possible']);
        $choice     = $this->rank($order, $possible);

        $ifSwitchedOn = count($possible) < count($candidates) ? $this->rank($order, $candidates) : null;

        return [
            'at'             => now()->toIso8601String(),
            'mode'           => $mode,
            'home'           => $order->organisation_id,
            'candidates'     => array_keys($possible),
            'chosen'         => $choice['chosen'],
            'steps'          => $choice['steps'],
            'if_switched_on' => $ifSwitchedOn && !isset($possible[$ifSwitchedOn['chosen']]) ? $ifSwitchedOn : null,
        ];
    }

    /**
     * Keeps the choice on the order, leaving the rest of its data as it is now in the database.
     *
     * @param  array<string, mixed>  $choice
     */
    public static function record(Order $order, array $choice): void
    {
        DB::update(
            "update orders set data = (case when jsonb_typeof(data) = 'object' then data else '{}'::jsonb end) || ?::jsonb where id = ?",
            [json_encode([self::DATA_KEY => $choice]), $order->id]
        );

        $order->data = Order::whereKey($order->id)->value('data');
        $order->syncOriginalAttribute('data');
    }

    /** Takes an earlier choice off an order that is sent again without one: its lines, address or shop settings may have changed */
    public static function forget(Order $order): void
    {
        if (!Arr::has($order->data ?? [], self::DATA_KEY)) {
            return;
        }

        DB::update("update orders set data = data - ?::text where id = ?", [self::DATA_KEY, $order->id]);

        $order->data = Order::whereKey($order->id)->value('data');
        $order->syncOriginalAttribute('data');
    }

    /**
     * The last choice in the reader's language, for the order page.
     *
     * @return array{title: string, reasons: list<string>, not_possible_yet: array{title: string, reasons: list<string>}|null}|null
     */
    public function explain(Order $order): ?array
    {
        $choice = Arr::get($order->data ?? [], self::DATA_KEY);
        if ($order->state === OrderStateEnum::CREATING || !is_array($choice) || !isset($choice['chosen'], $choice['home'], $choice['mode'], $choice['steps'])) {
            return null;
        }

        $ifSwitchedOn = $choice['if_switched_on'] ?? null;
        $names        = Organisation::whereIn('id', array_filter([$choice['chosen'], $ifSwitchedOn['chosen'] ?? null]))->pluck('name', 'id');
        $name         = rtrim((string) $names->get($choice['chosen']), '.');

        return [
            'title' => match (true) {
                $choice['failed'] ?? false                           => __(':warehouse was chosen but could not take this order', ['warehouse' => $name]),
                $choice['chosen'] === $choice['home']                => __('Warehouse chosen by the rules: home'),
                $choice['mode'] === Shop::WAREHOUSE_ROUTER_AUTOMATIC => __('Warehouse chosen by the rules: :warehouse', ['warehouse' => $name]),
                default                                              => __('Suggested warehouse: :warehouse', ['warehouse' => $name]),
            },
            'reasons'          => $this->reasons($choice['steps'], count($choice['candidates'] ?? []) === 1),
            'not_possible_yet' => $ifSwitchedOn ? [
                'title'   => __('Not possible yet, the two companies have not switched it on: :warehouse', ['warehouse' => rtrim((string) $names->get($ifSwitchedOn['chosen']), '.')]),
                'reasons' => $this->reasons($ifSwitchedOn['steps']),
            ] : null,
        ];
    }

    /**
     * @param  list<array{rule: string, outcome: string}>  $steps
     * @return list<string>
     */
    private function reasons(array $steps, bool $onlyOne = false): array
    {
        $reasons = [];
        foreach ($steps as $step) {
            $rule = WarehouseRouterRuleEnum::tryFrom($step['rule']);
            if ($rule && $step['outcome'] !== 'equal') {
                $reasons[] = $step['outcome'] === 'unknown' ? $rule->unknownLabel() : $rule->label();
            }
        }

        return $reasons ?: [$onlyOne ? __('No other warehouse can ship it') : __('No rule makes a difference, so it stays home when home is one of them')];
    }

    /**
     * Besides what RouteOrderToOtherWarehouse keeps at home: an order with inserts or a packaging other than the shop's
     * default, because nobody has checked that another company's warehouse holds them.
     */
    private function staysHome(Order $order): bool
    {
        return $order->shop->type !== ShopTypeEnum::DROPSHIPPING
            || RouteOrderToOtherWarehouse::make()->staysHome($order)
            || !empty($order->insert_types)
            || ($order->packaging_id && $order->packaging_id !== $order->shop->defaultPackaging()?->id);
    }

    /**
     * @return array<int, array{organisation: Organisation, possible: bool, covers: bool, org_stock_ids: list<int>}>
     */
    private function candidates(Order $order, bool $withSwitchedOff): array
    {
        $candidates = [$order->organisation_id => ['organisation' => $order->organisation, 'possible' => true] + $this->homeStock($order)];
        $directions = IndexCrossDispatchSettings::directionsQuery($order->organisation)
            ->where('org_partners.organisation_id', $order->organisation_id)
            ->with('partner')
            ->orderBy('org_partners.id')
            ->get()
            ->filter(fn (OrgPartner $direction) => $withSwitchedOff || $direction->isCrossDispatchEnabled());

        if ($directions->isEmpty()) {
            return $candidates;
        }

        $margins               = array_column($order->shop->stockFromOtherWarehouses(), 'safety_margin', 'organisation_id');
        $fillToOrderProductIds = ResolveCrossDispatch::make()->fillToOrderProductIds($order);
        foreach ($directions as $direction) {
            $enabled = $direction->isCrossDispatchEnabled();
            $result  = ResolveCrossDispatch::run($order, $direction->partner, $fillToOrderProductIds, !$enabled);
            if ($result['refusals'] || !RouteOrderToOtherWarehouse::make()->coversAfterMargin($result['mapping'], $margins[$direction->partner_id] ?? 0)) {
                continue;
            }

            $candidates[$direction->partner_id] = [
                'organisation'  => $direction->partner,
                'possible'      => $enabled,
                'covers'        => true,
                'org_stock_ids' => array_values(array_unique(array_column(array_merge(...array_values($result['mapping'])), 'org_stock_id'))),
            ];
        }

        return $candidates;
    }

    /**
     * Whether home has the whole order, lines sharing a SKO added up, and the SKOs it would use; on-demand products are never short.
     *
     * @return array{covers: bool, org_stock_ids: list<int>}
     */
    private function homeStock(Order $order): array
    {
        $needed    = [];
        $available = [];
        DB::table('transactions')
            ->join('products', 'products.id', 'transactions.model_id')
            ->join('product_has_org_stocks', 'product_has_org_stocks.product_id', 'products.id')
            ->join('org_stocks', 'org_stocks.id', 'product_has_org_stocks.org_stock_id')
            ->where('transactions.order_id', $order->id)
            ->where('transactions.model_type', 'Product')
            ->whereNull('transactions.deleted_at')
            ->whereNull('org_stocks.deleted_at')
            ->where('products.is_on_demand', false)
            ->get(['org_stocks.id', 'org_stocks.quantity_available', 'product_has_org_stocks.quantity', 'transactions.quantity_ordered', 'transactions.quantity_bonus'])
            ->each(function ($line) use (&$needed, &$available) {
                $needed[$line->id]    = ($needed[$line->id] ?? 0) + DeliveryNoteItem::requiredQuantity((float) $line->quantity, (float) $line->quantity_ordered + (float) $line->quantity_bonus);
                $available[$line->id] = (float) $line->quantity_available;
            });

        return [
            'covers'        => collect($needed)->every(fn (float $quantity, int $orgStockId) => $available[$orgStockId] >= $quantity),
            'org_stock_ids' => array_keys($needed),
        ];
    }

    /**
     * Each rule that is on keeps the warehouses that meet it, in the shop's order; one that nobody meets, or that cannot
     * be worked out for all of them, keeps them all. While the shipping cost rule is on, wherever it is in the order, and
     * a cost is unknown, stock cover never takes the order away from home: it could ship from further away at a price
     * nobody checked. What is left tied stays home.
     *
     * @param  array<int, array{organisation: Organisation, possible: bool, covers: bool, org_stock_ids: list<int>}>  $candidates
     * @return array{chosen: int, steps: list<array{rule: string, outcome: string, left: list<int>}>}
     */
    private function rank(Order $order, array $candidates): array
    {
        $home  = $order->organisation_id;
        $left  = $candidates;
        $steps = [];
        $rules = array_column(array_filter($order->shop->warehouseRouterRules(), fn (array $entry) => $entry['enabled']), 'rule');
        $costs = count($candidates) > 1 && in_array(WarehouseRouterRuleEnum::CHEAPEST_SHIPPING->value, $rules, true)
            ? array_map(fn (array $candidate) => $this->shippingCost($order, $candidate['organisation']), $candidates)
            : [];

        foreach ($rules as $ruleValue) {
            $rule = WarehouseRouterRuleEnum::from($ruleValue);
            if (count($left) < 2) {
                break;
            }
            if ($rule === WarehouseRouterRuleEnum::MOST_COVER && isset($left[$home]) && in_array(null, array_intersect_key($costs, $left), true)) {
                continue;
            }

            $kept = match ($rule) {
                WarehouseRouterRuleEnum::CUSTOMS_SIDE      => array_filter($left, fn (array $candidate) => !ResolveCrossDispatch::crossesCustomsBorderBetween(ResolveCrossDispatch::warehouseCountryCode($candidate['organisation']), $order->deliveryAddress?->country_code)),
                WarehouseRouterRuleEnum::WHOLE_ORDER       => array_filter($left, fn (array $candidate) => $candidate['covers']),
                WarehouseRouterRuleEnum::CHEAPEST_SHIPPING => $this->best($left, array_intersect_key($costs, $left), 'min'),
                WarehouseRouterRuleEnum::MOST_COVER        => $this->best($left, array_map(fn (array $candidate) => $this->daysOfCover($candidate['org_stock_ids']), $left), 'max'),
            };

            $outcome = match (true) {
                $kept === null                          => 'unknown',
                !$kept || count($kept) === count($left) => 'equal',
                default                                 => 'narrowed',
            };
            $left    = $kept ?: $left;
            $steps[] = ['rule' => $rule->value, 'outcome' => $outcome, 'left' => array_keys($left)];
        }

        return ['chosen' => isset($left[$home]) ? $home : array_key_first($left), 'steps' => $steps];
    }

    /**
     * The warehouses with the lowest or highest figure; null when one of them has no figure.
     *
     * @param  array<int, array<string, mixed>>  $left
     * @param  array<int, float|null>  $figures
     * @return array<int, array<string, mixed>>|null
     */
    private function best(array $left, array $figures, string $pick): ?array
    {
        if (in_array(null, $figures, true)) {
            return null;
        }

        $best = $pick === 'min' ? min($figures) : max($figures);

        return array_filter($left, fn (int $organisationId) => $figures[$organisationId] === $best, ARRAY_FILTER_USE_KEY);
    }

    /**
     * The cheapest rate card price for one parcel of the order's weight, in euros without VAT as every card is; null when it is not known.
     */
    private function shippingCost(Order $order, Organisation $organisation): ?float
    {
        $countryCode = $order->deliveryAddress?->country_code;
        $postcode    = $order->deliveryAddress?->postal_code;
        $weightKg    = (float) $order->estimated_weight / 1000;

        if (!$countryCode || $weightKg <= 0 || (in_array($countryCode, ['ES', 'PT'], true) && !$postcode)) {
            return null;
        }

        return collect(GetCarrierQuotes::run($organisation, $countryCode, $postcode, $weightKg)['quotes'])->min('total');
    }

    /**
     * Days until the first of the SKOs runs out; a SKO nobody is expected to buy never does. Null when one has no forecast.
     *
     * @param  list<int>  $orgStockIds
     */
    private function daysOfCover(array $orgStockIds): ?float
    {
        $stats = DB::table('org_stock_stats')->whereIn('org_stock_id', $orgStockIds)->get(['org_stock_id', 'days_of_cover', 'predicted_daily_usage']);
        $days  = $stats->map(fn ($row) => match (true) {
            $row->days_of_cover !== null                                                    => (float) $row->days_of_cover,
            $row->predicted_daily_usage !== null && (float) $row->predicted_daily_usage === 0.0 => INF,
            default                                                                         => null,
        });

        return $stats->count() < count($orgStockIds) || $days->containsStrict(null) ? null : ($days->min() ?? INF);
    }
}
