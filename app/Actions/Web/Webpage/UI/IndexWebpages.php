<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 01 Feb 2024 14:48:23 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Web\Webpage\UI;

use App\Actions\OrgAction;
use App\Actions\Overview\ShowGroupOverviewHub;
use App\Actions\Traits\Authorisations\WithWebAuthorisation;
use App\Actions\Web\Webpage\Traits\WithWebpageUrlSearch;
use App\Actions\UI\Dashboards\ShowGroupDashboard;
use App\Actions\Web\Webpage\WithWebpageSubNavigation;
use App\Actions\Web\Website\UI\ShowWebsite;
use App\Enums\Web\Webpage\WebpageStateEnum;
use App\Enums\Web\Webpage\WebpageSubTypeEnum;
use App\Enums\Web\Webpage\WebpageTypeEnum;
use App\Enums\Web\Website\WebsiteStateEnum;
use App\Http\Resources\Web\WebpagesResource;
use App\InertiaTable\InertiaTable;
use App\Models\Catalogue\Shop;
use App\Models\Fulfilment\Fulfilment;
use App\Models\SysAdmin\Group;
use App\Models\SysAdmin\Organisation;
use App\Models\Web\Webpage;
use App\Models\Web\Website;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Spatie\QueryBuilder\AllowedFilter;

class IndexWebpages extends OrgAction
{
    use WithWebAuthorisation;
    use WithWebpageUrlSearch;
    use WithWebpageSubNavigation;

    private Group|Organisation|Website|Fulfilment|Webpage $parent;

    private mixed $bucket;
    private string $stateFilter = 'all';
    private Webpage|null $excludeWebpage = null;

    /**
     * Whether the options this returns are offered as the destination of a link from another
     * webpage, which a sub type kept out of the index must never be. A redirect option is where a
     * closed page sends its visitors instead, not a link another page carries, so that entry point
     * turns this off and keeps offering every webpage.
     */
    private bool $offeredAsLinkTarget = true;


    public function inGroup(ActionRequest $request): LengthAwarePaginator
    {
        $this->bucket = 'all';
        $this->parent = group();
        $this->initialisationFromGroup(group(), $request);

        return $this->handle($this->parent);
    }

    public function inOrganisation(Organisation $organisation, ActionRequest $request): LengthAwarePaginator
    {
        $this->parent = $organisation;
        $this->initialisation($organisation, $request);


        return $this->handle($this->parent);
    }


