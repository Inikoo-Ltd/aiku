<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-11-17 10:31
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Actions\Goods\UI;

use App\Actions\Helpers\CurrencyExchange\GetCurrencyExchange;
use App\Actions\Masters\MasterAsset\Hydrators\MasterAssetHydrateEffectiveCost;
use App\Actions\OrgAction;
use App\Actions\Procurement\PurchaseOrderTransaction\AnswerPurchaseOrderTransactionPriceChange;
use App\Actions\Procurement\PurchaseOrderTransaction\AskPurchaseOrderTransactionPriceChange;
use App\Actions\Procurement\PurchaseOrderTransaction\RepriceOpenPurchaseOrderTransactions;
use App\Actions\SupplyChain\SupplierSubmission\DecideSupplierSubmission;
use App\Enums\Masters\MasterAsset\MasterAssetTypeEnum;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum;
use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionPriceQueryStateEnum;
use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionStateEnum;
use App\Enums\SupplyChain\SupplierSubmission\SupplierSubmissionStateEnum;
use App\Enums\SupplyChain\SupplierSubmission\SupplierSubmissionTypeEnum;
use App\Models\Goods\Stock;
use App\Models\Helpers\Audit;
use App\Models\Helpers\Currency;
use App\Models\Masters\MasterAsset;
use App\Models\Procurement\PurchaseOrderTransaction;
use App\Models\SupplyChain\SupplierProduct;
use App\Models\SupplyChain\SupplierSubmission;
use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The new supplier prices agents asked for a group stock that wait for the buying organisation's answer,
 * beside the master products selling that stock with their main prices and RRPs, so the buyer can answer
 * and re-price the product in one place.
 */
class ShowGoodsStockPriceRequests extends OrgAction
{
    use AsAction;

    private const array ALWAYS_SHOWN_CURRENCIES = ['GBP', 'EUR'];

    /** @var array<string, ?float> */
    private array $costExchanges = [];

    public function authorize(ActionRequest $request): bool
    {
        return $request->user()->authTo('goods.view');
    }

    public function rules(): array
    {
        return [
            'price_ratio' => ['sometimes', 'nullable', 'numeric', 'gt:0', 'lt:100'],
        ];
    }

    public function asController(Stock $stock, ActionRequest $request): array
    {
        $this->initialisationFromGroup(app('group'), $request);

        $priceRatio = $this->validatedData['price_ratio'] ?? null;

        return $this->handle($stock, $request->user(), $priceRatio !== null ? (float) $priceRatio : null);
    }

    /**
     * Lines still waiting for an answer that the organisation can still answer: the same conditions
     * AnswerPurchaseOrderTransactionPriceChange checks before saving.
     */
    public static function pendingQuery(): Builder
    {
        return self::openLinesQuery()
            ->where('purchase_order_transactions.price_query_state', PurchaseOrderTransactionPriceQueryStateEnum::PENDING->value);
    }

    private static function openLinesQuery(): Builder
    {
        return PurchaseOrderTransaction::query()
            ->whereIn('purchase_order_transactions.state', [PurchaseOrderTransactionStateEnum::SUBMITTED->value, PurchaseOrderTransactionStateEnum::CONFIRMED->value])
            ->whereHas('purchaseOrder', fn (Builder $query) => $query->whereIn('state', PurchaseOrderStateEnum::openValues()));
    }

    /**
     * The same price asked for the same supplier product on several orders is one request, as in the dialog.
     *
     * @return array<int, int> pending requests by group stock id
     */
    public static function tallyByStock(int $groupId): array
    {
        return self::pendingQuery()
            ->join('org_stocks', 'org_stocks.id', 'purchase_order_transactions.org_stock_id')
            ->join('purchase_orders', 'purchase_orders.id', 'purchase_order_transactions.purchase_order_id')
            ->where('purchase_order_transactions.group_id', $groupId)
            ->whereNotNull('org_stocks.stock_id')
            ->groupBy('org_stocks.stock_id')
            ->select('org_stocks.stock_id', DB::raw('count(distinct (coalesce(purchase_order_transactions.supplier_product_id, -purchase_order_transactions.id), purchase_order_transactions.price_query_unit_cost, coalesce(purchase_order_transactions.currency_id, purchase_orders.currency_id))) as pending_requests'))
            ->pluck('pending_requests', 'stock_id')
            ->map(fn ($count) => (int) $count)
            ->all();
    }

