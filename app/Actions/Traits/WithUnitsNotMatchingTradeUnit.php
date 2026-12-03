<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 03 Dec 2026 00:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Traits;

use App\Enums\Catalogue\Product\ProductStatusEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Models\Catalogue\Shop;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * Records with a single trade unit whose units scalar disagrees with that trade unit's quantity.
 * Each record is compared with its own trade unit, never with its master: in many cases the
 * master is the wrong side, and comparing with it would point staff at the correct products.
 * Dropshipping is left out: there units means one sold item (a single pack or bundle), whatever its trade unit holds.
 */
trait WithUnitsNotMatchingTradeUnit
{
    private function joinSingleTradeUnit(Builder|QueryBuilder $query, string $table, string $modelType, string $alias): Builder|QueryBuilder
    {
        return $query
            ->join("model_has_trade_units as $alias", function (JoinClause $join) use ($table, $modelType, $alias) {
                $join->on("$alias.model_id", '=', "$table.id")->where("$alias.model_type", $modelType);
            })
            ->whereNotExists(fn (QueryBuilder $query) => $query->from("model_has_trade_units as {$alias}_other")
                ->where("{$alias}_other.model_type", $modelType)
                ->whereColumn("{$alias}_other.model_id", "$table.id")
                ->whereColumn("{$alias}_other.id", '!=', "$alias.id"))
            ->where(fn ($query) => $query->where("$table.has_independent_units", false)->orWhereNull("$table.has_independent_units"));
    }

    private function wrongLiveProducts(Builder|QueryBuilder $query, string $table): Builder|QueryBuilder
    {
        return $this->joinSingleTradeUnit($query, $table, 'Product', "{$table}_trade_unit")
            ->whereRaw("abs($table.units - {$table}_trade_unit.quantity) > 0.001")
            ->where("$table.status", '!=', ProductStatusEnum::DISCONTINUED->value)
            ->whereNotIn("$table.shop_id", fn (QueryBuilder $query) => $query->select('id')->from('shops')->where('type', ShopTypeEnum::DROPSHIPPING->value));
    }

    protected function productsWithUnitsNotMatchingTradeUnit(Builder $query, Shop $shop): Builder
    {
        return $this->wrongLiveProducts($query, 'products')
            ->leftJoin('trade_units as single_trade_unit_model', 'single_trade_unit_model.id', '=', 'products_trade_unit.trade_unit_id')
            ->where('products.shop_id', $shop->id);
    }

    protected function wrongShopProductsOfMaster(QueryBuilder $query): QueryBuilder
    {
        return $this->wrongLiveProducts($query->from('products as wrong_products'), 'wrong_products')
            ->whereColumn('wrong_products.master_product_id', 'master_assets.id');
    }

    /**
     * A master is listed when it is active and its own units disagree with its trade unit, or
     * when any of its live shop products do, even if the master itself is closed: those products
     * still sell with the wrong number of pieces.
     */
    protected function masterProductsWithUnitsNotMatchingTradeUnit(Builder $query, int $masterShopId): Builder
    {
        $mastersWithWrongShopProducts = $this->wrongLiveProducts(DB::table('products as wrong_products'), 'wrong_products')
            ->join('master_assets as wrong_products_master', 'wrong_products_master.id', '=', 'wrong_products.master_product_id')
            ->where('wrong_products_master.master_shop_id', $masterShopId)
            ->select('wrong_products.master_product_id');

        return $this->joinSingleTradeUnit($query, 'master_assets', 'MasterAsset', 'single_trade_unit')
            ->leftJoin('trade_units as single_trade_unit_model', 'single_trade_unit_model.id', '=', 'single_trade_unit.trade_unit_id')
            ->where('master_assets.master_shop_id', $masterShopId)
            ->whereNotIn('master_assets.master_shop_id', fn (QueryBuilder $query) => $query->select('id')->from('master_shops')->where('type', ShopTypeEnum::DROPSHIPPING->value))
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query->where('master_assets.status', true)->whereRaw('abs(master_assets.units - single_trade_unit.quantity) > 0.001'))
                ->orWhereIn('master_assets.id', $mastersWithWrongShopProducts));
    }
}
