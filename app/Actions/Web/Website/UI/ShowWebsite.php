<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 29 May 2023 12:18:51 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\Web\Website\UI;

use Illuminate\Http\Resources\Json\JsonResource;
use App\Actions\Catalogue\Shop\UI\GetShopLanguageReach;
use App\Actions\Dashboard\ShowOrganisationDashboard;
use App\Actions\Helpers\History\UI\IndexHistory;
use App\Actions\OrgAction;
use App\Actions\Search\GetWebsiteSearchAnalytics;
use App\Actions\Traits\Authorisations\WithWebAuthorisation;
use App\Actions\Web\Website\Analytics\TrackWebsiteVisitorActivity;
use App\Actions\Web\Crawl\UI\IndexCrawls;
use App\Actions\Web\ExternalLink\UI\IndexExternalLinks;
use App\Actions\Web\HasWorkshopAction;
use App\Actions\Web\Website\GetCruxReport;
use App\Actions\Web\WebVital\GetWebVitalsReport;
use App\Actions\Web\Website\GetWebsiteWorkshopLayout;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\UI\Web\WebsiteTabsEnum;
use App\Enums\Web\Website\WebsiteStateEnum;
use App\Http\Resources\History\HistoryResource;
use App\Http\Resources\Web\CrawlsResource;
use App\Http\Resources\Web\ExternalLinksResource;
use App\Http\Resources\Web\WebsiteResource;
use App\Models\Catalogue\Shop;
use App\Models\Fulfilment\Fulfilment;
use App\Models\SysAdmin\Organisation;
use App\Models\Web\Website;
use Illuminate\Support\Arr;
use Closure;
use App\InertiaTable\InertiaTable;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowWebsite extends OrgAction
{
    use HasWorkshopAction;
    use WithSearchMerchandising;
    use WithWebAuthorisation;

    private Fulfilment|Shop|Organisation $parent;


    public function asController(Organisation $organisation, Shop $shop, Website $website, ActionRequest $request): Website
    {
        $this->parent = $shop;
        $this->initialisationFromShop($shop, $request)->withTab(WebsiteTabsEnum::values());

        return $website;
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inFulfilment(Organisation $organisation, Fulfilment $fulfilment, Website $website, ActionRequest $request): Website
    {
        $this->parent = $fulfilment;
        $this->initialisationFromFulfilment($fulfilment, $request)->withTab(WebsiteTabsEnum::values());

        return $website;
    }


    public function htmlResponse(Website $website, ActionRequest $request): Response
    {
        $shop               = $website->shop;
        $hasOtherLanguages  = $shop && array_diff($shop->websiteLanguageCodes(), [$shop->language->code]) !== [];
        $showsLanguageReach = $shop?->type === ShopTypeEnum::DROPSHIPPING;
        $stats              = [
            [
                'label'     => __('Departments'),
                'route'     => [
                    'name'       => 'grp.org.shops.show.web.webpages.index.sub_type.department',
                    'parameters' => [
                        'organisation' => $shop->organisation->slug,
                        'shop'         => $shop->slug,
                        'website'      => $website->slug
                    ]
                ],
                'icon'      => 'fal fa-folder-tree',
                "color"     => "#b45309",
                'value'     => $website->webStats->number_webpages_sub_type_department,
                'metaRight' => [
                    'route'   => [
                        'name'       => 'grp.org.shops.show.web.webpages.index.sub_type.department.families_overview',
                        'parameters' => [
                            'organisation' => $shop->organisation->slug,
                            'shop'         => $shop->slug,
                            'website'      => $website->slug
                        ]
                    ],
                    'icon'    => 'fal fa-window-frame',
                    'tooltip' => __('Family overview pages under department'),
                    'count'   => $website->webStats->number_webpages_families_overview
                ]
            ],
            [
                'label' => __('Sub Departments'),
                'route' => [
                    'name'       => 'grp.org.shops.show.web.webpages.index.sub_type.sub_department',
                    'parameters' => [
                        'organisation' => $shop->organisation->slug,
                        'shop'         => $shop->slug,
                        'website'      => $website->slug
                    ]
                ],
                'icon'  => 'fal fa-folder-download',
                "color" => "#f59e0b",
                'value' => $website->webStats->number_webpages_sub_type_sub_department,
            ],
            [
                'label' => __('Families'),
                'route' => [
                    'name'       => 'grp.org.shops.show.web.webpages.index.sub_type.family',
                    'parameters' => [
                        'organisation' => $shop->organisation->slug,
                        'shop'         => $shop->slug,
                        'website'      => $website->slug
                    ]
                ],
                'icon'  => 'fal fa-folder',
                "color" => "#4338ca",
                'value' => $website->webStats->number_webpages_sub_type_family,
            ],
            [
                'label' => __('Products'),
                'route' => [
                    'name'       => 'grp.org.shops.show.web.webpages.index.sub_type.product',
                    'parameters' => [
                        'organisation' => $shop->organisation->slug,
                        'shop'         => $shop->slug,
                        'website'      => $website->slug
                    ]
                ],
                'icon'  => 'fal fa-cube',
                "color" => "#6366f1",
                'value' => $website->webStats->number_webpages_sub_type_product,
            ],
        ];
        $content_blog_stats = [
            [
                'label' => __('Contents'),
                'route' => [
                    'name'       => 'grp.org.shops.show.web.webpages.index.type.content',
                    'parameters' => [
                        'organisation' => $shop->organisation->slug,
                        'shop'         => $shop->slug,
                        'website'      => $website->slug
                    ]
                ],
                'icon'  => 'fal fa-columns',
                "color" => "#b45309",
                'value' => $website->webStats->number_webpages_sub_type_content,
            ],
            [
                'label' => __('Blogs'),
                'route' => [
                    'name'       => 'grp.org.shops.show.web.blogs.index',
                    'parameters' => [
                        'organisation' => $shop->organisation->slug,
                        'shop'         => $shop->slug,
                        'website'      => $website->slug
                    ]
                ],
                'icon'  => 'fal fa-newspaper',
                "color" => "#f59e0b",
                'value' => $website->webStats->number_webpages_sub_type_blog,
            ],
            [
                'label' => __('Ads Testing'),
                'route' => [
                    'name'       => 'grp.org.shops.show.web.webpages.index.sub_type.ads_testing',
                    'parameters' => [
                        'organisation' => $shop->organisation->slug,
                        'shop'         => $shop->slug,
                        'website'      => $website->slug
                    ]
                ],
                'icon'  => 'fal fa-ad',
                "color" => "#db2777",
                'value' => $website->webStats->number_webpages_sub_type_ads_testing,
            ],
        ];
        $liveVisitorsEnabled = (bool) config('iris.analytics.live_visitors');
        $liveVisitors        = [];

        if ($liveVisitorsEnabled) {
            $visitorTracker = TrackWebsiteVisitorActivity::make();

            // The showcase renders the live bubbles, so this page counts as watching the website.
            $visitorTracker->markWatched($website);
            $liveVisitors = $visitorTracker->getActiveVisitors($website, 150);
        }

        $isShopContext  = str_starts_with($request->route()->getName(), 'grp.org.shops.show.web.');
        $analyticsRoute = function (string $suffix) use ($website, $shop, $isShopContext): array {
            $parent = $isShopContext ? $shop->slug : $shop->fulfilment->slug;

            return [
                'name'       => $isShopContext
                    ? "grp.org.shops.show.web.analytics.$suffix"
                    : "grp.org.fulfilments.show.web.analytics.$suffix",
                'parameters' => [$shop->organisation->slug, $parent, $website->slug],
            ];
        };

        $website_stats = [
            [
                'label' => __('Visitors (24h)'),
                'icon'  => 'fal fa-user',
                "color" => "#0ea5e9",
                'value' => $website->webStats->number_visitors_last_24_hours,
                'route' => $analyticsRoute('visitors.index'),
            ],
            [
                'label' => __('Hits (24h)'),
                'icon'  => 'fal fa-chart-line',
                "color" => "#8b5cf6",
                'value' => $website->webStats->number_hits_last_24_hours,
                'route' => $analyticsRoute('web_user_requests.index'),
            ],
        ];

        $routeShowWebpage = 'grp.org.shops.show.web.webpages.show';
        $routeParam       = [
            'organisation' => $shop->organisation->slug,
            'shop'         => $shop->slug,
            'website'      => $website->slug,
            'webpage'      => 'storefront-'.$shop->slug,
        ];

        if ($website->shop->type == ShopTypeEnum::FULFILMENT) {
            $routeShowWebpage = 'grp.org.fulfilments.show.web.webpages.show';
            data_set($routeParam, 'fulfilment', $shop->slug);
            unset($routeParam['shop']);
        }

        $route_storefront = [
            'name'       => $routeShowWebpage,
            'parameters' => $routeParam,
        ];

        $route_landing_page = [];
        if ($website->landingPage) {
            data_set($routeParam, 'webpage', $website->landingPage->slug);
            $route_landing_page = [
                'name'       => $routeShowWebpage,
                'parameters' => $routeParam,
            ];
        }

        $route_login_page       = [];
        if ($website->loginPage) {
            data_set($routeParam, 'webpage', $website->loginPage->slug);
            $route_login_page = [
                'name'          => $routeShowWebpage,
                'parameters'    => $routeParam
            ];
        }

        $route_register_page    = [];
        if ($website->registerPage) {
            data_set($routeParam, 'webpage', $website->registerPage->slug);
            $route_register_page = [
                'name'          => $routeShowWebpage,
                'parameters'    => $routeParam
            ];
        }

        $route_forgot_pass_page = [];
        if ($website->forgotPasswordPage) {
            data_set($routeParam, 'webpage', $website->forgotPasswordPage->slug);
            $route_forgot_pass_page = [
                'name'          => $routeShowWebpage,
                'parameters'    => $routeParam
            ];
        }


        $route_restricted_country = [];
        if (!empty($website->blocked_country_regions)) {
            $route_restricted_country = [
                'name'       => str_replace('websites.show', 'websites.restricted_country', $request->route()->getName()),
                'parameters' => $request->route()->originalParameters(),
            ];
        }

        $response = Inertia::render(
            'Org/Web/Website',
            [
                'title'       => __('Website').' '.$website->name,
                'breadcrumbs' => $this->getBreadcrumbs(
                    $website,
                    $request->route()->getName(),
                    $request->route()->originalParameters()
                ),
                'navigation'  => $this->parent instanceof Organisation ? [
                    'previous' => $this->getPrevious($website, $request),
                    'next'     => $this->getNext($website, $request),
                ] : null,
                'pageHead'    => [
                    'title'     => $website->name,
                    'model'     => __('Website'),
                    'icon'      => [
                        'title' => __('Website'),
                        'icon'  => 'fal fa-globe'
                    ],
                    'iconRight' => $website->state->stateIcon()[$website->state->value],
                    'actions'   =>

                        array_merge(
                            [
                                [
                                    'type'    => 'button',
                                    'style'   => 'tertiary',
                                    'label'   => __('Export'),
                                    'tooltip' => __('Export all pages: Code, URL & meta'),
                                    'icon'    => ['fal', 'fa-file-export'],
                                    'target'  => '_self',
                                    'route'   => [
                                        'name'       => str_replace('websites.show', 'webpages.export', $request->route()->getName()),
                                        'parameters' => array_merge($request->route()->originalParameters(), ['type' => 'xlsx']),
                                    ],
                                ],
                            ],
                            $this->workshopActions($request),
                            [
                                $this->isSupervisor && $website->state == WebsiteStateEnum::IN_PROCESS ? [
                                    'type'  => 'button',
                                    'style' => 'edit',
                                    'label' => __('launch'),
                                    'icon'  => ["fal", "fa-rocket"],
                                    'route' => [
                                        'method'     => 'post',
                                        'name'       => 'grp.models.website.launch',
                                        'parameters' => $website->id
                                    ]
                                ] : [],
                            ]
                        ),


                ],
                'tabs'        => [
                    'current'    => $this->tab,
                    'navigation' => WebsiteTabsEnum::navigationExcept(array_merge(
                        $hasOtherLanguages ? [] : [WebsiteTabsEnum::TRANSLATIONS],
                        $showsLanguageReach ? [] : [WebsiteTabsEnum::LANGUAGES],
                    ))
                ],

                'route_storefront'   => $route_storefront,
                'route_welcome'      => $route_landing_page,
                'route_login'        => $route_login_page,
                'route_register'     => $route_register_page,
                'route_forgot_pass'  => $route_forgot_pass_page,

                'real_user_speed_history' => $this->tab == WebsiteTabsEnum::SHOWCASE->value
                    ? Inertia::defer(fn () => [
                        'crux'     => GetCruxReport::run($website),
                        'visitors' => GetWebVitalsReport::run($website),
                    ], 'real_user_speed_history')
                    : null,

                WebsiteTabsEnum::SHOWCASE->value => $this->tab == WebsiteTabsEnum::SHOWCASE->value ? array_merge(
                    WebsiteResource::make($website)->getArray(),
                    [
                        'layout'   => GetWebsiteWorkshopLayout::run($this->parent, $website)['routeList'],
                        'can_edit' => $this->canEdit,
                    ],
                    [
                        'stats'                => $stats,
                        'content_blog_stats'   => $content_blog_stats,
                        'website_stats'        => $website_stats,
                        'live_visitors'         => $liveVisitors,
                        'live_visitors_enabled' => $liveVisitorsEnabled,
                        'currency_code'        => $website->shop?->currency?->code,
                        'route_live_users'     => $analyticsRoute('live_users'),
                        'route_chat_visitors'  => route('grp.org.shops.show.chat.dashboard-visitors', [
                            $website->organisation->slug,
                            $website->shop->slug,
                        ]),
                        'website_type'         => $website->shop->type,
                        'migrated'             => $website->migrated,
                        'search_insights'      => GetWebsiteSearchAnalytics::run($website),
                        'search_merchandising' => str_starts_with($request->route()->getName(), 'grp.org.shops.show.web.')
                            ? $this->searchMerchandisingProps($website, $request->route()->originalParameters())
                            : null,
                    ],
                    [
                        'pic' => null,// todo this is wrong User::permission("web.{$website->shop_id}.edit")->get()
                    ],
                    [
                        'route_restricted_country' => $route_restricted_country,
                    ],
                )
                    : Inertia::optional(fn () => WebsiteResource::make($website)->getArray()),


                WebsiteTabsEnum::CRAWLS->value => $this->tab == WebsiteTabsEnum::CRAWLS->value ? fn () => CrawlsResource::collection(IndexCrawls::run($website))
                    : Inertia::optional(fn () => CrawlsResource::collection(IndexCrawls::run($website))),

                WebsiteTabsEnum::CHANGELOG->value => $this->tab == WebsiteTabsEnum::CHANGELOG->value ? fn () => HistoryResource::collection(
                    IndexHistory::run($website, prefix: WebsiteTabsEnum::CHANGELOG->value, excludeEventScopeFilter: ['products_published', 'product_published', 'families_overview_published', 'family_published', 'sub_department_published'])
                )
                    : Inertia::optional(fn () => HistoryResource::collection(IndexHistory::run($website, prefix: WebsiteTabsEnum::CHANGELOG->value, excludeEventScopeFilter: ['products_published', 'product_published', 'families_overview_published', 'family_published', 'sub_department_published']))),

                WebsiteTabsEnum::EXTERNAL_LINKS->value => $this->tab == WebsiteTabsEnum::EXTERNAL_LINKS->value ? fn () => ExternalLinksResource::collection(IndexExternalLinks::run($website))
                    : Inertia::optional(fn () => ExternalLinksResource::collection(IndexExternalLinks::run($website))),

                WebsiteTabsEnum::TRANSLATIONS->value => $this->tab == WebsiteTabsEnum::TRANSLATIONS->value ? fn () => JsonResource::collection(IndexWebsiteTextTranslations::run($website, WebsiteTabsEnum::TRANSLATIONS->value))
                    : Inertia::optional(fn () => JsonResource::collection(IndexWebsiteTextTranslations::run($website, WebsiteTabsEnum::TRANSLATIONS->value))),
                WebsiteTabsEnum::LANGUAGES->value => $showsLanguageReach
                    ? ($this->tab == WebsiteTabsEnum::LANGUAGES->value ? fn () => $this->languageRows($shop) : Inertia::optional(fn () => $this->languageRows($shop)))
                    : null,
                'text_translation_route' => ['name' => 'grp.models.website.text_translation.update', 'parameters' => ['website' => $website->id]],

            ]
        )
            ->table(IndexHistory::make()->tableStructure(prefix: WebsiteTabsEnum::CHANGELOG->value))
            ->table(IndexExternalLinks::make()->tableStructure(parent: $website, prefix: WebsiteTabsEnum::EXTERNAL_LINKS->value))
            ->table(IndexCrawls::make()->tableStructure(parent: $website, prefix: WebsiteTabsEnum::CRAWLS->value))
            ->table(IndexWebsiteTextTranslations::make()->tableStructure(WebsiteTabsEnum::TRANSLATIONS->value));

        return $showsLanguageReach ? $response->table($this->languagesTableStructure($shop)) : $response;
    }

    private function languageRows(Shop $shop): JsonResource
    {
        $reach = GetShopLanguageReach::run($shop);
        $rows  = array_map(fn (array $row) => $row + ['currency_code' => $reach['currency_code'], 'channel_languages' => $reach['channel_languages']], $reach['languages']);

        return JsonResource::collection(new LengthAwarePaginator($rows, count($rows), max(1, count($rows))));
    }

    private function languagesTableStructure(Shop $shop): Closure
    {
        return function (InertiaTable $table) use ($shop) {
            $table->name(WebsiteTabsEnum::LANGUAGES->value)
                ->pageName(WebsiteTabsEnum::LANGUAGES->value.'Page')
                ->withEmptyState(['title' => __('No languages yet')])
                ->column(key: 'language', label: __('Language'), canBeHidden: false)
                ->column(key: 'customers', label: __('Customers'), canBeHidden: false, align: 'right')
                ->column(key: 'web_users', label: __('Web users'), canBeHidden: false, align: 'right')
                ->column(key: 'invoices_30d', label: __('Invoices 30d'), canBeHidden: false, align: 'right')
                ->column(key: 'sales_30d', label: __('Sales 30d'), canBeHidden: false, align: 'right')
                ->column(key: 'invoices_12m', label: __('Invoices 12m'), canBeHidden: false, align: 'right')
                ->column(key: 'sales_12m', label: __('Sales 12m'), canBeHidden: false, align: 'right')
                ->column(
                    key: 'stores',
                    label: __('Stores'),
                    tooltip: $shop->customersChooseChannelLanguage() ? __('Connected stores in this language') : __("Connected stores. Store languages are switched off, so all stores count under the shop's language"),
                    canBeHidden: false,
                    align: 'right'
                )
                ->column(key: 'names', label: __('Names'), canBeHidden: false, align: 'right')
                ->column(key: 'descriptions', label: __('Descriptions'), canBeHidden: false, align: 'right')
                ->column(key: 'categories', label: __('Categories'), tooltip: __('Category names translated'), canBeHidden: false, align: 'right')
                ->column(key: 'issues', label: __('Issues'), tooltip: __('Translations that failed, and translations still to clean'), canBeHidden: false, align: 'right');
        };
    }


    public function jsonResponse(Website $website): WebsiteResource
    {
        return new WebsiteResource($website);
    }

    public function getBreadcrumbs(Website $website, string $routeName, array $routeParameters, $suffix = null): array
    {
        $modelRoute = match ($routeName) {
            'grp.org.shops.show.web.websites.show',
            'grp.org.shops.show.web.websites.edit' => [
                'name'       => 'grp.org.shops.show.web.websites.show',
                'parameters' => Arr::only($routeParameters, ['organisation', 'shop', 'website'])
            ],
            'grp.org.fulfilments.show.web.websites.show',
            'grp.org.fulfilments.show.web.websites.edit' => [
                'name'       => 'grp.org.fulfilments.show.web.websites.show',
                'parameters' => Arr::only($routeParameters, ['organisation', 'fulfilment', 'website'])
            ],
            default => null
        };


        return
            array_merge(
                ShowOrganisationDashboard::make()->getBreadcrumbs(Arr::only($routeParameters, 'organisation')),
                [
                    [
                        'type'           => 'modelWithIndex',
                        'modelWithIndex' => [
                            'index' => [
                                'route' => [
                                    'name'       => 'grp.org.websites.index',
                                    'parameters' => Arr::only($routeParameters, 'organisation')
                                ],
                                'label' => __('Websites'),
                                'icon'  => 'fal fa-bars'
                            ],
                            'model' => [
                                'route' => $modelRoute,
                                'label' => $website->domain,
                                'icon'  => 'fal fa-bars'
                            ]


                        ],
                        'suffix'         => $suffix,
                    ]
                ]
            );
    }

    public function getPrevious(Website $website, ActionRequest $request): ?array
    {
        $previous = Website::where('code', '<', $website->code)->orderBy('code', 'desc')->first();

        return $this->getNavigation($previous, $request->route()->getName());
    }

    public function getNext(Website $website, ActionRequest $request): ?array
    {
        $next = Website::where('code', '>', $website->code)->orderBy('code')->first();

        return $this->getNavigation($next, $request->route()->getName());
    }

    private function getNavigation(?Website $website, string $routeName): ?array
    {
        if (!$website) {
            return null;
        }

        return match ($routeName) {
            'grp.org.websites.show' => [
                'label' => $website->name,
                'route' => [
                    'name'       => $routeName,
                    'parameters' => [
                        'organisation' => $website->shop->organisation->slug,
                        'shop'         => $website->shop->slug,
                        'website'      => $website->slug
                    ]
                ]
            ],
        };
    }
}
