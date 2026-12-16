<?php

namespace App\Actions\SupplyChain\Supplier\UI;

use App\Actions\Procurement\PurchaseOrder\SyncPurchaseOrderDepositPaid;
use App\Actions\SupplyChain\Supplier\WithSupplierPacking;
use App\Actions\Helpers\Country\UI\GetCountriesOptions;
use App\Actions\Helpers\Currency\UI\GetCurrenciesOptions;
use App\Http\Resources\Helpers\AddressResource;
use App\Actions\SupplyChain\AgentInvoice\SyncAgentInvoiceChargesFromLedger;
use App\Actions\SupplyChain\Supplier\SetSuppliersRelationshipContact;
use App\Actions\SupplyChain\Supplier\UpdateSupplier;
use App\Actions\SupplyChain\Supplier\UpdateSupplierPaymentRoute;
use App\Enums\SupplyChain\Agent\AgentSupplierPaymentRouteEnum;
use App\Enums\GoodsIn\StockDelivery\StockDeliveryTypeEnum;
use App\Models\Procurement\OrgAgent;
use App\Models\Procurement\OrgSupplier;
use App\Models\SupplyChain\Agent;
use App\Models\SupplyChain\Supplier;
use Illuminate\Support\Arr;

trait WithSupplierEditFields
{
    use WithSupplierPacking;

