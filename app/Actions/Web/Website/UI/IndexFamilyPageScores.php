<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 23 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Web\Website\UI;

use App\Actions\Catalogue\ProductCategory\SaveShopFamilyPageScores;
use App\Actions\Catalogue\ProductCategory\UI\GetFamilyPageScore;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithWebAuthorisation;
use App\Actions\Web\WebpageAbTest\WithWebpageAbTestScope;
use App\Enums\UI\Catalogue\FamilyTabsEnum;
use App\InertiaTable\InertiaTable;
use App\Models\Catalogue\Shop;
use App\Models\SysAdmin\Organisation;
use App\Models\Web\FamilyPageScore;
use App\Models\Web\FamilyPageScoreMonth;
use App\Models\Web\Website;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Spatie\QueryBuilder\AllowedFilter;

/**
 * The webmaster's work list (HELP-5389): the saved page score of the live page of every active
 * family of the shop, bestsellers first, with the webmaster's own checks that still fail, how the shop stands
 * this month and the figures saved at each month end.
 */
class IndexFamilyPageScores extends OrgAction
{
    use WithWebAuthorisation;
    use WithWebpageAbTestScope;

    public function handle(Shop $shop, ?string $prefix = null): LengthAwarePaginator
    {
        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        $queryBuilder = QueryBuilder::for(FamilyPageScore::class)
            ->where('family_page_scores.shop_id', $shop->id)
            ->where('family_page_scores.is_active', true)
            ->join('product_categories', 'product_categories.id', '=', 'family_page_scores.product_category_id');

        foreach ($this->getElementGroups($shop) as $key => $elementGroup) {
            $queryBuilder->whereElementGroup(
                key: $key,
                allowedElements: array_keys($elementGroup['elements']),
                engine: $elementGroup['engine'],
                prefix: $prefix
            );
        }

        $labels = GetFamilyPageScore::webmasterCheckLabels();

        return $queryBuilder
            ->select(['family_page_scores.score', 'family_page_scores.webmaster_score', 'family_page_scores.failed_checks', 'family_page_scores.sales_1y', 'product_categories.code', 'product_categories.name', 'product_categories.slug'])
            ->defaultSort('-sales_1y')
            ->allowedSorts(['code', 'name', 'sales_1y', 'webmaster_score', 'score'])
            ->allowedFilters([
                AllowedFilter::callback('global', function ($query, $value) {
                    $query->where(function ($query) use ($value) {
                        $query->whereAnyWordStartWith('product_categories.name', $value)
                            ->orWhereStartWith('product_categories.code', $value);
                    });
                }),
            ])
            ->withPaginator($prefix, tableName: request()->route()?->getName())
            ->withQueryString()
            ->through(fn (FamilyPageScore $pageScore) => [
                'code'            => $pageScore->getAttribute('code'),
                'name'            => $pageScore->getAttribute('name'),
                'sales_1y'        => (float)$pageScore->sales_1y,
                'webmaster_score' => $pageScore->webmaster_score,
                'score'           => $pageScore->score,
                'failed_checks'   => array_values(Arr::only($labels, $pageScore->failed_checks)),
                'other_failed'    => count(array_diff($pageScore->failed_checks, array_keys($labels))),
                'family_route'    => [
                    'name'       => 'grp.org.shops.show.catalogue.families.show',
                    'parameters' => ['organisation' => $shop->organisation->slug, 'shop' => $shop->slug, 'family' => $pageScore->getAttribute('slug'), 'tab' => FamilyTabsEnum::EDIT_PAGE->value],
                ],
            ]);
    }

    /**
     * @return array<string, array{label: string, elements: array<string, array{0: string, 1: int}>, engine: Closure}>
     */
    protected function getElementGroups(Shop $shop): array
    {
        $pageScores = FamilyPageScore::where('shop_id', $shop->id)->where('is_active', true)->get(['failed_checks']);

        return [
            'check' => [
                'label'    => __('Failing check'),
                'elements' => collect(GetFamilyPageScore::webmasterCheckLabels())
                    ->map(fn (string $label, string $check) => [$label, $pageScores->filter(fn (FamilyPageScore $pageScore) => in_array($check, $pageScore->failed_checks, true))->count()])
                    ->all(),
                'engine'   => function ($query, $elements) {
                    $query->where(function ($query) use ($elements) {
                        foreach ($elements as $check) {
                            $query->orWhereJsonContains('family_page_scores.failed_checks', $check);
                        }
                    });
                },
            ],
        ];
    }

