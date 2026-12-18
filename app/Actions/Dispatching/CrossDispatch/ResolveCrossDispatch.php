<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 20 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\CrossDispatch;

use App\Actions\Catalogue\Product\Hydrators\ProductHydrateAvailableQuantity;
use App\Actions\Dispatching\CarrierRateCard\GetCarrierQuotes;
use App\Actions\Helpers\CurrencyExchange\GetCurrencyExchange;
use App\Actions\Helpers\Country\UI\IsEuropeanUnion;
use App\Actions\Procurement\OrgPartner\GetPartnerLandedCost;
use App\Actions\Production\JobOrder\FillToOrder;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Dispatching\CrossDispatch\CrossDispatchRefusalEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteTypeEnum;
use App\Enums\Inventory\OrgStock\OrgStockStateEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Enums\Ordering\Order\OrderToBePaidByEnum;
use App\Enums\Ordering\Platform\PlatformTypeEnum;
use App\Models\Catalogue\Product;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Dispatching\DeliveryNoteItem;
use App\Models\Dispatching\Shipper;
use App\Models\Inventory\OrgStock;
use App\Models\Ordering\Order;
use App\Models\Procurement\OrgPartner;
use App\Models\SysAdmin\Organisation;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsObject;

class ResolveCrossDispatch
{
    use AsObject;

    /** @var array<int, Collection<int, Collection<int, object>>> */
    private array $preloadedOrgStocks = [];

    /** @var array<int, array<int, float>> */
    private array $preloadedTradeUnits = [];

    /** @var array<int, array<int, array{home_org_stock_id: int, org_stock_id: int, quantity: float}>> every mappable line of the last handle(), refused or not */
    private array $lastLines = [];

