<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 23 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Catalogue\ProductCategory;

use App\Enums\Catalogue\ProductCategory\ProductCategoryStateEnum;
use App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum;
use App\Enums\Catalogue\Shop\ShopStateEnum;
use App\Models\Catalogue\ProductCategory;
use App\Models\Catalogue\Shop;
use App\Models\Web\FamilyPageScore;
use App\Models\Web\FamilyPageScoreMonth;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Nightwatch\Facades\Nightwatch;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

class SaveShopFamilyPageScores
{
    use AsAction;

    public string $jobQueue = 'long-low-priority';

    public string $commandSignature = 'family:save-page-scores {shop? : Slug of one shop, saved at once; without it every open shop is queued}';

    /**
     * Saves the page score of every active family page of a shop (HELP-5389), with the sales of the
     * last year the webmaster list is sorted by, and the month figures. Runs every night and when a
     * site audit of the shop's website finishes; without a shop it queues one job per open shop with
     * a website. A family whose score cannot be worked out is reported and skipped, so it never
     * stops the month of its shop from being saved.
     */
    public function handle(?Shop $shop = null): int
    {
        if (!$shop) {
            $shops = Shop::where('state', ShopStateEnum::OPEN)->whereHas('website')->get();
            $shops->each(fn (Shop $shop) => self::dispatch($shop));

            return $shops->count();
        }

        $familyIds = [];

        ProductCategory::where('shop_id', $shop->id)
            ->where('type', ProductCategoryTypeEnum::FAMILY)
            ->where('state', ProductCategoryStateEnum::ACTIVE)
            ->whereNotNull('webpage_id')
            ->with(['webpage', 'shop', 'organisation'])
            ->lazyById(100)
            ->each(function (ProductCategory $family) use (&$familyIds) {
                $familyIds[] = $family->id;

                try {
                    SaveFamilyPageScore::run($family);
                } catch (Throwable $exception) {
                    report($exception);
                }
            });

        FamilyPageScore::where('shop_id', $shop->id)->where('is_active', true)->whereNotIn('product_category_id', $familyIds)->update(['is_active' => false]);

        DB::update(
            'update family_page_scores set sales_1y = coalesce((
                select sum(records.sales_external)
                from product_category_time_series series
                join product_category_time_series_records records on records.product_category_time_series_id = series.id
                where series.product_category_id = family_page_scores.product_category_id
                    and series.frequency = ? and records.frequency = ? and records."from" >= ?
            ), 0) where shop_id = ?',
            ['daily', 'D', now()->subYear()->toDateString(), $shop->id]
        );

        $this->saveMonths($shop);

        return FamilyPageScore::where('shop_id', $shop->id)->where('is_active', true)->count();
    }

    /**
     * Keeps the figures of the running month as they stand tonight, and seals every earlier month
     * the first time a run finds it still open. A sealed month is never written again, as a bonus is
     * paid from it. The run on the 1st, just after midnight UTC, seals with what it has just saved;
     * a later first run keeps the pages of the last night of that month instead of today's, and
     * only brings its list of pages up to date, which does not depend on when it is read.
     */
    public function saveMonths(Shop $shop): void
    {
        $thisMonth = now()->startOfMonth();

        FamilyPageScoreMonth::where('shop_id', $shop->id)->where('month', '<', $thisMonth->toDateString())->whereNull('closed_at')->pluck('id')
            ->each(fn (int $id) => DB::transaction(function () use ($shop, $id) {
                $open = FamilyPageScoreMonth::whereKey($id)->whereNull('closed_at')->lockForUpdate()->first();

                if (!$open) {
                    return;
                }

                $figures    = $this->figures($shop, $open->month);
                $isMonthEnd = now()->lt($open->month->copy()->addMonthNoOverflow()->addDay());

                $open->update([...($isMonthEnd ? $figures : Arr::only($figures, ['pages_reached_100', 'reached_pages'])), 'closed_at' => now()]);
            }));

        FamilyPageScoreMonth::updateOrCreate(['shop_id' => $shop->id, 'month' => $thisMonth->toDateString()], $this->figures($shop, $thisMonth));
    }

    /**
     * How the live family pages of a shop stand now, with the pages their webmaster brought to 100
     * for the first time in the given month. That list reads the dates kept on each page, which
     * never change, so it is the same whenever it is read; each page says where it stands now.
     *
     * @return array{pages: int, pages_at_100: int, pages_reached_100: int, reached_pages: array<int, array{id: int, code: string, name: ?string, reached_at: string, webmaster_score: int}>}
     */
    public function figures(Shop $shop, Carbon $month): array
    {
        $reachedPages = FamilyPageScore::where('family_page_scores.shop_id', $shop->id)
            ->whereBetween('webmaster_reached_100_at', [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()])
            ->join('product_categories', 'product_categories.id', '=', 'family_page_scores.product_category_id')
            ->orderBy('webmaster_reached_100_at')
            ->get(['product_categories.id', 'product_categories.code', 'product_categories.name', 'webmaster_reached_100_at', 'webmaster_score'])
            ->map(fn (FamilyPageScore $score) => [
                'id'              => $score->id,
                'code'            => $score->getAttribute('code'),
                'name'            => $score->getAttribute('name'),
                'reached_at'      => $score->webmaster_reached_100_at->toIso8601String(),
                'webmaster_score' => $score->webmaster_score,
            ])
            ->all();

        return [
            'pages'             => FamilyPageScore::where('shop_id', $shop->id)->where('is_active', true)->count(),
            'pages_at_100'      => FamilyPageScore::where('shop_id', $shop->id)->where('is_active', true)->where('webmaster_score', 100)->count(),
            'pages_reached_100' => count($reachedPages),
            'reached_pages'     => $reachedPages,
        ];
    }

    public function asCommand(Command $command): int
    {
        Nightwatch::dontSample();

        if (!$command->argument('shop')) {
            $command->info($this->handle().' shops queued');

            return 0;
        }

        $shop = Shop::where('slug', $command->argument('shop'))->firstOrFail();
        $command->info($this->handle($shop)." family pages saved for $shop->slug");

        return 0;
    }
}
