<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 22 Dec 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Goods\ProductDevelopment\Costing;

use App\Actions\Goods\ProductDevelopment\Design\CreateProductDevelopmentArtworkTradeUnit;
use App\Actions\Goods\ProductDevelopment\Design\ProductDevelopmentPackagingPurchases;
use App\Actions\Goods\ProductDevelopment\Recipe\ProductDevelopmentRecipes;
use App\Actions\Goods\ProductDevelopment\UI\GetProductDevelopmentFormulation;
use App\Actions\Helpers\CurrencyExchange\GetCurrencyExchange;
use App\Actions\Inventory\OrgStock\Hydrators\OrgStockHydrateCurrentSupplierSkuCost;
use App\Actions\Production\RawMaterial\Hydrators\RawMaterialHydrateFromOrgStock;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentArtworkStatusEnum;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentComponentStatusEnum;
use App\Enums\Goods\Stock\StockStateEnum;
use App\Enums\Inventory\OrgStock\OrgStockStateEnum;
use App\Models\Goods\ProductDevelopment;
use App\Models\Goods\ProductDevelopmentArtwork;
use App\Models\Goods\ProductDevelopmentComponent;
use App\Models\Goods\ProductDevelopmentDesignSection;
use App\Models\Goods\ProductDevelopmentItem;
use App\Models\Goods\TradeUnit;
use App\Models\Helpers\Currency;
use App\Models\Inventory\OrgStock;
use App\Models\Production\RawMaterial;
use App\Models\Production\RecipeStepRawMaterial;
use App\Models\SupplyChain\SupplierProduct;
use App\Models\SysAdmin\Group;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * What each SKU of an in-house development costs to make now (HELP-5382): its ingredients, its primary packaging, its
 * printed packaging and its labour, and the wholesale price and RRP that follow. Nothing here is stored: quantities
 * come from the recipe in Production, the same ones the Formulation tab shows, and unit costs from Aiku. A line with
 * no cost takes the temporary estimate entered for it, or is missing; it is never counted as zero in silence.
 */
class CalculateProductDevelopmentCosting
{
    use AsAction;

    public const float DEFAULT_RRP_MULTIPLIER = 2.5;

    public const string SECOND_CURRENCY = 'EUR';

    public const string INGREDIENT = 'ingredient';
    public const string PRIMARY    = 'primary';
    public const string PRINTED    = 'printed';

    public const array GROUPS = [self::INGREDIENT, self::PRIMARY, self::PRINTED];

    public const string CONFIRMED = 'confirmed';
    public const string ESTIMATED = 'estimated';
    public const string TEMPORARY = 'temporary';
    public const string MISSING   = 'missing';

    public const string INGREDIENTS_KEY = 'ingredients';

    private Currency $currency;

    private ProductDevelopment $productDevelopment;

    /**
     * @var array<string, float|null>
     */
    private array $rates = [];

    /**
     * @var array<int, array{amount: float, currency: string}|null> cost by trade unit id
     */
    private array $tradeUnitCosts = [];

    /**
     * @var Collection<string, TradeUnit> printed pieces already made by hand, by suggested code in lower case
     */
    private Collection $printedByHand;

    public static function rrpMultiplier(Group $group): float
    {
        return (float) (Arr::get($group->settings, 'product_development.rrp_multiplier') ?: self::DEFAULT_RRP_MULTIPLIER);
    }

    /**
     * @return array{currency: string, second_currency: array{code: string, rate: float|null}, rrp_multiplier: float, skus: array<int, array<string, mixed>>}
     */
    public function handle(ProductDevelopment $productDevelopment): array
    {
        $this->productDevelopment = $productDevelopment;
        $this->currency           = $productDevelopment->group->currency;
        $this->rates              = [];
        $this->tradeUnitCosts     = [];

        $multiplier = self::rrpMultiplier($productDevelopment->group);
        $sections   = $productDevelopment->designSections()->with(['artworks.tradeUnit', 'artworks.supplierProduct.currency'])->get();
        $items      = $productDevelopment->items()->with(['tradeUnit', 'artefact', 'formulations', 'samples', 'components.tradeUnit'])->orderBy('id')->get();
        $second     = Currency::where('code', self::SECOND_CURRENCY)->first();

        $this->printedByHand = CreateProductDevelopmentArtworkTradeUnit::existingTradeUnits(
            $items->flatMap(fn (ProductDevelopmentItem $item) => $sections->map(fn (ProductDevelopmentDesignSection $section) => $this->artwork($section, $item)))
                ->reject(fn (ProductDevelopmentArtwork $artwork) => $artwork->trade_unit_id)
        );

        return [
            'currency'        => $this->currency->code,
            'second_currency' => ['code' => self::SECOND_CURRENCY, 'rate' => $second ? GetCurrencyExchange::make()->cachedOrStored($this->currency, $second) : null],
            'rrp_multiplier'  => $multiplier,
            'skus'            => $items->map(fn (ProductDevelopmentItem $item) => $this->sku($item, $sections, $multiplier))->all(),
        ];
    }

