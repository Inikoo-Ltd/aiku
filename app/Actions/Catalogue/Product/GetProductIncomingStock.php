<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 21 Sept 2026 Malaga, Spain
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Catalogue\Product;

use App\Actions\Procurement\OrgPartner\GetPartnerLeadTime;
use App\Actions\Procurement\OrgPartner\GetPartnerSupplyDurations;
use App\Actions\Production\PartnerShippingList\GetPartnerOrdersInTheMaking;
use App\Enums\GoodsIn\StockDelivery\StockDeliveryStateEnum;
use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionStateEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderDeliveryStateEnum;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum;
use App\Enums\Procurement\ShoppingListItem\ShoppingListItemStateEnum;
use App\Enums\Production\JobOrder\JobOrderStateEnum;
use App\Models\Catalogue\Product;
use App\Models\Procurement\OrgPartner;
use App\Models\SysAdmin\Organisation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * What is still on its way to the warehouse for a product's org stocks, and when it should land.
 *
 * Goods already turned into a stock delivery are counted there; a purchase order line is only
 * counted while no stock delivery past its draft holds that same org stock, so nothing is listed
 * twice and the rest of a partly delivered order stays visible.
 *
 * A supplier date is the delivery's estimated receiving date, else its purchase orders'. A purchase
 * order nobody typed a date on carries the one worked out from lead times when it was submitted, and
 * that line is flagged is_estimate. Goods from a partner organisation are dated from how far they got in the
 * partner (in stock, being made, not scheduled, picked, dispatched) plus the measured medians of
 * the legs still ahead, and are flagged is_estimate.
 *
 * A late line is not dated for the customer, except goods already in our warehouse or late on the way,
 * which get restock_eta from how long such deliveries took before (INI-727).
 *
 * A worked out date never lands on a weekend or a day in the organisation's HR holidays, it moves to the next
 * open day (HELP-5322), and is only late once that day has passed. Dates staff typed stay as typed.
 */
class GetProductIncomingStock
{
    use AsObject;

    /** @var array<int, OrgPartner> */
    private array $orgPartners = [];

    /** @var array<string, array<int, float>> */
    private array $durations = [];

    /** @var array<int, Collection<int, object{from: string, to: string}>> */
    private array $closures = [];

    private const int RESTOCK_WINDOW_DAYS = 14;

    private const int MIN_DURATION_SAMPLES = 5;

    private const float RESTOCK_PERCENTILE = 0.8;

    private const float MIN_REAL_DAYS = 4 / 24;

    private const array IN_WAREHOUSE_STATES = ['received', 'checked', 'booking_in'];

    private const array INCOMING_STOCK_DELIVERY_STATES = [
        StockDeliveryStateEnum::CONFIRMED,
        StockDeliveryStateEnum::READY_TO_SHIP,
        StockDeliveryStateEnum::DISPATCHED,
        StockDeliveryStateEnum::RECEIVED,
        StockDeliveryStateEnum::CHECKED,
        StockDeliveryStateEnum::BOOKING_IN,
    ];

    private const string PURCHASE_ORDER_TYPED_DATE = "coalesce(nullif(purchase_orders.data->>'estimated_receiving_date', '')::date, purchase_orders.estimated_received_at::date)";

    private const string PURCHASE_ORDER_STAFF_DATE = "nullif(purchase_orders.data->>'estimated_receiving_date', '')::date";

    /**
     * @return array<int, array{type: string, supplier_name: string|null, supplier_code: string|null, supplier_type: string, reference: string, slug: string, org_stock_id: int, org_stock_code: string, org_stock_name: string, state: string, state_label: string, quantity: float, eta: string|null, organisation_slug: string}>
     */
    public function handle(Product $product, bool $isObscured = false): array
    {
        $lines = $this->forOrgStocks($product->orgStocks->pluck('id')->all());

        return $isObscured
            ? array_map(fn (array $line) => ['quantity' => $line['quantity']] + $this->customerDate($line), $lines)
            : $lines;
    }

    /**
     * The date a customer is told. Goods already in our warehouse, or on the way past their date, get
     * restock_eta (INI-727); any other late line gets none, as its rolling "tomorrow" is not a date to plan on.
     *
     * @param  array<string, mixed> $line
     * @return array{eta: string|null, is_estimate: bool}
     */
    private function customerDate(array $line): array
    {
        if ($line['restock_eta'] ?? null) {
            return ['eta' => $line['restock_eta'], 'is_estimate' => true];
        }

        return [
            'eta'         => ($line['is_overdue'] ?? false) ? null : $line['eta'],
            'is_estimate' => (bool) $line['is_estimate'],
        ];
    }

