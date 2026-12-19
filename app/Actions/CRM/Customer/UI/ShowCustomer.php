<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 20 Jun 2023 20:32:25 Malaysia Time, Pantai Lembeng, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\CRM\Customer\UI;

use App\Actions\CRM\Customer\StoreCustomerProductFromArtefact;
use App\Actions\CRM\Customer\PdfCustomerLetterOfAuthorisation;
use App\Actions\Accounting\CreditTransaction\UI\IndexCreditTransactions;
use App\Actions\Accounting\Payment\UI\IndexPayments;
use App\Actions\Catalogue\Shop\UI\ShowShop;
use App\Actions\Comms\BackInStockReminder\UI\IndexCustomerBackInStockReminders;
use App\Actions\Comms\DispatchedEmail\UI\IndexDispatchedEmails;
use App\Actions\Chat\ChatSession\StartCustomerEmailChat;
use App\Actions\CRM\CustomerEmailTemplate\GetCustomerEmailTemplateValues;
use App\Actions\CRM\CustomerEmailTemplate\SeedShopCustomerEmailTemplates;
use App\Models\CRM\CustomerEmailTemplate;
use App\Actions\CRM\Favourite\UI\IndexCustomerFavourites;
use App\Actions\Discounts\Offer\UI\IndexOffers;
use App\Actions\Helpers\History\UI\IndexHistory;
use App\Actions\Retina\Dropshipping\ApiToken\UI\IndexRetinaApiRequests;
use App\Http\Resources\Api\RetinaApiRequestsResource;
use App\Actions\Helpers\Media\UI\IndexAttachments;
use App\Actions\Ordering\Order\UI\IndexOrders;
use App\Actions\OrgAction;
use App\Actions\Traits\Actions\WithActionButtons;
use App\Actions\Traits\Authorisations\WithCRMAuthorisation;
use App\Actions\Traits\WithMarginData;
use App\Actions\Traits\WithWebUserMeta;
use App\Actions\UI\Dashboards\ShowGroupDashboard;
use App\Actions\Retina\UI\Dashboard\GetRetinaB2BDashboardInsights;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Actions\CRM\Customer\Inserts\GetCustomerInsertFiles;
use App\Enums\UI\CRM\CustomerDropshippingTabsEnum;
use App\Enums\UI\CRM\CustomerTabsEnum;
use App\Actions\CRM\ShoppingAssistant\GetShoppingAssistantReport;
use App\Actions\Web\ShoppingAssistant\UI\ShowShoppingAssistantPerformance;
use App\Http\Resources\Web\ShoppingAssistantConversationsResource;
use App\Actions\CRM\Customer\GetCustomerCommunications;
use App\Http\Resources\Accounting\CreditTransactionsResource;
use App\Http\Resources\Accounting\PaymentsResource;
use App\Http\Resources\CRM\CustomerBackInStockRemindersResource;
use App\Http\Resources\CRM\CustomerBespokeProductsResource;
use App\Http\Resources\CRM\CustomerFavouritesResource;
use App\Http\Resources\CRM\CustomerReorderProductsResource;
use App\Http\Resources\CRM\CustomersResource;
use App\Http\Resources\Catalogue\OffersResource;
use App\Http\Resources\Helpers\Attachment\AttachmentsResource;
use App\Http\Resources\History\HistoryResource;
use App\Http\Resources\Mail\DispatchedEmailsResource;
use App\Models\Catalogue\Shop;
use App\Models\CRM\Customer;
use App\Models\SysAdmin\Organisation;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use App\Actions\Helpers\SalesChannel\GetSalesChannelOptions;
use App\Actions\Traits\HasGrData;
use App\Enums\UI\NotesEnum;
use Illuminate\Support\Arr;

class ShowCustomer extends OrgAction
{
    use WithActionButtons;
    use WithWebUserMeta;
    use WithCustomerSubNavigation;
    use WithCRMAuthorisation;
    use HasGrData;
    use WithCustomerPagePermissions;
    use WithMarginData;

    private Organisation|Shop $parent;

    public function handle(Customer $customer): Customer
    {
        return $customer;
    }