    /**
     * @param Collection<int, ProductDevelopmentDesignSection> $sections
     *
     * @return array<string, mixed>
     */
    private function sku(ProductDevelopmentItem $item, Collection $sections, float $multiplier): array
    {
        $lines  = $this->lines($item, $sections);
        $labour = self::labour($item->costing['labour'] ?? null);
        $costs  = collect(self::GROUPS)->mapWithKeys(fn (string $group) => [$group => self::subtotal($lines->where('group', $group))])->all();
        $total  = round($lines->sum('cost') + ($labour['cost'] ?? 0), 6);
        $margin = isset($item->costing['margin']) ? (float) $item->costing['margin'] : null;

        $wholesale     = $margin !== null && $total > 0 ? round($total / (1 - $margin / 100), 2) : null;
        $calculatedRrp = $wholesale !== null ? round($wholesale * $multiplier, 2) : null;
        $manualRrp     = $item->costing['rrp'] ?? null;

        return [
            'id'        => $item->id,
            'code'      => $item->tradeUnit->code,
            'name'      => $item->tradeUnit->name,
            'size'      => ['volume' => $item->tradeUnit->net_volume, 'weight' => $item->tradeUnit->net_weight],
            'lines'     => $lines->values()->all(),
            'costs'     => $costs,
            'labour'    => $labour,
            'total'     => ['cost' => $total, 'status' => self::totalStatus($lines, $labour)],
            'margin'    => $margin,
            'wholesale' => $wholesale,
            'rrp'       => ['amount' => $manualRrp ? (float) $manualRrp['amount'] : $calculatedRrp, 'calculated' => $calculatedRrp, 'is_manual' => (bool) $manualRrp, 'note' => $manualRrp['note'] ?? null],
        ];
    }