    /**
     * Maps every line of the order to the dispatching organisation's SKOs, or says why the order cannot be dispatched whole from there. Reads only.
     *
     * In a refusal `home_org_stock_id` is always the ordering organisation's SKO and `org_stock_id` always the dispatching organisation's.
     *
     * @param  array<int, int>|null  $fillToOrderProductIds  from fillToOrderProductIds(), when one order is resolved against several organisations
     * @param  bool  $evenIfSwitchedOff  INI-486: what would happen were the direction on; never raise a note from it
     * @return array{mapping: array<int, array<int, array{home_org_stock_id: int, org_stock_id: int, quantity: float}>>, refusals: array<int, array{reason: string, transaction_id?: int, home_org_stock_id?: int, org_stock_id?: int, stock_id?: int}>}
     */
    public function handle(Order $order, Organisation $dispatcher, ?array $fillToOrderProductIds = null, bool $evenIfSwitchedOff = false): array
    {
        $refusals = $this->orderRefusals($order, $dispatcher, $evenIfSwitchedOff);

        $lines = DB::table('transactions')
            ->leftJoin('product_has_org_stocks', 'product_has_org_stocks.product_id', 'transactions.model_id')
            ->leftJoin('org_stocks', fn ($join) => $join->on('org_stocks.id', 'product_has_org_stocks.org_stock_id')->whereNull('org_stocks.deleted_at'))
            ->where('transactions.order_id', $order->id)
            ->where('transactions.model_type', 'Product')
            ->whereNull('transactions.deleted_at')
            ->whereRaw('coalesce(transactions.quantity_ordered, 0) + coalesce(transactions.quantity_bonus, 0) > 0')
            ->orderBy('transactions.id')
            ->get([
                'transactions.id as transaction_id',
                'transactions.model_id as product_id',
                'transactions.quantity_ordered',
                'transactions.quantity_bonus',
                'product_has_org_stocks.quantity as skos_per_product',
                'org_stocks.id as home_org_stock_id',
                'org_stocks.stock_id',
                'org_stocks.packed_in',
            ]);

        $skosInLine = $lines->whereNotNull('home_org_stock_id')->countBy('transaction_id');
        $lines      = $lines->reject(fn ($line) => !$line->home_org_stock_id && $skosInLine->has($line->transaction_id))->values();

        if ($lines->isEmpty()) {
            $refusals[] = ['reason' => CrossDispatchRefusalEnum::NOTHING_TO_DISPATCH->value];
        }

        $candidates = DB::table('org_stocks')
            ->where('organisation_id', $dispatcher->id)
            ->whereIn('stock_id', $lines->pluck('stock_id')->filter()->unique())
            ->whereNull('deleted_at')
            ->get(['id', 'stock_id', 'state', 'packed_in', 'quantity_available', 'sku_commercial_value'])
            ->groupBy('stock_id');

        $tradeUnits = $this->tradeUnitsOf(
            $lines->pluck('home_org_stock_id')->filter()->merge($candidates->flatten(1)->pluck('id'))->unique()
        );

        $fillProducts = $fillToOrderProductIds ?? $this->fillToOrderProductIds($order);

        $mapping = [];
        $needed  = [];
        foreach ($lines as $line) {
            $refuse = function (CrossDispatchRefusalEnum $reason, ?int $orgStockId = null) use (&$refusals, $line): void {
                $refusals[] = array_filter([
                    'reason'            => $reason->value,
                    'transaction_id'    => $line->transaction_id,
                    'home_org_stock_id' => $line->home_org_stock_id,
                    'org_stock_id'      => $orgStockId,
                    'stock_id'          => $line->stock_id,
                ]);
            };

            if (in_array($line->product_id, $fillProducts, true)) {
                $refuse(CrossDispatchRefusalEnum::FILL_TO_ORDER);
            }

            if (!$line->home_org_stock_id) {
                $refuse(CrossDispatchRefusalEnum::PRODUCT_WITHOUT_SKO);

                continue;
            }

            $matches = $candidates->get($line->stock_id, collect());
            if ($matches->count() !== 1) {
                $refuse($matches->isEmpty() ? CrossDispatchRefusalEnum::SKO_MISSING : CrossDispatchRefusalEnum::SKO_DUPLICATE);

                continue;
            }

            $sko = $matches->first();
            if (!in_array($sko->state, [OrgStockStateEnum::ACTIVE->value, OrgStockStateEnum::DISCONTINUING->value], true)) {
                $refuse(CrossDispatchRefusalEnum::SKO_INACTIVE, $sko->id);
            }

            $content     = $tradeUnits[$sko->id] ?? [];
            $homeContent = $tradeUnits[$line->home_org_stock_id] ?? [];
            if ($this->contentDiffers($sko->packed_in, $line->packed_in, $content, $homeContent)) {
                $refuse(CrossDispatchRefusalEnum::SKO_CONTENT_DIFFERS, $sko->id);
            }

            if ($skosInLine[$line->transaction_id] > 1 && !($sko->sku_commercial_value > 0)) {
                $refuse(CrossDispatchRefusalEnum::SKO_WITHOUT_COMMERCIAL_VALUE, $sko->id);
            }

            $quantity = DeliveryNoteItem::requiredQuantity((float) $line->skos_per_product, (float) $line->quantity_ordered + (float) $line->quantity_bonus);

            if (in_array($sko->id, array_column($mapping[$line->transaction_id] ?? [], 'org_stock_id'), true)) {
                $refuse(CrossDispatchRefusalEnum::SKO_DUPLICATE, $sko->id);
            }

            $needed[$sko->id]                 = ($needed[$sko->id] ?? 0) + $quantity;
            $mapping[$line->transaction_id][] = [
                'home_org_stock_id' => $line->home_org_stock_id,
                'org_stock_id'      => $sko->id,
                'quantity'          => $quantity,
            ];
        }

        $minimumStock = $this->minimumStockOf($order->organisation_id, $dispatcher->id);
        $available    = $candidates->flatten(1)->keyBy('id');
        foreach ($needed as $orgStockId => $quantity) {
            if ((float) $available[$orgStockId]->quantity_available - $minimumStock < $quantity) {
                $refusals[] = [
                    'reason'       => CrossDispatchRefusalEnum::NOT_ENOUGH_STOCK->value,
                    'org_stock_id' => $orgStockId,
                    'stock_id'     => $available[$orgStockId]->stock_id,
                ];
            }
        }

        $this->lastLines = $mapping;

        return [
            'mapping'  => $refusals ? [] : $mapping,
            'refusals' => $refusals,
        ];
    }

