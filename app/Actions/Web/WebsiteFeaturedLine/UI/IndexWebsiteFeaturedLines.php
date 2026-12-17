<?php

namespace App\Actions\Web\WebsiteFeaturedLine\UI;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithWebAuthorisation;
use App\Actions\Web\WebsiteFeaturedLine\GetWebsiteHomepageBannerState;
use App\Actions\Web\WebsiteFeaturedLine\WithWebsiteFeaturedLineScope;
use App\Actions\Web\Website\UI\ShowWebsite;
use App\Enums\Catalogue\ProductCategory\ProductCategoryStateEnum;
use App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum;
use App\Enums\Web\WebsiteFeaturedLine\WebsiteFeaturedLineAudienceEnum;
use App\Http\Resources\Web\WebsiteFeaturedLinesResource;
use App\InertiaTable\InertiaTable;
use App\Models\Catalogue\ProductCategory;
use App\Models\Catalogue\Shop;
use App\Models\SysAdmin\Organisation;
use App\Models\Web\WebsiteFeaturedLine;
use App\Models\Web\Website;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Spatie\QueryBuilder\AllowedFilter;

class IndexWebsiteFeaturedLines extends OrgAction
{
    use WithWebAuthorisation;
    use WithWebsiteFeaturedLineScope;

    private Website $website;

    public function handle(Website $website, $prefix = null): LengthAwarePaginator
    {
        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(fn ($query) => $query->whereStartWith('product_categories.code', $value)->orWhereAnyWordStartWith('product_categories.name', $value));
        });

        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        return QueryBuilder::for(WebsiteFeaturedLine::class)
            ->join('product_categories', 'product_categories.id', '=', 'website_featured_lines.product_category_id')
            ->leftJoin('webpages', fn ($join) => $join->on('webpages.model_id', '=', 'product_categories.id')->where('webpages.model_type', 'ProductCategory')->whereNull('webpages.deleted_at'))
            ->leftJoin('users', 'users.id', '=', 'website_featured_lines.changed_by_user_id')
            ->where('website_featured_lines.website_id', $website->id)
            ->select([
                'website_featured_lines.id',
                'website_featured_lines.product_category_id',
                'website_featured_lines.audience',
                'website_featured_lines.reason',
                'website_featured_lines.position',
                'website_featured_lines.is_pinned',
                'website_featured_lines.is_removed',
                'website_featured_lines.until',
                'product_categories.code as family_code',
                'product_categories.name as family_name',
                'webpages.canonical_url as family_url',
                'users.contact_name as changed_by',
            ])
            ->defaultSort('audience')
            ->allowedSorts(['audience', 'position', 'family_code'])
            ->allowedFilters([$globalSearch])
            ->orderByDesc('website_featured_lines.is_pinned')
            ->orderBy('website_featured_lines.is_removed')
            ->orderBy('website_featured_lines.position')
            ->withPaginator($prefix, tableName: request()->route()->getName())
            ->withQueryString();
    }

    public function tableStructure($prefix = null): Closure
    {
        return function (InertiaTable $table) use ($prefix) {
            if ($prefix) {
                $table->name($prefix)->pageName($prefix.'Page');
            }

            $table
                ->withGlobalSearch()
                ->withEmptyState([
                    'title'       => __('No lines chosen yet'),
                    'description' => __('aiku chooses them every night from the trending, seasonal, best-selling and new lines that are in stock.'),
                    'count'       => 0,
                ])
                ->column(key: 'audience', label: __('Homepage'), sortable: true)
                ->column(key: 'family_code', label: __('Code'), sortable: true)
                ->column(key: 'family_name', label: __('Line'))
                ->column(key: 'reason', label: __('Why'))
                ->column(key: 'until', label: __('Until'))
                ->column(key: 'actions', label: '')
                ->defaultSort('audience');
        };
    }

    public function asController(Organisation $organisation, Shop $shop, Website $website, ActionRequest $request): LengthAwarePaginator
    {
        $this->ensureWebsiteFeaturedLineScope($shop, $website);
        $this->website = $website;
        $this->initialisationFromShop($shop, $request);

        return $this->handle($website);
    }

    public function htmlResponse(LengthAwarePaginator $lines, ActionRequest $request): Response
    {
        $routeParameters = $request->route()->originalParameters();
        $modelParameters = ['shop' => $this->shop->id, 'website' => $this->website->id];

        return Inertia::render(
            'Websites/WebsiteFeaturedLines',
            [
                'title'       => __('Homepage lines'),
                'breadcrumbs' => $this->getBreadcrumbs($routeParameters),
                'pageHead'    => [
                    'title' => __('Homepage lines'),
                    'icon'  => ['title' => __('Homepage lines'), 'icon' => 'fal fa-magic'],
                ],
                'homepages'   => collect(WebsiteFeaturedLineAudienceEnum::cases())->map(function (WebsiteFeaturedLineAudienceEnum $audience) {
                    $state = GetWebsiteHomepageBannerState::run($this->website, $audience);

                    return [
                        'audience'        => $audience->value,
                        'label'           => WebsiteFeaturedLineAudienceEnum::labels()[$audience->value],
                        'has_hand_banner' => $state['has_hand_banner'],
                        'last_changed_at' => $state['last_changed_at'],
                        'confirmed_at'    => $state['confirmed_at'],
                        'stale_from'      => $state['stale_from'],
                        'is_stale'        => $state['is_stale'],
                        'automatic_since' => $state['automatic_since'],
                    ];
                })->values(),
                'canEdit'        => $this->canEdit,
                'familyOptions'  => $this->canEdit ? $this->familyOptions() : [],
                'audienceOptions' => collect(WebsiteFeaturedLineAudienceEnum::labels())->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
                'routes'         => [
                    'override' => ['name' => 'grp.models.shop.website.featured_line.override', 'parameters' => $modelParameters],
                    'restore'  => ['name' => 'grp.models.shop.website.featured_line.delete', 'parameters' => $modelParameters],
                    'confirm'  => ['name' => 'grp.models.shop.website.featured_line.confirm', 'parameters' => $modelParameters],
                ],
                'data'           => WebsiteFeaturedLinesResource::collection($lines),
            ]
        )->table($this->tableStructure());
    }

    /**
     * @return array<int, array{value: int, label: string}>
     */
    private function familyOptions(): array
    {
        return ProductCategory::where('shop_id', $this->shop->id)
            ->where('type', ProductCategoryTypeEnum::FAMILY)
            ->where('state', ProductCategoryStateEnum::ACTIVE)
            ->whereHas('webpage')
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->map(fn (ProductCategory $family) => ['value' => $family->id, 'label' => $family->code.' · '.$family->name])
            ->all();
    }

    public function getBreadcrumbs(array $routeParameters): array
    {
        /** @var Website $website */
        $website = request()->route()->parameter('website');

        return array_merge(
            ShowWebsite::make()->getBreadcrumbs($website, 'grp.org.shops.show.web.websites.show', $routeParameters),
            [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'route' => [
                            'name'       => 'grp.org.shops.show.web.featured_lines.index',
                            'parameters' => Arr::only($routeParameters, ['organisation', 'shop', 'website']),
                        ],
                        'label' => __('Homepage lines'),
                    ],
                ],
            ]
        );
    }
}