    /**
     * @param  array<int, int> $orgStockIds
     * @return array<int, array<string, mixed>>
     */
    public function forOrgStocks(array $orgStockIds): array
    {
        if (!$orgStockIds) {
            return [];
        }

        return $this->sortedByEta($this->lines($orgStockIds));
    }

    /**
     * Everything on its way to an organisation, whatever product (if any) it is sold as.
     *
     * @return array<int, array<string, mixed>>
     */
    public function forOrganisation(Organisation $organisation): array
    {
        return $this->sortedByEta($this->lines([], $organisation->id));
    }

    /**
     * @param  array<int, array<string, mixed>> $lines
     * @return array<int, array<string, mixed>>
     */
    private function sortedByEta(array $lines): array
    {
        usort($lines, fn ($a, $b) => [$a['eta'] === null, $a['eta']] <=> [$b['eta'] === null, $b['eta']]);

        return $lines;
    }

    /**
     * @param  array<int, int> $orgStockIds
     * @return array<int, array<string, mixed>>
     */
    private function lines(array $orgStockIds, ?int $organisationId = null): array
    {
        return array_merge(
            $this->stockDeliveryLines($orgStockIds, $organisationId),
            $this->purchaseOrderLines($orgStockIds, $organisationId),
            $this->partnerLines($orgStockIds, $organisationId)
        );
    }

    /**
     * The earliest date any of it should be on the shelf, or null when nothing is coming.
     */
    public function earliestEta(Product $product): ?string
    {
        return $this->earliestIncoming($product)['eta'] ?? null;
    }

    /**
     * The earliest date and whether it is only estimated; a typed date wins a tie with an estimate.
     * A late delivery is left out, as its rolling "tomorrow" is not a date a customer can plan on,
     * unless it has a restock_eta (see customerDate()).
     *
     * @return array{eta: string, is_estimate: bool}|null
     */
    public function earliestIncoming(Product $product): ?array
    {
        return $this->earliest(collect($this->handle($product)));
    }

    /**
     * @param  Collection<int, array<string, mixed>> $lines
     * @return array{eta: string, is_estimate: bool}|null
     */
    private function earliest(Collection $lines): ?array
    {
        return $lines->map(fn ($line) => $this->customerDate($line))
            ->filter(fn ($date) => $date['eta'])
            ->sortBy([['eta', 'asc'], ['is_estimate', 'asc']])
            ->first();
    }

    /**
     * The earliest date each product should be back on the shelf, worked out for a whole
     * page of products at once. Products with nothing on its way are left out.
     *
     * @param  array<int, int> $productIds
     * @return array<int, string>
     */
    public function earliestEtaByProduct(array $productIds): array
    {
        return array_map(fn (array $incoming) => $incoming['eta'], $this->earliestIncomingByProduct($productIds));
    }

    /**
     * @param  array<int, int> $productIds
     * @return array<int, array{eta: string, is_estimate: bool}>
     */
    public function earliestIncomingByProduct(array $productIds): array
    {
        if (!$productIds) {
            return [];
        }

        $orgStockIdsByProduct = DB::table('product_has_org_stocks')
            ->whereIn('product_id', $productIds)
            ->get(['product_id', 'org_stock_id'])
            ->groupBy('product_id')
            ->map(fn ($rows) => $rows->pluck('org_stock_id')->all());

        $orgStockIds = $orgStockIdsByProduct->flatten()->unique()->values()->all();

        if (!$orgStockIds) {
            return [];
        }

        $linesByOrgStock = collect($this->lines($orgStockIds))->groupBy('org_stock_id');

        return $orgStockIdsByProduct
            ->map(fn ($productOrgStockIds) => $this->earliest($linesByOrgStock->only($productOrgStockIds)->flatten(1)))
            ->filter()
            ->all();
    }