    /**
     * HELP-5173. The lines of the order that could go on their own to the dispatching organisation: no refusal of the
     * order, none of the line, not on a To Produce list at home, and enough stock there for the line alone after the
     * pair's minimum stock. The shipping limit is for the parcel, so it is checked on the lines chosen, when they move.
     * Reads only.
     *
     * @return array<int, int> transaction ids
     */
    public function movableLines(Order $order, Organisation $dispatcher, bool $evenIfSwitchedOff = false): array
    {
        $result = $this->handle($order, $dispatcher, evenIfSwitchedOff: $evenIfSwitchedOff);
        $lines  = $this->lastLines;

        if (collect($result['refusals'])->contains(fn (array $refusal) => !isset($refusal['transaction_id']) && !isset($refusal['org_stock_id']))) {
            return [];
        }

        $refusedLines = array_column($result['refusals'], 'transaction_id');
        $minimumStock = $this->minimumStockOf($order->organisation_id, $dispatcher->id);
        $available    = DB::table('org_stocks')
            ->whereIn('id', collect($lines)->flatten(1)->pluck('org_stock_id'))
            ->pluck('quantity_available', 'id');

        $toProduce = DB::table('partner_shopping_list_items')->whereIn('transaction_id', array_keys($lines))->whereNull('deleted_at')->pluck('transaction_id')->all();

        return collect($lines)
            ->reject(fn (array $skos, int $transactionId) => in_array($transactionId, $refusedLines, true) || in_array($transactionId, $toProduce, true))
            ->filter(fn (array $skos) => collect($skos)->every(fn (array $sko) => (float) $available->get($sko['org_stock_id']) - $minimumStock >= $sko['quantity']))
            ->keys()
            ->all();
    }

    private function minimumStockOf(int $originOrganisationId, int $dispatcherOrganisationId): int
    {
        return self::direction($originOrganisationId, $dispatcherOrganisationId)?->crossDispatchSettings()['minimum_stock'] ?? 0;
    }

    /**
     * The cheapest rate there for the goods as one parcel, or split evenly into as few parcels as a rate card takes,
     * since a heavy wholesale order goes out in several boxes. Null when no card prices it.
     */
    public function cheapestShipping(Organisation $dispatcher, ?string $countryCode, ?string $postcode, float $weightKg, ?string $date = null): ?float
    {
        if (!$countryCode || $weightKg <= 0) {
            return null;
        }

        // ponytail: equal parcels at the dispatcher's card rates, real boxes come from the packer
        for ($parcels = 1; $parcels <= 20; $parcels++) {
            $quotes = GetCarrierQuotes::run($dispatcher, $countryCode, $postcode, $weightKg / $parcels, null, $date);
            if ($quote = Arr::first($quotes['quotes'])) {
                return (float) $quote['total'] * $parcels;
            }
            if (!$quotes['not_offered']) {
                return null;
            }
        }

        return null;
    }

    /**
     * A whole order moved to the other warehouse still goes out as one consignment, so the shipping limit does not
     * apply to it (HELP-5316): only an order no rate card prices stays home, since its charge could not be costed.
     * The lines split off an order are a second consignment, so their order must earn more than it costs to send.
     */
    public function shippingRefusal(Order $order, Organisation $dispatcher): ?CrossDispatchRefusalEnum
    {
        $isSplit = (bool) Arr::get($order->data ?? [], 'split_from_order_id');
        $refusal = $this->shippingRefusalFor($order, $dispatcher, (float) $order->goods_amount, (float) $order->estimated_weight, $isSplit ? $this->goodsCost($order, $dispatcher) : null);

        return $refusal === CrossDispatchRefusalEnum::SHIPPING_OVER_LIMIT && !$isSplit ? null : $refusal;
    }

