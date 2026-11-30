<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Dec 2026 04:10:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Masters\Competitor;

use App\Enums\Masters\Competitor\MasterAssetCompetitorProductStatusEnum;
use App\Models\SysAdmin\Group;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Which competitor matches the AI check still has to look at, shared by the tool that lists them and
 * by the command that starts its Claude routine.
 */
class GetCompetitorMatchesToCheck
{
    public static function base(Group $group): Builder
    {
        return DB::table('master_asset_competitor_products')
            ->join('master_assets', 'master_assets.id', '=', 'master_asset_competitor_products.master_asset_id')
            ->join('competitor_products', 'competitor_products.id', '=', 'master_asset_competitor_products.competitor_product_id')
            ->join('competitors', 'competitors.id', '=', 'competitor_products.competitor_id')
            ->where('master_assets.group_id', $group->id)
            ->whereNull('master_assets.deleted_at');
    }

    /**
     * A match left unverified comes back only once its page was read after the check, or while it can
     * still be read. Without a page to read it would come back every day.
     */
    public static function unchecked(Group $group): Builder
    {
        return self::base($group)
            ->where(fn (Builder $query) => $query->whereNull('master_asset_competitor_products.checked_at')
                ->orWhere(fn (Builder $query) => $query->where('master_asset_competitor_products.units_verified', false)
                    ->where(fn (Builder $query) => $query->whereColumn('competitor_products.page_read_at', '>', 'master_asset_competitor_products.checked_at')
                        ->orWhere(fn (Builder $query) => self::whosePageIsNotRead($query)))))
            ->where('master_asset_competitor_products.status', '!=', MasterAssetCompetitorProductStatusEnum::REJECTED->value)
            ->whereNotNull('competitor_products.price');
    }

    /**
     * Pages of competitors whose prices are checked by hand are never opened.
     */
    public static function whosePageIsNotRead(Builder $query): Builder
    {
        return $query->whereNull('competitor_products.page_read_at')
            ->whereNotNull('competitor_products.url')
            ->where('competitors.prices_by_hand', false);
    }

    /**
     * Whether the routine has a match to work, or pages to have read first. It never works the ones
     * suggested as similar (stage 4 of the tool).
     */
    public static function hasAny(Group $group): bool
    {
        return self::unchecked($group)
            ->where(fn (Builder $query) => $query
                ->where('master_asset_competitor_products.status', MasterAssetCompetitorProductStatusEnum::CONFIRMED->value)
                ->orWhere('master_asset_competitor_products.is_same_item', true))
            ->exists();
    }
}