    /** @noinspection PhpUnusedParameterInspection */
    public function inShop(Organisation $organisation, Shop $shop, ActionRequest $request): LengthAwarePaginator
    {
        $this->bucket = 'all';
        $this->parent = $shop->website;
        $this->initialisationFromShop($shop, $request);


        return $this->handle($this->parent);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inFulfilment(Organisation $organisation, Fulfilment $fulfilment, Website $website, ActionRequest $request): LengthAwarePaginator
    {
        $this->bucket = 'all';
        $this->parent = $website;
        $this->initialisationFromFulfilment($fulfilment, $request);


        return $this->handle($this->parent);
    }

    public function asController(Organisation $organisation, Shop $shop, Website $website, ActionRequest $request): LengthAwarePaginator
    {
        $this->bucket = 'all';
        $this->parent = $website;
        $this->initialisationFromShop($website->shop, $request);


        return $this->handle(parent: $this->parent, bucket: $this->bucket);
    }

    public function asRedirectOption(Organisation $organisation, Shop $shop, Website $website, Webpage $webpage, ActionRequest $request): LengthAwarePaginator
    {
        $this->bucket = 'all';
        $this->parent = $website;
        $this->excludeWebpage = $webpage;
        $this->offeredAsLinkTarget = false;
        $this->stateFilter = WebsiteStateEnum::LIVE->value;
        $this->initialisationFromShop($website->shop, $request);

        return $this->handle(parent: $this->parent, bucket: $this->bucket);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function catalogue(Organisation $organisation, Shop $shop, Website $website, ActionRequest $request): LengthAwarePaginator
    {
        $this->bucket = 'catalogue';
        $this->parent = $website;
        $this->initialisationFromShop($website->shop, $request);


        return $this->handle(parent: $this->parent, bucket: $this->bucket);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function content(Organisation $organisation, Shop $shop, Website $website, ActionRequest $request): LengthAwarePaginator
    {
        $this->bucket = 'content';
        $this->parent = $website;
        $this->initialisationFromShop($shop, $request);


        return $this->handle(parent: $this->parent, bucket: $this->bucket);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function contentInFulfilment(Organisation $organisation, Fulfilment $fulfilment, Website $website, ActionRequest $request): LengthAwarePaginator
    {
        $this->bucket = 'content';
        $this->parent = $website;
        $this->initialisationFromFulfilment($fulfilment, $request);


        return $this->handle(parent: $this->parent, bucket: $this->bucket);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function system(Organisation $organisation, Shop $shop, Website $website, ActionRequest $request): LengthAwarePaginator
    {
        $this->bucket = 'system';
        $this->parent = $website;
        $this->initialisationFromShop($shop, $request);


        return $this->handle(parent: $this->parent, bucket: $this->bucket);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function systemInFulfilment(Organisation $organisation, Fulfilment $fulfilment, Website $website, ActionRequest $request): LengthAwarePaginator
    {
        $this->bucket = 'system';
        $this->parent = $website;
        $this->initialisationFromFulfilment($fulfilment, $request);


        return $this->handle(parent: $this->parent, bucket: $this->bucket);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function info(Organisation $organisation, Shop $shop, Website $website, ActionRequest $request): LengthAwarePaginator
    {
        $this->bucket = 'info';
        $this->parent = $website;
        $this->initialisationFromShop($website->shop, $request);


        return $this->handle(parent: $this->parent, bucket: $this->bucket);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function infoInFulfilment(Organisation $organisation, Fulfilment $fulfilment, Website $website, ActionRequest $request): LengthAwarePaginator
    {
        $this->bucket = 'info';
        $this->parent = $website;
        $this->initialisationFromFulfilment($fulfilment, $request);


        return $this->handle(parent: $this->parent, bucket: $this->bucket);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function blog(Organisation $organisation, Shop $shop, Website $website, ActionRequest $request): LengthAwarePaginator
    {
        $this->bucket = 'blog';
        $this->parent = $website;
        $this->initialisationFromShop($website->shop, $request);


        return $this->handle(parent: $this->parent, bucket: $this->bucket);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function adsTesting(Organisation $organisation, Shop $shop, Website $website, ActionRequest $request): LengthAwarePaginator
    {
        $this->bucket = 'ads_testing';
        $this->parent = $website;
        $this->offeredAsLinkTarget = false;
        $this->initialisationFromShop($website->shop, $request);


        return $this->handle(parent: $this->parent, bucket: $this->bucket);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function operations(Organisation $organisation, Shop $shop, Website $website, ActionRequest $request): LengthAwarePaginator
    {
        $this->bucket = 'operations';
        $this->parent = $website;
        $this->initialisationFromShop($website->shop, $request);


        return $this->handle(parent: $this->parent, bucket: $this->bucket);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function operationsInFulfilment(Organisation $organisation, Fulfilment $fulfilment, Website $website, ActionRequest $request): LengthAwarePaginator
    {
        $this->bucket = 'operations';
        $this->parent = $website;
        $this->initialisationFromFulfilment($fulfilment, $request);


        return $this->handle(parent: $this->parent, bucket: $this->bucket);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inWebpage(Organisation $organisation, Shop $shop, Website $website, Webpage $webpage, ActionRequest $request): LengthAwarePaginator
    {
        $this->bucket = '';
        $this->parent = $webpage;
        $this->initialisationFromShop($shop, $request);

        return $this->handle(parent: $webpage);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inWebpageInFulfilment(Organisation $organisation, Fulfilment $fulfilment, Website $website, Webpage $webpage, ActionRequest $request): LengthAwarePaginator
    {
        $this->bucket = '';
        $this->parent = $webpage;
        $this->initialisationFromFulfilment($fulfilment, $request);

        return $this->handle(parent: $webpage);
    }


    protected function getElementGroups(Organisation|Website|Webpage $parent): array
    {
        return [
            'state' => [
                'label'    => __('State'),
                'elements' => array_merge_recursive(
                    WebpageStateEnum::labels(),
                    WebpageStateEnum::count($parent)
                ),

                'engine' => function ($query, $elements) {
                    $query->whereIn('webpages.state', $elements);
                }

            ],

        ];
    }

    protected function getSubTypeElementGroups(Organisation|Website|Webpage $parent): array
    {
        return [
            'type' => [
                'label'    => __('Webpage Type'),
                'elements' => array_merge_recursive(
                    WebpageSubTypeEnum::catalogueLabels(),
                    WebpageSubTypeEnum::catalogueCount()
                ),
                'engine' => function ($query, $elements) {
                    $query->where(function ($q) use ($elements) {
                        if (count($elements) != count(WebpageSubTypeEnum::catalogueLabels())) {
                            $q->whereIn('webpages.sub_type', $elements)
                                ->where('webpages.type', WebpageTypeEnum::CATALOGUE);
                        }
                    });
                }

            ],

        ];
    }


    public function handle(Group|Organisation|Website|Webpage $parent, $prefix = null, $bucket = null): LengthAwarePaginator
    {
        if ($bucket) {
            $this->bucket = $bucket;
        }

        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(function ($query) use ($value) {
                $value = strip_tags($value);
                $query->whereAnyWordStartWith('webpages.code', $value)
                    ->orWhereAnyWordStartWith('webpages.url', $value);
                $this->orWhereCanonicalUrlEndsWithSearchedPath($query, $value);
            });
        });

        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        $queryBuilder = QueryBuilder::for(Webpage::class);

        if (!($parent instanceof Group)) {
            foreach ($this->getElementGroups($parent) as $key => $elementGroup) {
                $queryBuilder->whereElementGroup(
                    key: $key,
                    allowedElements: array_keys($elementGroup['elements']),
                    engine: $elementGroup['engine'],
                    prefix: $prefix
                );
            }

            if (in_array($bucket, ['all', 'catalogue'])) {
                foreach ($this->getSubTypeElementGroups($parent) as $key => $elementGroup) {
                    $queryBuilder->whereAdditionalElementGroup(
                        key: $key,
                        allowedElements: array_keys($elementGroup['elements']),
                        engine: $elementGroup['engine'],
                        prefix: $prefix
                    );
                }
            }
        }


        if ($parent instanceof Organisation) {
            $queryBuilder->where('webpages.organisation_id', $parent->id);
        } elseif ($parent instanceof Webpage) {
            $queryBuilder->where('webpages.parent_id', $parent->id);
        } elseif ($parent instanceof Group) {
            $queryBuilder->where('webpages.group_id', $parent->id);
        } else {
            $queryBuilder->where('webpages.website_id', $parent->id);
        }

        if ($bucket == 'catalogue') {
            $queryBuilder->where('webpages.type', WebpageTypeEnum::CATALOGUE);
        } elseif ($bucket == 'content') {
            $queryBuilder->where('webpages.type', WebpageTypeEnum::CONTENT);
        } elseif ($bucket == 'blog') {
            $queryBuilder->where('webpages.type', WebpageTypeEnum::BLOG);
        } elseif ($bucket == 'storefront') {
            $queryBuilder->where('webpages.type', WebpageTypeEnum::STOREFRONT);
        } elseif ($bucket == 'system') {
            $queryBuilder->where('webpages.type', WebpageTypeEnum::SYSTEM_PAGE);
        } elseif ($bucket == 'ads_testing') {
            $queryBuilder->where('webpages.sub_type', WebpageSubTypeEnum::ADS_TESTING);
        } else {
            $queryBuilder->whereNot('webpages.type', WebpageTypeEnum::BLOG);
        }

        if ($this->stateFilter !== 'all') {
            $queryBuilder
                ->where('webpages.state', $this->stateFilter);
        }

        if ($this->excludeWebpage) {
            $queryBuilder
                ->whereNot('webpages.id', $this->excludeWebpage->id);
        }

        $isOptionsRequest = (isset(request()->query()['json']) && request()->query()['json'] === 'true')
            || (function_exists('request') && request() && request()->expectsJson());

        if ($isOptionsRequest) {
            if ($this->offeredAsLinkTarget) {
                $queryBuilder->whereNotIn('webpages.sub_type', WebpageSubTypeEnum::hiddenFromSearchEnginesValues());
            }

            $queryBuilder->orderByRaw(
                "CASE
            WHEN webpages.sub_type = 'storefront' THEN 1
            WHEN webpages.sub_type = 'department' THEN 2
            WHEN webpages.sub_type = 'sub_department' THEN 3
            WHEN webpages.sub_type = 'family' THEN 4
            WHEN webpages.sub_type = 'catalogue' THEN 5
            WHEN webpages.sub_type = 'product' THEN 6
            ELSE 7
            END, webpages.sub_type ASC"
            );
        }

        $queryBuilder->leftJoin('organisations', 'webpages.organisation_id', '=', 'organisations.id');
        $queryBuilder->leftJoin('shops', 'webpages.shop_id', '=', 'shops.id');
        $queryBuilder->leftJoin('websites', 'webpages.website_id', '=', 'websites.id');

        return $queryBuilder
            ->defaultSort('webpages.level')
            ->select([
                'webpages.code',
                'webpages.id',
                'webpages.type',
                'webpages.slug',
                'webpages.level',
                'webpages.state',
                'webpages.title',
                'webpages.sub_type',
                'webpages.url',
                'webpages.canonical_url',
                'organisations.slug as organisation_slug',
                'shops.slug as shop_slug',
                'shops.name as shop_name',
                'organisations.name as organisation_name',
                'websites.domain as website_url',
                'websites.slug as website_slug'
            ])
            ->allowedSorts(['code', 'type', 'level', 'url', 'state', 'title'])
            ->allowedFilters([$globalSearch])
            ->withPaginator($prefix, tableName: request()->route()->getName())
            ->withQueryString();
    }

    public function tableStructure(Group|Organisation|Website|Webpage $parent, ?array $modelOperations = null, $prefix = null, string $bucket = ''): Closure
    {
        return function (InertiaTable $table) use ($parent, $modelOperations, $prefix, $bucket) {
            if ($prefix) {
                $table
                    ->name($prefix)
                    ->pageName($prefix.'Page');
            }

            if (!($parent instanceof Group)) {
                foreach ($this->getElementGroups($parent) as $key => $elementGroup) {
                    $table->elementGroup(
                        key: $key,
                        label: $elementGroup['label'],
                        elements: $elementGroup['elements']
                    );
                }

                if (in_array($bucket, ['all', 'catalogue'])) {
                    foreach ($this->getSubTypeElementGroups($parent) as $key => $elementGroup) {
                        $table->additionalElementGroup(
                            key: $key,
                            label: $elementGroup['label'],
                            elements: $elementGroup['elements']
                        );
                    }
                }
            }


            $table
                ->withGlobalSearch()
                ->withModelOperations($modelOperations)
                ->withEmptyState(
                    match (class_basename($parent)) {
                        'Organisation' => [
                            'title'       => __("No webpages found"),
                            'description' => $parent->webStats->number_websites == 0 ? __('Nor any website exist 🤭') : null,
                            'count'       => $parent->webStats->number_webpages,

                        ],
                        'Website', 'Group' => [
                            'title' => __("No webpages found"),
                            'count' => $parent->webStats->number_webpages,
                        ],
                        default => null
                    }
                )
                ->column(key: 'level', label: '', icon: 'fal fa-sort-amount-down-alt', tooltip: __('Level'), canBeHidden: false, sortable: true, type: 'icon');

            $table->column(key: 'state', label: ['fal', 'fa-yin-yang'], tooltip: __('State'), sortable: true, type: 'icon');
            if ($bucket == 'all') {
                $table->column(key: 'type', label: '', icon: 'fal fa-shapes', tooltip: __('Type'), canBeHidden: false, type: 'icon');
            }
            $table->column(key: 'code', label: __('Code'), canBeHidden: false, sortable: true, searchable: true)
                ->column(key: 'title', label: __('Title'), canBeHidden: false, sortable: true, searchable: true)
                ->column(key: 'url', label: __('Url'), canBeHidden: false, sortable: true, searchable: true);
            if ($parent instanceof Group) {
                $table->column(key: 'organisation_name', label: __('Organisation'), canBeHidden: false, sortable: true, searchable: true)
                    ->column(key: 'shop_name', label: __('Shop'), canBeHidden: false, sortable: true, searchable: true);
            }
            $table->defaultSort('level');
        };
    }

    public function jsonResponse(LengthAwarePaginator $webpages): AnonymousResourceCollection
    {
        return WebpagesResource::collection($webpages);
    }

    public function htmlResponse(LengthAwarePaginator $webpages, ActionRequest $request): Response
    {
        $routeName = $request->route()->getName();

        $routeCreate = null;
        if (str_starts_with($routeName, 'grp.org.fulfilments.')) {
            $routeCreate = 'grp.org.fulfilments.show.web.webpages.create';
        } elseif (str_starts_with($routeName, 'grp.org.shops.show.web.')) {
            $routeCreate = 'grp.org.shops.show.web.webpages.create';
        }

        $subNavigation = [];
        $website = null;

        if ($this->parent instanceof Website) {
            $website = $this->parent;
            $subNavigation = $this->getWebpageNavigation($this->parent);
        } elseif ($this->parent instanceof Webpage) {
            $website = $this->parent->website;
        }

        $allowBulkOffline = $this->canEdit && ($this->parent instanceof Website || $this->parent instanceof Webpage);

        $actions = [];

        if ($routeCreate && $this->canEdit) {
            $actions[] = [
                'type'  => 'button',
                'style' => 'create',
                'label' => __('Webpage'),
                'route' => [
                    'name'       => $routeCreate,
                    'parameters' => array_values($request->route()->originalParameters())
                ],
            ];
        }

        if ($allowBulkOffline) {
            $actions[] = [
                'key'   => 'bulk-offline',
                'type'  => 'button',
                'style' => 'create',
                'label' => __('Bulk Offline'),
            ];
        }

        return Inertia::render(
            'Org/Web/Webpages',
            [
                'breadcrumbs' => $this->getBreadcrumbs(
                    $routeName,
                    $request->route()->originalParameters()
                ),
                'title'       => __('Webpages'),
                'pageHead'    => [
                    'model'         => __('Webpages'),
                    'title'         => match ($this->bucket) {
                        'ads_testing' => __('Ads Testing'),
                        default       => ucfirst($this->bucket),
                    },
                    'color'         => match($this->bucket) {
                        'content'     =>  '#b45309',
                        'system'      => '#90b400',
                        'ads_testing' => '#db2777',
                        default       => null,
                    },
                    'icon'          => [
                        'icon'  => ['fal', 'fa-browser'],
                        'title' => __('Webpage')
                    ],
                    'subNavigation' => $subNavigation,
                    'actions'       => $actions,
                ],
                'data'        => WebpagesResource::collection($webpages),
                'routes_list'                  => [
                    'bulk_offline'        => [
                        'method'     => 'patch',
                        'name'       => 'grp.models.webpage.set_offline_bulk',
                        'parameters' => [
                            'website'   => $website?->id
                        ]
                    ],
                    'fetch_live_webpages' => [
                        'method'     => 'post',
                        'name'       => 'grp.json.active_webpages.with_exclusion.index',
                        'parameters' => [
                            'shop' => $this->shop->slug,
                        ]
                    ],
                ],
            ]
        )->table($this->tableStructure(parent: $this->parent, bucket: $this->bucket));
    }

    public function getBreadcrumbs(string $routeName, array $routeParameters, ?string $suffix = null): array
    {
        $headCrumb = function (array $routeParameters, ?string $suffix) {
            return [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'route' => $routeParameters,
                        'label' => __('Webpages'),
                        'icon'  => 'fal fa-bars'
                    ],
                    'suffix' => $suffix
                ],
            ];
        };

        switch ($routeName) {
            case 'grp.web.webpages.index':
                return array_merge(
                    ShowGroupDashboard::make()->getBreadcrumbs(),
                    $headCrumb(
                        [
                            'name' => 'grp.web.webpages.index',
                            null
                        ],
                        $suffix
                    ),
                );

            case 'grp.org.shops.show.web.webpages.index':
                /** @var Website $website */
                $website = request()->route()->parameter('website');

                return array_merge(
                    ShowWebsite::make()->getBreadcrumbs(
                        $website,
                        'grp.org.shops.show.web.websites.show',
                        $routeParameters
                    ),
                    $headCrumb(
                        [
                            'name'       => 'grp.org.shops.show.web.webpages.index',
                            'parameters' => $routeParameters
                        ],
                        $suffix
                    )
                );
            case 'grp.org.shops.show.web.webpages.index.type.catalogue':
                /** @var Website $website */
                $website = request()->route()->parameter('website');

                return array_merge(
                    ShowWebsite::make()->getBreadcrumbs(
                        $website,
                        'grp.org.shops.show.web.websites.show',
                        $routeParameters
                    ),
                    $headCrumb(
                        [
                            'name'       => 'grp.org.shops.show.web.webpages.index.type.catalogue',
                            'parameters' => $routeParameters
                        ],
                        trim('('.__('Shop').') '.$suffix)
                    )
                );
            case 'grp.org.shops.show.web.webpages.index.type.system':
                /** @var Website $website */
                $website = request()->route()->parameter('website');

                return array_merge(
                    ShowWebsite::make()->getBreadcrumbs(
                        $website,
                        'grp.org.shops.show.web.websites.show',
                        $routeParameters
                    ),
                    $headCrumb(
                        [
                            'name'       => 'grp.org.shops.show.web.webpages.index.type.system',
                            'parameters' => $routeParameters
                        ],
                        trim('('.__('System').') '.$suffix)
                    )
                );
            case 'grp.org.shops.show.web.webpages.index.type.content':
                /** @var Website $website */
                $website = request()->route()->parameter('website');

                return array_merge(
                    ShowWebsite::make()->getBreadcrumbs(
                        $website,
                        'grp.org.shops.show.web.websites.show',
                        $routeParameters
                    ),
                    $headCrumb(
                        [
                            'name'       => 'grp.org.shops.show.web.webpages.index.type.content',
                            'parameters' => $routeParameters
                        ],
                        trim('('.__('Content').') '.$suffix)
                    )
                );
            case 'grp.org.shops.show.web.webpages.index.sub_type.ads_testing':
                /** @var Website $website */
                $website = request()->route()->parameter('website');

                return array_merge(
                    ShowWebsite::make()->getBreadcrumbs(
                        $website,
                        'grp.org.shops.show.web.websites.show',
                        $routeParameters
                    ),
                    $headCrumb(
                        [
                            'name'       => 'grp.org.shops.show.web.webpages.index.sub_type.ads_testing',
                            'parameters' => $routeParameters
                        ],
                        trim('('.__('Ads Testing').') '.$suffix)
                    )
                );
            case 'grp.org.shops.show.web.webpages.index.type.info':
                /** @var Website $website */
                $website = request()->route()->parameter('website');

                return array_merge(
                    ShowWebsite::make()->getBreadcrumbs(
                        $website,
                        'grp.org.shops.show.web.websites.show',
                        $routeParameters
                    ),
                    $headCrumb(
                        [
                            'name'       => 'grp.org.shops.show.web.webpages.index.type.info',
                            'parameters' => $routeParameters
                        ],
                        trim('('.__('Info').') '.$suffix)
                    )
                );
            case 'grp.org.shops.show.web.webpages.index.type.operations':
                /** @var Website $website */
                $website = request()->route()->parameter('website');

                return array_merge(
                    ShowWebsite::make()->getBreadcrumbs(
                        $website,
                        'grp.org.shops.show.web.websites.show',
                        $routeParameters
                    ),
                    $headCrumb(
                        [
                            'name'       => 'grp.org.shops.show.web.webpages.index.type.operations',
                            'parameters' => $routeParameters
                        ],
                        trim('('.__('Operations').') '.$suffix)
                    )
                );
            case 'grp.org.shops.show.web.webpages.index.type.blog':
                /** @var Website $website */
                $website = request()->route()->parameter('website');

                return array_merge(
                    ShowWebsite::make()->getBreadcrumbs(
                        $website,
                        'grp.org.shops.show.web.websites.show',
                        $routeParameters
                    ),
                    $headCrumb(
                        [
                            'name'       => 'grp.org.shops.show.web.webpages.index.type.blog',
                            'parameters' => $routeParameters
                        ],
                        trim('('.__('Blog').') '.$suffix)
                    )
                );
            case 'grp.org.shops.show.web.webpages.index.type.small-print':
                /** @var Website $website */
                $website = request()->route()->parameter('website');

                return array_merge(
                    ShowWebsite::make()->getBreadcrumbs(
                        $website,
                        'grp.org.shops.show.web.websites.show',
                        $routeParameters
                    ),
                    $headCrumb(
                        [
                            'name'       => 'grp.org.shops.show.web.webpages.index.type.small-print',
                            'parameters' => $routeParameters
                        ],
                        trim('('.__('Small Print').') '.$suffix)
                    )
                );
            case 'grp.org.shops.show.web.webpages.index.type.checkout':
                /** @var Website $website */
                $website = request()->route()->parameter('website');

                return array_merge(
                    ShowWebsite::make()->getBreadcrumbs(
                        $website,
                        'grp.org.shops.show.web.websites.show',
                        $routeParameters
                    ),
                    $headCrumb(
                        [
                            'name'       => 'grp.org.shops.show.web.webpages.index.type.checkout',
                            'parameters' => $routeParameters
                        ],
                        trim('('.__('Checkout').') '.$suffix)
                    )
                );
            case 'grp.overview.web.webpages.index':
                return array_merge(
                    ShowGroupOverviewHub::make()->getBreadcrumbs(),
                    $headCrumb(
                        [
                            'name'       => $routeName,
                            'parameters' => $routeParameters
                        ],
                        $suffix
                    )
                );
            case 'grp.org.fulfilments.show.web.webpages.index':
            case 'grp.org.fulfilments.show.web.webpages.index.type.content':
            case 'grp.org.fulfilments.show.web.webpages.index.type.system':
            case 'grp.org.fulfilments.show.web.webpages.index.type.info':
            case 'grp.org.fulfilments.show.web.webpages.index.type.operations':
                /** @var Website $website */
                $website = request()->route()->parameter('website');

                return array_merge(
                    ShowWebsite::make()->getBreadcrumbs(
                        $website,
                        'grp.org.fulfilments.show.web.websites.show',
                        $routeParameters
                    ),
                    $headCrumb(
                        [
                            'name'       => 'grp.org.fulfilments.show.web.webpages.index',
                            'parameters' => $routeParameters
                        ],
                        $suffix
                    )
                );

            default:
                return [];
        }
    }
}