    /**
     * Whether a second parcel of goods of this value and weight (grams) out of the order is worth sending. With the
     * dispatcher's landed cost of the goods it must leave a profit, value less cost, shipping and the dispatch fee of
     * the pair, of at least the pair's minimum percentage of the value (HELP-5349). Without a cost for every SKO, shipping must stay within the pair's percentage of the value. A pair
     * with no percentage has no check at all.
     */
    public function shippingRefusalFor(Order $order, Organisation $dispatcher, float $goodsAmount, float $weightGrams, ?float $goodsCost = null): ?CrossDispatchRefusalEnum
    {
        $settings = self::direction($order->organisation_id, $dispatcher->id)?->crossDispatchSettings();
        $limit    = $settings['max_shipping_percentage'] ?? null;
        if ($order->shop->type !== ShopTypeEnum::B2B || is_null($limit)) {
            return null;
        }

        $shipping = $this->cheapestShipping($dispatcher, $order->deliveryAddress?->country_code, $order->deliveryAddress?->postal_code, $weightGrams / 1000);
        $rate     = $dispatcher->currency_id === $order->currency_id ? 1.0 : GetCurrencyExchange::make()->cachedOrStored($dispatcher->currency, $order->currency);
        if (is_null($shipping) || !$rate) {
            return CrossDispatchRefusalEnum::NO_CARRIER_RATE;
        }

        // shortcut: one dispatch fee, the split-off lines are priced as one consignment; count parcels when heavy splits are common
        $tooDear = is_null($goodsCost)
            ? $shipping * $rate > $goodsAmount * $limit / 100
            : $this->profitTooThin($goodsAmount, $goodsAmount - ($goodsCost + $shipping + (float) ($settings['dispatch_fee_per_parcel'] ?? 0)) * $rate, (float) ($settings['min_profit_percentage'] ?? 0));

        return $tooDear ? CrossDispatchRefusalEnum::SHIPPING_OVER_LIMIT : null;
    }

    private function profitTooThin(float $goodsAmount, float $profit, float $minProfitPercentage): bool
    {
        return $profit <= 0 || $profit < $goodsAmount * $minProfitPercentage / 100;
    }

    /**
     * What the product lines of the order, or only the given ones, cost the dispatcher to land. Null when any of them
     * has no SKO there or no landed cost, so the caller falls back to the percentage.
     *
     * @param  array<int, int>|null  $transactionIds
     */
    public function goodsCost(Order $order, Organisation $dispatcher, ?array $transactionIds = null): ?float
    {
        $transactionIds ??= $order->transactions()->where('model_type', 'Product')->pluck('id')->all();
        $this->handle($order, $dispatcher, evenIfSwitchedOff: true);
        $lines = Arr::only($this->lastLines, $transactionIds);

        return $transactionIds && count($lines) === count($transactionIds) ? $this->landedCostOf(collect($lines)->flatten(1)->all()) : null;
    }

    /**
     * @param  array<int, array{org_stock_id: int, quantity: float}>  $skos  the dispatcher's SKOs
     */
    public function landedCostOf(array $skos): ?float
    {
        $costs = GetPartnerLandedCost::make()->handle(array_values(array_unique(array_column($skos, 'org_stock_id'))));
        if (!$skos || array_diff(array_column($skos, 'org_stock_id'), array_keys($costs))) {
            return null;
        }

        return (float) array_sum(array_map(fn (array $sko) => $costs[$sko['org_stock_id']] * $sko['quantity'], $skos));
    }