    /**
     * Every material of the SKU once: what is printed or listed in Packaging & Components is taken off the recipe
     * lines it is also on, and what is left of the recipe are ingredients, or packaging when it sits on the Packing step.
     *
     * @param Collection<int, ProductDevelopmentDesignSection> $sections
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function lines(ProductDevelopmentItem $item, Collection $sections): Collection
    {
        $recipe     = $this->recipeLines($item);
        $components = $item->components->keyBy('trade_unit_id');
        $lines = collect();

        foreach ($sections as $section) {
            $artwork   = $this->artwork($section, $item);
            $tradeUnit = $artwork->tradeUnit ?? $this->printedByHand->get(Str::lower(CreateProductDevelopmentArtworkTradeUnit::suggestedCode($artwork)));
            $inRecipe  = $tradeUnit ? $this->takeFromRecipe($recipe, $tradeUnit->id) : collect();
            $component = $tradeUnit ? $components->pull($tradeUnit->id) : null;
            $sample    = $artwork->packaging_sample_status;

            $lines->push($this->line(
                $item,
                self::PRINTED,
                'section:'.$section->id,
                $tradeUnit->code ?? $section->name,
                $tradeUnit->name ?? null,
                'design',
                $this->quantity($inRecipe, $component),
                $tradeUnit ? $this->packagingCost($tradeUnit, $inRecipe, ProductDevelopmentPackagingPurchases::supplierProduct($artwork, $section) ?? ProductDevelopmentPackagingPurchases::tradeUnitSupplierProduct($tradeUnit, $section)) : null,
                match (true) {
                    $artwork->status !== ProductDevelopmentArtworkStatusEnum::APPROVED => 'artwork_not_approved',
                    $sample !== 'approved'                                             => 'sample_not_approved',
                    default                                                            => null,
                },
                $section->name,
            ));
        }

        foreach ($components as $component) {
            $inRecipe = $this->takeFromRecipe($recipe, $component->trade_unit_id);
            $lines->push($this->line(
                $item,
                self::PRIMARY,
                'tu:'.$component->trade_unit_id,
                $component->tradeUnit->code,
                $component->tradeUnit->name,
                'packaging',
                $this->quantity($inRecipe, $component),
                $this->packagingCost($component->tradeUnit, $inRecipe),
                $component->status === ProductDevelopmentComponentStatusEnum::APPROVED ? null : 'component_not_approved',
            ));
        }

        $ingredients = $recipe->where('is_packing', false);
        $unitTotals  = $ingredients->groupBy(fn (array $line) => $line['raw_material']->unit->value)->map(fn (Collection $unitLines) => $unitLines->sum('quantity'));
        $pending     = $recipe->isNotEmpty() ? $this->formulationPending($item) : null;
        foreach ($recipe as $rawMaterialId => $recipeLine) {
            $rawMaterial = $recipeLine['raw_material'];
            $unit        = $rawMaterial->unit->value;
            $lines->push([
                ...$this->line(
                    $item,
                    $recipeLine['is_packing'] ? self::PRIMARY : self::INGREDIENT,
                    'rm:'.$rawMaterialId,
                    $rawMaterial->code,
                    $rawMaterial->description,
                    $recipeLine['is_packing'] ? 'recipe' : 'formulation',
                    $recipeLine['quantity'],
                    $this->rawMaterialCost($rawMaterial),
                    $pending,
                ),
                'unit'    => $unit,
                'percent' => !$recipeLine['is_packing'] && $unitTotals[$unit] > 0 ? round($recipeLine['quantity'] / $unitTotals[$unit] * 100, 2) : null,
            ]);
        }

        if ($ingredients->isEmpty()) {
            $lines->push($this->line($item, self::INGREDIENT, self::INGREDIENTS_KEY, null, null, 'formulation', 1.0, null, 'no_ingredients'));
        }

        return $lines->sortBy(fn (array $line) => [array_search($line['group'], self::GROUPS, true), -(float) $line['percent'], $line['code']])->values();
    }

    /**
     * A line is confirmed once it has a real cost and its source is approved. With no real cost it takes the temporary
     * estimate, which the real cost replaces by itself as soon as Aiku has one.
     *
     * @param array{amount: float, currency: string}|null $source
     *
     * @return array<string, mixed>
     */
    private function line(ProductDevelopmentItem $item, string $group, string $key, ?string $code, ?string $name, string $origin, float $quantity, ?array $source, ?string $pending, ?string $section = null): array
    {
        $rate     = $source ? $this->rate($source['currency']) : null;
        $realCost = $source && $source['amount'] > 0 && $rate ? $source['amount'] * $rate : null;
        $estimate = $item->costing['estimates'][$key] ?? null;
        $unitCost = $realCost ?? ($estimate !== null ? (float) $estimate : null);

        return [
            'key'       => $key,
            'group'     => $group,
            'code'      => $code,
            'name'      => $name,
            'section'   => $section,
            'origin'    => $origin,
            'unit'      => 'unit',
            'quantity'  => $quantity,
            'percent'   => null,
            'unit_cost' => $unitCost !== null ? round($unitCost, 6) : null,
            'source'    => $realCost !== null ? $source : ($unitCost !== null ? ['amount' => $unitCost, 'currency' => $this->currency->code] : null),
            'cost'      => $unitCost !== null ? round($unitCost * $quantity, 6) : null,
            'estimate'  => $estimate !== null ? (float) $estimate : null,
            'pending'   => $pending,
            'status'    => match (true) {
                $unitCost === null => self::MISSING,
                $realCost === null => self::TEMPORARY,
                $pending !== null  => self::ESTIMATED,
                default            => self::CONFIRMED,
            },
        ];
    }

