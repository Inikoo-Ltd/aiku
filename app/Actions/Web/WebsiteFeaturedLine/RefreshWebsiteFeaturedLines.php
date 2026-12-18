<?php

namespace App\Actions\Web\WebsiteFeaturedLine;

use App\Enums\Web\WebpageAbTest\WebpageAbTestStateEnum;
use App\Models\Web\Webpage;
use App\Models\Web\WebpageAbTest;
use App\Actions\Web\Webpage\BreakWebpageCache;
use App\Enums\Catalogue\Product\ProductStatusEnum;
use App\Enums\Catalogue\ProductCategory\ProductCategoryStateEnum;
use App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum;
use App\Enums\Web\Webpage\WebpageStateEnum;
use App\Enums\Web\Website\WebsiteStateEnum;
use App\Enums\Web\WebsiteFeaturedLine\WebsiteFeaturedLineAudienceEnum;
use App\Enums\Web\WebsiteFeaturedLine\WebsiteFeaturedLineReasonEnum;
use App\Models\Web\WebsiteFeaturedLine;
use App\Models\Web\Website;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Picks the product lines of a website's automatic homepage banner, once a day: lines selling more
 * in the last 2 weeks than in the 2 before (trending), best sellers of the coming 4 weeks last year
 * (seasonal), best sellers of the last 4 weeks, and lines with products new in the last 4 weeks.
 * Only lines with something for sale. Pinned and removed lines are the webmaster's and are kept;
 * a few spare lines fill in for the ones the webmaster keeps off.
 */
class RefreshWebsiteFeaturedLines
{
    use AsAction;

    public const int NUMBER_LINES = 8;

    public const int PER_REASON = 2;

    public const int SPARE_LINES = 4;

    public string $commandSignature = 'websites:refresh_featured_lines {website? : website slug}';

    public function handle(Website $website): array
    {
        WebsiteFeaturedLine::where('website_id', $website->id)
            ->where(fn ($query) => $query->where('is_pinned', true)->orWhere('is_removed', true))
            ->whereNotNull('until')
            ->where('until', '<', today())
            ->delete();

        $before = $this->currentFamilyIds($website);
        $chosen = $this->choose($website);

        DB::transaction(function () use ($website, $chosen) {
            WebsiteFeaturedLine::where('website_id', $website->id)
                ->where('is_pinned', false)
                ->where('is_removed', false)
                ->delete();

            $rows = [];
            foreach (WebsiteFeaturedLineAudienceEnum::cases() as $audience) {
                foreach ($chosen->values() as $position => $line) {
                    $rows[] = [
                        'website_id'          => $website->id,
                        'product_category_id' => $line['product_category_id'],
                        'audience'            => $audience->value,
                        'reason'              => $line['reason']->value,
                        'position'            => $position,
                        'created_at'          => now(),
                        'updated_at'          => now(),
                    ];
                }
            }

            DB::table('website_featured_lines')->insertOrIgnore($rows);
        });

        if ($before !== $this->currentFamilyIds($website)) {
            foreach ($this->webpagesShowingLines($website) as $webpage) {
                BreakWebpageCache::run($webpage);
            }
        }

        CheckWebsiteHomepageBanners::run($website);

        return $chosen->all();
    }

    /**
     * @return Collection<int, array{product_category_id: int, reason: WebsiteFeaturedLineReasonEnum}>
     */
    public function choose(Website $website): Collection
    {
        $scores = $this->scores($website);

        if ($scores->isEmpty()) {
            return collect();
        }

        $ranked = [
            WebsiteFeaturedLineReasonEnum::TRENDING->value    => $scores->filter(fn ($row) => $row->last_14 >= 3 && $row->last_14 > $row->previous_14 * 1.3)
                ->sortByDesc(fn ($row) => ($row->last_14 + 1) / ($row->previous_14 + 1)),
            WebsiteFeaturedLineReasonEnum::SEASONAL->value    => $scores->filter(fn ($row) => $row->season_last_year > 0)->sortByDesc('season_last_year'),
            WebsiteFeaturedLineReasonEnum::TOP_SELLER->value  => $scores->filter(fn ($row) => $row->last_28 > 0)->sortByDesc('last_28'),
            WebsiteFeaturedLineReasonEnum::NEW_ARRIVAL->value => $scores->filter(fn ($row) => $row->new_products > 0)->sortByDesc('new_products'),
        ];

        $chosen = collect();
        foreach ($ranked as $reason => $rows) {
            foreach ($rows->take(self::PER_REASON * 3) as $row) {
                if ($chosen->where('reason', WebsiteFeaturedLineReasonEnum::from($reason))->count() >= self::PER_REASON) {
                    break;
                }
                if (!$chosen->contains('product_category_id', $row->product_category_id)) {
                    $chosen->push(['product_category_id' => (int) $row->product_category_id, 'reason' => WebsiteFeaturedLineReasonEnum::from($reason)]);
                }
            }
        }

        foreach ($ranked[WebsiteFeaturedLineReasonEnum::TOP_SELLER->value] as $row) {
            if ($chosen->count() >= self::NUMBER_LINES + self::SPARE_LINES) {
                break;
            }
            if (!$chosen->contains('product_category_id', $row->product_category_id)) {
                $chosen->push(['product_category_id' => (int) $row->product_category_id, 'reason' => WebsiteFeaturedLineReasonEnum::TOP_SELLER]);
            }
        }

        return $chosen->take(self::NUMBER_LINES + self::SPARE_LINES);
    }