    /**
     * @param  array<int, int> $orgStockIds
     * @return array<int, array<string, mixed>>
     */
    private function stockDeliveryLines(array $orgStockIds, ?int $organisationId): array
    {
        return DB::table('stock_delivery_items')
            ->join('stock_deliveries', 'stock_deliveries.id', 'stock_delivery_items.stock_delivery_id')
            ->join('org_stocks', 'org_stocks.id', 'stock_delivery_items.org_stock_id')
            ->join('organisations', 'organisations.id', 'stock_deliveries.organisation_id')
            ->when(
                $organisationId,
                fn ($query) => $query->where('stock_deliveries.organisation_id', $organisationId),
                fn ($query) => $query->whereIn('stock_delivery_items.org_stock_id', $orgStockIds)
            )
            ->whereNull('stock_delivery_items.deleted_at')
            ->whereNull('stock_deliveries.deleted_at')
            ->whereIn('stock_deliveries.state', self::INCOMING_STOCK_DELIVERY_STATES)
            ->select([
                'stock_deliveries.reference',
                'stock_deliveries.slug',
                'stock_deliveries.state',
                'stock_deliveries.parent_type',
                'stock_deliveries.parent_id',
                'stock_deliveries.parent_name',
                'stock_deliveries.parent_code',
                'stock_deliveries.organisation_id',
                'stock_deliveries.dispatched_at',
                'stock_deliveries.received_at',
                DB::raw("coalesce(
                    nullif(stock_deliveries.data->>'estimated_receiving_date', '')::date,
                    (select min(".self::PURCHASE_ORDER_TYPED_DATE.")
                        from purchase_order_stock_delivery
                        join purchase_orders on purchase_orders.id = purchase_order_stock_delivery.purchase_order_id
                        where purchase_order_stock_delivery.stock_delivery_id = stock_deliveries.id)
                ) as typed_eta"),
                DB::raw("nullif(stock_deliveries.data->>'estimated_receiving_date', '') is null and (select min(".self::PURCHASE_ORDER_STAFF_DATE.")
                        from purchase_order_stock_delivery
                        join purchase_orders on purchase_orders.id = purchase_order_stock_delivery.purchase_order_id
                        where purchase_order_stock_delivery.stock_delivery_id = stock_deliveries.id)
                    is distinct from (select min(".self::PURCHASE_ORDER_TYPED_DATE.")
                        from purchase_order_stock_delivery
                        join purchase_orders on purchase_orders.id = purchase_order_stock_delivery.purchase_order_id
                        where purchase_order_stock_delivery.stock_delivery_id = stock_deliveries.id) as is_lead_time_eta"),
                'org_stocks.id as org_stock_id',
                'org_stocks.code as org_stock_code',
                'org_stocks.name as org_stock_name',
                'organisations.slug as organisation_slug',
                DB::raw('(stock_delivery_items.unit_quantity - coalesce(stock_delivery_items.unit_quantity_placed, 0)) as quantity'),
            ])
            ->get()
            ->filter(fn ($row) => $row->quantity > 0)
            ->map(function ($row) {
                $typedEta          = $row->is_lead_time_eta ? $this->openDate($row->typed_eta, $row->organisation_id) : $row->typed_eta;
                $isPartnerEstimate = !$row->typed_eta && $row->parent_type === 'OrgPartner';
                $partnerArrival    = $isPartnerEstimate ? $this->partnerDeliveryArrival($row) : null;
                $isOverdue         = $partnerArrival ? $partnerArrival->isPast() : $typedEta && $this->isOverdue($typedEta);

                return [
                'type'              => 'stock_delivery',
                'supplier_name'     => $row->parent_name,
                'supplier_code'     => $row->parent_code,
                'supplier_type'     => $row->parent_type,
                'reference'         => $row->reference,
                'slug'              => $row->slug,
                'org_stock_id'      => $row->org_stock_id,
                'org_stock_code'    => $row->org_stock_code,
                'org_stock_name'    => $row->org_stock_name,
                'state'             => $row->state,
                'state_label'       => self::stockDeliveryStateLabel($row->state),
                'quantity'          => (float) $row->quantity,
                'eta'               => match (true) {
                    (bool) $partnerArrival => $this->estimate($partnerArrival, 0, $row->organisation_id),
                    $isPartnerEstimate     => $this->partnerNotDispatchedEta($row),
                    default                => $this->eta($typedEta),
                },
                'is_estimate'       => $typedEta ? $row->is_lead_time_eta || $this->isOverdue($typedEta) : $row->parent_type === 'OrgPartner',
                'is_overdue'        => $isOverdue,
                'restock_eta'       => $this->restockEta($row, $isOverdue),
                'organisation_slug' => $row->organisation_slug,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  array<int, int> $orgStockIds
     * @return array<int, array<string, mixed>>
     */
    private function purchaseOrderLines(array $orgStockIds, ?int $organisationId): array
    {
        return DB::table('purchase_order_transactions')
            ->join('purchase_orders', 'purchase_orders.id', 'purchase_order_transactions.purchase_order_id')
            ->join('org_stocks', 'org_stocks.id', 'purchase_order_transactions.org_stock_id')
            ->join('organisations', 'organisations.id', 'purchase_orders.organisation_id')
            ->when(
                $organisationId,
                fn ($query) => $query->where('purchase_orders.organisation_id', $organisationId),
                fn ($query) => $query->whereIn('purchase_order_transactions.org_stock_id', $orgStockIds)
            )
            ->whereNull('purchase_order_transactions.deleted_at')
            ->whereNotIn('purchase_order_transactions.state', [PurchaseOrderTransactionStateEnum::CANCELLED->value, PurchaseOrderTransactionStateEnum::NOT_RECEIVED->value])
            ->whereNull('purchase_orders.deleted_at')
            ->whereNotIn('purchase_orders.state', [
                PurchaseOrderStateEnum::IN_PROCESS->value,
                PurchaseOrderStateEnum::CANCELLED->value,
                PurchaseOrderStateEnum::NOT_RECEIVED->value,
            ])
            ->whereNotIn('purchase_orders.delivery_state', [
                PurchaseOrderDeliveryStateEnum::PLACED->value,
                PurchaseOrderDeliveryStateEnum::CANCELLED->value,
                PurchaseOrderDeliveryStateEnum::NOT_RECEIVED->value,
            ])
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('purchase_order_stock_delivery')
                    ->join('stock_deliveries', 'stock_deliveries.id', 'purchase_order_stock_delivery.stock_delivery_id')
                    ->join('stock_delivery_items', 'stock_delivery_items.stock_delivery_id', 'stock_deliveries.id')
                    ->whereColumn('purchase_order_stock_delivery.purchase_order_id', 'purchase_orders.id')
                    ->whereColumn('stock_delivery_items.org_stock_id', 'purchase_order_transactions.org_stock_id')
                    ->whereNull('stock_delivery_items.deleted_at')
                    ->whereNull('stock_deliveries.deleted_at')
                    ->whereNotIn('stock_deliveries.state', [
                        StockDeliveryStateEnum::IN_PROCESS->value,
                        StockDeliveryStateEnum::CANCELLED->value,
                        StockDeliveryStateEnum::NOT_RECEIVED->value,
                    ]);
            })
            ->select([
                'purchase_orders.reference',
                'purchase_orders.slug',
                'purchase_orders.parent_name',
                'purchase_orders.parent_code',
                'purchase_orders.parent_type',
                'purchase_orders.agent_id',
                'purchase_orders.organisation_id',
                'purchase_orders.delivery_state',
                DB::raw(self::PURCHASE_ORDER_TYPED_DATE.' as typed_eta'),
                DB::raw(self::PURCHASE_ORDER_STAFF_DATE.' as staff_eta'),
                'org_stocks.id as org_stock_id',
                'org_stocks.code as org_stock_code',
                'org_stocks.name as org_stock_name',
                'organisations.slug as organisation_slug',
                DB::raw('(coalesce(purchase_order_transactions.quantity_ordered, 0) - coalesce(purchase_order_transactions.quantity_cancelled, 0)) as quantity'),
            ])
            ->get()
            ->filter(fn ($row) => $row->quantity > 0)
            ->map(function ($row) {
                $typedEta = $row->staff_eta === null ? $this->openDate($row->typed_eta, $row->organisation_id) : $row->typed_eta;

                return [
                'type'              => 'purchase_order',
                'supplier_name'     => $row->parent_name,
                'supplier_code'     => $row->parent_code,
                'supplier_type'     => $row->agent_id !== null ? 'OrgAgent' : $row->parent_type,
                'reference'         => $row->reference,
                'slug'              => $row->slug,
                'org_stock_id'      => $row->org_stock_id,
                'org_stock_code'    => $row->org_stock_code,
                'org_stock_name'    => $row->org_stock_name,
                'state'             => $row->delivery_state,
                'state_label'       => PurchaseOrderDeliveryStateEnum::labels()[$row->delivery_state],
                'quantity'          => (float) $row->quantity,
                'eta'               => $this->eta($typedEta),
                'is_estimate'       => $typedEta !== null && ($row->staff_eta === null || $this->isOverdue($typedEta)),
                'is_overdue'        => $typedEta !== null && $this->isOverdue($typedEta),
                'organisation_slug' => $row->organisation_slug,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * When goods a partner has already sent should be on the shelf: the day after they were received,
     * or their dispatch plus the median transit, and never before the end of the day after dispatch.
     * Once that moment has passed the line is late (PRE-175), rather than a "tomorrow" that rolls on
     * every day. Goods not dispatched yet have no fixed point (a hub may still be making them), so
     * they get none and keep the rolling estimate of partnerNotDispatchedEta().
     */
    private function partnerDeliveryArrival(object $row): ?Carbon
    {
        if ($row->received_at) {
            return $this->openDay(Carbon::parse($row->received_at)->addDay(), $row->organisation_id);
        }

        if (!$row->dispatched_at) {
            return null;
        }

        $dispatchedAt = Carbon::parse($row->dispatched_at);

        return $this->openDay(
            $dispatchedAt->copy()->addMinutes((int) round($this->partnerDurations($row)['transit'] * 1440))
                ->max($dispatchedAt->copy()->addDay()->endOfDay()),
            $row->organisation_id
        );
    }

    /**
     * When goods past their date, or already in our warehouse, should be on the shelf (INI-727). Like a partner
     * delivery's arrival (PRE-175) the date is fixed: received plus how long placing usually takes here, or
     * dispatched plus how long the supplier's transits usually take, at the RESTOCK_PERCENTILE of past ones.
     * Once it has passed the date is gone, rather than moving later every day.
     *
     * Placing counts this organisation's supplier deliveries placed within RESTOCK_WINDOW_DAYS. Transit counts
     * the supplier's, or with too few the organisation's from that kind of supplier, up to twice the planned
     * transit and at least a week past it. Records quicker than MIN_REAL_DAYS are bookkeeping, not placings.
     */
    private function restockEta(object $row, bool $isOverdue): ?string
    {
        if (in_array($row->parent_type, ['OrgPartner', 'Production'], true)) {
            return null;
        }

        if (in_array($row->state, self::IN_WAREHOUSE_STATES, true)) {
            if (!$row->received_at || Carbon::parse($row->received_at)->lt(now()->subDays(self::RESTOCK_WINDOW_DAYS))) {
                return null;
            }

            return $this->fixedEta(Carbon::parse($row->received_at), $this->usualDays($this->placingDays($row->organisation_id), self::RESTOCK_WINDOW_DAYS), $row->organisation_id);
        }

        if ($row->state !== StockDeliveryStateEnum::DISPATCHED->value || !$isOverdue || !$row->dispatched_at || !$row->typed_eta) {
            return null;
        }

        $dispatchedAt = Carbon::parse($row->dispatched_at);
        $plannedDays  = $dispatchedAt->copy()->startOfDay()->diffInDays(Carbon::parse($row->typed_eta));

        if ($plannedDays < 1) {
            return null;
        }

        $ceiling = max(2 * $plannedDays, $plannedDays + 7);

        return $this->fixedEta(
            $dispatchedAt,
            $this->usualDays($this->transitDays("parent:$row->parent_type:$row->parent_id", fn ($query) => $query->where('parent_type', $row->parent_type)->where('parent_id', $row->parent_id)), $ceiling)
                ?? $this->usualDays($this->transitDays("organisation:$row->organisation_id:$row->parent_type", fn ($query) => $query->where('organisation_id', $row->organisation_id)->where('parent_type', $row->parent_type)), $ceiling),
            $row->organisation_id
        );
    }

    private function fixedEta(Carbon $from, ?float $days, int $organisationId): ?string
    {
        if ($days === null) {
            return null;
        }

        $expected = $this->openDay($from->copy()->addMinutes((int) round($days * 1440)), $organisationId);

        return $expected->isPast() ? null : $this->estimate($expected, 0, $organisationId);
    }

    /**
     * The RESTOCK_PERCENTILE of the durations between MIN_REAL_DAYS and $ceiling, or null with too few of them.
     *
     * @param  array<int, float> $durations  ascending
     */
    private function usualDays(array $durations, float $ceiling): ?float
    {
        $real  = array_values(array_filter($durations, fn (float $days) => $days > self::MIN_REAL_DAYS && $days <= $ceiling));
        $count = count($real);

        if ($count < self::MIN_DURATION_SAMPLES) {
            return null;
        }

        $position = self::RESTOCK_PERCENTILE * ($count - 1);
        $lower    = (int) floor($position);

        return $real[$lower] + ($position - $lower) * ($real[min($lower + 1, $count - 1)] - $real[$lower]);
    }

    /**
     * @return array<int, float> days from received to placed, ascending, for the last year
     */
    private function placingDays(int $organisationId): array
    {
        return $this->durations[$key = "placing:$organisationId"] ??= Cache::remember(
            "stock_delivery_durations:$key",
            now()->addHours(6),
            fn () => $this->measuredDays(
                fn ($query) => $query->where('organisation_id', $organisationId)->whereNotIn('parent_type', ['Production', 'OrgPartner'])->whereNotNull('placed_at'),
                'placed_at - received_at'
            )
        );
    }

    /**
     * @return array<int, float> days from dispatched to received, ascending, for the last year
     */
    private function transitDays(string $key, callable $scope): array
    {
        return $this->durations["transit:$key"] ??= Cache::remember(
            "stock_delivery_durations:transit:$key",
            now()->addHours(6),
            fn () => $this->measuredDays(fn ($query) => $scope($query)->whereNotNull('dispatched_at'), 'received_at - dispatched_at')
        );
    }

    /**
     * @return array<int, float>
     */
    private function measuredDays(callable $scope, string $interval): array
    {
        return $scope(DB::table('stock_deliveries'))
            ->whereNull('deleted_at')
            ->whereNotNull('received_at')
            ->where('received_at', '>=', now()->subYear())
            ->selectRaw("extract(epoch from ($interval)) / 86400 as days")
            ->orderBy('days')
            ->pluck('days')
            ->map(fn ($days) => (float) $days)
            ->all();
    }

    private function partnerNotDispatchedEta(object $row): string
    {
        $durations = $this->partnerDurations($row);

        return $this->estimate(now(), $durations['dispatch'] + $durations['transit'], $row->organisation_id);
    }

    /**
     * @return array{pick_wait: float, production: float, dispatch: float, transit: float}
     */
    private function partnerDurations(object $row): array
    {
        return GetPartnerSupplyDurations::run($this->orgPartners[$row->parent_id] ??= OrgPartner::find($row->parent_id));
    }

    /**
     * @param  array<int, int> $orgStockIds
     * @return array<int, array<string, mixed>>
     */
    private function partnerLines(array $orgStockIds, ?int $organisationId): array
    {
        $items = DB::table('partner_shopping_list_items')
            ->join('org_stocks', 'org_stocks.id', 'partner_shopping_list_items.org_stock_id')
            ->join('organisations', 'organisations.id', 'partner_shopping_list_items.organisation_id')
            ->join('organisations as partners', 'partners.id', 'partner_shopping_list_items.partner_organisation_id')
            ->leftJoin('org_stocks as partner_org_stocks', function ($join) {
                $join->on('partner_org_stocks.stock_id', 'partner_shopping_list_items.stock_id')
                    ->on('partner_org_stocks.organisation_id', 'partner_shopping_list_items.partner_organisation_id');
            })
            ->leftJoin('job_orders', function ($join) {
                $join->on('job_orders.id', 'partner_shopping_list_items.job_order_id')
                    ->whereNull('job_orders.deleted_at')
                    ->whereIn('job_orders.state', [JobOrderStateEnum::IN_PROCESS->value, JobOrderStateEnum::SUBMITTED->value, JobOrderStateEnum::CONFIRMED->value]);
            })
            ->leftJoin('transactions', 'transactions.id', 'partner_shopping_list_items.transaction_id')
            ->leftJoin('orders', 'orders.id', 'transactions.order_id')
            ->when(
                $organisationId,
                fn ($query) => $query->where('partner_shopping_list_items.organisation_id', $organisationId),
                fn ($query) => $query->whereIn('partner_shopping_list_items.org_stock_id', $orgStockIds)
            )
            ->whereNull('partner_shopping_list_items.deleted_at')
            ->where(function ($query) {
                $query->where('partner_shopping_list_items.state', ShoppingListItemStateEnum::OPEN)
                    ->orWhere(function ($query) {
                        $query->where('partner_shopping_list_items.state', ShoppingListItemStateEnum::ORDERED)
                            ->whereNull('transactions.deleted_at')
                            ->whereNotIn('orders.state', [OrderStateEnum::DISPATCHED->value, OrderStateEnum::CANCELLED->value])
                            ->whereNotExists(function ($query) {
                                $query->select(DB::raw(1))
                                    ->from('delivery_note_order')
                                    ->join('stock_deliveries', 'stock_deliveries.delivery_note_id', 'delivery_note_order.delivery_note_id')
                                    ->whereColumn('delivery_note_order.order_id', 'orders.id')
                                    ->whereNull('stock_deliveries.deleted_at');
                            });
                    });
            })
            ->get([
                'partner_shopping_list_items.id',
                'partner_shopping_list_items.state',
                'partner_shopping_list_items.org_partner_id',
                'partner_shopping_list_items.organisation_id',
                'partner_shopping_list_items.partner_organisation_id',
                'partner_shopping_list_items.quantity',
                'partner_shopping_list_items.created_at',
                'org_stocks.id as org_stock_id',
                'org_stocks.code as org_stock_code',
                'org_stocks.name as org_stock_name',
                'org_stocks.measured_lead_time_days',
                'org_stocks.estimated_lead_time_days',
                'organisations.slug as organisation_slug',
                'partners.name as partner_name',
                'partners.code as partner_code',
                'partner_org_stocks.quantity_available as partner_quantity_available',
                'orders.reference as order_reference',
                'transactions.created_at as transaction_created_at',
                'job_orders.reference as job_order_reference',
                'job_orders.employee_id as job_order_employee_id',
                DB::raw("job_orders.data->'hold' is not null as job_order_on_hold"),
                DB::raw('coalesce(job_orders.confirmed_at, job_orders.created_at) as job_order_started_at'),
            ]);

        if ($items->isEmpty()) {
            return [];
        }

        $allocations = $items->where('state', ShoppingListItemStateEnum::OPEN->value)
            ->pluck('partner_organisation_id')
            ->unique()
            ->flatMap(fn ($sellerId) => GetPartnerOrdersInTheMaking::make()->allocations(Organisation::find($sellerId)))
            ->keyBy(fn ($allocation) => $allocation['line']->id);

        $artisans = DB::table('employees')
            ->whereIn('id', $items->pluck('job_order_employee_id')->filter()->unique())
            ->pluck('contact_name', 'id');

        $orgPartners   = OrgPartner::whereIn('id', $items->pluck('org_partner_id')->unique())->get()->keyBy('id');
        $leadTimeDays  = $orgPartners->map(fn (OrgPartner $orgPartner) => GetPartnerLeadTime::run($orgPartner)['days']);

        $lines = [];
        foreach ($items as $item) {
            $orgPartner = $orgPartners->get($item->org_partner_id);
            $durations  = GetPartnerSupplyDurations::run($orgPartner);
            $toBuyer    = $durations['dispatch'] + $durations['transit'];
            $line       = fn (string $reference, string $label, float $quantity, ?string $eta, bool $isOverdue = false) => [
                'type'              => 'partner_request',
                'supplier_name'     => $item->partner_name,
                'supplier_code'     => $item->partner_code,
                'supplier_type'     => 'OrgPartner',
                'org_partner_id'    => $item->org_partner_id,
                'reference'         => $reference,
                'slug'              => null,
                'org_stock_id'      => $item->org_stock_id,
                'org_stock_code'    => $item->org_stock_code,
                'org_stock_name'    => $item->org_stock_name,
                'state'             => $item->state,
                'state_label'       => $label,
                'quantity'          => round($quantity, 3),
                'eta'               => $eta,
                'is_estimate'       => true,
                'is_overdue'        => $isOverdue,
                'organisation_slug' => $item->organisation_slug,
            ];

            if ($item->state === ShoppingListItemStateEnum::ORDERED->value) {
                $expectedArrival = $this->openDay(Carbon::parse($item->transaction_created_at)->addMinutes((int) round($toBuyer * 1440)), $item->organisation_id);
                $lines[]         = $line($item->order_reference, __('Picked by :partner', ['partner' => $item->partner_name]), (float) $item->quantity, $this->estimate($expectedArrival, 0, $item->organisation_id), $expectedArrival->isPast());
                continue;
            }

            $allocation = $allocations->get($item->id);
            $inTheBay   = $allocation ? (float) $allocation['in_the_bay'] : 0.0;
            $ready      = match (true) {
                (bool) $allocation              => $allocation['on_the_shelves'],
                (bool) $item->job_order_reference => 0.0,
                default                         => min((float) $item->quantity, max(0.0, (float) $item->partner_quantity_available)),
            };
            $waiting    = (float) $item->quantity - $inTheBay - $ready;

            if ($inTheBay > 0) {
                $lines[] = $line($item->partner_name, __('Ready to ship from :partner', ['partner' => $item->partner_name]), $inTheBay, $this->estimate(now(), $toBuyer, $item->organisation_id));
            }

            if ($ready > 0) {
                $pickedAround = Carbon::parse($item->created_at)->addMinutes((int) round($durations['pick_wait'] * 1440))->max(now());
                $lines[]      = $line($item->partner_name, __('In stock at :partner, waiting to be picked', ['partner' => $item->partner_name]), $ready, $this->estimate($pickedAround, $toBuyer, $item->organisation_id));
            }

            if ($waiting <= 0) {
                continue;
            }

            if ($item->job_order_on_hold) {
                $lines[] = $line($item->job_order_reference, __('On hold at :partner', ['partner' => $item->partner_name]), $waiting, null);
                continue;
            }

            if ($item->job_order_reference) {
                $expectedMade = $this->openDay(Carbon::parse($item->job_order_started_at)->addMinutes((int) round($durations['production'] * 1440)), $item->partner_organisation_id);
                $artisan      = $artisans->get($item->job_order_employee_id);
                $label        = $artisan
                    ? __('Being made at :partner by :artisan', ['partner' => $item->partner_name, 'artisan' => $artisan])
                    : __('Being made at :partner', ['partner' => $item->partner_name]);
                $lines[]      = $line($item->job_order_reference, $label, $waiting, $this->estimate($expectedMade->max(now()), $toBuyer, $item->organisation_id), $expectedMade->isPast());
                continue;
            }

            $byLeadTime   = Carbon::parse($item->created_at)->addDays((int) ($item->measured_lead_time_days ?? $item->estimated_lead_time_days ?? $leadTimeDays->get($item->org_partner_id)));
            $byProduction = now()->addMinutes((int) round(($durations['production'] + $toBuyer) * 1440));
            $lines[]      = $line($item->partner_name, __('Not scheduled yet at :partner', ['partner' => $item->partner_name]), $waiting, $this->estimate($byLeadTime->max($byProduction), 0, $item->organisation_id));
        }

        return $lines;
    }

    private function estimate(Carbon $from, float $days, int $organisationId): string
    {
        return $this->openDay($from->copy()->addMinutes((int) round($days * 1440))->max(now()->addDay()), $organisationId)->toDateString();
    }

    private function openDate(?string $date, int $organisationId): ?string
    {
        return $date ? $this->openDay(Carbon::parse($date), $organisationId)->toDateString() : null;
    }

    private function openDay(Carbon $date, int $organisationId): Carbon
    {
        $closures = $this->closures[$organisationId] ??= DB::table('holidays')
            ->where('organisation_id', $organisationId)
            ->whereDate('to', '>=', now()->subMonth()->toDateString())
            ->get(['from', 'to']);

        $day = $date->copy();
        while ($day->isWeekend() || $closures->contains(
            fn ($closure) => substr($closure->from, 0, 10) <= $day->toDateString() && substr($closure->to, 0, 10) >= $day->toDateString()
        )) {
            $day->addDay();
        }

        return $day;
    }

    /**
     * A typed date already past is reported as tomorrow: the goods are late, not gone.
     * That tomorrow is a guess, not the typed date, so isOverdue() flags it as an estimate.
     */
    private function eta(?string $typedEta): ?string
    {
        if (!$typedEta) {
            return null;
        }

        return Carbon::parse($typedEta)->max(now()->addDay())->toDateString();
    }

    /**
     * Goods already in our warehouse say so, so nobody chases the supplier for a delivery that has arrived.
     */
    public static function stockDeliveryStateLabel(string $state): string
    {
        return match ($state) {
            'received'   => __('At the warehouse, to be checked'),
            'checked'    => __('At the warehouse, checked, being booked in'),
            'booking_in' => __('At the warehouse, being booked in'),
            'booked_in'  => __('At the warehouse, being put on the shelf'),
            default      => StockDeliveryStateEnum::labels()[$state],
        };
    }

    private function isOverdue(string $typedEta): bool
    {
        return Carbon::parse($typedEta)->lt(now()->addDay()->startOfDay());
    }
}
