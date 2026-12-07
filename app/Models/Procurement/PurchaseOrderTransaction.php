<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Mon, 17 Apr 2023 13:56:26 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Models\Procurement;

use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionDeliveryStateEnum;
use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionPriceQueryStateEnum;
use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionQuantityQueryStateEnum;
use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionStateEnum;
use App\Models\Helpers\Currency;
use App\Models\Inventory\OrgStock;
use App\Models\SupplyChain\AgentSupplierPurchaseOrder;
use App\Models\SupplyChain\HistoricSupplierProduct;
use App\Models\SupplyChain\SupplierProduct;
use App\Models\Traits\HasHistory;
use App\Models\SysAdmin\User;
use App\Models\Traits\InOrganisation;
use Eloquent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\Models\Procurement\PurchaseOrderTransaction
 *
 * @property int $id
 * @property int $group_id
 * @property int $organisation_id
 * @property int $purchase_order_id
 * @property int|null $supplier_product_id
 * @property int|null $historic_supplier_product_id
 * @property int|null $org_supplier_product_id
 * @property int|null $stock_id Null allowed when org_stock is exclusive to an organization
 * @property int $org_stock_id
 * @property PurchaseOrderTransactionStateEnum $state
 * @property PurchaseOrderTransactionDeliveryStateEnum $delivery_state
 * @property numeric|null $quantity_ordered
 * @property numeric|null $quantity_dispatched
 * @property numeric|null $quantity_fail
 * @property numeric|null $quantity_cancelled
 * @property numeric $net_amount
 * @property numeric|null $grp_net_amount
 * @property numeric|null $org_net_amount
 * @property numeric|null $unit_cost
 * @property numeric|null $grp_exchange
 * @property numeric|null $org_exchange
 * @property array<array-key, mixed> $data
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $fetched_at
 * @property string|null $last_fetched_at
 * @property string|null $deleted_at
 * @property string|null $source_id
 * @property int|null $agent_supplier_purchase_order_id
 * @property int|null $currency_id
 * @property bool $is_replacement
 * @property bool $is_free_replacement
 * @property int|null $replacement_of_purchase_order_transaction_id
 * @property-read PurchaseOrderTransaction|null $replacementOf
 * @property-read \Illuminate\Database\Eloquent\Collection<int, PurchaseOrderTransaction> $replacements
 * @property-read Currency|null $currency
 * @property-read AgentSupplierPurchaseOrder|null $agentSupplierPurchaseOrder
 * @property-read \App\Models\SysAdmin\Group|null $group
 * @property-read HistoricSupplierProduct|null $historicSupplierProduct
 * @property-read OrgStock|null $orgStock
 * @property-read \App\Models\Procurement\OrgSupplierProduct|null $orgSupplierProduct
 * @property-read \App\Models\SysAdmin\Organisation $organisation
 * @property-read \App\Models\Procurement\PurchaseOrder|null $purchaseOrder
 * @property-read SupplierProduct|null $supplierProduct
 * @method static \Database\Factories\Procurement\PurchaseOrderTransactionFactory factory($count = null, $state = [])
 * @method static Builder<static>|PurchaseOrderTransaction newModelQuery()
 * @method static Builder<static>|PurchaseOrderTransaction newQuery()
 * @method static Builder<static>|PurchaseOrderTransaction query()
 * @mixin Eloquent
 */
class PurchaseOrderTransaction extends Model implements Auditable
{
    use HasFactory;
    use InOrganisation;
    use HasHistory;

    protected $casts = [
        'data'            => 'array',
        'state'           => PurchaseOrderTransactionStateEnum::class,
        'delivery_state' => PurchaseOrderTransactionDeliveryStateEnum::class,
        'price_query_state'       => PurchaseOrderTransactionPriceQueryStateEnum::class,
        'price_queried_at'        => 'datetime',
        'price_query_answered_at' => 'datetime',
        'quantity_query_state'       => PurchaseOrderTransactionQuantityQueryStateEnum::class,
        'quantity_queried_at'        => 'datetime',
        'quantity_query_answered_at' => 'datetime',
        'is_replacement'             => 'boolean',
        'is_free_replacement'        => 'boolean',
    ];

    protected $attributes = [
        'data' => '{}',
    ];

    protected $guarded = [];

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function priceQueriedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'price_queried_by_id');
    }

    public function quantityQueriedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'quantity_queried_by_id');
    }

    public function replacementOf(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderTransaction::class, 'replacement_of_purchase_order_transaction_id');
    }

    public function replacements(): HasMany
    {
        return $this->hasMany(PurchaseOrderTransaction::class, 'replacement_of_purchase_order_transaction_id');
    }

    public function agentSupplierPurchaseOrder(): BelongsTo
    {
        return $this->belongsTo(AgentSupplierPurchaseOrder::class);
    }

    public function supplierProduct(): BelongsTo
    {
        return $this->belongsTo(SupplierProduct::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function currencyCodeIn(PurchaseOrder $purchaseOrder): ?string
    {
        return $this->currency_id && $this->currency_id !== $purchaseOrder->currency_id
            ? $this->currency?->code
            : $purchaseOrder->currency?->code;
    }

    public function orgSupplierProduct(): BelongsTo
    {
        return $this->belongsTo(OrgSupplierProduct::class);
    }

    public function historicSupplierProduct(): BelongsTo
    {
        return $this->belongsTo(HistoricSupplierProduct::class);
    }

    public function orgStock(): BelongsTo
    {
        return $this->belongsTo(OrgStock::class);
    }

    public function generateTags(): array
    {
        return ['procurement'];
    }

    protected array $auditInclude = [
        'state',
        'agent_unit_expense',
        'delivery_state',
        'quantity_ordered',
        'quantity_dispatched',
        'quantity_fail',
        'quantity_cancelled',
        'net_amount',
        'is_replacement',
        'is_free_replacement',
        'replacement_of_purchase_order_transaction_id',
    ];
}
