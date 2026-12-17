<?php

/*
 * Author Louis Perez
 * Created on 26-10-2026-17h-30m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Goods\ProductDevelopment\UI;

use App\Actions\Traits\Authorisations\WithProductDevelopmentAuthorisation;
use App\Actions\Goods\ProductDevelopment\ProductDevelopmentPurchaseOrders;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentComponentStatusEnum;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum;
use App\Models\Goods\ProductDevelopment;
use App\Models\Goods\ProductDevelopmentComponent;
use App\Models\Procurement\PurchaseOrder;
use App\Models\SysAdmin\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * What purchasing needs to start producing an in-house development: every component across its SKUs, how
 * many are needed, whether it is approved for purchasing, and whether purchasing has confirmed it is bought.
 * Aiku does not track these purchases, so the confirmation is the record.
 */
class GetProductDevelopmentBuyersList
{
    use AsAction;
    use WithProductDevelopmentAuthorisation;

    private const int SUGGESTIONS_PER_COMPONENT = 5;

    /**
     * @return array<string, mixed>
     */
    public function handle(ProductDevelopment $productDevelopment, User $viewer): array
    {
        $canConfirm     = $this->productDevelopmentAccess()->canApproveComponents($viewer, $productDevelopment);
        $components     = $productDevelopment->components()->with(['tradeUnit', 'item.tradeUnit', 'purchaseConfirmedBy'])->get();
        $purchaseOrders = $productDevelopment->componentPurchaseOrders()->with('organisation')->orderBy('date')->get()->groupBy('pivot.trade_unit_id');
        $suggestions    = $canConfirm ? $this->suggestedPurchaseOrders($productDevelopment, $components->pluck('trade_unit_id')->unique()->all(), $purchaseOrders) : collect();
        $ordered        = $this->orderedQuantities(
            $purchaseOrders->flatten()->pluck('id')->merge($suggestions->flatten()->pluck('id'))->unique()->all(),
            $components->pluck('trade_unit_id')->unique()->all()
        );
        $purchaseOrderRow = fn (PurchaseOrder $purchaseOrder, int $tradeUnitId) => [
            ...ProductDevelopmentPurchaseOrders::row($purchaseOrder, ProductDevelopmentPurchaseOrders::MANUAL),
            'organisation' => $purchaseOrder->organisation->name,
            'ordered'      => $ordered[$purchaseOrder->id.'-'.$tradeUnitId] ?? null,
        ];

        $rows = $components->groupBy('trade_unit_id')->map(function (Collection $lines) use ($canConfirm, $purchaseOrders, $suggestions, $purchaseOrderRow) {
            /** @var ProductDevelopmentComponent $first */
            $first     = $lines->first();
            $tradeUnit = $first->tradeUnit;
            $approved  = $lines->every(fn (ProductDevelopmentComponent $line) => $line->status === ProductDevelopmentComponentStatusEnum::APPROVED);
            $confirmed = $lines->every(fn (ProductDevelopmentComponent $line) => $line->purchase_confirmed_at !== null);

            return [
                'trade_unit_id' => $tradeUnit->id,
                'code'          => $tradeUnit->code,
                'name'          => $tradeUnit->name,
                'route'         => ['name' => 'grp.trade_units.units.show', 'parameters' => ['tradeUnit' => $tradeUnit->slug]],
                'skus'          => $lines->map(fn (ProductDevelopmentComponent $line) => $line->item->tradeUnit->code)->unique()->values()->all(),
                'required'      => (float) $lines->sum('quantity'),
                'approved'      => $approved,
                'status'        => ProductDevelopmentComponentStatusEnum::labels()[$approved ? 'approved' : 'pending'],
                'purchase'      => $confirmed ? [
                    'confirmed_at' => $first->purchase_confirmed_at?->toIso8601String(),
                    'confirmed_by' => $first->purchaseConfirmedBy?->contact_name ?: $first->purchaseConfirmedBy?->username,
                    'note'         => $first->purchase_note,
                ] : null,
                'purchase_orders' => ($purchaseOrders->get($tradeUnit->id) ?? collect())->map(fn (PurchaseOrder $purchaseOrder) => $purchaseOrderRow($purchaseOrder, $tradeUnit->id))->values()->all(),
                'suggested_purchase_orders' => ($suggestions->get($tradeUnit->id) ?? collect())->map(fn (PurchaseOrder $purchaseOrder) => $purchaseOrderRow($purchaseOrder, $tradeUnit->id))->values()->all(),
                'can_confirm'   => $canConfirm && $approved,
                'can_undo'      => $canConfirm && $confirmed,
            ];
        })->sortBy('code')->values();

        return [
            'rows'   => $rows->all(),
            'totals' => [
                'components' => $rows->count(),
                'approved'   => $rows->where('approved', true)->count(),
                'confirmed'  => $rows->filter(fn (array $row) => $row['purchase'] !== null)->count(),
            ],
            'route'  => ['name' => 'grp.models.product_development.component_purchase', 'parameters' => ['productDevelopment' => $productDevelopment->id]],
            'link'   => $canConfirm ? [
                'route'        => ['name' => 'grp.models.product_development.component_purchase_order', 'parameters' => ['productDevelopment' => $productDevelopment->id]],
                'search_route' => ['name' => 'grp.product_developments.json.purchase_orders', 'parameters' => ['productDevelopment' => $productDevelopment->slug]],
            ] : null,
        ];
    }