    public function tableStructure(Shop $shop, ?string $prefix = null): Closure
    {
        return function (InertiaTable $table) use ($shop, $prefix) {
            if ($prefix) {
                $table->name($prefix)->pageName($prefix.'Page');
            }

            foreach ($this->getElementGroups($shop) as $key => $elementGroup) {
                $table->elementGroup(key: $key, label: $elementGroup['label'], elements: $elementGroup['elements']);
            }

            $table
                ->withGlobalSearch()
                ->withEmptyState([
                    'title'       => __('No page scores yet'),
                    'description' => __('The scores of the family pages are saved every night and after each site audit.'),
                    'count'       => FamilyPageScore::where('shop_id', $shop->id)->where('is_active', true)->count(),
                ])
                ->column(key: 'code', label: __('Code'), sortable: true)
                ->column(key: 'name', label: __('Name'), sortable: true)
                ->column(key: 'sales_1y', label: __('Sales 1Y'), tooltip: __('Sales of the family in the last 12 months'), sortable: true, align: 'right')
                ->column(key: 'webmaster_score', label: __('Webmaster score'), tooltip: __('Share of the checks a webmaster fixes without anybody else that pass'), sortable: true)
                ->column(key: 'score', label: __('Page score'), tooltip: __('Share of all the checks of the page that pass'), sortable: true, align: 'right')
                ->column(key: 'failed_checks', label: __('Still to fix'))
                ->defaultSort('-sales_1y');
        };
    }

    /**
     * How the shop stands now, with what its webmaster brought to 100 so far this month, and every
     * month already sealed, newest first.
     *
     * @return array{current: array<string, mixed>, months: Collection<int, array<string, mixed>>}
     */
    public function monthFigures(Shop $shop): array
    {
        $figures = fn (array|FamilyPageScoreMonth $month) => [
            'pages'             => $month['pages'],
            'pages_at_100'      => $month['pages_at_100'],
            'percentage'        => $month['pages'] ? round($month['pages_at_100'] * 100 / $month['pages'], 1) : null,
            'pages_reached_100' => $month['pages_reached_100'],
            'reached_pages'     => $month['reached_pages'],
        ];

        return [
            'current' => ['month' => now()->startOfMonth()->toDateString(), ...$figures(SaveShopFamilyPageScores::make()->figures($shop, now()))],
            'months'  => FamilyPageScoreMonth::where('shop_id', $shop->id)->whereNotNull('closed_at')->orderByDesc('month')->get()
                ->map(fn (FamilyPageScoreMonth $month) => ['month' => $month->month->toDateString(), ...$figures($month)]),
        ];
    }

    public function asController(Organisation $organisation, Shop $shop, Website $website, ActionRequest $request): LengthAwarePaginator
    {
        $this->ensureWebpageAbTestScope($shop, $website);
        $this->initialisationFromShop($shop, $request);

        return $this->handle($shop);
    }

    public function htmlResponse(LengthAwarePaginator $rows, ActionRequest $request): Response
    {
        $routeParameters = $request->route()->originalParameters();

        return Inertia::render('Websites/FamilyPageScores', [
            'title'       => __('Page scores'),
            'breadcrumbs' => $this->getBreadcrumbs($routeParameters),
            'pageHead'    => [
                'title' => __('Page scores'),
                'icon'  => ['title' => __('Page scores'), 'icon' => 'fal fa-tachometer-alt'],
            ],
            'currency'    => $this->shop->currency->code,
            ...$this->monthFigures($this->shop),
            'data'        => $rows,
        ])->table($this->tableStructure($this->shop));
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
                            'name'       => 'grp.org.shops.show.web.page_scores.index',
                            'parameters' => Arr::only($routeParameters, ['organisation', 'shop', 'website']),
                        ],
                        'label' => __('Page scores'),
                    ],
                ],
            ]
        );
    }
}