    public function inOrganisation(Organisation $organisation, Customer $customer, ActionRequest $request): Customer
    {
        $this->parent = $organisation;
        $this->initialisation($organisation, $request)
            ->withTab($customer->shop->type == ShopTypeEnum::DROPSHIPPING ? CustomerDropshippingTabsEnum::values() : CustomerTabsEnum::values());

        return $this->handle($customer);
    }


    public function asController(Organisation $organisation, Shop $shop, Customer $customer, ActionRequest $request): Customer
    {
        $this->parent = $shop;
        $this->initialisationFromShop($shop, $request)
            ->withTab($customer->shop->type == ShopTypeEnum::DROPSHIPPING ? CustomerDropshippingTabsEnum::values() : CustomerTabsEnum::values());

        return $this->handle($customer);
    }

    public function htmlResponse(Customer $customer, ActionRequest $request): Response
    {
        $tabs         = $customer->shop->type == ShopTypeEnum::DROPSHIPPING ? CustomerDropshippingTabsEnum::class : CustomerTabsEnum::class;
        $navigation   = $tabs::navigation();
        if ($customer->shop->type == ShopTypeEnum::EXTERNAL) {
            $navigation = Arr::only($navigation, [
                CustomerTabsEnum::SHOWCASE->value,
                CustomerTabsEnum::TIMELINE->value,
                CustomerTabsEnum::HISTORY->value,
            ]);
        }
        if ($customer->shop->type != ShopTypeEnum::B2B) {
            unset($navigation[CustomerTabsEnum::RETINA_DASHBOARD->value]);
        }
        $bespokeProducts = isset($navigation[CustomerTabsEnum::BESPOKE_PRODUCTS->value]) ? IndexCustomerBespokeProducts::exclusiveProducts($customer)->count() : 0;
        if ($bespokeProducts) {
            $navigation[CustomerTabsEnum::BESPOKE_PRODUCTS->value]['number'] = $bespokeProducts;
        } else {
            unset($navigation[CustomerTabsEnum::BESPOKE_PRODUCTS->value]);
        }
        $withBespokeCost = $bespokeProducts > 0 && $this->canSeeMargins($customer->shop);
        $canSeeMerlin = $tabs === CustomerTabsEnum::class && $this->canSeeMerlin($customer, $request);
        if (!$canSeeMerlin) {
            unset($navigation[CustomerTabsEnum::MERLIN->value]);
        }
        $showsInserts = $tabs === CustomerDropshippingTabsEnum::class && $customer->shop->hasPackagingAndInserts();
        if (!$showsInserts) {
            unset($navigation[CustomerDropshippingTabsEnum::INSERTS->value]);
        }
        $shopMeta = [];
        if ($this->parent instanceof Shop && $this->parent->type == ShopTypeEnum::DROPSHIPPING) {
            unset($navigation[$tabs::FAVOURITES->value]);
            unset($navigation[$tabs::REMINDERS->value]);
        }
        $subNavigation = function () use ($customer, $request) {
            if (!$this->parent instanceof Shop) {
                return null;
            }

            return $this->parent->type == ShopTypeEnum::DROPSHIPPING
                ? $this->getCustomerDropshippingSubNavigation($customer, $request)
                : $this->getCustomerSubNavigation($customer, $request);
        };

        if ($request->route()->getName() == 'customers.show') {
            $shopMeta = [
                'route'    => ['shops.show', $customer->shop->slug],
                'name'     => $customer->shop->code,
                'leftIcon' => [
                    'icon'    => 'fal fa-store-alt',
                    'tooltip' => __('Shop'),
                ],
            ];
        }

        $grData = $this->getGrData($customer);
        $permissions = $this->getCustomerPagePermissions($request->user(), $customer);
        $canMakeCustomProduct = $permissions['edit'] && $customer->organisation->productions()->exists();
        $canEmailCustomer = StartCustomerEmailChat::canBeStartedBy($request->user(), $customer);

        return Inertia::render(
            'Org/Shop/CRM/Customer',
            [
                'title'            => __('Customer') . ' #' . $customer->reference,
                'breadcrumbs'      => fn () => $this->getBreadcrumbs(
                    $request->route()->getName(),
                    $request->route()->originalParameters()
                ),
                'navigation'       => fn () => [
                    'previous' => $this->getPrevious($customer, $request),
                    'next'     => $this->getNext($customer, $request),
                ],
                'sales_channels'   => fn () => GetSalesChannelOptions::make()->getOptions($customer->shop),
                'can_add_order'    => $this->shop->type == ShopTypeEnum::B2B
                    && $request->user()->authTo("orders.{$this->shop->id}.edit"),
                'can_email_customer' => $canEmailCustomer,
                'email_templates'    => Inertia::optional(fn () => $canEmailCustomer ? $this->emailTemplates($customer) : []),
                'email_template_values' => Inertia::optional(fn () => $canEmailCustomer ? GetCustomerEmailTemplateValues::run($customer, $request->user()) : []),
                'permissions'        => $permissions,
                'can_make_custom_product' => $canMakeCustomProduct,
                'custom_product_artefacts' => Inertia::optional(fn () => $canMakeCustomProduct ? StoreCustomerProductFromArtefact::artefactOptions($customer) : []),
                'custom_product_artefact_id' => $request->integer('custom_product_artefact') ?: null,
                'customer_email'     => $customer->email,
                'emailCustomerRoute' => [
                    'name'       => 'grp.models.customer.email_chat.store',
                    'parameters' => ['customer' => $customer->id],
                ],
                'gr_data'          => $grData,
                'staff_task'       => ['model_type' => 'Customer', 'model_id' => $customer->id],
                'pageHead'         => fn () => [
                    'title'         => $customer->name,
                    'icon'          => [
                        'icon'  => ['fal', 'fa-user'],
                        'title' => __('Customer')
                    ],
                    'afterTitle'    => [
                        'label' => '#'.$customer->reference,
                    ],
                    'meta'          => array_filter([
                        $shopMeta,
                        $this->getWebUserMeta($customer, $request)
                    ]),
                    'actions'       => array_values(array_filter([
                        PdfCustomerLetterOfAuthorisation::isAvailable($customer->shop) && $request->route()->getName() == 'grp.org.shops.show.crm.customers.show' ? [
                            'type'    => 'button',
                            'style'   => 'tertiary',
                            'label'   => __('Letter of authorisation'),
                            'icon'    => 'fal fa-file-pdf',
                            'target'  => '_blank',
                            'route'   => [
                                'name'       => 'grp.org.shops.show.crm.customers.show.letter_of_authorisation.pdf',
                                'parameters' => array_values($request->route()->originalParameters())
                            ]
                        ] : null,
                        $permissions['edit_customer'] ? [
                            'key'     => 'edit_customer',
                            'type'    => 'button',
                            'style'   => 'edit',
                            'tooltip' => $customer->shop->type === ShopTypeEnum::EXTERNAL ? __('Edit tax number') : __('Edit Customer'),
                            'route'   => [
                                'name'       => 'grp.org.shops.show.crm.customers.edit',
                                'parameters' => array_values($request->route()->originalParameters())
                            ]
                        ] : null,
                    ])),
                    'subNavigation' => $subNavigation(),
                    'iconRight' => $customer->is_vip ? [
                        'tooltip' => __('VIP Customer'),
                        'icon' => 'fas fa-star',
                        'color' => '#FFC000'
                    ] : []
                ],
                'notes'            => $customer->shop->type !== ShopTypeEnum::EXTERNAL ? $this->getCustomerNotes($customer, $permissions['edit']) : null,
                'updateRoute'      => [
                    'name'       => 'grp.models.customer.update',
                    'parameters' => [
                        'customer' => $customer->id
                    ]
                ],
                'attachmentRoutes' => [
                    'attachRoute' => [
                        'name'       => 'grp.models.customer.attachment.attach',
                        'parameters' => [
                            'customer' => $customer->id,
                        ]
                    ],
                    'detachRoute' => [
                        'name'       => 'grp.models.customer.attachment.detach',
                        'parameters' => [
                            'customer' => $customer->id,
                        ],
                        'method'     => 'delete'
                    ]
                ],
                'tabs'             => [
                    'current'    => $this->tab,
                    'navigation' => $navigation

                ],
                'accounting'       => [
                    'balance'             => $customer->balance,
                    'credit_transactions' => $customer->stats->number_credit_transactions
                ],
                'shop_data'        => [
                    'customer_id'   => $customer->id,
                    'id'            => $customer->shop->id,
                    'name'          => $customer->shop->name,
                    'slug'          => $customer->shop->slug,
                    'type'          => $customer->shop->type,
                    'organisation'  => $customer->organisation->slug,
                    'currency_code' => $customer->shop->currency->code,
                    'default_dates' => [
                        'start' => now()->toDateString(),
                        'end'   => now()->addDays(7)->toDateString(),
                    ],
                ],

                $tabs::SHOWCASE->value            => $this->tab == $tabs::SHOWCASE->value ?
                    fn () => GetCustomerShowcase::run($customer, $permissions)
                    : Inertia::optional(fn () => GetCustomerShowcase::run($customer, $permissions)),
                $tabs::TIMELINE->value            => match ($this->tab) {
                    $tabs::TIMELINE->value => fn () => GetCustomerTimeline::run($customer),
                    $tabs::SHOWCASE->value => fn () => GetCustomerTimeline::run($customer, GetCustomerTimeline::SHOWCASE_EVENTS),
                    default                => Inertia::optional(fn () => GetCustomerTimeline::run($customer)),
                },

                $tabs::COMMUNICATIONS->value      => $this->tab == $tabs::COMMUNICATIONS->value ?
                    fn () => GetCustomerCommunications::run($customer)
                    : Inertia::optional(fn () => GetCustomerCommunications::run($customer)),

                CustomerTabsEnum::JOURNEY->value  => $this->tab == CustomerTabsEnum::JOURNEY->value ?
                    fn () => GetCustomerJourney::run($customer)
                    : Inertia::optional(fn () => GetCustomerJourney::run($customer)),

                CustomerTabsEnum::RETINA_DASHBOARD->value => $this->tab == CustomerTabsEnum::RETINA_DASHBOARD->value ?
                    fn () => $this->getRetinaDashboard($customer)
                    : Inertia::optional(fn () => $this->getRetinaDashboard($customer)),

                CustomerDropshippingTabsEnum::INSERTS->value => $showsInserts ? ($this->tab == CustomerDropshippingTabsEnum::INSERTS->value ?
                    fn () => $this->getInsertsTab($customer, $permissions)
                    : Inertia::optional(fn () => $this->getInsertsTab($customer, $permissions))) : null,

                $tabs::API_REQUESTS->value => $this->tab == $tabs::API_REQUESTS->value ?
                    fn () => RetinaApiRequestsResource::collection(IndexRetinaApiRequests::run($customer, $tabs::API_REQUESTS->value))
                    : Inertia::optional(fn () => RetinaApiRequestsResource::collection(IndexRetinaApiRequests::run($customer, $tabs::API_REQUESTS->value))),
                $tabs::HISTORY->value             => $this->tab == $tabs::HISTORY->value ?
                    fn () => HistoryResource::collection(IndexHistory::run($customer, $tabs::HISTORY->value))
                    : Inertia::optional(fn () => HistoryResource::collection(IndexHistory::run($customer, $tabs::HISTORY->value))),
                $tabs::ATTACHMENTS->value         => $this->tab == $tabs::ATTACHMENTS->value ?
                    fn () => AttachmentsResource::collection(IndexAttachments::run($customer))
                    : Inertia::optional(fn () => AttachmentsResource::collection(IndexAttachments::run($customer))),
                $tabs::PAYMENTS->value            => $this->tab == $tabs::PAYMENTS->value ?
                    fn () => PaymentsResource::collection(IndexPayments::run($customer, $tabs::PAYMENTS->value))
                    : Inertia::optional(fn () => PaymentsResource::collection(IndexPayments::run($customer))),
                $tabs::CREDIT_TRANSACTIONS->value => $this->tab == $tabs::CREDIT_TRANSACTIONS->value ?
                    fn () => CreditTransactionsResource::collection(IndexCreditTransactions::run($customer))
                    : Inertia::optional(fn () => CreditTransactionsResource::collection(IndexCreditTransactions::run($customer))),
                $tabs::FAVOURITES->value          => $this->tab == $tabs::FAVOURITES->value ?
                    fn () => CustomerFavouritesResource::collection(IndexCustomerFavourites::run($customer))
                    : Inertia::optional(fn () => CustomerFavouritesResource::collection(IndexCustomerFavourites::run($customer))),
                CustomerTabsEnum::REORDERS->value            => $this->tab == CustomerTabsEnum::REORDERS->value ?
                    fn () => CustomerReorderProductsResource::collection(IndexCustomerReorderProducts::run($customer, CustomerTabsEnum::REORDERS->value))
                    : Inertia::optional(fn () => CustomerReorderProductsResource::collection(IndexCustomerReorderProducts::run($customer, CustomerTabsEnum::REORDERS->value))),
                CustomerTabsEnum::BESPOKE_PRODUCTS->value    => $this->tab == CustomerTabsEnum::BESPOKE_PRODUCTS->value ?
                    fn () => CustomerBespokeProductsResource::collection(IndexCustomerBespokeProducts::run($customer, CustomerTabsEnum::BESPOKE_PRODUCTS->value, $withBespokeCost))
                    : Inertia::optional(fn () => CustomerBespokeProductsResource::collection(IndexCustomerBespokeProducts::run($customer, CustomerTabsEnum::BESPOKE_PRODUCTS->value, $withBespokeCost))),
                $tabs::REMINDERS->value           => $this->tab == $tabs::REMINDERS->value ?
                    fn () => CustomerBackInStockRemindersResource::collection(IndexCustomerBackInStockReminders::run($customer))
                    : Inertia::optional(fn () => CustomerBackInStockRemindersResource::collection(IndexCustomerBackInStockReminders::run($customer))),
                $tabs::DISPATCHED_EMAILS->value   => $this->tab == $tabs::DISPATCHED_EMAILS->value ?
                    fn () => DispatchedEmailsResource::collection(IndexDispatchedEmails::run($customer))
                    : Inertia::optional(fn () => DispatchedEmailsResource::collection(IndexDispatchedEmails::run($customer))),

                CustomerTabsEnum::MERLIN->value => $canSeeMerlin ? ($this->tab == CustomerTabsEnum::MERLIN->value ?
                    fn () => ShoppingAssistantConversationsResource::collection(ShowShoppingAssistantPerformance::make()->customerConversations($customer, CustomerTabsEnum::MERLIN->value))
                    : Inertia::optional(fn () => ShoppingAssistantConversationsResource::collection(ShowShoppingAssistantPerformance::make()->customerConversations($customer, CustomerTabsEnum::MERLIN->value)))) : null,
                'merlin_meta' => $canSeeMerlin ? [
                    'routes'        => ['conversation' => ['name' => 'grp.org.shops.show.ai_salesman.conversations.show', 'parameters' => ['organisation' => $customer->organisation->slug, 'shop' => $customer->shop->slug]]],
                    'currency'      => $customer->shop->currency->code,
                    'cost_currency' => GetShoppingAssistantReport::make()->usdRate($customer->shop->currency->code) === null ? 'USD' : $customer->shop->currency->code,
                ] : null,

                $tabs::OFFERS->value   => $this->tab == $tabs::OFFERS->value ?
                    fn () => OffersResource::collection(IndexOffers::run($customer, $tabs::OFFERS->value))
                    : Inertia::optional(fn () => OffersResource::collection(IndexOffers::run($customer, $tabs::OFFERS->value))),
            ]
        )
        ->table(IndexOrders::make()->tableStructure($customer))
        ->table(IndexCustomerFavourites::make()->tableStructure(parent: $customer, prefix: $tabs::FAVOURITES->value))
        ->table(IndexCustomerBackInStockReminders::make()->tableStructure($customer, $tabs::REMINDERS->value))
        ->table(IndexCustomerReorderProducts::make()->tableStructure(CustomerTabsEnum::REORDERS->value))
        ->table(IndexCustomerBespokeProducts::make()->tableStructure(CustomerTabsEnum::BESPOKE_PRODUCTS->value, $withBespokeCost))
        ->table(IndexPayments::make()->tableStructure($customer, prefix: $tabs::PAYMENTS->value))
        ->table(IndexAttachments::make()->tableStructure($tabs::ATTACHMENTS->value))
        ->table(IndexDispatchedEmails::make()->tableStructure($customer, $tabs::DISPATCHED_EMAILS->value))
        ->table(IndexCreditTransactions::make()->tableStructure($customer, $tabs::CREDIT_TRANSACTIONS->value))
        ->table(IndexOffers::make()->tableStructure(parent: $customer, prefix: $tabs::OFFERS->value))
        ->table(IndexRetinaApiRequests::make()->tableStructure($tabs::API_REQUESTS->value))
        ->table(IndexHistory::make()->tableStructure($tabs::HISTORY->value, model: $customer))
        ->table(ShowShoppingAssistantPerformance::make()->tableStructure(websiteLocked: true, prefix: CustomerTabsEnum::MERLIN->value, customerLocked: true));
    }