    /**
     * The SKOs the lines of a delivery note are built from and resized by, for every path that creates or changes a line.
     *
     * A home note gets the product's own SKOs back untouched. A note worked in another company's warehouse gets that
     * company's SKO of the same stock for each of them, carrying the product's quantity per SKO, keyed by its id. When one
     * of them has no single SKO there with the same content the change is refused, so a line is never skipped in silence.
     *
     * @param  Collection<int, OrgStock>  $homeOrgStocks  the product's org stocks, each with its pivot
     * @return Collection<int, OrgStock>
     *
     * @throws ValidationException
     */
    public function orgStocksForDeliveryNote(DeliveryNote $deliveryNote, Collection $homeOrgStocks): Collection
    {
        if (!$deliveryNote->isCrossDispatch()) {
            return $homeOrgStocks;
        }

        $candidates = OrgStock::where('organisation_id', $deliveryNote->organisation_id)
            ->whereIn('stock_id', $homeOrgStocks->pluck('stock_id')->filter()->unique())
            ->get()
            ->groupBy('stock_id');

        $tradeUnits = $this->tradeUnitsOf($homeOrgStocks->pluck('id')->merge($candidates->flatten(1)->pluck('id'))->unique());

        $refusals  = [];
        $orgStocks = new Collection();
        foreach ($homeOrgStocks as $homeOrgStock) {
            $matches = $homeOrgStock->stock_id ? $candidates->get($homeOrgStock->stock_id, collect()) : collect();
            $reason  = match (true) {
                $matches->isEmpty()   => CrossDispatchRefusalEnum::SKO_MISSING,
                $matches->count() > 1 => CrossDispatchRefusalEnum::SKO_DUPLICATE,
                $this->contentDiffers($matches->first()->packed_in, $homeOrgStock->packed_in, $tradeUnits[$matches->first()->id] ?? [], $tradeUnits[$homeOrgStock->id] ?? []) => CrossDispatchRefusalEnum::SKO_CONTENT_DIFFERS,
                default               => null,
            };

            if ($reason) {
                $refusals[] = array_filter([
                    'reason'            => $reason->value,
                    'home_org_stock_id' => $homeOrgStock->id,
                    'org_stock_id'      => $matches->count() === 1 ? $matches->first()->id : null,
                    'stock_id'          => $homeOrgStock->stock_id,
                ]);

                continue;
            }

            /** @var OrgStock $orgStock */
            $orgStock = $matches->first();
            if ($orgStocks->has($orgStock->id)) {
                $refusals[] = ['reason' => CrossDispatchRefusalEnum::SKO_DUPLICATE->value, 'home_org_stock_id' => $homeOrgStock->id, 'org_stock_id' => $orgStock->id, 'stock_id' => $homeOrgStock->stock_id];

                continue;
            }
            $orgStocks->put($orgStock->id, $orgStock->setRelation('pivot', $homeOrgStock->pivot));
        }

        if ($refusals) {
            throw self::refusal($refusals);
        }

        return $orgStocks;
    }

    /**
     * How many of a cross dispatched line's SKO one unit of the ordered product needs. The line holds the dispatching
     * company's SKO, which the product does not list, so it is read from the product's own SKO of the same stock.
     */
    public function quantityPerProductOnCrossDispatchLine(DeliveryNoteItem $deliveryNoteItem, int $productId): ?float
    {
        if (!$deliveryNoteItem->stock_id) {
            return null;
        }

        $quantity = DB::table('product_has_org_stocks')
            ->join('org_stocks', 'org_stocks.id', 'product_has_org_stocks.org_stock_id')
            ->where('product_has_org_stocks.product_id', $productId)
            ->where('org_stocks.stock_id', $deliveryNoteItem->stock_id)
            ->whereNull('org_stocks.deleted_at')
            ->orderBy('org_stocks.id')
            ->value('product_has_org_stocks.quantity');

        return is_null($quantity) ? null : (float) $quantity;
    }

    /**
     * INI-485. How many whole units of the product the dispatching organisation could ship as the same pack, by the
     * line rules of handle(): exactly one SKO there for each of the product's SKOs, live, packed and made the same, with
     * a commercial value when the product has several, and the product not filled to order. The margin is kept back on
     * each of those SKOs before counting whole products, and the product is limited by the scarcest of them. Null when
     * the product cannot be shipped from there at all. Reads only; order rules (direction, customs, TikTok...) are not checked.
     */
    public function wholeProductsIn(Product $product, Organisation $dispatcher, int $safetyMargin = 0): ?int
    {
        $homeOrgStocks = $product->loadMissing('orgStocks')->orgStocks;

        if ($homeOrgStocks->isEmpty() || FillToOrder::make()->artefactFor($product) !== null) {
            return null;
        }

        $stockIds = $homeOrgStocks->pluck('stock_id')->filter()->unique();
        if (isset($this->preloadedOrgStocks[$dispatcher->id])) {
            $candidates = $this->preloadedOrgStocks[$dispatcher->id]->only($stockIds->all());
            $tradeUnits = $this->tradeUnitsOf($homeOrgStocks->pluck('id')) + $this->preloadedTradeUnits;
        } else {
            $candidates = $this->liveOrgStocksOf($dispatcher, $stockIds);
            $tradeUnits = $this->tradeUnitsOf($homeOrgStocks->pluck('id')->merge($candidates->flatten(1)->pluck('id'))->unique());
        }

        $usedOrgStockIds = [];
        $wholeProducts   = [];
        foreach ($homeOrgStocks as $homeOrgStock) {
            $matches = $homeOrgStock->stock_id ? $candidates->get($homeOrgStock->stock_id, collect()) : collect();
            if ($matches->count() !== 1) {
                return null;
            }

            $sko = $matches->first();
            if (
                !in_array($sko->state, [OrgStockStateEnum::ACTIVE->value, OrgStockStateEnum::DISCONTINUING->value], true)
                || $this->contentDiffers($sko->packed_in, $homeOrgStock->packed_in, $tradeUnits[$sko->id] ?? [], $tradeUnits[$homeOrgStock->id] ?? [])
                || ($homeOrgStocks->count() > 1 && !($sko->sku_commercial_value > 0))
                || in_array($sko->id, $usedOrgStockIds, true)
            ) {
                return null;
            }
            $usedOrgStockIds[] = $sko->id;

            $skosPerProduct = (float) $homeOrgStock->pivot->quantity;
            if ($skosPerProduct > 0) {
                $available = max(0, (float) $sko->quantity_available - max($safetyMargin, $this->minimumStockOf($product->organisation_id, $dispatcher->id)));
                $whole     = ProductHydrateAvailableQuantity::wholeProducts($available, $skosPerProduct);
                while ($whole > 0 && DeliveryNoteItem::requiredQuantity($skosPerProduct, $whole) > $available) {
                    $whole--;
                }
                $wholeProducts[] = $whole;
            }
        }

        return $wholeProducts ? min($wholeProducts) : null;
    }