    /**
     * @return array{code: string, name: ?string, image: ?array, requests: array, supplier_price_changes: array, earlier_accepted_price: ?array, new_price: ?array, master_products: array, can_edit_master_prices: bool}
     */
    /**
     * A price ratio given here is the change just accepted in the dialog (new cost ÷ old cost): the margins and the
     * suggested selling prices use it instead of the latest agent line.
     */
    public function handle(Stock $stock, User $user, ?float $priceRatio = null): array
    {
        $newPriceLine = $priceRatio === null ? $this->newPriceLine($stock) : null;
        $priceRatio ??= $newPriceLine ? $this->priceRatio($newPriceLine) : null;
        $masterAssets = $this->masterAssets($stock);

        return [
            'code'                   => $stock->code,
            'name'                   => $stock->name,
            'image'                  => ($stock->image_id ? $stock : $stock->tradeUnits()->first())?->imageSources(160, 160),
            'requests'               => $this->requests($stock, $user, $masterAssets),
            'supplier_price_changes' => $this->supplierPriceChanges($stock, $user, $masterAssets),
            'earlier_accepted_price' => $this->earlierAcceptedPrice($stock),
            'new_price'              => $newPriceLine ? $this->newPrice($newPriceLine) : null,
            'master_products'        => $this->masterProducts($masterAssets, $stock, $priceRatio),
            'can_edit_master_prices' => $user->authTo('masters.edit'),
        ];
    }

    /**
     * The latest new price asked or agreed for this stock on a line not yet received. effective_cost follows
     * what was paid at goods in, so until those goods arrive the margin is shown at this price instead.
     */
    private function newPriceLine(Stock $stock): ?PurchaseOrderTransaction
    {
        return self::openLinesQuery()
            ->whereIn('purchase_order_transactions.price_query_state', [
                PurchaseOrderTransactionPriceQueryStateEnum::PENDING->value,
                PurchaseOrderTransactionPriceQueryStateEnum::ACCEPTED->value,
                PurchaseOrderTransactionPriceQueryStateEnum::ADJUSTED->value,
            ])
            ->whereHas('orgStock', fn (Builder $query) => $query->where('stock_id', $stock->id))
            ->with(['purchaseOrder.organisation', 'purchaseOrder.currency', 'currency'])
            ->orderByDesc('price_queried_at')
            ->orderByDesc('id')
            ->get()
            ->first(fn (PurchaseOrderTransaction $transaction) => $this->priceRatio($transaction) !== null);
    }

    /**
     * The last new price accepted for this stock on goods not yet received. The selling prices may already follow it,
     * while effective_cost does not until the goods arrive, so raising them again would add the same increase twice.
     *
     * @return array{organisation: string, purchase_order: string, currency: ?string, unit_cost: float, answered_at: mixed}|null
     */
    private function earlierAcceptedPrice(Stock $stock): ?array
    {
        $transaction = self::openLinesQuery()
            ->whereIn('purchase_order_transactions.price_query_state', [
                PurchaseOrderTransactionPriceQueryStateEnum::ACCEPTED->value,
                PurchaseOrderTransactionPriceQueryStateEnum::ADJUSTED->value,
            ])
            ->whereHas('orgStock', fn (Builder $query) => $query->where('stock_id', $stock->id))
            ->with(['purchaseOrder.organisation', 'purchaseOrder.currency', 'currency'])
            ->orderByDesc('price_query_answered_at')
            ->orderByDesc('id')
            ->first();

        return $transaction ? [
            'organisation'   => $transaction->purchaseOrder->organisation->code,
            'purchase_order' => $transaction->purchaseOrder->reference,
            'currency'       => $transaction->currencyCodeIn($transaction->purchaseOrder),
            'unit_cost'      => $this->newUnitCost($transaction),
            'answered_at'    => $transaction->price_query_answered_at,
        ] : null;
    }