    /**
     * @param array<string, bool> $permissions
     *
     * @return array<string, mixed>
     */
    private function getInsertsTab(Customer $customer, array $permissions): array
    {
        return [
            'leaflets'         => GetCustomerInsertFiles::run($customer),
            'can_edit'         => $permissions['edit'] || request()->user()->authTo("orders.{$customer->shop_id}.edit"),
            'store_file_route' => [
                'name'       => 'grp.models.customer.insert_file.store',
                'parameters' => ['customer' => $customer->id],
            ],
            'customer_id'      => $customer->id,
        ];
    }

    public function jsonResponse(Customer $customer): CustomersResource
    {
        return new CustomersResource($customer);
    }


    /**
     * @return array<int, array{id: int, name: string, subject: string, body: string, update_route: array{name: string, parameters: array<string, int>}}>
     */
    private function emailTemplates(Customer $customer): array
    {
        SeedShopCustomerEmailTemplates::run($customer->shop);

        return $customer->shop->customerEmailTemplates()->get()
            ->map(fn (CustomerEmailTemplate $template) => [
                'id'           => $template->id,
                'name'         => $template->name,
                'subject'      => $template->subject,
                'body'         => $template->body,
                'update_route' => [
                    'name'       => 'grp.models.shop.customer_email_template.update',
                    'parameters' => ['shop' => $customer->shop_id, 'customerEmailTemplate' => $template->id],
                ],
            ])->all();
    }

