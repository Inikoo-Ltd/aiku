<?php

/*
 * author Arya Permana - Kirin
 * created on 15-11-2024-10h-07m
 * github: https://github.com/KirinZero0
 * copyright 2024
*/

namespace App\Http\Resources\Procurement;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property int $id
 * @property int $purchase_order_id
 * @property int|null $purchase_order_transaction_id
 * @property int|null $historic_id
 * @property int|null $org_stock_id
 * @property int|null $stock_id
 * @property string $code
 * @property string $name
 * @property string|null $slug
 * @property string|null $supplier_name
 * @property string|null $supplier_slug
 * @property float|null $unit_cost
 * @property float|null $units_per_pack
 * @property float|null $units_per_carton
 * @property string|null $net_currency
 * @property string|null $org_currency
 * @property float|null $org_exchange
 * @property float|null $po_org_exchange
 * @property float|null $quantity_ordered
 * @property float|null $net_amount
 * @property float|null $org_net_amount
 * @property float|null $stock_in_locations
 * @property float|null $stock_available
 * @property \Illuminate\Support\Collection|null $quarterly_usage
 * @property array{days: float|null, days_worst_case: float|null, out_of_stock_at: string|null}|null $stock_cover
 * @property \Illuminate\Support\Collection|null $other_open_purchase_orders
 * @property \Illuminate\Support\Collection|null $other_organisations_drafts
 * @property array|null $stock_deliveries
 * @property bool|null $is_partner_org_stock
 */
class PurchaseOrderOrgSupplierProductsResource extends JsonResource
{
    public function toArray($request): array
    {
        $saveRoute = $this->purchase_order_transaction_id
            ? [
                'name'       => 'grp.models.purchase-order.transaction.update',
                'parameters' => [
                    'purchaseOrder'            => $this->purchase_order_id,
                    'purchaseOrderTransaction' => $this->purchase_order_transaction_id,
                ],
                'method'     => 'patch',
            ]
            : ($this->is_partner_org_stock
                ? [
                    'name'       => 'grp.models.purchase-order.transaction.store_org_stock',
                    'parameters' => [
                        'purchaseOrder' => $this->purchase_order_id,
                        'orgStock'      => $this->id,
                    ],
                    'method'     => 'post',
                ]
                : [
                    'name'       => 'grp.models.purchase-order.transaction.store',
                    'parameters' => [
                        'purchaseOrder'      => $this->purchase_order_id,
                        'orgSupplierProduct' => $this->id,
                    ],
                    'method'     => 'post',
                ]);

        return [
            'id'               => $this->id,
            'slug'             => $this->slug,
            'code'             => $this->code,
            'name'             => $this->name,
            'cannot_make'      => $this->cannot_make ?? null,
            'supplier_name'    => $this->supplier_name,
            'supplier_slug'    => $this->supplier_slug,
            'org_stock_id'     => $this->org_stock_id,
            'image_thumbnail'  => $this->image_sources,
            'image'            => $this->image_sources,
            'bucket'           => $this->bucket,
            'has_org_stock'    => $this->org_stock_id !== null,
            'cost'             => $this->unit_cost !== null ? (float) $this->unit_cost : null,
            'currency'         => $this->net_currency,
            'ordered_quantity' => (float) ($this->quantity_ordered ?? 0),
            'minimum_carton_order' => $this->minimum_carton_order ? (int) $this->minimum_carton_order : null,
            'lead_time_days'   => $this->measured_lead_time_days ?? $this->estimated_lead_time_days,
            'lead_time_measured' => $this->measured_lead_time_days !== null,
            'other_organisations_drafts' => $this->other_organisations_drafts ?? [],
            'stock_in_locations' => $this->stock_in_locations === null ? null : trimDecimalZeros($this->stock_in_locations),
            'stock_available'    => $this->stock_available === null ? null : trimDecimalZeros(max(0, $this->stock_available)),
            'quarterly_usage'  => $this->quarterly_usage ?? [],
            'discontinue_suggestions' => $this->discontinue_suggestions,
            'stock_cover'      => $this->stock_cover ?? null,
            'other_open_purchase_orders' => $this->other_open_purchase_orders ?? [],
            'stock_deliveries' => $this->stock_deliveries,

            'unit_cost'        => $this->unit_cost,
            'units_per_pack'   => $this->units_per_pack,
            'units_per_carton' => $this->units_per_carton,
            'quantity_ordered' => $this->quantity_ordered ?? 0,

            'net_amount'       => $this->net_amount,
            'net_currency'     => $this->net_currency,
            'org_net_amount'   => $this->org_net_amount,
            'org_currency'     => $this->org_currency,
            'org_exchange'     => $this->org_exchange ?? $this->po_org_exchange,

            'weight'           => null,
            'volume'           => null,

            'purchase_order_transaction_id' => $this->purchase_order_transaction_id,
            'purchase_order_id'             => $this->purchase_order_id,

            'saveRoute'        => $saveRoute,
            'deleteRoute'      => $this->purchase_order_transaction_id ? [
                'name'       => 'grp.models.purchase-order.transaction.delete',
                'parameters' => [
                    'purchaseOrder'            => $this->purchase_order_id,
                    'purchaseOrderTransaction' => $this->purchase_order_transaction_id,
                ],
                'method'     => 'delete',
            ] : null,
        ];
    }
}
