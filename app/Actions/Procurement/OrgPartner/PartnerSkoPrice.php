<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 10 Sep 2026 Malaga, Spain
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Procurement\OrgPartner;

use App\Enums\Catalogue\Product\ProductStateEnum;
use App\Models\Inventory\OrgStock;
use App\Models\Procurement\OrgPartner;
use Illuminate\Database\Query\Builder;

final class PartnerSkoPrice
{
    /**
     * @param  array<int, int>  $shopIds
     */
    public static function shopPositionSql(array $shopIds, string $shopIdExpression): string
    {
        return 'array_position(ARRAY['.implode(',', array_map(intval(...), $shopIds)).']::int[], '.$shopIdExpression.')';
    }

    /**
     * Whole packs price the SKO before fractions of it: a 10ml sample is 0.002 of a 5l SKO
     * at a sample price, and pricing or ordering the SKO through it multiplies that by 500 (HELP-4403).
     * A fraction prices the SKO only when no whole pack sells it.
     */
    public static function packPreferenceSql(string $quantityExpression): string
    {
        return "$quantityExpression < 1, $quantityExpression";
    }

    /**
     * Among whole packs of the same size, the product named after the SKO sells it before any other
     * product sharing it: AROMA sells SKO PrEO-29 as PrEO-29 and as the cheaper PREOSC-29, and the
     * partner orders PrEO-29 (HELP-4524).
     */
    public static function ownCodeFirstSql(string $productCodeExpression, string $orgStockIdExpression): string
    {
        return "lower($productCodeExpression) is distinct from (select lower(own.code) from org_stocks own where own.id = $orgStockIdExpression)";
    }

    public static function skoCountSql(string $productIdExpression): string
    {
        return "(select count(*) from product_has_org_stocks bundle where bundle.product_id = $productIdExpression)";
    }

    /**
     * A partner that takes purchase orders also sells a SKO out of the product named after it when no product
     * holds it alone: GemFR-05 is only sold as the roller with its pouch (HELP-5398). The partner is sent and
     * charged the SKO, never the rest of the product.
     */
    public static function sellsSkoSql(string $productAlias, string $orgStockIdExpression, bool $outOfOwnBundle): string
    {
        $alone = self::skoCountSql("$productAlias.id").' = 1';

        return $outOfOwnBundle ? "($alone or not (".self::ownCodeFirstSql("$productAlias.code", $orgStockIdExpression).'))' : $alone;
    }

    public static function aloneFirstSql(string $productAlias): string
    {
        return self::skoCountSql("$productAlias.id").' > 1';
    }