    /**
     * Reads every live SKO of the organisation, and its content, once, for wholeProductsIn() to answer a whole shop's
     * products without a query per product. The quantities are those of this moment.
     */
    public function preloadOrgStocksOf(Organisation $dispatcher): static
    {
        if (!isset($this->preloadedOrgStocks[$dispatcher->id])) {
            $this->preloadedOrgStocks[$dispatcher->id] = $this->liveOrgStocksOf($dispatcher);
            $this->preloadedTradeUnits                 += $this->tradeUnitsOf($this->preloadedOrgStocks[$dispatcher->id]->flatten(1)->pluck('id'));
        }

        return $this;
    }

    /**
     * @param  Collection<int, int>|null  $stockIds
     * @return Collection<int, Collection<int, object>>
     */
    private function liveOrgStocksOf(Organisation $dispatcher, ?Collection $stockIds = null): Collection
    {
        return DB::table('org_stocks')
            ->where('organisation_id', $dispatcher->id)
            ->when($stockIds, fn ($query) => $query->whereIn('stock_id', $stockIds))
            ->whereNull('deleted_at')
            ->get(['id', 'stock_id', 'state', 'packed_in', 'quantity_available', 'sku_commercial_value'])
            ->groupBy('stock_id');
    }

    /**
     * HELP-5173. Dropship orders, and wholesale orders a sister company's warehouse can ship when the selling company's is out of stock. Wholesale needs the pair's own allow_wholesale too, so a pair approved for dropship does not take wholesale orders with it.
     */
    public const array SHOP_TYPES = [ShopTypeEnum::DROPSHIPPING, ShopTypeEnum::B2B];

    public static function shopTypeTakesPart(?ShopTypeEnum $type): bool
    {
        return in_array($type, self::SHOP_TYPES, true);
    }

    public static function direction(int $originOrganisationId, int $dispatcherOrganisationId): ?OrgPartner
    {
        return OrgPartner::where('organisation_id', $originOrganisationId)->where('partner_id', $dispatcherOrganisationId)->first();
    }

    /**
     * New goods may leave the other company's warehouse for this company's orders only while both sides have the direction on.
     *
     * @throws ValidationException
     */
    public static function ensureDirectionEnabled(int $originOrganisationId, int $dispatcherOrganisationId): void
    {
        if (!self::direction($originOrganisationId, $dispatcherOrganisationId)?->isCrossDispatchEnabled()) {
            throw self::refusal([['reason' => CrossDispatchRefusalEnum::NOT_ENABLED->value]]);
        }
    }

    /**
     * @param  array<int, array{reason: string, transaction_id?: int, home_org_stock_id?: int, org_stock_id?: int, stock_id?: int}>  $refusals
     */
    public static function refusal(array $refusals): ValidationException
    {
        $reasons = array_values(array_unique(array_column($refusals, 'reason')));

        return ValidationException::withMessages([
            'cross_dispatch' => [__('This order cannot be dispatched from the other warehouse: :reasons', ['reasons' => implode(', ', $reasons)])],
            'refusals'       => array_map(fn (array $refusal) => json_encode($refusal), $refusals),
        ]);
    }