    /**
     * Orders a line appeared in (invoices) per window, for the lines that can be shown.
     */
    public function scores(Website $website): Collection
    {
        return collect(DB::select(<<<'SQL'
            with lines as (
                select pc.id
                  from product_categories pc
                  join webpages w on w.model_type = 'ProductCategory' and w.model_id = pc.id and w.state = ? and w.deleted_at is null
                 where pc.shop_id = ?
                   and pc.type = ?
                   and pc.state = ?
                   and pc.show_in_website
                   and pc.deleted_at is null
                   and exists (select 1 from products p where p.family_id = pc.id and p.status = ? and p.deleted_at is null)
            ),
            sales as (
                select pts.product_category_id,
                       coalesce(sum(r.invoices) filter (where r."from" >= current_date - 28), 0) as last_28,
                       coalesce(sum(r.invoices) filter (where r."from" >= current_date - 14), 0) as last_14,
                       coalesce(sum(r.invoices) filter (where r."from" >= current_date - 28 and r."from" < current_date - 14), 0) as previous_14,
                       coalesce(sum(r.invoices) filter (where r."from" >= current_date - 364 and r."from" < current_date - 336), 0) as season_last_year
                  from product_category_time_series pts
                  join product_category_time_series_records r on r.product_category_time_series_id = pts.id
                 where pts.frequency = 'daily'
                   and pts.product_category_id in (select id from lines)
                   and (r."from" >= current_date - 28 or (r."from" >= current_date - 364 and r."from" < current_date - 336))
                 group by pts.product_category_id
            ),
            new_products as (
                select p.family_id as product_category_id, count(*) as new_products
                  from products p
                 where p.family_id in (select id from lines)
                   and p.created_at >= current_date - 28
                   and p.status = ?
                   and p.deleted_at is null
                 group by p.family_id
            )
            select lines.id as product_category_id,
                   coalesce(sales.last_28, 0) as last_28,
                   coalesce(sales.last_14, 0) as last_14,
                   coalesce(sales.previous_14, 0) as previous_14,
                   coalesce(sales.season_last_year, 0) as season_last_year,
                   coalesce(new_products.new_products, 0) as new_products
              from lines
              left join sales on sales.product_category_id = lines.id
              left join new_products on new_products.product_category_id = lines.id
        SQL, [
            WebpageStateEnum::LIVE->value,
            $website->shop_id,
            ProductCategoryTypeEnum::FAMILY->value,
            ProductCategoryStateEnum::ACTIVE->value,
            ProductStatusEnum::FOR_SALE->value,
            ProductStatusEnum::FOR_SALE->value,
        ]));
    }

    /**
     * Only the pages that show the lines are refreshed: an automatic homepage, pages with an
     * automatic banner block, and pages in a running test whose version has one.
     *
     * @return Collection<int, Webpage>
     */
    public function webpagesShowingLines(Website $website): Collection
    {
        $withBlock = Webpage::where('website_id', $website->id)
            ->whereRaw("published_layout::text like '%\"auto-banner\"%'")
            ->pluck('id');

        $testedWithBlock = WebpageAbTest::where('website_id', $website->id)
            ->where('state', WebpageAbTestStateEnum::RUNNING)
            ->whereHas('variants', fn ($query) => $query->whereIn('source_webpage_id', $withBlock))
            ->pluck('webpage_id');

        $ids = $withBlock->merge($testedWithBlock);

        if (collect(WebsiteFeaturedLineAudienceEnum::cases())->contains(fn ($audience) => GetWebsiteHomepageBannerState::isAutomatic($website, $audience))) {
            $ids->push($website->storefront_id);
        }

        return Webpage::whereIn('id', $ids->filter()->unique())->get();
    }

    /**
     * @return array<int, int>
     */
    private function currentFamilyIds(Website $website): array
    {
        return WebsiteFeaturedLine::where('website_id', $website->id)->orderBy('audience')->orderBy('position')->orderBy('id')->pluck('product_category_id')->all();
    }

    public function asCommand(Command $command): int
    {
        $websites = $command->argument('website')
            ? Website::where('slug', $command->argument('website'))->get()
            : Website::where('state', WebsiteStateEnum::LIVE)->whereNotNull('storefront_id')->get();

        foreach ($websites as $website) {
            $lines = $this->handle($website);
            $command->line($website->slug.': '.count($lines).' lines');
        }

        return 0;
    }
}