    /**
     * The part of the product price the SKO is worth, by the seller's SKO value as in
     * StorePartnerStockDeliveryFromDeliveryNote::transactionShares. The whole price when the SKO has no value.
     */
    public static function priceShareSql(string $productIdExpression, string $orgStockIdExpression): string
    {
        return "coalesce(nullif((select sum(part.quantity * coalesce(part_stock.sku_value, 0)) filter (where part.org_stock_id = $orgStockIdExpression)
                / nullif(sum(part.quantity * coalesce(part_stock.sku_value, 0)), 0)
            from product_has_org_stocks part
            join org_stocks part_stock on part_stock.id = part.org_stock_id
            where part.product_id = $productIdExpression), 0), 1)";
    }

    /**
     * A product made exclusively for customers is their private label: a partner may buy it only
     * when its own intercompany customer is one of them. Everything else is off limits to the partner.
     */
    public static function notOtherCustomersExclusiveSql(string $productAlias, string $orgPartnerIdExpression): string
    {
        return "(not exists (select 1 from product_has_exclusive_customers exclusive where exclusive.product_id = $productAlias.id)
            or exists (select 1 from product_has_exclusive_customers exclusive
                join org_partners buyer on buyer.id = $orgPartnerIdExpression and jsonb_typeof(buyer.data->'intercompany_customers') = 'object'
                cross join jsonb_each_text(buyer.data->'intercompany_customers') own
                where exclusive.product_id = $productAlias.id and own.value::bigint = exclusive.customer_id))";
    }

    /**
     * An org stock is sold through several products: the plain box, multi-box packs and
     * mixed starter packs holding dozens of other SKOs. Only a product that holds this SKO
     * alone prices it, and of those the smallest, cheapest whole pack is the unit price;
     * anything else prices a whole bundle as if it were one SKO. Only the listed shops price it,
     * the first of them that sells it winning. With $outOfOwnBundle, a SKO nothing sells alone is
     * priced by its share of the product named after it (sellsSkoSql).
     *
     * @param  array<int, int>  $shopIds
     */
    public static function pricePerSkoSql(string $orgStockIdExpression, array $shopIds, string $orgPartnerIdExpression, bool $outOfOwnBundle = false): string
    {
        $shopIds = $shopIds ?: [0];

        return "(select pr.price * ".self::priceShareSql('pr.id', 'phos.org_stock_id')." / nullif(phos.quantity, 0)
            from product_has_org_stocks phos
            join products pr on pr.id = phos.product_id and pr.state = '".ProductStateEnum::ACTIVE->value."' and pr.shop_id in (".implode(',', array_map(intval(...), $shopIds)).")
            where phos.org_stock_id = ".$orgStockIdExpression."
                and ".self::sellsSkoSql('pr', 'phos.org_stock_id', $outOfOwnBundle)."
                and ".self::notOtherCustomersExclusiveSql('pr', $orgPartnerIdExpression)."
            order by ".self::aloneFirstSql('pr').", ".self::shopPositionSql($shopIds, 'pr.shop_id').", ".self::packPreferenceSql('phos.quantity').", ".self::ownCodeFirstSql('pr.code', 'phos.org_stock_id').", pr.price
            limit 1)";
    }

    /**
     * What the partner pays for one SKO, in the seller's currency: the price agreed for the product's
     * master (master_asset_partner_prices, kept in the partner's currency) when there is one, otherwise
     * the product price times the partner's buying factor. Same product choice as pricePerSkoSql, so
     * screens pricing with it match the order the seller makes. Callers convert with the partner's
     * exchangeToOrgCurrency() and never apply the buying factor again.
     */
    public static function buyerPricePerSkoSql(string $orgStockIdExpression, OrgPartner $orgPartner): string
    {
        $shopIds        = GetPartnerSellingShopIds::run($orgPartner->partner) ?: [0];
        $factor         = sprintf('%.6F', GetPartnerBuyingPriceFactor::run($orgPartner));
        $exchange       = $orgPartner->exchangeToOrgCurrency();
        $partnerToOurs  = sprintf('%.10F', $exchange > 0 ? 1 / $exchange : 1);

        return "(select coalesce(agreed.price * $partnerToOurs, pr.price * $factor) * ".self::priceShareSql('pr.id', 'phos.org_stock_id')." / nullif(phos.quantity, 0)
            from product_has_org_stocks phos
            join products pr on pr.id = phos.product_id and pr.state = '".ProductStateEnum::ACTIVE->value."' and pr.shop_id in (".implode(',', array_map(intval(...), $shopIds)).")
            left join master_asset_partner_prices agreed on agreed.master_asset_id = pr.master_product_id and agreed.org_partner_id = ".((int) $orgPartner->id)."
            where phos.org_stock_id = ".$orgStockIdExpression."
                and ".self::sellsSkoSql('pr', 'phos.org_stock_id', $orgPartner->partner->takesPartnerPurchaseOrders())."
                and ".self::notOtherCustomersExclusiveSql('pr', (string) $orgPartner->id)."
            order by ".self::aloneFirstSql('pr').", ".self::shopPositionSql($shopIds, 'pr.shop_id').", ".self::packPreferenceSql('phos.quantity').", ".self::ownCodeFirstSql('pr.code', 'phos.org_stock_id').", pr.price
            limit 1)";
    }

    /**
     * The product price to multiply by the partner's buying factor and exchange rate: the agreed price
     * brought back to the seller's currency and divided by the factor when there is one, so code that
     * prices with "price × exchangeToOrgCurrency() × factor" lands on the agreed price.
     */
    public static function factoredProductPriceSql(string $productAlias, OrgPartner $orgPartner): string
    {
        $factor   = GetPartnerBuyingPriceFactor::run($orgPartner);
        $exchange = $orgPartner->exchangeToOrgCurrency();
        $scale    = sprintf('%.10F', 1 / (($exchange > 0 ? $exchange : 1) * ($factor > 0 ? $factor : 1)));

        return "coalesce((select agreed.price from master_asset_partner_prices agreed
                where agreed.master_asset_id = $productAlias.master_product_id and agreed.org_partner_id = ".((int) $orgPartner->id).") * $scale, $productAlias.price)";
    }

    /**
     * The seller's SKO is off limits to the partner when every product selling it is another
     * customer's private label: the partner never sees it nor can put it on its list or orders.
     */
    public static function offLimitsToPartnerSql(string $orgStockIdExpression, OrgPartner $orgPartner): string
    {
        $shopIds  = GetPartnerSellingShopIds::run($orgPartner->partner) ?: [0];
        $products = "select 1 from product_has_org_stocks phos
            join products pr on pr.id = phos.product_id and pr.state = '".ProductStateEnum::ACTIVE->value."' and pr.shop_id in (".implode(',', array_map(intval(...), $shopIds)).")
            where phos.org_stock_id = $orgStockIdExpression";

        return "(exists ($products) and not exists ($products and ".self::notOtherCustomersExclusiveSql('pr', (string) $orgPartner->id)."))";
    }

    public static function isOffLimitsToPartner(OrgPartner $orgPartner, int $stockId): bool
    {
        return OrgStock::where('organisation_id', $orgPartner->partner_id)
            ->where('stock_id', $stockId)
            ->whereRaw(self::offLimitsToPartnerSql('org_stocks.id', $orgPartner))
            ->exists();
    }

    /**
     * @param  array<int, int>|null  $shopIds  shops in order of preference; the first one that sells the SKO wins
     */
    public static function scopeToPricingProducts(Builder $query, ?array $shopIds, OrgPartner $orgPartner): Builder
    {
        $query->orderByRaw(self::aloneFirstSql('products'));
        if ($shopIds !== null) {
            $query->whereIn('products.shop_id', $shopIds);
            if ($shopIds) {
                $query->orderByRaw(self::shopPositionSql($shopIds, 'products.shop_id'));
            }
        }

        return $query
            ->where('products.state', ProductStateEnum::ACTIVE->value)
            ->whereRaw(self::sellsSkoSql('products', 'product_has_org_stocks.org_stock_id', $orgPartner->partner->takesPartnerPurchaseOrders()))
            ->whereRaw(self::notOtherCustomersExclusiveSql('products', (string) $orgPartner->id))
            ->orderByRaw(self::packPreferenceSql('product_has_org_stocks.quantity'))
            ->orderByRaw(self::ownCodeFirstSql('products.code', 'product_has_org_stocks.org_stock_id'))
            ->orderBy('products.price');
    }
}
