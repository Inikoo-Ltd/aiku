<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-08 14:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Models\Procurement;

use App\Enums\Procurement\SupplierPlanReview\SupplierPlanLineDecisionEnum;
use App\Models\SupplyChain\SupplierProduct;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A product of a plan version: the system estimate when the version was made, and what the buyer decided.
 *
 * @property int $id
 * @property int $supplier_plan_version_id
 * @property int $supplier_product_id
 * @property string $estimate_status
 * @property string|null $estimate_reason
 * @property \Illuminate\Support\Carbon|null $estimate_order_on
 * @property \Illuminate\Support\Carbon|null $estimate_order_from
 * @property \Illuminate\Support\Carbon|null $estimate_order_to
 * @property numeric $estimate_units_low
 * @property numeric $estimate_units
 * @property numeric $estimate_units_high
 * @property array<string, mixed> $estimate_assumptions
 * @property SupplierPlanLineDecisionEnum $decision
 * @property numeric $units
 * @property \Illuminate\Support\Carbon|null $order_from
 * @property \Illuminate\Support\Carbon|null $order_to
 * @property string|null $supplier_feedback
 * @property string|null $internal_note
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read SupplierPlanVersion $version
 * @property-read SupplierProduct $supplierProduct
 * @mixin \Eloquent
 */
class SupplierPlanVersionLine extends Model
{
    protected $table = 'supplier_plan_version_lines';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'decision'             => SupplierPlanLineDecisionEnum::class,
            'estimate_order_on'    => 'date',
            'estimate_order_from'  => 'date',
            'estimate_order_to'    => 'date',
            'estimate_units_low'   => 'decimal:3',
            'estimate_units'       => 'decimal:3',
            'estimate_units_high'  => 'decimal:3',
            'estimate_assumptions' => 'array',
            'units'                => 'decimal:3',
            'order_from'           => 'date',
            'order_to'             => 'date',
        ];
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(SupplierPlanVersion::class, 'supplier_plan_version_id');
    }

    public function supplierProduct(): BelongsTo
    {
        return $this->belongsTo(SupplierProduct::class);
    }
}