    /**
     * @return Collection<int, array{raw_material: RawMaterial, quantity: float, is_packing: bool, trade_unit_ids: array<int, int>}>
     */
    private function recipeLines(ProductDevelopmentItem $item): Collection
    {
        if (!$item->artefact) {
            return collect();
        }

        $steps         = $item->artefact->recipeSteps()->with('manufactureTask')->get()->keyBy('id');
        $recipeLines   = RecipeStepRawMaterial::whereIn('artefact_manufacture_task_id', $steps->keys())->with('rawMaterial.organisation.currency')->orderBy('id')->get()->groupBy('raw_material_id');
        $stockUnitIds  = DB::table('model_has_trade_units')->where('model_type', 'OrgStock')
            ->whereIn('model_id', $recipeLines->map(fn (Collection $lines) => $lines->first()->rawMaterial->org_stock_id)->filter()->values())
            ->get(['model_id', 'trade_unit_id'])->groupBy('model_id');

        return $recipeLines->map(function (Collection $lines) use ($steps, $stockUnitIds) {
            $rawMaterial = $lines->first()->rawMaterial;

            return [
                'raw_material'   => $rawMaterial,
                'quantity'       => (float) $lines->sum(fn (RecipeStepRawMaterial $line) => (float) $line->quantity_per_unit),
                'is_packing'     => $lines->every(fn (RecipeStepRawMaterial $line) => ProductDevelopmentRecipes::isPackingStep($steps->get($line->artefact_manufacture_task_id))),
                'trade_unit_ids' => $stockUnitIds->get($rawMaterial->org_stock_id, collect())->pluck('trade_unit_id')->push($rawMaterial->trade_unit_id)->filter()->map(fn ($id) => (int) $id)->unique()->values()->all(),
            ];
        });
    }

    /**
     * @param Collection<int, array{raw_material: RawMaterial, quantity: float, is_packing: bool, trade_unit_ids: array<int, int>}> $recipe
     *
     * @return Collection<int, array{raw_material: RawMaterial, quantity: float, is_packing: bool, trade_unit_ids: array<int, int>}>
     */
    private function takeFromRecipe(Collection $recipe, int $tradeUnitId): Collection
    {
        $taken = $recipe->filter(fn (array $line) => in_array($tradeUnitId, $line['trade_unit_ids'], true));
        $recipe->forget($taken->keys()->all());

        return $taken;
    }

    private function quantity(Collection $inRecipe, ?ProductDevelopmentComponent $component): float
    {
        return $inRecipe->isNotEmpty() ? (float) $inRecipe->sum('quantity') : (float) ($component->quantity_per_unit ?? 1);
    }

    private function formulationPending(ProductDevelopmentItem $item): ?string
    {
        $final = ProductDevelopmentRecipes::finalOf($item->formulations, $item->samples);
        if (!$final || !$item->artefact) {
            return 'formulation_not_approved';
        }

        return GetProductDevelopmentFormulation::sameIngredients($final->recipe['ingredients'] ?? [], ProductDevelopmentRecipes::recipe($item->artefact)['ingredients']) ? null : 'recipe_changed';
    }

    /**
     * The SKU's artwork in the section, or an empty one: every SKU needs every printed piece, as in the Design tab.
     */
    private function artwork(ProductDevelopmentDesignSection $section, ProductDevelopmentItem $item): ProductDevelopmentArtwork
    {
        $artwork = $section->artworks->firstWhere('product_development_item_id', $item->id) ?? new ProductDevelopmentArtwork();

        return $artwork->setRelation('section', $section)->setRelation('item', $item)->setRelation('productDevelopment', $this->productDevelopment);
    }

    /**
     * What a piece of packaging costs: as the raw material the recipe uses, else as the production's raw material for
     * it, else what its supplier charges.
     *
     * @return array{amount: float, currency: string}|null
     */
    private function packagingCost(TradeUnit $tradeUnit, Collection $inRecipe, ?SupplierProduct $supplierProduct = null): ?array
    {
        return ($inRecipe->isNotEmpty() ? $this->rawMaterialCost($inRecipe->first()['raw_material']) : null)
            ?? $this->supplierCost($supplierProduct)
            ?? ($this->tradeUnitCosts[$tradeUnit->id] ??= $this->tradeUnitCost($tradeUnit));
    }

