<?php

/*
 * author Arya Permana - Kirin
 * created on 15-10-2024-11h-52m
 * github: https://github.com/KirinZero0
 * copyright 2024
*/

namespace App\Http\Resources\Masters;

use App\Actions\Goods\TradeUnit\UI\GetTradeUnitShowcase;
use App\Actions\Masters\MasterAsset\UI\GetMasterProductChecklist;
use App\Enums\Catalogue\Shop\ShopStateEnum;
use App\Http\Resources\HasSelfCall;
use App\Models\Masters\MasterAsset;
use App\Models\Goods\TradeUnit;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

/**
 * @property string $code
 * @property string $slug
 * @property string $name
 * @property mixed $master_shop_slug
 * @property mixed $master_shop_code
 * @property mixed $master_shop_name
 * @property mixed $master_department_slug
 * @property mixed $master_department_code
 * @property mixed $master_department_name
 * @property mixed $master_family_slug
 * @property mixed $master_family_code
 * @property mixed $master_family_name
 * @property mixed $show_in_website
 * @property mixed $used_in
 * @property mixed $id
 * @property mixed $unit
 * @property mixed $units
 * @property mixed $description
 * @property mixed $description_extra
 * @property mixed $currency_code
 * @property mixed $rrp
 * @property mixed $price
 * @property mixed $status
 * @property mixed $health_rank
 */
class MasterProductsResource extends JsonResource
{
    use HasSelfCall;

    public function toArray($request): array
    {
        $extraField = [];
        // Add this check so that this won't disturb usage in other place. Needed this for the checks done during variant creation.
        if (isset($this->is_variant_leader) && $this->resource->relationLoaded('products')) {
            $allChildHasWeb = true;
            $hasValidProduct = false;
            foreach ($this->products as $product) {
                if (!$product->shop || $product->shop->state == ShopStateEnum::CLOSED) {
                    continue;
                }
                $hasValidProduct = true;
                if (!$product->has_live_webpage) {
                    $allChildHasWeb = false;
                    break;
                }
            }
            data_set($extraField, 'allChildHasWebpage', $hasValidProduct && $allChildHasWeb);
        }

        /** @var MasterAsset $masterAsset */
        $masterAsset = $this->resource;

        // Don't worry, won't run if relationship is not eager loaded. Will only present from IndexMasterProduct
        if ($masterAsset->relationLoaded('tradeUnits')) {
            data_set($extraField, 'trade_units', $this->getDataTradeUnit($masterAsset));
        }

        return [
            'id'                                => $this->id,
            'slug'                              => $this->slug,
            'code'                              => $this->code,
            'name'                              => $this->name,
            'master_shop_slug'                  => $this->master_shop_slug,
            'master_shop_code'                  => $this->master_shop_code,
            'master_shop_name'                  => $this->master_shop_name,
            'master_department_slug'            => $this->master_department_slug,
            'master_department_code'            => $this->master_department_code,
            'master_department_name'            => $this->master_department_name,
            'master_family_slug'                => $this->master_family_slug,
            'master_family_code'                => $this->master_family_code,
            'master_family_name'                => $this->master_family_name,
            'master_sub_department_slug'        => $this->master_sub_department_slug,
            'master_sub_department_code'        => $this->master_sub_department_code,
            'master_sub_department_name'        => $this->master_sub_department_name,
            'show_in_website'                   => $this->show_in_website,
            'used_in'                           => $this->used_in,
            'unit'                              => $this->unit,
            'units'                             => $this->units,
            'description'                       => $this->description,
            'description_extra'                 => $this->description_extra,
            'tax_preset'                        => $this->tax_preset ?? 'custom',
            'trade_units_label'                 => $this->trade_units_label ?? null,
            'trade_unit_quantity'               => $this->trade_unit_quantity ?? null,
            'trade_unit_name'                   => $this->trade_unit_name ?? null,
            'wrong_shop_products'               => $this->wrong_shop_products ?? null,
            'single_trade_unit_id'              => $this->single_trade_unit_id ?? null,
            'price'                             => $this->price,
            'rrp'                               => $this->rrp,
            'master_prices'                     => $this->master_prices,
            'master_rrp'                        => $this->master_rrps,
            'status'                            => $this->status,
            'currency_code'                     => $this->currency_code,
            'sales_grp_currency_external'       => $this->sales_grp_currency_external ?? 0,
            'sales_grp_currency_external_ly'    => $this->sales_grp_currency_external_ly ?? 0,
            'sales_grp_currency_external_delta' => $this->calculateDelta($this->sales_grp_currency_external ?? 0, $this->sales_grp_currency_external_ly ?? 0),
            'invoices'                          => $this->invoices ?? 0,
            'invoices_ly'                       => $this->invoices_ly ?? 0,
            'invoices_delta'                    => $this->calculateDelta($this->invoices ?? 0, $this->invoices_ly ?? 0),
            'dropshippers'                      => $this->dropshippers ?? 0,
            'listings'                          => $this->listings ?? 0,
            'sold'                              => $this->sold ?? 0,
            'image_thumbnail'                   => Arr::get($this->web_images, 'main.thumbnail'),
            'status_icon'                       => $this->status ? [
                'tooltip' => __('Active'),
                'icon'    => 'fas fa-check-circle',
                'class'   => 'text-green-400'
            ] : [
                'tooltip' => __('Closed'),
                'icon'    => 'fas fa-times-circle',
                'class'   => 'text-red-400'
            ],
            'variant_slug'                      => $this->variant_slug,
            'is_variant_leader'                 => $this->is_variant_leader,
            'variant_code'                      => $this->variant_code,
            'mismatch_detected'                 => $this->mismatch_detected,
            'health_rank'                       => $this->health_rank ? $this->health_rank->stateIcon()[$this->health_rank->value] : null,
            'index_under_master_family'         => $this->index_under_master_family ?? null,
            'stock'                             => $this->stockInOpenShops($masterAsset),
            'checklist'                         => GetMasterProductChecklist::run($masterAsset),
            ...$extraField
        ];
    }

    private function calculateDelta($current, $previous): ?array
    {
        if ($previous <= 0) {
            return null;
        }

        $delta = (($current - $previous) / $previous) * 100;

        return [
            'value'       => $delta,
            'formatted'   => number_format($delta, 1).'%',
            'is_positive' => $delta > 0,
            'is_negative' => $delta < 0,
        ];
    }

    private function getDataTradeUnit(MasterAsset $masterAsset): array
    {
        $packedIn = $masterAsset->getEffectiveStockPackedInByTradeUnit();

        return $masterAsset->tradeUnits->map(function (TradeUnit $tradeUnit) use ($packedIn) {
            return array_merge(
                ['pick_fractional' => riseDivisor(divideWithRemainder(findSmallestFactors($tradeUnit->pivot->quantity / Arr::get($packedIn, $tradeUnit->id, 1))), Arr::get($packedIn, $tradeUnit->id, 1))],
                GetTradeUnitShowcase::run($tradeUnit)
            );
        })->toArray();
    }

    /**
     * Shops of one organisation share its stock, so each organisation is counted once.
     */
    private function stockInOpenShops(MasterAsset $masterAsset): ?float
    {
        if (!$masterAsset->relationLoaded('products')) {
            return null;
        }

        $stockByOrganisation = $masterAsset->products
            ->filter(fn ($product) => $product->shop && $product->shop->state != ShopStateEnum::CLOSED && $product->available_quantity !== null)
            ->groupBy('organisation_id')
            ->map(fn ($products) => (float)$products->max('available_quantity'));

        return $stockByOrganisation->isEmpty() ? null : $stockByOrganisation->sum();
    }
}
