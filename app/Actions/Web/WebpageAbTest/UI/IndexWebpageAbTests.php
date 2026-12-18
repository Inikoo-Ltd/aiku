<?php

namespace App\Actions\Web\WebpageAbTest\UI;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithWebAuthorisation;
use App\Actions\Web\WebpageAbTest\WithWebpageAbTestScope;
use App\Actions\Web\Website\UI\ShowWebsite;
use App\Enums\Web\Webpage\WebpageStateEnum;
use App\Enums\Web\Webpage\WebpageSubTypeEnum;
use App\Enums\Web\Webpage\WebpageTypeEnum;
use App\Enums\Web\WebpageAbTest\WebpageAbTestDeviceScopeEnum;
use App\Http\Resources\Web\WebpageAbTestsResource;
use App\InertiaTable\InertiaTable;
use App\Models\Catalogue\Shop;
use App\Models\SysAdmin\Organisation;
use App\Models\Web\Webpage;
use App\Models\Web\WebpageAbTest;
use App\Models\Web\Website;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Spatie\QueryBuilder\AllowedFilter;

class IndexWebpageAbTests extends OrgAction
{
    use WithWebAuthorisation;
    use WithWebpageAbTestScope;

    private Website $website;

    public function handle(Website $website, $prefix = null): LengthAwarePaginator
    {
        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->whereStartWith('webpage_ab_tests.name', $value);
        });

        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        return QueryBuilder::for(WebpageAbTest::class)
            ->leftJoin('webpages', 'webpages.id', 'webpage_ab_tests.webpage_id')
            ->where('webpage_ab_tests.website_id', $website->id)
            ->select([
                'webpage_ab_tests.id',
                'webpage_ab_tests.name',
                'webpage_ab_tests.state',
                'webpage_ab_tests.device_scope',
                'webpage_ab_tests.started_at',
                'webpage_ab_tests.stopped_at',
                'webpage_ab_tests.created_at',
                'webpages.title as webpage_title',
                'webpages.canonical_url as webpage_url',
            ])
            ->selectRaw('(select count(*) from webpage_ab_test_variants v where v.webpage_ab_test_id = webpage_ab_tests.id) as number_variants')
            ->selectRaw('(select count(*) from webpage_ab_test_exposures x where x.webpage_ab_test_id = webpage_ab_tests.id) as number_visitors')
            ->defaultSort('-created_at')
            ->allowedSorts(['name', 'started_at', 'stopped_at', 'created_at'])
            ->allowedFilters([$globalSearch])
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
                    'title'       => __('No A/B tests yet'),
                    'description' => __('Show two versions of a page to logged-out visitors and see which one brings more sign-ups and orders.'),
                    'count'       => 0,
                ])
                ->column(key: 'state', label: __('State'))
                ->column(key: 'name', label: __('Name'), sortable: true)
                ->column(key: 'webpage_title', label: __('Page'))
                ->column(key: 'device_scope', label: __('Devices'))
                ->column(key: 'number_variants', label: __('Versions'), type: 'number')
                ->column(key: 'number_visitors', label: __('Visitors'), type: 'number')
                ->column(key: 'started_at', label: __('Started'), sortable: true, type: 'date')
                ->column(key: 'stopped_at', label: __('Stopped'), sortable: true, type: 'date')
                ->defaultSort('-created_at');
        };
    }

    public function asController(Organisation $organisation, Shop $shop, Website $website, ActionRequest $request): LengthAwarePaginator
    {
        $this->ensureWebpageAbTestScope($shop, $website);
        $this->website = $website;
        $this->initialisationFromShop($shop, $request);

        return $this->handle($website);
    }

    /**
     * @return array<int, array{value: int, label: string}>
     */
    public function testablePages(Website $website): array
    {
        return Webpage::where('website_id', $website->id)
            ->where('state', WebpageStateEnum::LIVE)
            ->whereNotIn('sub_type', [WebpageSubTypeEnum::PRODUCT->value, WebpageSubTypeEnum::ADS_TESTING->value])
            ->orderByRaw('case when id = ? then 0 else 1 end', [$website->storefront_id])
            ->orderBy('type')
            ->orderBy('title')
            ->limit(500)
            ->get(['id', 'title', 'url', 'type'])
            ->map(fn (Webpage $webpage) => [
                'value' => $webpage->id,
                'label' => ($webpage->id === $website->storefront_id ? __('Homepage') : $webpage->title).' (/'.$webpage->url.')',
                'group' => $webpage->type === WebpageTypeEnum::CATALOGUE ? __('Catalogue') : __('Pages'),
            ])
            ->all();
    }

    /**
     * @return array<int, array{value: int, label: string}>
     */
    public function versionPages(Website $website): array
    {
        return Webpage::where('website_id', $website->id)
            ->where('sub_type', WebpageSubTypeEnum::ADS_TESTING)
            ->orderBy('title')
            ->get(['id', 'title', 'url'])
            ->map(fn (Webpage $webpage) => ['value' => $webpage->id, 'label' => $webpage->title.' (/'.$webpage->url.')'])
            ->all();
    }

    public function htmlResponse(LengthAwarePaginator $tests, ActionRequest $request): Response
    {
        $routeParameters = $request->route()->originalParameters();

        return Inertia::render(
            'Websites/WebpageAbTests',
            [
                'title'       => __('A/B tests'),
                'breadcrumbs' => $this->getBreadcrumbs($routeParameters),
                'pageHead'    => [
                    'title' => __('A/B tests'),
                    'icon'  => [
                        'title' => __('A/B tests'),
                        'icon'  => 'fal fa-flask',
                    ],
                ],
                'canEdit'      => $this->canEdit,
                'storeRoute'   => [
                    'name'       => 'grp.models.shop.website.ab_test.store',
                    'parameters' => ['shop' => $this->shop->id, 'website' => $this->website->id],
                ],
                'pageOptions'    => $this->canEdit ? $this->testablePages($this->website) : [],
                'versionOptions' => $this->canEdit ? $this->versionPages($this->website) : [],
                'deviceOptions'  => collect(WebpageAbTestDeviceScopeEnum::labels())->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
                'data'           => WebpageAbTestsResource::collection($tests),
            ]
        )->table($this->tableStructure());
    }

    public function getBreadcrumbs(array $routeParameters, ?string $suffix = null): array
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
                            'name'       => 'grp.org.shops.show.web.ab_tests.index',
                            'parameters' => Arr::only($routeParameters, ['organisation', 'shop', 'website']),
                        ],
                        'label' => __('A/B tests'),
                    ],
                    'suffix' => $suffix,
                ],
            ]
        );
    }
}