    private function newUnitCost(PurchaseOrderTransaction $transaction): float
    {
        return (float) ($transaction->price_query_state === PurchaseOrderTransactionPriceQueryStateEnum::PENDING
            ? $transaction->price_query_unit_cost
            : $transaction->unit_cost);
    }

    private function previousUnitCost(PurchaseOrderTransaction $transaction): float
    {
        return (float) ($transaction->price_query_previous_unit_cost ?? $transaction->unit_cost);
    }

    private function priceRatio(PurchaseOrderTransaction $transaction): ?float
    {
        $previousUnitCost = $this->previousUnitCost($transaction);
        $newUnitCost      = $this->newUnitCost($transaction);

        return $previousUnitCost > 0 && $newUnitCost > 0 ? $newUnitCost / $previousUnitCost : null;
    }

    /**
     * @return array{state: string, organisation: string, purchase_order: string, currency: ?string, unit_cost: float, previous_unit_cost: float}
     */
    private function newPrice(PurchaseOrderTransaction $transaction): array
    {
        return [
            'state'              => $transaction->price_query_state->value,
            'organisation'       => $transaction->purchaseOrder->organisation->code,
            'purchase_order'     => $transaction->purchaseOrder->reference,
            'currency'           => $transaction->currencyCodeIn($transaction->purchaseOrder),
            'unit_cost'          => $this->newUnitCost($transaction),
            'previous_unit_cost' => $this->previousUnitCost($transaction),
        ];
    }

    private function requestKey(PurchaseOrderTransaction $transaction): string
    {
        return implode('|', [
            $transaction->supplier_product_id ?? "line-$transaction->id",
            round((float) $transaction->price_query_unit_cost, 6),
            $transaction->currencyCodeIn($transaction->purchaseOrder),
        ]);
    }