    /**
     * @return array{amount: float, currency: string}|null
     */
    private function tradeUnitCost(TradeUnit $tradeUnit): ?array
    {
        $rawMaterial = $this->productDevelopment->production_id ? RawMaterial::where('production_id', $this->productDevelopment->production_id)
            ->where('unit_cost', '>', 0)
            ->where(fn ($query) => $query
                ->where('trade_unit_id', $tradeUnit->id)
                ->orWhereIn('org_stock_id', DB::table('model_has_trade_units')->where('model_type', 'OrgStock')->where('trade_unit_id', $tradeUnit->id)->select('model_id')))
            ->orderBy('id')
            ->first() : null;
        if ($rawMaterial) {
            return $this->rawMaterialCost($rawMaterial);
        }

        $orgStock = $this->productDevelopment->production ? OrgStock::where('organisation_id', $this->productDevelopment->production->organisation_id)
            ->whereNotIn('state', [OrgStockStateEnum::DISCONTINUING, OrgStockStateEnum::DISCONTINUED])
            ->whereIn('id', DB::table('model_has_trade_units')->where('model_type', 'OrgStock')->where('trade_unit_id', $tradeUnit->id)->select('model_id'))
            ->orderBy('id')
            ->first() : null;

        return ($orgStock ? $this->orgStockCost($orgStock) : null) ?? $this->supplierCost(SupplierProduct::query()
            ->join('stock_has_supplier_products', 'stock_has_supplier_products.supplier_product_id', 'supplier_products.id')
            ->whereIn('stock_has_supplier_products.stock_id', $tradeUnit->stocks()->whereNotIn('stocks.state', [StockStateEnum::DISCONTINUING, StockStateEnum::DISCONTINUED])->select('stocks.id'))
            ->where('supplier_products.cost', '>', 0)
            ->orderByDesc('supplier_products.is_available')
            ->orderByDesc('stock_has_supplier_products.available')
            ->orderBy('supplier_products.id')
            ->select('supplier_products.*')
            ->with('currency')
            ->first());
    }

    /**
     * What the SKO will cost once it is a raw material (RawMaterialHydrateFromOrgStock::boughtUnitCost): the supplier the
     * producing organisation buys it from, else its value in stock. The same code can have a second supplier at another price.
     *
     * @return array{amount: float, currency: string}|null
     */
    private function orgStockCost(OrgStock $orgStock): ?array
    {
        $stockCost = (float) $orgStock->sku_value / max(1, (float) $orgStock->packed_in);

        return $this->supplierCost(OrgStockHydrateCurrentSupplierSkuCost::make()->currentSupplierProduct($orgStock))
            ?? ($stockCost > 0 ? ['amount' => round($stockCost, 6), 'currency' => $orgStock->organisation->currency->code] : null);
    }

    /**
     * @return array{amount: float, currency: string}|null
     */
    private function rawMaterialCost(RawMaterial $rawMaterial): ?array
    {
        $unitCost = (float) $rawMaterial->unit_cost;
        if ($unitCost <= 0 && $rawMaterial->artefact_id) {
            $unitCost = (float) RawMaterialHydrateFromOrgStock::make()->recipeMaterialsCost($rawMaterial->artefact_id, $rawMaterial->id);
        }

        return $unitCost > 0 ? ['amount' => $unitCost, 'currency' => $rawMaterial->organisation->currency->code] : null;
    }

    /**
     * @return array{amount: float, currency: string}|null
     */
    private function supplierCost(?SupplierProduct $supplierProduct): ?array
    {
        $cost = (float) $supplierProduct?->cost * (1 + (float) $supplierProduct?->extra_costs);

        return $cost > 0 ? ['amount' => round($cost, 6), 'currency' => $supplierProduct->currency->code] : null;
    }

    private function rate(string $currencyCode): ?float
    {
        if ($currencyCode === $this->currency->code) {
            return 1.0;
        }

        return $this->rates[$currencyCode] ??= GetCurrencyExchange::make()->cachedOrStored(Currency::where('code', $currencyCode)->firstOrFail(), $this->currency);
    }

