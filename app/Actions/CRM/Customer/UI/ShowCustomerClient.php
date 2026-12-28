<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 20 Jun 2023 20:32:25 Malaysia Time, Pantai Lembeng, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\CRM\Customer\UI;

use App\Actions\Dropshipping\CustomerSalesChannel\UI\ShowCustomerSalesChannel;
use App\Actions\Dropshipping\CustomerSalesChannel\UI\ShowCustomerSalesChannelInFulfilment;
use App\Actions\Dropshipping\CustomerSalesChannel\UI\WithCustomerSalesChannelSubNavigation;
use App\Actions\Dropshipping\WithDropshippingAuthorisation;
use App\Actions\Fulfilment\WithFulfilmentCustomerPlatformSubNavigation;
use App\Actions\Fulfilment\WithFulfilmentCustomerSubNavigation;
use App\Actions\Helpers\History\UI\IndexHistory;
use App\Actions\OrgAction;
use App\Actions\Traits\Actions\WithActionButtons;
use App\Actions\Traits\WithWebUserMeta;
use App\Actions\UI\Dashboards\ShowGroupDashboard;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\UI\CRM\CustomerClientTabsEnum;
use App\Enums\UI\CRM\CustomerTabsEnum;
use App\Http\Resources\CRM\CustomerClientResource;
use App\Http\Resources\History\HistoryResource;
use App\Models\Catalogue\Shop;
use App\Models\CRM\Customer;
use App\Models\Dropshipping\CustomerClient;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Fulfilment\Fulfilment;
use App\Models\Fulfilment\FulfilmentCustomer;
use App\Models\SysAdmin\Organisation;
use Arr;
use Illuminate\Database\Eloquent\Builder;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowCustomerClient extends OrgAction
{
    use WithActionButtons;
    use WithWebUserMeta;
    use WithCustomerSubNavigation;
    use WithDropshippingAuthorisation;
    use WithFulfilmentCustomerSubNavigation;
    use WithFulfilmentCustomerPlatformSubNavigation;
    use WithCustomerSalesChannelSubNavigation;

    private Customer|FulfilmentCustomer|CustomerSalesChannel $parent;

    public function handle(CustomerClient $customerClient): CustomerClient
    {
        return $customerClient;
    }

    public function asController(Organisation $organisation, Shop $shop, Customer $customer, CustomerSalesChannel $customerSalesChannel, CustomerClient $customerClient, ActionRequest $request): CustomerClient
    {
        $this->parent        = $customerSalesChannel;
        $this->initialisationFromShop($shop, $request)->withTab(CustomerTabsEnum::values());

        return $this->handle($customerClient);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inFulfilmentCustomer(Organisation $organisation, Fulfilment $fulfilment, FulfilmentCustomer $fulfilmentCustomer, CustomerClient $customerClient, ActionRequest $request): CustomerClient
    {
        abort_unless($fulfilmentCustomer->fulfilment_id === $fulfilment->id && $customerClient->customer_id === $fulfilmentCustomer->customer_id, 404);

        $this->parent = $fulfilmentCustomer;
        $this->initialisationFromFulfilment($fulfilment, $request)->withTab(CustomerTabsEnum::values());

        return $this->handle($customerClient);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inPlatformInFulfilmentCustomer(Organisation $organisation, Fulfilment $fulfilment, FulfilmentCustomer $fulfilmentCustomer, CustomerSalesChannel $customerSalesChannel, CustomerClient $customerClient, ActionRequest $request): CustomerClient
    {
        abort_unless($fulfilmentCustomer->fulfilment_id === $fulfilment->id && $customerClient->customer_id === $fulfilmentCustomer->customer_id && $customerClient->customer_sales_channel_id === $customerSalesChannel->id, 404);

        $this->parent = $customerSalesChannel;
        $this->initialisationFromFulfilment($fulfilment, $request)->withTab(CustomerTabsEnum::values());

        return $this->handle($customerClient);
    }


    public function htmlResponse(CustomerClient $customerClient, ActionRequest $request): Response
    {
        $shopMeta = [];

        if ($request->route()->getName() == 'customers.show') {
            $shopMeta = [
                'route'    => ['shops.show', $customerClient->customer->shop->slug],
                'name'     => $customerClient->customer->shop->code,
                'leftIcon' => [
                    'icon'    => 'fal fa-store-alt',
                    'tooltip' => __('Shop'),
                ],
            ];
        }
        $subNavigation = null;
        if ($this->parent instanceof FulfilmentCustomer) {
            $subNavigation = $this->getFulfilmentCustomerSubNavigation($this->parent, $request);
        } elseif ($this->parent instanceof CustomerSalesChannel) {
            if ($this->shop->type == ShopTypeEnum::FULFILMENT) {
                $subNavigation = $this->getFulfilmentCustomerPlatformSubNavigation($this->parent, $request);
            } else {
                $subNavigation = $this->getCustomerClientSubNavigation($customerClient, $this->parent);
            }
        }


        return Inertia::render(
            'Org/Shop/CRM/CustomerClient',
            [
                'title'       => __('customer client'),
                'breadcrumbs' => $this->getBreadcrumbs(
                    $this->parent,
                    $request->route()->getName(),
                    $request->route()->originalParameters()
                ),
                'navigation'  => [
                    'previous' => $this->getPrevious($customerClient, $request),
                    'next'     => $this->getNext($customerClient, $request),
                ],
                'pageHead'    => [
                    'title'         => $customerClient->name,
                    'model'         => __($customerClient->customer->name),
                    'icon'          => [
                        'icon'  => ['fal', 'fa-folder'],
                        'title' => __('Customer client')
                    ],
                    'meta'          => array_filter([
                        $shopMeta,
                    ]),
                    'actions'       => [
                        $this->canDelete ? $this->getDeleteActionIcon($request) : null,
                        $this->canEdit ? $this->getEditActionIcon($request, 'Profile') : null,
                        $request->user()->authTo(["orders.{$this->shop->id}.edit"]) ? [
                            'type'  => 'button',
                            'style' => 'create',
                            'label' => __('Add order'),
                            'key'   => 'add_order',
                            'route'       => [
                                'method'     => 'post',
                                'name'       => 'grp.models.customer_client.order.store',
                                'parameters' => [
                                    $customerClient->id
                                ]
                            ],
                        ] : null,
                    ],
                    'subNavigation' => $subNavigation,
                ],
                'tabs'        => [
                    'current'    => $this->tab,
                    'navigation' => CustomerClientTabsEnum::navigation()

                ],

                CustomerClientTabsEnum::SHOWCASE->value => $this->tab == CustomerClientTabsEnum::SHOWCASE->value ?
                    fn () => GetCustomerClientShowcase::run($customerClient)
                    : Inertia::optional(fn () => GetCustomerClientShowcase::run($customerClient)),

                CustomerClientTabsEnum::HISTORY->value => $this->tab == CustomerClientTabsEnum::HISTORY->value ?
                    fn () => HistoryResource::collection(IndexHistory::run($customerClient, CustomerClientTabsEnum::HISTORY->value))
                    : Inertia::optional(fn () => HistoryResource::collection(IndexHistory::run($customerClient, CustomerClientTabsEnum::HISTORY->value))),

            ]
        )->table(IndexHistory::make()->tableStructure(CustomerClientTabsEnum::HISTORY->value));
    }


    public function jsonResponse(CustomerClient $customerClient): CustomerClientResource
    {
        return new CustomerClientResource($customerClient);
    }

    public function getBreadcrumbs(Customer|FulfilmentCustomer|CustomerSalesChannel $parent, string $routeName, array $routeParameters, string $suffix = ''): array
    {
        $headCrumb = function (CustomerClient $customerClient, array $routeParameters, ?string $suffix = null) {
            return [
                [

                    'type'           => 'modelWithIndex',
                    'modelWithIndex' => [
                        'index' => [
                            'route' => $routeParameters['index'],
                            'label' => __('Clients')
                        ],
                        'model' => [
                            'route' => $routeParameters['model'],
                            'label' => $customerClient->name,
                        ],

                    ],
                    'suffix'         => $suffix

                ],
            ];
        };

        $customerClient = CustomerClient::where('ulid', $routeParameters['customerClient'])->first();


        return match ($routeName) {
            'grp.org.customers.show',
            => array_merge(
                ShowGroupDashboard::make()->getBreadcrumbs(),
                $headCrumb(
                    $customerClient,
                    [
                        'index' => [
                            'name'       => 'grp.org.customers.index',
                            'parameters' => Arr::only($routeParameters, ['organisation'])
                        ],
                        'model' => [
                            'name'       => 'grp.org.customers.customers.show',
                            'parameters' => Arr::only($routeParameters, ['organisation', 'customer'])
                        ]
                    ],
                    $suffix
                ),
            ),

            'grp.org.fulfilments.show.crm.customers.show.customer_clients.show'
            => array_merge(
                (new IndexCustomerClients())->getBreadcrumbs($parent, 'grp.org.fulfilments.show.crm.customers.show.customer_clients.index', $routeParameters),
                $headCrumb(
                    $customerClient,
                    [
                        'index' => [
                            'name'       => 'grp.org.fulfilments.show.crm.customers.show.customer_clients.index',
                            'parameters' => $routeParameters
                        ],
                        'model' => [
                            'name'       => 'grp.org.fulfilments.show.crm.customers.show.customer_clients.show',
                            'parameters' => $routeParameters
                        ]
                    ],
                    $suffix
                )
            ),

            'grp.org.shops.show.crm.customers.show.customer_clients.show'
            => array_merge(
                (new ShowCustomer())->getBreadcrumbs('grp.org.shops.show.crm.customers.show', $routeParameters),
                $headCrumb(
                    $customerClient,
                    [
                        'index' => [
                            'name'       => 'grp.org.shops.show.crm.customers.show.customer_clients.index',
                            'parameters' => $routeParameters
                        ],
                        'model' => [
                            'name'       => 'grp.org.shops.show.crm.customers.show.customer_clients.show',
                            'parameters' => $routeParameters


                        ]
                    ],
                    $suffix
                )
            ),

            'grp.org.fulfilments.show.crm.customers.show.customer_sales_channels.show.customer_clients.show'
            => array_merge(
                (new ShowCustomerSalesChannelInFulfilment())->getBreadcrumbs($parent, $routeParameters),
                $headCrumb(
                    $customerClient,
                    [
                        'index' => [
                            'name'       => 'grp.org.fulfilments.show.crm.customers.show.customer_sales_channels.show.customer_clients.index',
                            'parameters' => $routeParameters
                        ],
                        'model' => [
                            'name'       => 'grp.org.fulfilments.show.crm.customers.show.customer_sales_channels.show.customer_clients.show',
                            'parameters' => $routeParameters


                        ]
                    ],
                    $suffix
                )
            ),
            'grp.org.shops.show.crm.customers.show.customer_sales_channels.show.customer_clients.show'
            => array_merge(
                (new ShowCustomerSalesChannel())->getBreadcrumbs($parent, 'grp.org.shops.show.crm.customers.show.customer_sales_channels.show.customer_clients.index', $routeParameters),
                $headCrumb(
                    $customerClient,
                    [
                        'index' => [
                            'name'       => 'grp.org.shops.show.crm.customers.show.customer_sales_channels.show.customer_clients.index',
                            'parameters' => $routeParameters
                        ],
                        'model' => [
                            'name'       => 'grp.org.shops.show.crm.customers.show.customer_sales_channels.show.customer_clients.show',
                            'parameters' => $routeParameters


                        ]
                    ],
                    $suffix
                )
            ),
            default => []
        };
    }

    public function getPrevious(CustomerClient $customerClient, ActionRequest $request): ?array
    {
        $previous = $this->getSiblingClients($customerClient)->where('ulid', '<', $customerClient->ulid)->orderBy('ulid', 'desc')->first();

        return $this->getNavigation($previous, $request->route()->getName());
    }

    public function getNext(CustomerClient $customerClient, ActionRequest $request): ?array
    {
        $next = $this->getSiblingClients($customerClient)->where('ulid', '>', $customerClient->ulid)->orderBy('ulid')->first();

        return $this->getNavigation($next, $request->route()->getName());
    }

    /**
     * @return Builder<CustomerClient>
     */
    private function getSiblingClients(CustomerClient $customerClient): Builder
    {
        return CustomerClient::where('customer_id', $customerClient->customer_id)
            ->when(
                $this->parent instanceof CustomerSalesChannel,
                fn (Builder $query) => $query->where('customer_sales_channel_id', $customerClient->customer_sales_channel_id)
            );
    }

    private function getNavigation(?CustomerClient $customerClient, string $routeName): ?array
    {
        if (!$customerClient) {
            return null;
        }

        return match ($routeName) {
            'grp.org.shops.show.crm.customers.show.customer_clients.show' => [
                'label' => $customerClient->name,
                'route' => [
                    'name'       => $routeName,
                    'parameters' => [
                        'organisation'   => $customerClient->organisation->slug,
                        'shop'           => $customerClient->shop->slug,
                        'customer'       => $customerClient->customer->slug,
                        'customerClient' => $customerClient->ulid,
                    ]

                ]
            ],
            'grp.org.fulfilments.show.crm.customers.show.customer_clients.show', 'grp.org.fulfilments.show.crm.customers.show.customer_sales_channels.show.customer_clients.show', 'grp.org.shops.show.crm.customers.show.customer_sales_channels.show.customer_clients.show' => [
                'label' => $customerClient->name,
                'route' => [
                    'name'       => $routeName,
                    'parameters' => array_merge(request()->route()->originalParameters(), ['customerClient' => $customerClient->ulid])
                ]
            ]
        };
    }
}