    private function contentDiffers(mixed $packedIn, mixed $homePackedIn, array $content, array $homeContent): bool
    {
        return $packedIn != $homePackedIn || !$content || $content != $homeContent;
    }

    /**
     * @return array<int, array{reason: string}>
     */
    private function orderRefusals(Order $order, Organisation $dispatcher, bool $evenIfSwitchedOff): array
    {
        $reasons = [];

        $orgPartner = self::direction($order->organisation_id, $dispatcher->id);

        if ($dispatcher->id === $order->organisation_id || $dispatcher->group_id !== $order->group_id) {
            $reasons[] = CrossDispatchRefusalEnum::SAME_ORGANISATION;
        }
        if (!$evenIfSwitchedOff && !$orgPartner?->isCrossDispatchEnabled()) {
            $reasons[] = CrossDispatchRefusalEnum::NOT_ENABLED;
        }
        if (!self::shopTypeTakesPart($order->shop->type) || ($order->shop->type === ShopTypeEnum::B2B && !$evenIfSwitchedOff && !$orgPartner?->crossDispatchSettings()['allow_wholesale'])) {
            $reasons[] = CrossDispatchRefusalEnum::SHOP_TYPE;
        }
        if (!in_array($order->state, [OrderStateEnum::SUBMITTED, OrderStateEnum::IN_WAREHOUSE], true)) {
            $reasons[] = CrossDispatchRefusalEnum::ORDER_STATE;
        }
        if (in_array(PlatformTypeEnum::TIKTOK, [$order->platform?->type, $order->customerSalesChannel?->platform?->type], true)) {
            $reasons[] = CrossDispatchRefusalEnum::TIKTOK;
        }
        if ($order->to_be_paid_by === OrderToBePaidByEnum::CASH_ON_DELIVERY) {
            $reasons[] = CrossDispatchRefusalEnum::CASH_ON_DELIVERY;
        }
        if ($order->collection_address_id) {
            $reasons[] = CrossDispatchRefusalEnum::COLLECTION;
        }
        if ($order->preOrder()->exists()) {
            $reasons[] = CrossDispatchRefusalEnum::PRE_ORDER;
        }
        if ($order->is_shipper_locked && $order->shipper_id) {
            $reasons[] = CrossDispatchRefusalEnum::LOCKED_SHIPPER;
        }

        $notes = $order->deliveryNotes()->where('delivery_notes.state', '!=', DeliveryNoteStateEnum::CANCELLED)->get(['delivery_notes.id', 'delivery_notes.type', 'delivery_notes.state']);
        if ($notes->contains(fn ($note) => $note->type === DeliveryNoteTypeEnum::REPLACEMENT)) {
            $reasons[] = CrossDispatchRefusalEnum::REPLACEMENT;
        }
        if (
            $notes->contains(fn ($note) => !in_array($note->state, [DeliveryNoteStateEnum::UNASSIGNED, DeliveryNoteStateEnum::QUEUED], true))
            || DB::table('delivery_note_items')->whereIn('delivery_note_id', $notes->pluck('id'))->where('quantity_picked', '>', 0)->exists()
        ) {
            $reasons[] = CrossDispatchRefusalEnum::PICKED;
        }

        if ($this->crossesCustomsBorder($order, $dispatcher) && !$orgPartner?->crossDispatchSettings()['allow_customs_crossing']) {
            $reasons[] = CrossDispatchRefusalEnum::CUSTOMS_CROSSING;
        }

        return array_map(fn (CrossDispatchRefusalEnum $reason) => ['reason' => $reason->value], $reasons);
    }

    private function crossesCustomsBorder(Order $order, Organisation $dispatcher): bool
    {
        return self::crossesCustomsBorderBetween(self::warehouseCountryCode($dispatcher), $order->deliveryAddress?->country_code);
    }

    /**
     * Where an organisation's parcels leave from, for the customs rule: its first warehouse, or the organisation's own country when that warehouse has no address.
     */
    public static function warehouseCountryCode(Organisation $organisation): ?string
    {
        return $organisation->warehouses()->orderBy('id')->first()?->address?->country_code ?? $organisation->country?->code;
    }

