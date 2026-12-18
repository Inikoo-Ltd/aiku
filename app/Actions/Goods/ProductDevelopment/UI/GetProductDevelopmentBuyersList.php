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
use App\Actions\Goods\ProductDevelopment\Recipe\ProductDevelopmentComponentSupply;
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
 * What purchasing needs to start producing an in-house development: every component across its SKUs, how many are
 * needed, what the production's organisation has in stock and on order, and what is still to buy. Purchase orders of
 * that organisation are found by themselves; others are linked by hand, from suggestions or a search. Purchasing's
 * confirmation stays the sign-off.
 */
class GetProductDevelopmentBuyersList
{
    use AsAction;
    use WithProductDevelopmentAuthorisation;

    private const int SUGGESTIONS_PER_COMPONENT = 5;

    /**
     * @return array<string, mixed>
     */
    public function handle(ProductDevelopment $productDevelopment, ?User $viewer): array
    {
        $canConfirm   = $viewer !== null && $this->productDevelopmentAccess()->canApproveComponents($viewer, $productDevelopment);
        $components   = $productDevelopment->components()->with(['tradeUnit', 'item.tradeUnit', 'purchaseConfirmedBy'])->get();
        $tradeUnitIds = $components->pluck('trade_unit_id')->unique()->values()->all();
        $linkedOrders = $productDevelopment->componentPurchaseOrders()->with('organisation')->get();
        $linked       = $linkedOrders->map(fn (PurchaseOrder $purchaseOrder) => $purchaseOrder->id.'-'.$purchaseOrder->pivot->trade_unit_id)->flip();
        $suggested    = $canConfirm ? $this->suggestedPurchaseOrderLinks($productDevelopment, $tradeUnitIds, $linked) : collect();

        $lines            = ProductDevelopmentComponentSupply::purchaseOrderLines($productDevelopment, $tradeUnitIds, $linkedOrders->pluck('id')->merge($suggested->pluck('purchase_order_id'))->unique()->values()->all());
        $purchaseOrders   = PurchaseOrder::query()->whereIn('id', $lines->pluck('purchase_order_id')->unique())->with('organisation')->get()->keyBy('id');
        $isShown          = fn (object $line) => $linked->has($line->purchase_order_id.'-'.$line->trade_unit_id) || ProductDevelopmentComponentSupply::isFound($purchaseOrders[$line->purchase_order_id], $productDevelopment);
        $linesByComponent = $lines->filter($isShown)->groupBy('trade_unit_id');
        $suggestedKeys    = $suggested->map(fn (object $link) => $link->purchase_order_id.'-'.$link->trade_unit_id)->flip();
        $suggestions      = $lines
            ->reject($isShown)
            ->filter(fn (object $line) => $suggestedKeys->has($line->purchase_order_id.'-'.$line->trade_unit_id))
            ->groupBy('trade_unit_id')
            ->map(fn (Collection $componentSuggestions) => $componentSuggestions
                ->sortByDesc(fn (object $line) => $purchaseOrders[$line->purchase_order_id]->created_at)
                ->take(self::SUGGESTIONS_PER_COMPONENT)
                ->map(fn (object $line) => [
                    ...$this->purchaseOrderRow($purchaseOrders[$line->purchase_order_id], false),
                    'linked'  => null,
                    'ordered' => $line->ordered,
                ])
                ->values());
        $emptyLinks = $linkedOrders
            ->reject(fn (PurchaseOrder $purchaseOrder) => $lines->contains(fn (object $line) => $line->purchase_order_id === $purchaseOrder->id && $line->trade_unit_id === $purchaseOrder->pivot->trade_unit_id))
            ->groupBy('pivot.trade_unit_id');
        $stock = ProductDevelopmentComponentSupply::stock($productDevelopment, $tradeUnitIds);

        $rows = $components->groupBy('trade_unit_id')->map(function (Collection $componentLines) use ($canConfirm, $purchaseOrders, $linesByComponent, $emptyLinks, $linked, $stock, $suggestions) {
            /** @var ProductDevelopmentComponent $first */
            $first     = $componentLines->first();
            $tradeUnit = $first->tradeUnit;
            $approved  = $componentLines->every(fn (ProductDevelopmentComponent $line) => $line->status === ProductDevelopmentComponentStatusEnum::APPROVED);
            $confirmed = $componentLines->every(fn (ProductDevelopmentComponent $line) => $line->purchase_confirmed_at !== null);
            $required  = (float) $componentLines->sum('quantity');

            $orders = ($linesByComponent->get($tradeUnit->id) ?? collect())->map(function (object $line) use ($purchaseOrders, $linked) {
                $purchaseOrder = $purchaseOrders[$line->purchase_order_id];

                return [
                    ...$this->purchaseOrderRow($purchaseOrder, $linked->has($line->purchase_order_id.'-'.$line->trade_unit_id)),
                    'ordered'  => $line->ordered,
                    'received' => $line->received,
                    'on_order' => ProductDevelopmentComponentSupply::onOrder($purchaseOrder->state, $line->ordered, $line->received),
                ];
            })->concat(($emptyLinks->get($tradeUnit->id) ?? collect())->map(fn (PurchaseOrder $purchaseOrder) => [
                ...$this->purchaseOrderRow($purchaseOrder, true),
                'ordered'  => null,
                'received' => null,
                'on_order' => 0,
            ]))->sortBy('date')->values();

            $available = $stock[$tradeUnit->id]['available'] ?? 0;
            $onOrder   = (float) $orders->sum('on_order');

            return [
                'trade_unit_id'   => $tradeUnit->id,
                'code'            => $tradeUnit->code,
                'name'            => $tradeUnit->name,
                'route'           => ['name' => 'grp.trade_units.units.show', 'parameters' => ['tradeUnit' => $tradeUnit->slug]],
                'skus'            => $componentLines->map(fn (ProductDevelopmentComponent $line) => $line->item->tradeUnit->code)->unique()->values()->all(),
                'required'        => $required,
                'in_stock'        => $stock[$tradeUnit->id]['in_stock'] ?? 0,
                'available'       => $available,
                'on_order'        => $onOrder,
                'outstanding'     => max(0, $required - $available - $onOrder),
                'approved'        => $approved,
                'status'          => ProductDevelopmentComponentStatusEnum::labels()[$approved ? 'approved' : 'pending'],
                'purchase'        => $confirmed ? [
                    'confirmed_at' => $first->purchase_confirmed_at?->toIso8601String(),
                    'confirmed_by' => $first->purchaseConfirmedBy?->contact_name ?: $first->purchaseConfirmedBy?->username,
                    'note'         => $first->purchase_note,
                ] : null,
                'purchase_orders'           => $orders->all(),
                'suggested_purchase_orders' => ($suggestions->get($tradeUnit->id) ?? collect())->all(),
                'can_confirm'               => $canConfirm && $approved,
                'can_undo'                  => $canConfirm && $confirmed,
            ];
        })->sortBy('code')->values();

        return [
            'rows'         => $rows->all(),
            'totals'       => [
                'components' => $rows->count(),
                'approved'   => $rows->where('approved', true)->count(),
                'confirmed'  => $rows->filter(fn (array $row) => $row['purchase'] !== null)->count(),
                'covered'    => $rows->where('outstanding', 0)->count(),
            ],
            'organisation' => $productDevelopment->production?->organisation?->name,
            'route'        => ['name' => 'grp.models.product_development.component_purchase', 'parameters' => ['productDevelopment' => $productDevelopment->id]],
            'link'         => $canConfirm ? [
                'route'        => ['name' => 'grp.models.product_development.component_purchase_order', 'parameters' => ['productDevelopment' => $productDevelopment->id]],
                'search_route' => ['name' => 'grp.product_developments.json.purchase_orders', 'parameters' => ['productDevelopment' => $productDevelopment->slug]],
            ] : null,
        ];
    }

