<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 20 Jun 2023 20:32:25 Malaysia Time, Pantai Lembeng, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\CRM\Customer\UI;

use App\Actions\Dropshipping\WithDropshippingAuthorisation;
use App\Actions\OrgAction;
use App\Http\Resources\Helpers\AddressFormFieldsResource;
use App\Models\Catalogue\Shop;
use App\Models\CRM\Customer;
use App\Models\Dropshipping\CustomerClient;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Fulfilment\Fulfilment;
use App\Models\Fulfilment\FulfilmentCustomer;
use App\Models\SysAdmin\Organisation;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class EditCustomerClient extends OrgAction
{
    use WithDropshippingAuthorisation;

    private Customer|FulfilmentCustomer|CustomerSalesChannel $parent;

    public function handle(CustomerClient $customerClient, ActionRequest $request): Response
    {
        return Inertia::render(
            'EditModel',
            [
                'breadcrumbs' => $this->getBreadcrumbs(
                    $request->route()->getName(),
                    $request->route()->originalParameters()
                ),
                'title'       => __('Edit client').' '.$customerClient->name,
                'pageHead'    => [
                    'title'   => __('Edit client'),
                    'icon'    => [
                        'icon'  => ['fal', 'fa-user'],
                        'title' => __('Client')
                    ],
                    'actions' => [
                        [
                            'type'  => 'button',
                            'style' => 'exitEdit',
                            'label' => __('Exit edit'),
                            'route' => [
                                'name'       => match ($request->route()->getName()) {
                                    'shops.show.customers.create' => 'shops.show.customers.index',
                                    default => preg_replace('/edit$/', 'show', $request->route()->getName())
                                },
                                'parameters' => array_values($request->route()->originalParameters())
                            ],
                        ]
                    ]
                ],
                'formData'    => [
                    'blueprint' =>
                        [
                            'Profile' => [
                                "label"  => __("Profile"),
                                'title'  => __('Contact'),
                                'fields' => [
                                    'company_name' => [
                                        'type'  => 'input',
                                        'label' => __('Company'),
                                        'value' => $customerClient->company_name
                                    ],
                                    'contact_name' => [
                                        'type'  => 'input',
                                        'label' => __('Contact name'),
                                        'value' => $customerClient->contact_name
                                    ],
                                    'email'        => [
                                        'type'  => 'input',
                                        'label' => __('Email'),
                                        'value' => $customerClient->email
                                    ],
                                    'phone'        => [
                                        'type'  => 'input',
                                        'label' => __('phone'),
                                        'value' => $customerClient->phone
                                    ],
                                    'address'      => [
                                        'type'    => 'address',
                                        'label'   => __('Address'),
                                        'value'   => AddressFormFieldsResource::make($customerClient->address)->getArray(),
                                        'options' => [

                                        ]
                                    ]
                                ]
                            ]
                        ],
                    'args'      => [
                        'updateRoute' => [
                            'name'       => 'grp.models.customer_client.update',
                            'parameters' => [
                                'customerClient' => $customerClient->id
                            ]
                        ]
                    ]
                ]
            ]
        );
    }

    public function authorize(ActionRequest $request): bool
    {
        return $request->user()->authTo($this->getCustomerClientPermissions('edit'));
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function asController(Organisation $organisation, Shop $shop, Customer $customer, CustomerSalesChannel $customerSalesChannel, CustomerClient $customerClient, ActionRequest $request): Response
    {
        $this->parent = $customerSalesChannel;
        $this->initialisationFromShop($shop, $request);

        return $this->handle($customerClient, $request);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inFulfilment(Organisation $organisation, Fulfilment $fulfilment, FulfilmentCustomer $fulfilmentCustomer, CustomerSalesChannel $customerSalesChannel, CustomerClient $customerClient, ActionRequest $request): Response
    {
        abort_unless($fulfilmentCustomer->fulfilment_id === $fulfilment->id && $customerClient->customer_id === $fulfilmentCustomer->customer_id && $customerClient->customer_sales_channel_id === $customerSalesChannel->id, 404);

        $this->parent = $customerSalesChannel;
        $this->initialisationFromFulfilment($fulfilment, $request);

        return $this->handle($customerClient, $request);
    }

    public function getBreadcrumbs(string $routeName, array $routeParameters): array
    {
        return array_merge(
            ShowCustomerClient::make()->getBreadcrumbs(
                parent: $this->parent,
                routeName: preg_replace('/edit$/', 'show', $routeName), // Adjust to match edit/index
                routeParameters: $routeParameters,
            ),
            [
                [
                    'type'          => 'creatingModel',
                    'creatingModel' => [
                        'label' => __('Editing Client'),
                    ]
                ]
            ]
        );
    }
}
