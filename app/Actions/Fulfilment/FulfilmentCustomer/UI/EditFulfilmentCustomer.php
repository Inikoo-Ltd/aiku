<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 20 Jun 2023 20:32:25 Malaysia Time, Pantai Lembeng, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\Fulfilment\FulfilmentCustomer\UI;

use App\Actions\Fulfilment\FulfilmentCustomer\ShowFulfilmentCustomer;
use App\Actions\OrgAction;
use App\Http\Resources\Helpers\AddressFormFieldsResource;
use App\Http\Resources\Helpers\TaxNumberResource;
use App\Models\Fulfilment\Fulfilment;
use App\Models\Fulfilment\FulfilmentCustomer;
use App\Models\SysAdmin\Organisation;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class EditFulfilmentCustomer extends OrgAction
{
    public function handle(FulfilmentCustomer $fulfilmentCustomer): FulfilmentCustomer
    {
        return $fulfilmentCustomer;
    }

    public function authorize(ActionRequest $request): bool
    {
        $this->canEdit = $request->user()->authTo("fulfilment-shop.{$this->fulfilment->id}.edit");

        return $request->user()->authTo("fulfilment-shop.{$this->fulfilment->id}.view");
    }


    public function asController(Organisation $organisation, Fulfilment $fulfilment, FulfilmentCustomer $fulfilmentCustomer, ActionRequest $request): FulfilmentCustomer
    {
        $this->initialisationFromFulfilment($fulfilment, $request);

        return $this->handle($fulfilmentCustomer);
    }

    public function htmlResponse(FulfilmentCustomer $fulfilmentCustomer, ActionRequest $request): Response
    {
        $spain = \App\Models\Helpers\Country::where('code', 'ES')->first();

        return Inertia::render(
            'EditModel',
            [
                'title'       => __('customer'),
                'breadcrumbs' => $this->getBreadcrumbs(
                    $request->route()->originalParameters()
                ),
                'navigation'  => [
                    'previous' => $this->getPrevious($fulfilmentCustomer, $request),
                    'next'     => $this->getNext($fulfilmentCustomer, $request),
                ],
                'pageHead'    => [
                    'title'   => $fulfilmentCustomer->customer->name,
                    'actions' => [
                        [
                            'type'  => 'button',
                            'style' => 'exitEdit',
                            'route' => [
                                'name'       => 'grp.org.fulfilments.show.crm.customers.show',
                                'parameters' => array_values($request->route()->originalParameters()),
                            ]
                        ]
                    ],
                ],

                'formData' => [
                    'blueprint' => [
                        [
                            'title'  => __('Contact information'),
                            'label'  => __('Contact'),
                            'fields' => [

                                'contact_name'             => [
                                    'type'  => 'input',
                                    'label' => __('Contact name'),
                                    'value' => $fulfilmentCustomer->customer->contact_name
                                ],
                                'company_name'             => [
                                    'type'  => 'input',
                                    'label' => __('Company'),
                                    'value' => $fulfilmentCustomer->customer->company_name
                                ],
                                'email'                    => [
                                    'type'  => 'input',
                                    'label' => __('Email'),
                                    'value' => $fulfilmentCustomer->customer->email
                                ],
                                'phone'                    => [
                                    'type'  => 'phone',
                                    'label' => __('Phone'),
                                    'value' => $fulfilmentCustomer->customer->phone
                                ],
                                'address'                  => [
                                    'type'    => 'address',
                                    'label'   => __('Address'),
                                    'value'   => AddressFormFieldsResource::make($fulfilmentCustomer->customer->address)->getArray(),
                                    'options' => [
                                    ]
                                ],
                                'tax_number'               => [
                                    'type'    => 'tax_number',
                                    'label'   => __('Tax number'),
                                    'value'   => $fulfilmentCustomer->customer->taxNumber ? TaxNumberResource::make($fulfilmentCustomer->customer->taxNumber)->getArray() : null,
                                    'country' => $fulfilmentCustomer->customer->address->country_code,
                                    'options' => [
                                    ],
                                ],
                                'is_re'                    => [
                                    'type'   => 'toggle',
                                    'hidden' => $this->organisation->country_id != $spain->id || $fulfilmentCustomer->customer->address->country_id != $spain->id,
                                    'label'  => 'Recargo de equivalencia',
                                    'value'  => $fulfilmentCustomer->customer->is_re,

                                ],
                                'identity_document_number' => [
                                    'type'  => 'input',
                                    'label' => __('Identity document number').'/'.__('Registration number'),
                                    'value' => $fulfilmentCustomer->customer->identity_document_number
                                ],
                            ]
                        ],
                        [
                            'title'  => __('Accounting'),
                            'label'  => __('Accounting'),
                            'fields' => [


                                'is_credit_customer'   => [
                                    'type'  => 'toggle',
                                    'label' => __('Credit Customer'),
                                    'value' => $fulfilmentCustomer->customer->is_credit_customer,
                                ],
                                'accounting_reference' => [
                                    'type'     => 'input',
                                    'label'    => __('Sage Customer Number'),
                                    'value'    => $fulfilmentCustomer->customer->accounting_reference,
                                    'required' => false,
                                ],
                            ]
                        ],
                        [
                            'title'  => __('Orders by email'),
                            'label'  => __('Orders by email'),
                            'fields' => [
                                'order_email_senders' => [
                                    'type'        => 'input',
                                    'label'       => __('Order emails from'),
                                    'information' => __('Emails from these addresses with a PO in the subject and a table of products become orders by themselves. Separate addresses with commas; leave empty to switch it off.'),
                                    'value'       => implode(', ', Arr::get($fulfilmentCustomer->data, 'order_email.senders') ?? []),
                                    'required'    => false,
                                ],
                                'pick_notice_senders' => [
                                    'type'        => 'input',
                                    'label'       => __('Pick notices from'),
                                    'information' => __('Pick notices from these addresses become one order per order listed. Separate addresses with commas; leave empty to switch it off.'),
                                    'value'       => implode(', ', Arr::get($fulfilmentCustomer->data, 'pick_notice.senders') ?? []),
                                    'required'    => false,
                                ],
                            ]
                        ],
                        [
                            'title'  => __('Courier labels'),
                            'label'  => __('Courier labels'),
                            'fields' => [
                                'courier_label_name' => [
                                    'type'        => 'input',
                                    'label'       => __('Name on labels'),
                                    'information' => __('One word put before their order reference on APC labels, e.g. CAHM 8E9Z28766Q Zenergy. Leave empty to use the first word of their name.'),
                                    'value'       => Arr::get($fulfilmentCustomer->data, 'courier_label_name'),
                                    'placeholder' => $fulfilmentCustomer->courierLabelName(),
                                    'required'    => false,
                                ],
                                'courier_email'      => [
                                    'type'        => 'input',
                                    'label'       => __('Email for the courier'),
                                    'information' => __('Given to the courier for delivery updates when an order has no email for the person it goes to. Leave empty to use the customer\'s own email.'),
                                    'value'       => Arr::get($fulfilmentCustomer->data, 'courier_email'),
                                    'required'    => false,
                                ],
                                'usual_parcel_size'  => [
                                    'type'        => 'input',
                                    'label'       => __('Usual parcel size (cm)'),
                                    'information' => __('The length, width and height new parcels start with; APC books them as lightweight only up to 45 x 35 x 20 cm.'),
                                    'value'       => implode(' x ', Arr::get($fulfilmentCustomer->data, 'usual_parcel_dimensions') ?? []),
                                    'placeholder' => '5 x 5 x 5',
                                    'required'    => false,
                                ],
                            ]
                        ],
                        [
                            'title'  => __('Royal Mail account'),
                            'label'  => __('Royal Mail'),
                            'fields' => [
                                'click_and_drop_service_code'          => [
                                    'type'        => 'input',
                                    'label'       => __('Service code'),
                                    'information' => __('Their Royal Mail labels are made on their own Click & Drop account with this service, e.g. TPN24. Leave empty to use ours.'),
                                    'value'       => Arr::get($fulfilmentCustomer->data, 'click_and_drop.service_code'),
                                    'required'    => false,
                                ],
                                'click_and_drop_api_key'               => [
                                    'type'        => 'password',
                                    'label'       => __('Click & Drop API key'),
                                    'value'       => '',
                                    'use_generate_password' => false,
                                    'information' => filled($fulfilmentCustomer->getRawOriginal('click_and_drop_api_key')) ? __('A key is saved. Enter a new one only to replace it.') : __('Saved encrypted. Used once a service code is saved too.'),
                                    'required'    => false,
                                ],
                                'click_and_drop_shipping_account_name' => [
                                    'type'        => 'input',
                                    'label'       => __('Shipping account name'),
                                    'information' => __('Only when their Click & Drop has more than one shipping account.'),
                                    'value'       => Arr::get($fulfilmentCustomer->data, 'click_and_drop.shipping_account_name'),
                                    'required'    => false,
                                ],
                            ]
                        ]
                    ],
                    'args'      => [
                        'updateRoute' => [
                            'name'       => 'grp.models.fulfilment-customer.update',
                            'parameters' => [$fulfilmentCustomer->id]
                        ],
                    ]

                ],

            ]
        );
    }


    public function getBreadcrumbs(array $routeParameters): array
    {
        return ShowFulfilmentCustomer::make()->getBreadcrumbs(
            routeParameters: $routeParameters,
        );
    }

    public function getPrevious(FulfilmentCustomer $fulfilmentCustomer, ActionRequest $request): ?array
    {
        $previous = FulfilmentCustomer::where('slug', '<', $fulfilmentCustomer->slug)->when(true, function ($query) use ($fulfilmentCustomer, $request) {
            if ($request->route()->getName() == 'shops.show.customers.show') {
                $query->where('customers.shop_id', $fulfilmentCustomer->customer->shop_id);
            }
        })->orderBy('slug', 'desc')->first();

        return $this->getNavigation($previous, $request->route()->getName());
    }

    public function getNext(FulfilmentCustomer $fulfilmentCustomer, ActionRequest $request): ?array
    {
        $next = FulfilmentCustomer::where('slug', '>', $fulfilmentCustomer->slug)->when(true, function ($query) use ($fulfilmentCustomer, $request) {
            if ($request->route()->getName() == 'shops.show.customers.show') {
                $query->where('customers.shop_id', $fulfilmentCustomer->customer->shop_id);
            }
        })->orderBy('slug')->first();

        return $this->getNavigation($next, $request->route()->getName());
    }

    private function getNavigation(?FulfilmentCustomer $fulfilmentCustomer, string $routeName): ?array
    {
        if (!$fulfilmentCustomer) {
            return null;
        }

        return match ($routeName) {
            'grp.org.fulfilments.show.crm.customers.show.edit' => [
                'label' => $fulfilmentCustomer->customer->contact_name,
                'route' => [
                    'name'       => $routeName,
                    'parameters' => [
                        'organisation'       => $fulfilmentCustomer->organisation->slug,
                        'fulfilment'         => $fulfilmentCustomer->fulfilment->slug,
                        'fulfilmentCustomer' => $fulfilmentCustomer->slug
                    ]
                ]
            ]
        };
    }
}