    /**
     * Purchase orders placed since the development started that order a component but are not linked to it yet,
     * newest first, for purchasing to link with one click. They are only suggested: a component such as a stock
     * bottle is also ordered for everything else, so only purchasing can tell a purchase for this development apart.
     *
     * @param array<int, int>                                $tradeUnitIds
     * @param Collection<int, Collection<int, PurchaseOrder>> $linked
     *
     * @return Collection<int, Collection<int, PurchaseOrder>>
     */
    private function suggestedPurchaseOrders(ProductDevelopment $productDevelopment, array $tradeUnitIds, Collection $linked): Collection
    {
        if ($tradeUnitIds === []) {
            return collect();
        }

        $links = DB::table('purchase_order_transactions')
            ->join('model_has_trade_units', function ($join) {
                $join->on('model_has_trade_units.model_id', '=', 'purchase_order_transactions.org_stock_id')
                    ->where('model_has_trade_units.model_type', 'OrgStock');
            })
            ->join('purchase_orders', 'purchase_orders.id', '=', 'purchase_order_transactions.purchase_order_id')
            ->where('purchase_orders.group_id', $productDevelopment->group_id)
            ->where('purchase_orders.created_at', '>=', $productDevelopment->created_at)
            ->whereNotIn('purchase_orders.state', [PurchaseOrderStateEnum::CANCELLED->value, PurchaseOrderStateEnum::NOT_RECEIVED->value])
            ->whereNull('purchase_orders.deleted_at')
            ->whereNull('purchase_order_transactions.deleted_at')
            ->whereIn('model_has_trade_units.trade_unit_id', $tradeUnitIds)
            ->distinct()
            ->get(['model_has_trade_units.trade_unit_id', 'purchase_order_transactions.purchase_order_id'])
            ->reject(fn ($link) => ($linked->get($link->trade_unit_id) ?? collect())->contains('id', $link->purchase_order_id));

        if ($links->isEmpty()) {
            return collect();
        }

        $purchaseOrders = PurchaseOrder::whereIn('id', $links->pluck('purchase_order_id')->unique()->all())->with('organisation')->get()->keyBy('id');

        return $links->groupBy('trade_unit_id')->map(fn (Collection $tradeUnitLinks) => $tradeUnitLinks
            ->map(fn ($link) => $purchaseOrders->get($link->purchase_order_id))
            ->filter()
            ->sortByDesc('created_at')
            ->take(self::SUGGESTIONS_PER_COMPONENT)
            ->values());
    }

    /**
     * How many of each component each linked or suggested purchase order orders, in trade units, keyed "purchase order id-trade unit id".
     *
     * @param array<int, int> $purchaseOrderIds
     * @param array<int, int> $tradeUnitIds
     *
     * @return array<string, float>
     */
    private function orderedQuantities(array $purchaseOrderIds, array $tradeUnitIds): array
    {
        if ($purchaseOrderIds === [] || $tradeUnitIds === []) {
            return [];
        }

        return DB::table('purchase_order_transactions')
            ->join('model_has_trade_units', function ($join) {
                $join->on('model_has_trade_units.model_id', '=', 'purchase_order_transactions.org_stock_id')
                    ->where('model_has_trade_units.model_type', 'OrgStock');
            })
            ->whereIn('purchase_order_transactions.purchase_order_id', $purchaseOrderIds)
            ->whereIn('model_has_trade_units.trade_unit_id', $tradeUnitIds)
            ->whereNull('purchase_order_transactions.deleted_at')
            ->groupBy('purchase_order_transactions.purchase_order_id', 'model_has_trade_units.trade_unit_id')
            ->selectRaw('purchase_order_transactions.purchase_order_id, model_has_trade_units.trade_unit_id, sum(coalesce(purchase_order_transactions.quantity_ordered, 0) * coalesce(model_has_trade_units.quantity, 1)) as ordered')
            ->get()
            ->mapWithKeys(fn ($line) => [$line->purchase_order_id.'-'.$line->trade_unit_id => (float) $line->ordered])
            ->all();
    }
}
