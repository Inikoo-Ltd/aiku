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
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * What purchasing needs to start producing an in-house development: every component across its SKUs, how many are
 * needed, what the production's organisation has in stock and on order, and what is still to buy. Purchase orders of
 * that organisation are found by themselves; others are linked by hand. Purchasing's confirmation stays the sign-off.
 */
class GetProductDevelopmentBuyersList
{
    use AsAction;
    use WithProductDevelopmentAuthorisation;

    /**
     * @return array<string, mixed>
     */
    public function handle(ProductDevelopment $productDevelopment, User $viewer): array
    {
        $canConfirm   = $this->productDevelopmentAccess()->canApproveComponents($viewer, $productDevelopment);
        $components   = $productDevelopment->components()->with(['tradeUnit', 'item.tradeUnit', 'purchaseConfirmedBy'])->get();
        $tradeUnitIds = $components->pluck('trade_unit_id')->unique()->values()->all();
        $linkedOrders = $productDevelopment->componentPurchaseOrders()->with('organisation')->get();
        $linked       = $linkedOrders->map(fn (PurchaseOrder $purchaseOrder) => $purchaseOrder->id.'-'.$purchaseOrder->pivot->trade_unit_id)->flip();

        $lines            = ProductDevelopmentComponentSupply::purchaseOrderLines($productDevelopment, $tradeUnitIds, $linkedOrders->pluck('id')->unique()->values()->all());
        $purchaseOrders   = PurchaseOrder::query()->whereIn('id', $lines->pluck('purchase_order_id')->unique())->with('organisation')->get()->keyBy('id');
        $linesByComponent = $lines
            ->filter(fn (object $line) => $linked->has($line->purchase_order_id.'-'.$line->trade_unit_id) || ProductDevelopmentComponentSupply::isFound($purchaseOrders[$line->purchase_order_id], $productDevelopment))
            ->groupBy('trade_unit_id');
        $emptyLinks = $linkedOrders
            ->reject(fn (PurchaseOrder $purchaseOrder) => $lines->contains(fn (object $line) => $line->purchase_order_id === $purchaseOrder->id && $line->trade_unit_id === $purchaseOrder->pivot->trade_unit_id))
            ->groupBy('pivot.trade_unit_id');
        $stock = ProductDevelopmentComponentSupply::stock($productDevelopment, $tradeUnitIds);

        $rows = $components->groupBy('trade_unit_id')->map(function (Collection $componentLines) use ($canConfirm, $purchaseOrders, $linesByComponent, $emptyLinks, $linked, $stock) {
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
                'purchase_orders' => $orders->all(),
                'can_confirm'     => $canConfirm && $approved,
                'can_undo'        => $canConfirm && $confirmed,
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
     * @return array<string, mixed>
     */
    private function purchaseOrderRow(PurchaseOrder $purchaseOrder, bool $linkedByHand): array
    {
        return [
            ...ProductDevelopmentPurchaseOrders::row($purchaseOrder, $linkedByHand ? ProductDevelopmentPurchaseOrders::MANUAL : ProductDevelopmentPurchaseOrders::AUTO),
            'organisation'       => $purchaseOrder->organisation->name,
            'estimated_delivery' => $purchaseOrder->estimated_received_at?->toDateString(),
            'is_draft'           => $purchaseOrder->state === PurchaseOrderStateEnum::IN_PROCESS,
        ];
    }
}