    public function getCustomerNotes(Customer $customer, bool $editable): array
    {
        return [
            "note_list" => [
                [
                    "label"       => NotesEnum::INTERNAL->label(),
                    "note"        => $customer->internal_notes ?? '',
                    "information" => __("This note is only visible to staff members. Staff can communicate with each other about the customer."),
                    "editable"    => $editable,
                    "field"       => "internal_notes",
                    ...NotesEnum::INTERNAL->boilerPlate()
                ],
                [
                    "label"       => __("Warehouse Note (Permanent)"),
                    "note"        => $customer->warehouse_internal_notes ?? '',
                    "information" => __("Will be put on every Order private note. Visible only to customer service and warehouse's staff."),
                    "editable"    => $editable,
                    "field"       => "warehouse_internal_notes",
                    ...NotesEnum::WAREHOUSE->boilerPlate()
                ],
                [
                    "label"       => __("Shipping Label (Permanent)"),
                    "note"        => $customer->shipping_notes ?? '',
                    "information" => __("Printed on the shipping label of every new order unless the customer writes their own label note. First 34 characters."),
                    "editable"    => $editable,
                    "field"       => "shipping_notes",
                    ...NotesEnum::SHIPPING_LABEL->boilerPlate()
                ]
            ],
            "temporary_note"   => [
                "label"         => NotesEnum::WAREHOUSE_TEMPORARY->label(),
                "note"          => $customer->warehouse_temporary_notes ?? '',
                "information"   => __("Will be put on the next Order private note"),
                "editable"      => $editable,
                "field"         => "warehouse_temporary_notes",
                "updateRoute"   => [
                    'name'       => 'grp.models.customer.update',
                    'parameters' => [
                        'customer' => $customer->id
                    ]
                ],
                ...NotesEnum::WAREHOUSE_TEMPORARY->boilerPlate()
            ]
        ];
    }

