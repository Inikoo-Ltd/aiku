<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 04 Dec 2023 16:25:14 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\CRM\WebUser\UI;

use App\Actions\CRM\Customer\UI\ShowCustomer;
use App\Actions\Fulfilment\FulfilmentCustomer\ShowFulfilmentCustomer;
use App\Actions\Fulfilment\WithFulfilmentCustomerSubNavigation;
use App\Actions\Helpers\History\UI\IndexHistory;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithCRMAuthorisation;
use App\Actions\Web\Website\PruneWebsiteVisitors;
use App\Enums\UI\CRM\WebUserTabsEnum;
use App\Enums\Web\WebsiteVisitor\WebsiteVisitorChannelEnum;
use App\Http\Resources\CRM\WebUserFailedLoginsResource;
use App\Http\Resources\CRM\WebUserLoginsResource;
use App\Http\Resources\CRM\WebUserResource;
use App\Http\Resources\History\HistoryResource;
use App\Models\Catalogue\Shop;
use App\Models\CRM\Customer;
use App\Models\CRM\WebUser;
use App\Models\Fulfilment\Fulfilment;
use App\Models\Fulfilment\FulfilmentCustomer;
use App\Models\SysAdmin\Organisation;
use App\Models\Web\WebsiteVisitor;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowWebUser extends OrgAction
{
    use WithCRMAuthorisation;
    use WithFulfilmentCustomerSubNavigation;


    private FulfilmentCustomer|Customer $parent;

    public function handle(WebUser $webUser): WebUser
    {
        return $webUser;
    }


    public function asController(Organisation $organisation, Shop $shop, Customer $customer, WebUser $webUser, ActionRequest $request): WebUser
    {
        $this->parent = $customer;
        $this->initialisationFromShop($shop, $request)
            ->withTab(WebUserTabsEnum::values());

        return $this->handle($webUser);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inFulfilmentCustomer(Organisation $organisation, Fulfilment $fulfilment, FulfilmentCustomer $fulfilmentCustomer, WebUser $webUser, ActionRequest $request): WebUser
    {
        $this->parent = $fulfilmentCustomer;
        $this->initialisationFromFulfilment($fulfilment, $request)
            ->withTab(WebUserTabsEnum::values());

        return $this->handle($webUser);
    }


    public function htmlResponse(WebUser $webUser, ActionRequest $request): Response
    {
        $model = __('web user');
        $iconRight  = [];
        $subNavigation = [];

        if ($this->parent instanceof  FulfilmentCustomer) {
            $model = $this->parent->customer->name;
            $subNavigation = $this->getFulfilmentCustomerSubNavigation($this->parent, $request);
            $iconRight = [
                'icon' => 'fal fa-terminal',
            ];
        }


        return Inertia::render(
            'Org/Shop/CRM/WebUser',
            [
                'title'       => __('Web user'),
                'canDelete'   => $this->isSupervisor,
                'breadcrumbs' => $this->getBreadcrumbs(
                    $request->route()->getName(),
                    $request->route()->originalParameters()
                ),
                'navigation'           => [
                    'previous' => $this->getPrevious($webUser, $request),
                    'next'     => $this->getNext($webUser, $request),
                ],
                'pageHead'    => [
                    'model'         => $model,
                    'title'         => $webUser->username,
                    'noCapitalise'  => true,
                    'subNavigation' => $subNavigation,
                    'icon'              => 'fal fa-user',
                    'iconRight' => $iconRight,
                    // 'meta'          => [
                    //     [
                    //         'name' => $webUser->username
                    //     ]
                    // ],
                    'actions'   => [
                        $this->canEdit ? [
                            'type'  => 'button',
                            'style' => 'edit',
                            'route' => [
                                'name'       => preg_replace('/show$/', 'edit', $request->route()->getName()),
                                'parameters' => $request->route()->originalParameters()
                            ]
                        ] : false,

                    ],

                ],
                'tabs'        => [
                    'current'    => $this->tab,
                    'navigation' => WebUserTabsEnum::navigation(),
                ],
                'data'     => new WebUserResource($webUser),
                'visits'   => $this->visits($webUser),

                WebUserTabsEnum::LOGINS->value => $this->tab == WebUserTabsEnum::LOGINS->value ?
                    fn () => WebUserLoginsResource::collection(IndexWebUserLogins::run($webUser, WebUserTabsEnum::LOGINS->value))
                    : Inertia::optional(fn () => WebUserLoginsResource::collection(IndexWebUserLogins::run($webUser, WebUserTabsEnum::LOGINS->value))),

                WebUserTabsEnum::FAILED_LOGINS->value => $this->tab == WebUserTabsEnum::FAILED_LOGINS->value ?
                    fn () => WebUserFailedLoginsResource::collection(IndexWebUserFailedLogins::run($webUser, WebUserTabsEnum::FAILED_LOGINS->value))
                    : Inertia::optional(fn () => WebUserFailedLoginsResource::collection(IndexWebUserFailedLogins::run($webUser, WebUserTabsEnum::FAILED_LOGINS->value))),

                WebUserTabsEnum::HISTORY->value => $this->tab == WebUserTabsEnum::HISTORY->value ?
                    fn () => HistoryResource::collection(IndexHistory::run($webUser, WebUserTabsEnum::HISTORY->value))
                    : Inertia::optional(fn () => HistoryResource::collection(IndexHistory::run($webUser, WebUserTabsEnum::HISTORY->value))),
            ]
        )
        ->table(IndexWebUserLogins::make()->tableStructure(WebUserTabsEnum::LOGINS->value))
        ->table(IndexWebUserFailedLogins::make()->tableStructure(WebUserTabsEnum::FAILED_LOGINS->value))
        ->table(IndexHistory::make()->tableStructure(WebUserTabsEnum::HISTORY->value, model: $webUser));
    }


    private function visits(WebUser $webUser): array
    {
        $visitors = WebsiteVisitor::where('web_user_id', $webUser->id);

        $totals = (clone $visitors)
            ->selectRaw('count(*) as number_visits, coalesce(sum(page_views), 0) as number_page_views')
            ->toBase()
            ->first();

        $lastVisit = (clone $visitors)->orderByDesc('first_seen_at')->first();

        return [
            'retention_days'    => PruneWebsiteVisitors::RETENTION_DAYS,
            'number_visits'     => (int) $totals->number_visits,
            'number_page_views' => (int) $totals->number_page_views,
            'last_visit'        => $lastVisit ? [
                'first_seen_at'  => $lastVisit->first_seen_at,
                'page_views'     => $lastVisit->page_views,
                'device'         => ucfirst($lastVisit->device_type),
                'landing_page'   => $lastVisit->landing_page ? parse_url($lastVisit->landing_page, PHP_URL_PATH) : null,
                'source'         => WebsiteVisitorChannelEnum::typeLabel($lastVisit->traffic_source_type),
                'page_views_url' => $this->parent instanceof Customer && $this->shop->website ? route('grp.org.shops.show.web.analytics.traffic.visitor', [
                    $this->organisation->slug,
                    $this->shop->slug,
                    $this->shop->website->slug,
                    $lastVisit->id,
                ]) : null,
            ] : null,
            'visits_url'        => $this->parent instanceof Customer && $this->shop->website ? route('grp.org.shops.show.web.analytics.traffic', [
                $this->organisation->slug,
                $this->shop->slug,
                $this->shop->website->slug,
                'tab'    => 'visitors',
                'filter' => ['global' => $webUser->username],
            ]) : null,
        ];
    }

    public function jsonResponse(WebUser $webUser): WebUserResource
    {
        return new WebUserResource($webUser);
    }


    public function getBreadcrumbs(string $routeName, array $routeParameters, string $suffix = ''): array
    {
        $headCrumb = function (WebUser $webUser, array $routeParameters, string $suffix) {
            return [
                [

                    'type'           => 'modelWithIndex',
                    'modelWithIndex' => [
                        'index' => [
                            'route' => $routeParameters['index'],
                            'label' => __('Web users')
                        ],
                        'model' => [
                            'route' => $routeParameters['model'],
                            'label' => $webUser->username,
                        ],

                    ],
                    'suffix'         => $suffix

                ],
            ];
        };

        $webUser = WebUser::where('slug', $routeParameters['webUser'])->first();

        return match ($routeName) {
            'grp.org.fulfilments.show.crm.customers.show.web_users.show' =>
            array_merge(
                ShowFulfilmentCustomer::make()->getBreadcrumbs(
                    Arr::except($routeParameters, 'webUser')
                ),
                $headCrumb(
                    $webUser,
                    [
                        'index' => [
                            'name'       => 'grp.org.fulfilments.show.crm.customers.show.web_users.index',
                            'parameters' => Arr::except($routeParameters, 'webUser')
                        ],
                        'model' => [
                            'name'       => 'grp.org.fulfilments.show.crm.customers.show.web_users.show',
                            'parameters' => $routeParameters
                        ]
                    ],
                    $suffix
                ),
            ),

            'grp.org.shops.show.crm.customers.show.web_users.show' =>
            array_merge(
                ShowCustomer::make()->getBreadcrumbs(
                    'grp.org.shops.show.crm.customers.show',
                    Arr::except($routeParameters, 'webUser')
                ),
                $headCrumb(
                    $webUser,
                    [
                        'index' => [
                            'name'       => 'grp.org.shops.show.crm.customers.show.web_users.index',
                            'parameters' => Arr::except($routeParameters, 'webUser')
                        ],
                        'model' => [
                            'name'       => 'grp.org.shops.show.crm.customers.show.web_users.show',
                            'parameters' => $routeParameters
                        ]
                    ],
                    $suffix
                ),
            ),



            default => []
        };
    }

    public function getPrevious(WebUser $webUser, ActionRequest $request): ?array
    {
        $previous = WebUser::where('slug', '<', $webUser->slug)
            ->where('web_users.customer_id', $webUser->customer_id)
            ->orderBy('slug', 'desc')->first();

        return $this->getNavigation($previous, $request->route()->getName());
    }

    public function getNext(WebUser $webUser, ActionRequest $request): ?array
    {
        $next = WebUser::where('slug', '>', $webUser->slug)
            ->where('web_users.customer_id', $webUser->customer_id)
            ->orderBy('slug')->first();

        return $this->getNavigation($next, $request->route()->getName());
    }

    private function getNavigation(?WebUser $webUser, string $routeName): ?array
    {
        if (!$webUser) {
            return null;
        }

        return match ($routeName) {
            'grp.org.fulfilments.show.crm.customers.show.web_users.show' => [
                'label' => $webUser->username,
                'route' => [
                    'name'       => $routeName,
                    'parameters' => [
                        'organisation' => $webUser->organisation->slug,
                        'fulfilment'      => $webUser->shop->fulfilment->slug,
                        'fulfilmentCustomer' => $webUser->customer->fulfilmentCustomer->slug,
                        'webUser' => $webUser->slug
                    ]

                ]
            ],
            'grp.org.shops.show.crm.customers.show.web_users.show' => [
                'label' => $webUser->username,
                'route' => [
                    'name'       => $routeName,
                    'parameters' => [
                        'organisation' => $webUser->organisation->slug,
                        'shop'      => $webUser->shop->slug,
                        'customer' => $webUser->customer->slug,
                        'webUser' => $webUser->slug
                    ]

                ]
            ],
            default => []
        };
    }
}