    /**
     * A parcel stays inside one customs territory only when it leaves and arrives in the UK, or leaves and arrives in the EU; anywhere else counts as a crossing.
     */
    public static function crossesCustomsBorderBetween(?string $fromCountryCode, ?string $toCountryCode): bool
    {
        $territory = fn (?string $countryCode) => match (true) {
            in_array($countryCode, ['GB', 'IM'], true)       => 'uk',
            $countryCode && IsEuropeanUnion::run($countryCode) => 'eu',
            default                                          => null,
        };

        $from = $territory($fromCountryCode);

        return $from === null || $from !== $territory($toCountryCode);
    }

    /**
     * What stops a label on a note worked in another company's warehouse. The order was checked when the note was raised,
     * but its delivery address, its shipper lock, the shipper asked for and the pair's customs setting can all differ by
     * the time it is packed. A direction switched off since does not stop it: goods already picked still leave.
     * The warehouse address is the one origin: the customs rule reads it and the label carries it as sender.
     *
     * @return array<int, CrossDispatchRefusalEnum>
     */
    public function shipmentRefusals(DeliveryNote $deliveryNote, Shipper $shipper): array
    {
        $orders  = $deliveryNote->orders;
        $origin  = $deliveryNote->warehouse?->address;
        $reasons = [];

        if ((int) $shipper->organisation_id !== $deliveryNote->crossDispatchOrganisationId()) {
            $reasons[] = CrossDispatchRefusalEnum::SHIPPER_OF_ANOTHER_COMPANY;
        }
        if ($orders->contains(fn (Order $order) => $order->is_shipper_locked && $order->shipper_id)) {
            $reasons[] = CrossDispatchRefusalEnum::LOCKED_SHIPPER;
        }
        if ($orders->contains(fn (Order $order) => in_array(PlatformTypeEnum::TIKTOK, [$order->platform?->type, $order->customerSalesChannel?->platform?->type], true))) {
            $reasons[] = CrossDispatchRefusalEnum::TIKTOK;
        }
        if ($deliveryNote->is_cash_on_delivery || $orders->contains(fn (Order $order) => $order->to_be_paid_by === OrderToBePaidByEnum::CASH_ON_DELIVERY)) {
            $reasons[] = CrossDispatchRefusalEnum::CASH_ON_DELIVERY;
        }
        if ($deliveryNote->collection_address_id) {
            $reasons[] = CrossDispatchRefusalEnum::COLLECTION;
        }
        if (!$origin) {
            $reasons[] = CrossDispatchRefusalEnum::WAREHOUSE_WITHOUT_ADDRESS;
        } elseif (
            self::crossesCustomsBorderBetween($origin->country_code, $deliveryNote->deliveryAddress?->country_code)
            && !self::direction($deliveryNote->shop->organisation_id, $deliveryNote->organisation_id)?->crossDispatchSettings()['allow_customs_crossing']
        ) {
            $reasons[] = CrossDispatchRefusalEnum::CUSTOMS_CROSSING;
        }

        return $reasons;
    }

    /**
     * @param  Collection<int, int>  $orgStockIds
     * @return array<int, array<int, float>>
     */
    private function tradeUnitsOf(Collection $orgStockIds): array
    {
        $content = [];
        DB::table('model_has_trade_units')
            ->where('model_type', 'OrgStock')
            ->whereIn('model_id', $orgStockIds)
            ->orderBy('trade_unit_id')
            ->get(['model_id', 'trade_unit_id', 'quantity'])
            ->each(function ($row) use (&$content) {
                $content[$row->model_id][$row->trade_unit_id] = (float) $row->quantity;
            });

        return $content;
    }

    /**
     * The products on the order that are filled to order. It depends on the order alone, so resolve it once when testing several dispatching organisations.
     *
     * @return array<int, int>
     */
    public function fillToOrderProductIds(Order $order): array
    {
        $productIds = $order->transactions()->where('model_type', 'Product')->distinct()->pluck('model_id');

        return Product::with('orgStocks')
            ->whereIn('id', $productIds)
            ->get()
            ->filter(fn (Product $product) => FillToOrder::make()->artefactFor($product) !== null)
            ->pluck('id')
            ->values()
            ->all();
    }
}