    /**
     * @param array<string, mixed>|null $labour
     *
     * @return array{amount: float|null, minutes: float|null, hourly_rate: float|null, note: string|null, is_estimate: bool, cost: float|null, status: string}
     */
    public static function labour(?array $labour): array
    {
        $cost = match (true) {
            isset($labour['amount'])                                 => (float) $labour['amount'],
            isset($labour['minutes'], $labour['hourly_rate'])        => round((float) $labour['minutes'] / 60 * (float) $labour['hourly_rate'], 6),
            default                                                  => null,
        };

        return [
            'amount'      => isset($labour['amount']) ? (float) $labour['amount'] : null,
            'minutes'     => isset($labour['minutes']) ? (float) $labour['minutes'] : null,
            'hourly_rate' => isset($labour['hourly_rate']) ? (float) $labour['hourly_rate'] : null,
            'note'        => $labour['note'] ?? null,
            'is_estimate' => (bool) ($labour['is_estimate'] ?? false),
            'cost'        => $cost,
            'status'      => match (true) {
                $cost === null                  => self::MISSING,
                $labour['is_estimate'] ?? false => self::ESTIMATED,
                default                         => self::CONFIRMED,
            },
        ];
    }

    /**
     * @param Collection<int, array<string, mixed>> $lines
     *
     * @return array{cost: float|null, status: string|null} null when the SKU has nothing of this kind
     */
    private static function subtotal(Collection $lines): array
    {
        return [
            'cost'   => $lines->contains(fn (array $line) => $line['cost'] !== null) ? round($lines->sum('cost'), 6) : null,
            'status' => collect([self::MISSING, self::TEMPORARY, self::ESTIMATED, self::CONFIRMED])->first(fn (string $status) => $lines->contains('status', $status)),
        ];
    }

    /**
     * @param Collection<int, array<string, mixed>> $lines
     * @param array<string, mixed> $labour
     */
    private static function totalStatus(Collection $lines, array $labour): string
    {
        return $labour['status'] === self::CONFIRMED && $lines->every(fn (array $line) => $line['status'] === self::CONFIRMED) ? self::CONFIRMED : self::ESTIMATED;
    }

    /**
     * What still stops the costing from being approved, each with the SKUs, materials or printed pieces it is about.
     *
     * @param array<string, mixed> $costing
     *
     * @return array<int, string>
     */
    public static function blockers(array $costing): array
    {
        $skus  = collect($costing['skus']);
        $lines = $skus->flatMap(fn (array $sku) => collect($sku['lines'])->map(fn (array $line) => [...$line, 'sku' => $sku['code']]));

        $messages = [
            __('Add the SKUs first')                                                       => $skus->isEmpty() ? collect(['']) : collect(),
            __('No ingredients in the formulation yet')                                    => $lines->where('pending', 'no_ingredients')->pluck('sku'),
            __('Formulation not approved yet')                                             => $lines->where('pending', 'formulation_not_approved')->pluck('sku'),
            __('Recipe changed after its trial run was approved')                          => $lines->where('pending', 'recipe_changed')->pluck('sku'),
            __('Primary packaging not confirmed, not approved in Packaging & Components yet') => $lines->where('pending', 'component_not_approved')->pluck('code'),
            __('Printed packaging not confirmed, artwork not approved yet')                => $lines->where('pending', 'artwork_not_approved')->pluck('section'),
            __('Printed packaging not confirmed, sample not approved yet')                 => $lines->where('pending', 'sample_not_approved')->pluck('section'),
            __('No cost in Aiku yet')                                                      => $lines->whereIn('status', [self::MISSING, self::TEMPORARY])->where('key', '!=', self::INGREDIENTS_KEY)->map(fn (array $line) => $line['section'] ?? $line['code']),
            __('Labour not entered yet')                                                   => $skus->where('labour.status', self::MISSING)->pluck('code'),
            __('Labour is still an estimate')                                              => $skus->where('labour.status', self::ESTIMATED)->pluck('code'),
            __('Margin not entered yet')                                                   => $skus->whereNull('margin')->pluck('code'),
        ];

        return collect($messages)
            ->filter(fn (Collection $about) => $about->isNotEmpty())
            ->map(fn (Collection $about) => $about->unique()->values())
            ->map(fn (Collection $about, string $message) => rtrim($message.': '.($skus->count() > 1 && $about->all() === $skus->pluck('code')->all() ? __('all SKUs') : $about->implode(', ')), ': '))
            ->values()
            ->all();
    }
}