    /**
     * One request per supplier product and asked price, with the order lines it was asked on. It is answered through
     * its first line the user can answer, together with the others.
     *
     * @param  Collection<int, MasterAsset>  $masterAssets
     */
    private function requests(Stock $stock, User $user, Collection $masterAssets): array
    {
        $canUpdateSupplierCost = $user->authTo('supply-chain.edit');

        $transactions    = self::pendingQuery()
            ->whereHas('orgStock', fn (Builder $query) => $query->where('stock_id', $stock->id))
            ->with(['purchaseOrder.organisation', 'purchaseOrder.agent', 'purchaseOrder.currency', 'purchaseOrder.parent', 'supplierProduct.supplier', 'supplierProduct.currency', 'priceQueriedBy', 'currency', 'orgStock'])
            ->orderBy('price_queried_at')
            ->get();
        $lastCostChanges = $this->lastCostChanges($transactions->pluck('supplierProduct')->filter());

        return $transactions
            ->groupBy(fn (PurchaseOrderTransaction $transaction) => $this->requestKey($transaction))
            ->map(function (Collection $sameRequest) use ($user, $canUpdateSupplierCost, $stock, $masterAssets, $lastCostChanges) {
                $lines = $sameRequest
                    ->map(fn (PurchaseOrderTransaction $transaction) => $this->requestLine($transaction, $user))
                    ->sortBy(fn (array $line) => [!$line['can_answer'], !$line['can_change_price']])
                    ->values();

                $transaction   = $sameRequest->firstWhere('id', $lines->first()['id']);
                $purchaseOrder = $transaction->purchaseOrder;
                $previousCost  = $this->previousUnitCost($transaction);
                $canAnswer     = $lines->first()['can_answer'];

                return [
                    'id'                       => $transaction->id,
                    'lines'                    => $lines->all(),
                    'open_purchase_order_lines' => $canAnswer && AnswerPurchaseOrderTransactionPriceChange::canRepriceOpenOrders($transaction)
                        ? $this->openPurchaseOrderLines($transaction->supplierProduct, $user, (float) $transaction->price_query_unit_cost)
                        : [],
                    'agent'                    => $purchaseOrder->agent?->name,
                    'supplier'                 => $transaction->supplierProduct?->supplier?->full_name ?? $purchaseOrder->parent?->name,
                    'code'                     => $transaction->supplierProduct?->code ?? $transaction->orgStock?->code,
                    'units_per_carton'         => (float) ($transaction->supplierProduct?->units_per_carton ?: 1),
                    'currency'                 => $transaction->currencyCodeIn($purchaseOrder),
                    'asked_unit_cost'          => (float) $transaction->price_query_unit_cost,
                    'previous_unit_cost'       => $previousCost,
                    'asked_by'                 => $transaction->priceQueriedBy?->contact_name ?: $transaction->priceQueriedBy?->username,
                    'asked_at'                 => $transaction->price_queried_at,
                    'last_cost_change'         => $lastCostChanges[$transaction->supplier_product_id] ?? null,
                    'master_costs_at_new_price' => $previousCost > 0 ? $this->costsAtPriceRatio($masterAssets, $stock, (float) $transaction->price_query_unit_cost / $previousCost) : [],
                    'can_update_supplier_cost' => $canAnswer && $canUpdateSupplierCost && $transaction->supplierProduct !== null,
                    'answer_route'             => $canAnswer ? [
                        'name'       => 'grp.models.purchase-order.transaction.price_change.answer',
                        'parameters' => [
                            'purchaseOrder'            => $transaction->purchase_order_id,
                            'purchaseOrderTransaction' => $transaction->id,
                        ],
                        'method'     => 'patch',
                    ] : null,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array{id: int, organisation: string, purchase_order: array{reference: string, url: string}, previous_unit_cost: float, note: ?string, can_answer: bool, can_change_price: bool}
     */
    private function requestLine(PurchaseOrderTransaction $transaction, User $user): array
    {
        $purchaseOrder = $transaction->purchaseOrder;

        return [
            'id'                 => $transaction->id,
            'organisation'       => $purchaseOrder->organisation->code,
            'purchase_order'     => [
                'reference' => $purchaseOrder->reference,
                'url'       => route('grp.org.procurement.purchase_orders.show', [$purchaseOrder->organisation->slug, $purchaseOrder->slug]),
            ],
            'previous_unit_cost' => $this->previousUnitCost($transaction),
            'note'               => $transaction->price_query_note,
            'can_answer'         => $user->authTo("procurement.$transaction->organisation_id.edit"),
            'can_change_price'   => AskPurchaseOrderTransactionPriceChange::isAskable($transaction),
        ];
    }

    /**
     * Price and MOQ changes suppliers proposed on their portal for a supplier product of this stock, still waiting
     * for a decision: the same states the Goods dashboard counts.
     */
    /**
     * @param  Collection<int, MasterAsset>  $masterAssets
     */
    private function supplierPriceChanges(Stock $stock, User $user, Collection $masterAssets): array
    {
        $supplierSubmissions = SupplierSubmission::query()
            ->where('group_id', $this->group->id)
            ->where('type', SupplierSubmissionTypeEnum::PRICE_CHANGE)
            ->whereIn('state', [SupplierSubmissionStateEnum::RECEIVED, SupplierSubmissionStateEnum::UNDER_REVIEW])
            ->whereIn('supplier_product_id', DB::table('stock_has_supplier_products')->where('stock_id', $stock->id)->select('supplier_product_id'))
            ->with(['supplier', 'supplierProduct.currency'])
            ->orderBy('submitted_at')
            ->get();
        $lastCostChanges     = $this->lastCostChanges($supplierSubmissions->pluck('supplierProduct')->filter());

        return $supplierSubmissions
            ->map(function (SupplierSubmission $supplierSubmission) use ($user, $stock, $masterAssets, $lastCostChanges) {
                $supplierProduct = $supplierSubmission->supplierProduct;
                $data            = $supplierSubmission->data ?? [];
                $canDecide       = $supplierProduct !== null && DecideSupplierSubmission::canDecide($user, $supplierSubmission);

                return [
                    'id'                   => $supplierSubmission->id,
                    'state'                => $supplierSubmission->state->value,
                    'supplier'             => $supplierSubmission->supplier?->full_name,
                    'supplier_code'        => $supplierSubmission->supplier?->code,
                    'code'                 => $supplierProduct?->code,
                    'currency'             => $supplierProduct?->currency?->code,
                    'cost'                 => $supplierProduct ? (float) $supplierProduct->cost : null,
                    'proposed_cost'        => (float) ($data['proposed_price'] ?? 0),
                    'units_per_carton'     => (float) ($supplierProduct?->units_per_carton ?: 1),
                    'minimum_carton_order' => $supplierProduct?->minimum_carton_order,
                    'proposed_moq'         => isset($data['moq']) ? (int) $data['moq'] : null,
                    'effective_from'       => $data['effective_from'] ?? null,
                    'effective_until'      => $data['effective_until'] ?? null,
                    'reason'               => $data['reason'] ?? null,
                    'submitted_at'         => $supplierSubmission->submitted_at,
                    'last_cost_change'     => $lastCostChanges[$supplierSubmission->supplier_product_id] ?? null,
                    'url'                  => route('grp.supply-chain.supplier_submissions.show', [$supplierSubmission->id]),
                    'master_costs_at_new_price' => $supplierProduct && (float) $supplierProduct->cost > 0 ? $this->costsAtPriceRatio($masterAssets, $stock, (float) ($data['proposed_price'] ?? 0) / (float) $supplierProduct->cost) : [],
                    'open_purchase_order_lines' => $canDecide ? $this->openPurchaseOrderLines($supplierProduct, $user, (float) ($data['proposed_price'] ?? 0)) : [],
                    'decide_route'         => $canDecide ? [
                        'name'       => 'grp.models.supplier_submission.decide',
                        'parameters' => ['supplierSubmission' => $supplierSubmission->id],
                        'method'     => 'post',
                    ] : null,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * When each supplier product's cost last changed, from its audit trail. The cost brought over from Aurora (and the
     * cost a product was created with) is a known starting point, not a change. Until 13 Nov 2026 the Aurora sync
     * changed costs without an audit, so a cost that no longer matches the last known one is shown as changed some
     * time after that point. A change made together with the currency has no meaningful percentage.
     *
     * @param  Collection<int, SupplierProduct>  $supplierProducts
     * @return array<int, array{changed_at: ?string, changed_after: ?string, old_cost: ?float, new_cost: ?float, currency: ?string, since: ?string}>
     */
    private function lastCostChanges(Collection $supplierProducts): array
    {
        $supplierProducts = $supplierProducts->unique('id')->keyBy('id');
        if ($supplierProducts->isEmpty()) {
            return [];
        }

        $costAudits = Audit::query()
            ->where('auditable_type', (new SupplierProduct())->getMorphClass())
            ->whereIn('auditable_id', $supplierProducts->keys())
            ->whereIn('event', ['created', 'migration', 'updated'])
            ->whereRaw("new_values->>'cost' is not null")
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get(['id', 'auditable_id', 'event', 'created_at', 'old_values', 'new_values'])
            ->groupBy('auditable_id');

        return $supplierProducts->map(function (SupplierProduct $supplierProduct) use ($costAudits) {
            $audits       = $costAudits->get($supplierProduct->id, collect());
            $lastKnown    = $audits->first();
            $lastChange   = $audits->first(fn (Audit $audit) => $audit->event === 'updated'
                && isset($audit->old_values['cost'])
                && (float) $audit->old_values['cost'] !== (float) $audit->new_values['cost']);
            $currentCost  = (float) $supplierProduct->cost;
            $currency     = $supplierProduct->currency?->code;

            if ($lastKnown && (float) $lastKnown->new_values['cost'] !== $currentCost) {
                return [
                    'changed_at'    => null,
                    'changed_after' => $lastKnown->created_at?->toIso8601String(),
                    'old_cost'      => (float) $lastKnown->new_values['cost'],
                    'new_cost'      => $currentCost,
                    'currency'      => $currency,
                    'since'         => null,
                ];
            }

            if ($lastChange) {
                $changedCurrency = array_key_exists('currency_id', $lastChange->new_values ?? []);

                return [
                    'changed_at'    => $lastChange->created_at?->toIso8601String(),
                    'changed_after' => null,
                    'old_cost'      => $changedCurrency ? null : (float) $lastChange->old_values['cost'],
                    'new_cost'      => $changedCurrency ? null : (float) $lastChange->new_values['cost'],
                    'currency'      => $currency,
                    'since'         => null,
                ];
            }

            $firstKnown = $audits->last();

            return [
                'changed_at'    => null,
                'changed_after' => null,
                'old_cost'      => null,
                'new_cost'      => null,
                'currency'      => $currency,
                'since'         => ($firstKnown?->event === 'migration' ? $firstKnown->created_at : $supplierProduct->created_at)?->toIso8601String(),
            ];
        })->all();
    }

    /**
     * @return array<int, array{id: int, organisation: string, reference: string, state: string, url: string, quantity_ordered: float, unit_cost: float}>
     */
    private function openPurchaseOrderLines(SupplierProduct $supplierProduct, User $user, float $proposedCost): array
    {
        return RepriceOpenPurchaseOrderTransactions::repriceableLines($supplierProduct, $proposedCost, $user)
            ->map(fn (PurchaseOrderTransaction $transaction) => [
                'id'               => $transaction->id,
                'organisation'     => $transaction->purchaseOrder->organisation->code,
                'reference'        => $transaction->purchaseOrder->reference,
                'state'            => $transaction->purchaseOrder->state->value,
                'url'              => route('grp.org.procurement.purchase_orders.show', [$transaction->purchaseOrder->organisation->slug, $transaction->purchaseOrder->slug]),
                'quantity_ordered' => (float) $transaction->quantity_ordered,
                'unit_cost'        => (float) $transaction->unit_cost,
            ])
            ->values()
            ->all();
    }

    /**
     * @return Collection<int, MasterAsset>
     */
    private function masterAssets(Stock $stock): Collection
    {
        return MasterAsset::query()
            ->whereHas('stocks', fn (Builder $query) => $query->where('stocks.id', $stock->id))
            ->where('type', MasterAssetTypeEnum::PRODUCT)
            ->where('status', true)
            ->with(['masterShop', 'masterFamily', 'tradeUnits.orgStocks'])
            ->addSelect([
                'stocks_in_product' => DB::table('master_asset_has_stocks')
                    ->selectRaw('count(distinct stock_id)')
                    ->whereColumn('master_asset_has_stocks.master_asset_id', 'master_assets.id'),
                'stock_quantity'    => DB::table('master_asset_has_stocks')
                    ->selectRaw('max(quantity)')
                    ->whereColumn('master_asset_has_stocks.master_asset_id', 'master_assets.id')
                    ->where('master_asset_has_stocks.stock_id', $stock->id),
            ])
            ->get()
            ->sortBy(fn (MasterAsset $masterAsset) => [(int) $masterAsset->stocks_in_product > 1, $masterAsset->code])
            ->values();
    }

    /**
     * The cost of each master product once this stock is bought at old cost × ratio, as the dialog shows it, so the
     * selling prices it suggests before and after an answer are the same.
     *
     * @param  Collection<int, MasterAsset>  $masterAssets
     * @return array<int, float>
     */
    private function costsAtPriceRatio(Collection $masterAssets, Stock $stock, ?float $priceRatio): array
    {
        if ($priceRatio === null || $priceRatio <= 0 || $priceRatio === 1.0) {
            return [];
        }

        $effectiveCost = MasterAssetHydrateEffectiveCost::make();

        return $masterAssets
            ->mapWithKeys(fn (MasterAsset $masterAsset) => [$masterAsset->id => $effectiveCost->costWithStockPriceChange($masterAsset, $stock->id, $priceRatio)])
            ->filter(fn (?float $cost) => $cost !== null)
            ->map(fn (float $cost) => round($cost, 2))
            ->all();
    }

    /**
     * @param  Collection<int, MasterAsset>  $masterAssets
     */
    private function masterProducts(Collection $masterAssets, Stock $stock, ?float $priceRatio): array
    {
        $effectiveCost = MasterAssetHydrateEffectiveCost::make();

        return $masterAssets
            ->map(function (MasterAsset $masterAsset) use ($stock, $priceRatio, $effectiveCost) {
                $exchanges           = collect($masterAsset->masterShop?->price_exchanges ?? []);
                $mainCurrencies      = $exchanges->filter(fn (array $exchange) => $exchange['is_major'] ?? false)->keys()->values();
                $followingCurrencies = $exchanges
                    ->filter(fn (array $exchange, string $currencyCode) => !($exchange['is_major'] ?? false) && in_array($currencyCode, self::ALWAYS_SHOWN_CURRENCIES, true) && isset($exchange['major'], $exchange['exchange']))
                    ->map(fn (array $exchange, string $currencyCode) => ['currency' => $currencyCode, 'major' => $exchange['major'], 'exchange' => (float) $exchange['exchange']])
                    ->values();
                $shownCurrencies     = $mainCurrencies->merge($followingCurrencies->pluck('currency'));
                $costAtNewPrice = $priceRatio !== null ? $effectiveCost->costWithStockPriceChange($masterAsset, $stock->id, $priceRatio) : null;

                return [
                    'id'              => $masterAsset->id,
                    'code'            => $masterAsset->code,
                    'name'            => $masterAsset->name,
                    'master_shop'     => $masterAsset->masterShop?->code,
                    'units'           => (float) $masterAsset->units,
                    'stocks_in_product' => (int) $masterAsset->stocks_in_product,
                    'stock_quantity'  => (float) $masterAsset->stock_quantity,
                    'cost'            => $masterAsset->effective_cost !== null ? round((float) $masterAsset->effective_cost, 2) : null,
                    'cost_at_new_price' => $costAtNewPrice !== null ? round($costAtNewPrice, 2) : null,
                    'cost_currency'   => $this->group->currency->code,
                    'main_currencies' => $mainCurrencies->all(),
                    'cost_exchanges'  => $shownCurrencies->mapWithKeys(fn (string $currencyCode) => [$currencyCode => $this->costExchange($currencyCode)])->all(),
                    'following_currencies' => $followingCurrencies->all(),
                    'other_currencies' => $exchanges->keys()->diff($shownCurrencies)->values()->all(),
                    'prices'          => $shownCurrencies->mapWithKeys(fn (string $currencyCode) => [$currencyCode => $this->value($masterAsset->master_prices, $currencyCode)])->all(),
                    'rrps'            => $mainCurrencies->mapWithKeys(fn (string $currencyCode) => [$currencyCode => $this->value($masterAsset->master_rrps, $currencyCode)])->all(),
                    'url'             => $masterAsset->masterShop ? route('grp.masters.master_shops.show.master_products.show', [$masterAsset->masterShop->slug, $masterAsset->slug]) : null,
                    'master_family'   => $masterAsset->masterShop && $masterAsset->masterFamily ? [
                        'code'        => $masterAsset->masterFamily->code,
                        'pricing_url' => route('grp.masters.master_shops.show.master_families.master_products.index', [$masterAsset->masterShop->slug, $masterAsset->masterFamily->slug, 'tab' => 'pricing']),
                    ] : null,
                    'update_route'    => [
                        'name'       => 'grp.models.master_asset.main_prices.update',
                        'parameters' => ['masterAsset' => $masterAsset->id],
                        'method'     => 'patch',
                    ],
                ];
            })
            ->values()
            ->all();
    }

    private function costExchange(string $currencyCode): ?float
    {
        if (!array_key_exists($currencyCode, $this->costExchanges)) {
            $currency                           = Currency::where('code', $currencyCode)->first();
            $this->costExchanges[$currencyCode] = $currency ? GetCurrencyExchange::make()->cachedOrStored($this->group->currency, $currency) : null;
        }

        return $this->costExchanges[$currencyCode];
    }

    private function value(?array $record, string $currencyCode): ?float
    {
        $value = data_get($record, "$currencyCode.value");

        return $value !== null ? (float) $value : null;
    }
}