    /**
     * Purchase orders of the group's other organisations placed since the development started that order a component but
     * are not linked to it yet, for purchasing to link with one click. The production organisation's own orders are found
     * by themselves. They are only suggested: a component such as a stock bottle is also ordered for everything else, so
     * only purchasing can tell a purchase for this development apart.
     *
     * @param array<int, int>         $tradeUnitIds
     * @param Collection<string, int> $linked
     *
     * @return Collection<int, object{trade_unit_id: int, purchase_order_id: int}>
     */
    private function suggestedPurchaseOrderLinks(ProductDevelopment $productDevelopment, array $tradeUnitIds, Collection $linked): Collection
    {
        if ($tradeUnitIds === []) {
            return collect();
        }

        $organisationId = ProductDevelopmentComponentSupply::organisationId($productDevelopment);

        return DB::table('purchase_order_transactions')
            ->join('model_has_trade_units', function ($join) {
                $join->on('model_has_trade_units.model_id', '=', 'purchase_order_transactions.org_stock_id')
                    ->where('model_has_trade_units.model_type', 'OrgStock');
            })
            ->join('purchase_orders', 'purchase_orders.id', '=', 'purchase_order_transactions.purchase_order_id')
            ->where('purchase_orders.group_id', $productDevelopment->group_id)
            ->when($organisationId !== null, fn ($query) => $query->where('purchase_orders.organisation_id', '!=', $organisationId))
            ->where('purchase_orders.created_at', '>=', $productDevelopment->created_at)
            ->whereNotIn('purchase_orders.state', [PurchaseOrderStateEnum::CANCELLED->value, PurchaseOrderStateEnum::NOT_RECEIVED->value])
            ->whereNull('purchase_orders.deleted_at')
            ->whereNull('purchase_order_transactions.deleted_at')
            ->whereIn('model_has_trade_units.trade_unit_id', $tradeUnitIds)
            ->distinct()
            ->get(['model_has_trade_units.trade_unit_id', 'purchase_order_transactions.purchase_order_id'])
            ->map(fn ($link) => (object) ['trade_unit_id' => (int) $link->trade_unit_id, 'purchase_order_id' => (int) $link->purchase_order_id])
            ->reject(fn (object $link) => $linked->has($link->purchase_order_id.'-'.$link->trade_unit_id))
            ->values();
    }

    /**
     * @return array<string, mixed>
     */
    private function purchaseOrderRow(PurchaseOrder $purchaseOrder, bool $linkedByHand): array
    {
        return [
            ...ProductDevelopmentPurchaseOrders::row($purchaseOrder, $linkedByHand ? ProductDevelopmentPurchaseOrders::MANUAL : ProductDevelopmentPurchaseOrders::AUTO),
            'organisation'       => $purchaseOrder->organisation->name,
            'supplier'           => $purchaseOrder->parent_name,
            'estimated_delivery' => $purchaseOrder->estimated_received_at?->toDateString(),
            'is_draft'           => $purchaseOrder->state === PurchaseOrderStateEnum::IN_PROCESS,
        ];
    }
}