    public function getBreadcrumbs(string $routeName, array $routeParameters, string $suffix = ''): array
    {
        $headCrumb = function (Customer $customer, array $routeParameters, ?string $suffix = null) {
            return [
                [

                    'type'           => 'modelWithIndex',
                    'modelWithIndex' => [
                        'index' => [
                            'route' => $routeParameters['index'],
                            'label' => __('Customers')
                        ],
                        'model' => [
                            'route' => $routeParameters['model'],
                            'label' => $customer->name,
                        ],

                    ],
                    'suffix'         => $suffix

                ],
            ];
        };

        $customer = Customer::where('slug', $routeParameters['customer'])->first();

        return match ($routeName) {
            'grp.org.customers.show',
            => array_merge(
                ShowGroupDashboard::make()->getBreadcrumbs(),
                $headCrumb(
                    $customer,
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

            'grp.org.shops.show.crm.customers.show',
            'grp.org.shops.show.crm.customers.edit',
            'grp.org.shops.show.crm.customers.show.customer_sales_channels.index',
            'grp.org.shops.show.crm.customers.show.customer_sales_channels.show',
            'grp.org.shops.show.crm.customers.show.customer_sales_channels.show.portfolios.index',
            'grp.org.shops.show.crm.customers.show.customer_sales_channels.show.customer_clients.index',
            'grp.org.shops.show.crm.customers.show.customer_sales_channels.show.orders.index'
            => array_merge(
                ShowShop::make()->getBreadcrumbs(Arr::only($routeParameters, ['organisation', 'shop'])),
                $headCrumb(
                    $customer,
                    [
                        'index' => [
                            'name'       => 'grp.org.shops.show.crm.customers.index',
                            'parameters' => Arr::only($routeParameters, ['organisation', 'shop'])
                        ],
                        'model' => [
                            'name'       => 'grp.org.shops.show.crm.customers.show',
                            'parameters' => Arr::only($routeParameters, ['organisation', 'shop', 'customer'])
                        ]
                    ],
                    $suffix
                )
            ),
            default => []
        };
    }

    public function getPrevious(Customer $customer, ActionRequest $request): ?array
    {
        $previous = Customer::where('slug', '<', $customer->slug)->when(true, function ($query) {
            if ($this->parent instanceof Organisation) {
                $query->where('customers.organisation_id', $this->parent->id);
            } elseif ($this->parent instanceof Shop) {
                $query->where('customers.shop_id', $this->parent->id);
            }
        })->orderBy('slug', 'desc')->first();

        return $this->getNavigation($previous, $request->route()->getName());
    }

    public function getNext(Customer $customer, ActionRequest $request): ?array
    {
        $next = Customer::where('slug', '>', $customer->slug)->when(true, function ($query) {
            if ($this->parent instanceof Organisation) {
                $query->where('customers.organisation_id', $this->parent->id);
            } elseif ($this->parent instanceof Shop) {
                $query->where('customers.shop_id', $this->parent->id);
            }
        })->orderBy('slug')->first();

        return $this->getNavigation($next, $request->route()->getName());
    }

    private function getNavigation(?Customer $customer, string $routeName): ?array
    {
        if (!$customer) {
            return null;
        }

        return match ($routeName) {
            'grp.org.customers.show' => [
                'label' => $customer->name,
                'route' => [
                    'name'       => $routeName,
                    'parameters' => [
                        'organisation' => $customer->organisation->slug,
                        'customer'     => $customer->slug
                    ]

                ]
            ],
            'grp.org.shops.show.crm.customers.show' => [
                'label' => $customer->name,
                'route' => [
                    'name'       => $routeName,
                    'parameters' => [
                        'organisation' => $customer->organisation->slug,
                        'shop'         => $customer->shop->slug,
                        'customer'     => $customer->slug
                    ]

                ]
            ]
        };
    }

    /**
     * Merlin tab: the customer talked to the AI shopping assistant and the user can open its conversations.
     */
    private function canSeeMerlin(Customer $customer, ActionRequest $request): bool
    {
        return $customer->shop->website
            && $request->user()->authTo(["websites-view.{$customer->organisation_id}", "web.{$customer->shop_id}.view", 'group-webmaster.view'])
            && ShowShoppingAssistantPerformance::customerHasConversations($customer);
    }

    private function getRetinaDashboard(Customer $customer): ?array
    {
        if ($customer->shop->type != ShopTypeEnum::B2B) {
            return null;
        }

        return GetRetinaB2BDashboardInsights::run($customer) + [
            'theme_colors' => Arr::get($customer->shop->website?->published_layout, 'theme.color', []),
        ];
    }
}
