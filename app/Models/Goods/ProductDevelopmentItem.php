<?php

/*
 * Author Louis Perez
 * Created on 15-10-2026-16h-10m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Models\Goods;

use App\Models\Production\Artefact;
use App\Models\SupplyChain\SupplierProduct;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $product_development_id
 * @property int $trade_unit_id
 * @property int|null $supplier_product_id
 * @property int|null $artefact_id the production artefact holding the recipe, for an in-house development
 * @property string|null $brief the product-specific part of the brief (fragrance, colour, look)
 * @property array<int, string> $label_excluded the pack text left off the label; everything else filled in goes on it
 * @property int $position
 * @property array<string, mixed> $costing labour, margin, RRP and temporary estimates entered on the Costing tab (HELP-5382)
 * @property int|null $copied_from_trade_unit_id the product this SKU started from (HELP-4782)
 * @property array<int, string>|null $copied_sections what was copied from it (ProductDevelopmentCopySectionEnum values)
 * @property-read ProductDevelopment|null $productDevelopment
 * @property-read TradeUnit|null $tradeUnit
 * @property-read TradeUnit|null $copiedFromTradeUnit
 * @property-read \Illuminate\Database\Eloquent\Collection<int, ProductDevelopmentFormulation> $formulations
 * @property-read SupplierProduct|null $supplierProduct
 * @property-read \Illuminate\Database\Eloquent\Collection<int, ProductDevelopmentChecklistItem> $checklistItems
 * @mixin \Eloquent
 */
class ProductDevelopmentItem extends Model
{
    protected $table = 'product_development_items';

    protected $guarded = [];

    protected $attributes = [
        'label_excluded' => '[]',
        'costing'        => '{}',
    ];

    protected function casts(): array
    {
        return [
            'label_excluded'  => 'array',
            'copied_sections' => 'array',
            'costing'         => 'array',
        ];
    }

    public function productDevelopment(): BelongsTo
    {
        return $this->belongsTo(ProductDevelopment::class);
    }

    public function tradeUnit(): BelongsTo
    {
        return $this->belongsTo(TradeUnit::class);
    }

    public function copiedFromTradeUnit(): BelongsTo
    {
        return $this->belongsTo(TradeUnit::class, 'copied_from_trade_unit_id');
    }

    public function supplierProduct(): BelongsTo
    {
        return $this->belongsTo(SupplierProduct::class);
    }

    public function checklistItems(): HasMany
    {
        return $this->hasMany(ProductDevelopmentChecklistItem::class);
    }

    public function artefact(): BelongsTo
    {
        return $this->belongsTo(Artefact::class);
    }

    public function samples(): HasMany
    {
        return $this->hasMany(ProductDevelopmentSample::class)->orderBy('number');
    }

    protected static function booted(): void
    {
        static::created(fn (ProductDevelopmentItem $item) => \App\Actions\Goods\ProductDevelopment\Recipe\ProductDevelopmentRecipes::createFirstFormulation($item));
    }

    public function formulations(): HasMany
    {
        return $this->hasMany(ProductDevelopmentFormulation::class)->orderBy('position');
    }

    public function components(): HasMany
    {
        return $this->hasMany(ProductDevelopmentComponent::class)->orderBy('id');
    }

    public function labelTranslations(): HasMany
    {
        return $this->hasMany(ProductDevelopmentLabelTranslation::class);
    }
}