    /**
     * HELP-5312: one port per buying organisation, saved by UpdateSupplier on the organisation's org supplier and
     * changed only by who edits that organisation's procurement or the supply chain.
     *
     * @return array<string, array<string, mixed>>
     */
    private function preferredPortOfImportFields(Supplier $supplier): array
    {
        return UpdateSupplier::buyingOrgSuppliers($supplier)->mapWithKeys(fn (OrgSupplier $orgSupplier) => [
            UpdateSupplier::PREFERRED_PORT_OF_IMPORT_FIELD.$orgSupplier->organisation_id => [
                'type'     => 'input',
                'label'    => __('Preferred port of import').' ('.$orgSupplier->organisation->code.')',
                'value'    => $orgSupplier->preferred_port_of_import,
                'readonly' => !UpdateSupplier::canEditPreferredPortOfImport($orgSupplier, request()->user()),
                'showIf'   => ['field' => 'delivery_type', 'values' => StockDeliveryTypeEnum::valuesSailingWithBillOfLading()],
            ],
        ])->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function supplierEditSections(Supplier $supplier): array
    {
        return [
            [
                'label'  => __('Contact details'),
                'title'  => __('ID/contact details '),
                'icon'   => 'fal fa-address-book',
                'fields' => [
                    'image'        => [
                        'type'  => 'avatar',
                        'label' => __('Photo'),
                        'value' => $supplier->imageSources(320, 320),
                    ],
                    'code'         => [
                        'type'     => 'input',
                        'label'    => __('Code'),
                        'value'    => $supplier->code,
                        'required' => true,
                    ],
                    'company_name' => [
                        'type'  => 'input',
                        'label' => __('Company'),
                        'value' => $supplier->company_name
                    ],
                    'name'         => [
                        'type'        => 'input',
                        'label'       => __('Nickname'),
                        'information' => __('The name we use for this supplier. Leave it empty to use the company name.'),
                        'value'       => $supplier->nickname(),
                    ],
                    'contact_name' => [
                        'type'  => 'input',
                        'label' => __('Contact name'),
                        'value' => $supplier->contact_name
                    ],
                    'contact_website' => [
                        'type'  => 'input',
                        'label' => __('Contact website'),
                        'value' => $supplier->contact_website
                    ],
                    'peppol_id' => [
                        'type'        => 'input',
                        'label'       => __('Peppol ID'),
                        'information' => __('The ID this supplier sends Peppol e-invoices from, as scheme:number, e.g. 0245:2120643690 for a Slovak DIČ'),
                        'value'       => $supplier->peppol_id
                    ],
                    'email'        => [
                        'type'    => 'input',
                        'label'   => __('Email'),
                        'value'   => $supplier->email,
                        'options' => [
                            'inputType' => 'email'
                        ]
                    ],
                    'extra_emails' => [
                        'type'        => 'tags',
                        'label'       => __('Other emails'),
                        'information' => __('More people at the supplier. Each of these emails, like the main one, can log in to see the supplier page.'),
                        'placeholder' => __('Type an email and press Enter'),
                        'value'       => $supplier->data['extra_emails'] ?? [],
                    ],
                    'phone'        => [
                        'type'  => 'phone',
                        'label' => __('phone'),
                        'value' => $supplier->phone,
                    ],
                    'whatsapp'     => [
                        'type'  => 'phone',
                        'label' => __('WhatsApp'),
                        'value' => $supplier->whatsapp,
                    ],
                    'wechat'       => [
                        'type'  => 'input',
                        'label' => __('WeChat'),
                        'value' => $supplier->wechat,
                    ],
                    'address'      => [
                        'type'    => 'address',
                        'label'   => __('Address'),
                        'value'   => AddressResource::make($supplier->getAddress('contact'))->getArray(),
                        'options' => [
                        ]
                    ],
                ]
            ],
            [
                'key'    => 'terms',
                'label'  => __('Terms & agreement'),
                'title'  => __('Terms & agreement'),
                'icon'   => 'fal fa-handshake',
                'fields' => [
                    'currency_id' => [
                        'type'        => 'select',
                        'label'       => __('Currency'),
                        'placeholder' => __('Select a currency'),
                        'options'     => GetCurrenciesOptions::run(),
                        'value'       => $supplier->currency_id,
                        'searchable'  => true,
                        'required'    => true,
                        'mode'        => 'single',
                        'saveConfirmation' => $this->supplierCurrencyChangeConfirmation($supplier),
                    ],
                    'delivery_type' => [
                        'type'        => 'select',
                        'label'       => __('Shipping by'),
                        'placeholder' => __('Select how it ships'),
                        'options'     => StockDeliveryTypeEnum::supplierSelectOptions(),
                        'value'       => Arr::get($supplier->data, 'delivery_type'),
                        'mode'        => 'single'
                    ],
                    'incoterm' => [
                        'type'        => 'select',
                        'label'       => __('Incoterm'),
                        'placeholder' => __('Select an incoterm'),
                        'information' => __('The port of export and import are asked only when it ships by sea.'),
                        'options'     => array_map(fn (string $code) => ['label' => $code, 'value' => $code], CreateSupplier::INCOTERMS),
                        'value'       => Arr::get($supplier->data, 'incoterm'),
                        'mode'        => 'single',
                    ],
                    'port_of_export' => [
                        'type'        => 'input',
                        'label'       => __('Port of export'),
                        'placeholder' => 'Mumbai',
                        'value'       => Arr::get($supplier->data, 'port_of_export'),
                        'showIf'      => ['field' => 'delivery_type', 'values' => StockDeliveryTypeEnum::valuesSailingWithBillOfLading()],
                    ],
                    ...$this->preferredPortOfImportFields($supplier),
                    'payment_terms' => [
                        'type'  => 'input',
                        'label' => __('Payment terms'),
                        'value' => Arr::get($supplier->settings, 'payment_terms'),
                    ],
                    'default_deposit_percentage' => [
                        'type'        => 'input',
                        'label'       => __('Default deposit (%)'),
                        'placeholder' => __(':percentage% (default)', ['percentage' => SyncPurchaseOrderDepositPaid::DEFAULT_DEPOSIT_PERCENTAGE]),
                        'information' => __('Share of the price of the products this supplier usually asks for as a deposit on a purchase order. It fills in the deposit payment and the deposit the supplier requests from its portal, and can still be changed there. Leave it empty to use the default :percentage%, or set 0 when the supplier usually asks for no deposit.', ['percentage' => SyncPurchaseOrderDepositPaid::DEFAULT_DEPOSIT_PERCENTAGE]),
                        'value'       => Arr::get($supplier->settings, 'default_deposit_percentage'),
                        'options'     => ['inputType' => 'number'],
                    ],
                    'terms_note' => [
                        'type'        => 'textarea',
                        'label'       => __('Anything else agreed'),
                        'information' => __('Printed on every purchase order to this supplier and shown on its supplier page, where only buyers can change it.'),
                        'value'       => Arr::get($supplier->settings, 'terms_note'),
                    ],
                ]
            ],
            [
                'key'    => 'settings',
                'label'  => __('Setting default terms'),
                'title'  => __('Setting default terms'),
                'icon'   => 'fa-light fa-cog',
                'fields' => [
                    'default_product_country_origin' => [
                        'type'        => 'select',
                        'label'       => __("Products' country of origin"),
                        'placeholder' => __('Select a country'),
                        'value'       => Arr::get($supplier->settings, 'default_product_country_origin'),
                        'options'     => GetCountriesOptions::run(),
                        'mode'        => 'single'
                    ],
                    'delivery_time' => [
                        'type'    => 'input',
                        'label'   => __('Delivery time (days)'),
                        'value'   => Arr::get($supplier->data, 'delivery_time'),
                        'options' => ['inputType' => 'number']
                    ],
                    'production_waiting_time' => [
                        'type'    => 'input',
                        'label'   => __('Production time (days)'),
                        'value'   => Arr::get($supplier->data, 'production_waiting_time'),
                        'options' => ['inputType' => 'number']
                    ],
                    'minimum_order' => [
                        'type'        => 'input_number',
                        'label'       => __('Minimum order value'),
                        'information' => __('The least the supplier accepts per order, as the total cost in the supplier\'s currency. The Pre-orders by supplier page shows each supplier\'s pre-order total against it in green or red. Purchase orders are not blocked below it. The minimum per product, in cartons, is set on each supplier product.'),
                        'bind'        => [
                            'mode'              => 'currency',
                            'currency'          => $supplier->currency?->code,
                            'min'               => 0,
                            'minFractionDigits' => 2,
                            'maxFractionDigits' => 2,
                        ],
                        'value'       => Arr::get($supplier->settings, 'minimum_order') === null ? null : (float) Arr::get($supplier->settings, 'minimum_order'),
                    ],
                    ...$this->relationshipContactEditField($supplier),
                ]
            ],
            [
                'key'    => 'factory',
                'label'  => __('Factory'),
                'title'  => __('Factory'),
                'icon'   => 'fal fa-industry',
                'fields' => [
                    'factory_holidays' => [
                        'type'  => 'factory_holidays',
                        'label' => __('Factory holidays'),
                        'value' => $supplier->factory_holidays,
                    ],
                ],
            ],
            [
                'label'  => __('Packing details'),
                'title'  => __('Packing details'),
                'icon'   => 'fal fa-box-open',
                'fields' => $this->packingEditFields($supplier, $supplier),
            ],
            [
                'key'    => 'pre_orders',
                'label'  => __('Pre-orders'),
                'title'  => __('Pre-orders'),
                'icon'   => 'fal fa-hourglass-half',
                'fields' => [
                    'pre_order_lead_time' => [
                        'type'        => 'input',
                        'label'       => __('Pre-order lead time'),
                        'information' => __('From the customer ordering to us dispatching, shown on the website as an estimated dispatch range. Products can set their own.'),
                        'value'       => Arr::get($supplier->settings, 'pre_order_lead_time'),
                        'options'     => ['inputType' => 'number']
                    ],
                    'pre_order_lead_time_unit' => [
                        'type'    => 'select',
                        'label'   => __('Lead time in'),
                        'options' => [
                            ['value' => 'days', 'label' => __('Days')],
                            ['value' => 'weeks', 'label' => __('Weeks')],
                        ],
                        'value'   => Arr::get($supplier->settings, 'pre_order_lead_time_unit', 'days'),
                        'mode'    => 'single'
                    ],
                    'pre_order_order_by_date' => [
                        'type'        => 'date',
                        'label'       => __('Order by date'),
                        'information' => __('The date the buying team must place the supplier order for the open pre-orders. If the minimum order is not reached by then, decide whether to order anyway or cancel the pre-orders with a full refund.'),
                        'value'       => Arr::get($supplier->settings, 'pre_order_order_by_date'),
                    ],
                ]
            ],
            [
                'label'  => __('Purchase orders'),
                'title'  => __('Purchase orders'),
                'icon'   => 'fal fa-envelope',
                'fields' => [
                    'po_by_email' => [
                        'type'        => 'toggle',
                        'label'       => __('Send purchase orders by email'),
                        'information' => __('Purchase orders get an "Email to supplier" button that prepares the email with the PDF'),
                        'value'       => (bool)Arr::get($supplier->settings, 'po_by_email', false),
                    ],
                    'po_email' => [
                        'type'        => 'input',
                        'label'       => __('Email for purchase orders'),
                        'placeholder' => $supplier->email ?? '',
                        'information' => __('Leave empty to use the supplier email'),
                        'value'       => Arr::get($supplier->settings, 'po_email'),
                    ],
                ]
            ]
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function supplierAgentSection(Supplier $supplier): array
    {
        return [
            'label'  => __('Agent'),
            'title'  => __('Agent'),
            'icon'   => 'fal fa-exchange',
            'fields' => [
                'agent_id' => [
                    'type'        => 'select',
                    'label'       => __('Agent'),
                    'placeholder' => __('Select an agent'),
                    'information' => __('Organisations working with the agent buy this supplier through it; the others stop buying it directly'),
                    'options'     => Agent::where('group_id', $supplier->group_id)
                        ->orderBy('name')
                        ->get()
                        ->map(fn (Agent $agent) => ['value' => $agent->id, 'label' => $agent->name.' ('.$agent->code.')'])
                        ->all(),
                    'value'       => $supplier->agent_id,
                    'searchable'  => true,
                    'mode'        => 'single'
                ],
                ...($supplier->agent_id ? [
                    'make_independent' => [
                        'type'        => 'action',
                        'label'       => __('Independent supplier'),
                        'information' => __('Takes the supplier away from its agent; organisations buy it directly again'),
                        'action'      => [
                            'type'  => 'button',
                            'style' => 'secondary',
                            'label' => __('Remove from agent'),
                            'route' => [
                                'method'     => 'patch',
                                'name'       => 'grp.models.supplier.update',
                                'parameters' => $supplier->id,
                                'body'       => ['agent_id' => null],
                            ],
                        ],
                    ],
                ] : []),
            ]
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function supplierAgentFeeSection(Supplier $supplier): array
    {
        $clientFees = OrgAgent::where('agent_id', $supplier->agent_id)
            ->join('organisations', 'organisations.id', '=', 'org_agents.organisation_id')
            ->orderBy('organisations.name')
            ->get(['organisations.name', 'org_agents.agent_fee_percentage'])
            ->map(fn (OrgAgent $orgAgent) => $orgAgent->agent_fee_percentage !== null
                ? __(':organisation: :percentage%', ['organisation' => $orgAgent->name, 'percentage' => rtrim(rtrim(number_format((float) $orgAgent->agent_fee_percentage, 2), '0'), '.')])
                : __(':organisation: :percentage% (not set)', ['organisation' => $orgAgent->name, 'percentage' => SyncAgentInvoiceChargesFromLedger::DEFAULT_AGENT_FEE_PERCENTAGE]))
            ->all();

        return [
            'label'  => __('Agent fee'),
            'title'  => __('Agent fee'),
            'icon'   => 'fal fa-percent',
            'fields' => [
                'agent_fee_percentage' => [
                    'type'        => 'input',
                    'label'       => __('Agent fee (%)'),
                    'placeholder' => __('Default agent fee'),
                    'information' => __("The fee charged on this supplier's goods when a container is invoiced. Leave it empty to use each organisation's default agent fee."),
                    'help'        => [
                        'title' => __('How the agent fee is calculated'),
                        'items' => SyncAgentInvoiceChargesFromLedger::feeCalculationExplained(),
                    ],
                    'notes_title' => __('Default agent fee per organisation'),
                    'notes'       => $clientFees,
                    'value'       => $supplier->agent_fee_percentage !== null ? (float) $supplier->agent_fee_percentage : null,
                    'options'     => ['inputType' => 'number'],
                    'updateRoute' => [
                        'name'       => 'grp.models.supplier.agent_fee.update',
                        'parameters' => $supplier->id,
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function supplierPaymentRouteSection(Supplier $supplier, bool $canEdit): array
    {
        $agentRoute = $supplier->agent->supplier_payment_route;
        $ownRoutes  = AgentSupplierPaymentRouteEnum::cardOptions();
        $ownRoutes[0]['heading'] = __('Or its own route, whatever the agent default is:');

        return [
            'label'  => __('Supplier payment'),
            'title'  => __('Supplier payment'),
            'icon'   => 'fal fa-money-bill-wave',
            'fields' => [
                'supplier_payment_route' => [
                    'type'        => 'radio',
                    'mode'        => 'card',
                    'columns'     => 1,
                    'valueProp'   => 'value',
                    'label'       => __('Supplier is paid'),
                    'information' => __('Who pays this supplier. With Direct the agent no longer asks for the goods of its orders, and the buying company records its payments on each order. Only agents admins can change it.'),
                    'required'    => true,
                    'readonly'    => !$canEdit,
                    'options'     => [
                        ['value' => UpdateSupplierPaymentRoute::AGENT_DEFAULT, 'title' => __('Agent default'), 'description' => __('Currently: :route', ['route' => $agentRoute->label()])],
                        ...$ownRoutes,
                    ],
                    'value'       => $supplier->supplier_payment_route->value ?? UpdateSupplierPaymentRoute::AGENT_DEFAULT,
                    'updateRoute' => [
                        'name'       => 'grp.models.supplier.payment_route.update',
                        'parameters' => $supplier->id,
                    ],
                ],
            ],
        ];
    }

    protected function supplierCurrencyChangeConfirmation(Supplier $supplier): ?array
    {
        $numberProducts = $supplier->supplierProducts()->count();
        if ($numberProducts === 0) {
            return null;
        }

        $currencyCode = $supplier->currency->code;

        return [
            'title'       => __('This supplier has :count products', ['count' => $numberProducts]),
            'description' => __('Their costs are saved in :currency. What should happen to them in the new currency?', ['currency' => $currencyCode]),
            'yesLabel'    => __('Change currency'),
            'choiceField' => 'products_currency',
            'choices'     => [
                [
                    'value'       => 'relabel',
                    'label'       => __('Keep the numbers, they were already in the new currency'),
                    'description' => __('Use this when :currency was a mistake: a cost of 100 stays 100, only the currency changes.', ['currency' => $currencyCode]),
                ],
                [
                    'value'       => 'convert',
                    'label'       => __("Convert the costs at today's exchange rate"),
                    'description' => __('Use this when the supplier really changed currency: every cost is recalculated from :currency.', ['currency' => $currencyCode]),
                ],
            ],
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    protected function relationshipContactEditField(Supplier $supplier): array
    {
        if (!request()->user()?->authTo('supply-chain.edit')) {
            return [];
        }

        return [
            'relationship_contact_user_id' => [
                'type'        => 'select',
                'label'       => __('Main relationship contact'),
                'information' => __('Labelled Main among the contacts on the supplier portal. Choose one of its portal contacts, or David Hardy or Tomas Belan'),
                'placeholder' => __('Select one of the portal contacts'),
                'options'     => array_map(
                    fn (array $option) => ['value' => $option['value'], 'label' => $option['organisations'] ? $option['label'].' ('.implode(', ', $option['organisations']).')' : $option['label']],
                    SetSuppliersRelationshipContact::contactOptions(collect([$supplier]))
                ),
                'value'       => $supplier->relationship_contact_user_id,
                'searchable'  => true,
                'mode'        => 'single',
            ],
        ];
    }
}
