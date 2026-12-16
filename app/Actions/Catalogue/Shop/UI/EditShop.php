<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 19 May 2023 11:40:54 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\Catalogue\Shop\UI;

use App\Actions\Ordering\Order\CheckClaimCompensation;
use App\Actions\Ordering\Order\UpdateState\SendOrderToWarehouse;
use App\Actions\CRM\Appointment\UI\WithAppointmentSettingsBlueprint;
use App\Actions\Retina\Dropshipping\Portfolio\ZentradaWebApi;
use App\Actions\CRM\CustomerClaim\GetCustomerClaimSettings;
use App\Actions\Comms\Email\SendChannelOrderOnHoldEmail;
use App\Actions\Comms\Email\SendOrderPaymentReminderEmail;
use App\Actions\Comms\Mailbox\WithCustomerMailboxBlueprint;
use App\Actions\Catalogue\Shop\External\Shopify\ConnectShopifyExternalShop;
use App\Actions\Catalogue\Shop\External\Shopify\GetShopifyOrdersInShop;
use App\Actions\Catalogue\Shop\External\Wix\AuthenticateWixExternalShop;
use App\Actions\CRM\Customer\GetCustomerStateByLastInvoice;
use App\Actions\CRM\Customer\GoogleAds\ConnectShopGoogleAds;
use App\Actions\CRM\Customer\PdfCustomerLetterOfAuthorisation;
use App\Actions\Helpers\Country\UI\GetCountriesOptions;
use App\Actions\Ordering\PreOrder\GetPreOrderText;
use App\Actions\Helpers\Currency\UI\GetCurrenciesOptions;
use App\Actions\Helpers\CurrencyExchange\GetCurrencyExchange;
use App\Actions\Helpers\Language\UI\GetLanguagesOptions;
use App\Actions\Chat\Reports\IsWithinWorkingHours;
use App\Actions\OrgAction;
use Illuminate\Support\Carbon;
use App\Enums\Catalogue\Review\ReviewAutoPublishingEnum;
use App\Enums\Catalogue\Review\ReviewContextEnum;
use App\Enums\Catalogue\Review\ReviewRatingDimensionEnum;
use App\Enums\Catalogue\Review\ReviewValidationScopeEnum;
use App\Models\Reviews\ReviewRatingLabel;
use App\Enums\Catalogue\MasterProductCategory\MasterProductCategoryTypeEnum;
use App\Enums\Catalogue\Shop\ShopEngineEnum;
use App\Actions\Catalogue\Shop\UpdateShop;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Dispatching\CrossDispatch\WarehouseRouterRuleEnum;
use App\Enums\Helpers\SerialReference\SerialReferenceModelEnum;
use App\Enums\Ordering\SalesChannel\SalesChannelTypeEnum;
use App\Http\Resources\Helpers\AddressFormFieldsResource;
use App\Models\Catalogue\Shop;
use App\Models\Helpers\SerialReference;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use App\Support\Forms\SesConfigurationBlueprint;
use Exception;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use App\Models\Ordering\SalesChannel;

class EditShop extends OrgAction
{
    use WithAppointmentSettingsBlueprint;
    use WithCustomerMailboxBlueprint;
    public function authorize(ActionRequest $request): bool
    {
        return $request->user()->authTo(['org-admin.'.$this->organisation->id, 'shop-admin.'.$this->shop->id]);
    }

    public function handle(Shop $shop): Shop
    {
        return $shop;
    }

    public function asController(Organisation $organisation, Shop $shop, ActionRequest $request): Shop
    {
        $this->initialisationFromShop($shop, $request);

        return $this->handle($shop);
    }

    /**
     * @throws Exception
     */
    public function htmlResponse(Shop $shop, ActionRequest $request): Response
    {
        $mergedBannedCountryRegions = $shop->banned_country_regions;

        $signature  = PdfCustomerLetterOfAuthorisation::media($shop, 'signature');
        $letterLogo = PdfCustomerLetterOfAuthorisation::media($shop, 'logo');

        $invoiceSerialReference = SerialReference::where('model', SerialReferenceModelEnum::INVOICE)
            ->where('container_type', 'Shop')
            ->where('container_id', $shop->id)->first();


        $refundSerialReference = SerialReference::where('model', SerialReferenceModelEnum::REFUND)
            ->where('container_type', 'Shop')
            ->where('container_id', $shop->id)->first();

        $firstMasterFamily = $shop->masterShop?->masterProductCategories()
            ->where('type', MasterProductCategoryTypeEnum::FAMILY)
            ->orderBy('id')
            ->first();

        $helpPortalFields = [
            'portal_link' => [
                'type'        => 'input',
                'placeholder' => 'https://example.com',
                'label'       => __('Portal Link'),
                'value'       => Arr::get($shop->settings, 'portal.link', ''),
            ]
        ];

        // Disable Widget_Key input if the shop doesn't have any related website
        if ($shop->website) {
            $helpPortalFields['widget_key'] = [
                'type'        => 'input',
                'placeholder' => 'xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx',
                'label'       => __('Widget Key'),
                'value'       => Arr::get($shop->website->settings, 'jira_help_desk_widget'),
            ];
        }

        $isExternal = $shop->type === ShopTypeEnum::EXTERNAL;

        $isWixConnected = $shop->engine === ShopEngineEnum::WIX && $shop->wixUser()->exists();

        $externalShopifyUser   = $shop->engine === ShopEngineEnum::SHOPIFY ? $shop->externalShopifyUser : null;
        $isShopifyDropshipping = (bool) $externalShopifyUser?->customer_id;
        $isShopifyConnected    = $externalShopifyUser && !$isShopifyDropshipping && str_starts_with((string) $externalShopifyUser->password, ConnectShopifyExternalShop::SHOPIFY_ACCESS_TOKEN_PREFIX);
        $shopifyAuthUrl        = $externalShopifyUser && !$isShopifyDropshipping ? ConnectShopifyExternalShop::make()->getAuthUrl($externalShopifyUser) : null;
        $shopifyBlockedReason  = $externalShopifyUser ? ConnectShopifyExternalShop::make()->getShopifyExternalShopBlockedReason($externalShopifyUser) : null;
        $wixInstallUrl  = $shop->engine === ShopEngineEnum::WIX ? AuthenticateWixExternalShop::make()->getInstallUrlForShop($shop) : null;

        $isGoogleAdsConnected = filled(Arr::get($shop->settings, 'google_ads.refresh_token'));


        $googleAdsLastSyncInformation = '';
        if ($lastSync = Arr::get($shop->settings, 'google_ads.last_sync')) {
            $googleAdsLastSyncInformation = ' ' . __('Last sync: :at, uploaded :uploaded, removed :removed.', [
                'at'       => Arr::get($lastSync, 'at'),
                'uploaded' => Arr::get($lastSync, 'uploaded', 0),
                'removed'  => Arr::get($lastSync, 'removed', 0),
            ]);
        }

        $viewContactOptionsPanel = (bool) Arr::get($shop->settings, 'chat.view_contact_options_panel', false);
        $enableWhatsapp = (bool) Arr::get($shop->settings, 'whatsapp.enabled', false);
        $whatsappLastStatusCheck = Arr::get($shop->settings, 'whatsapp.last_status_check');
        $whatsappRouteParameters = [
            'organisation' => $shop->organisation->slug,
            'shop'         => $shop->slug,
        ];

        $allowedBlueprintLabels = [
            __('Faire Settings'),
            __('Shopify Settings'),
            __('Wix Settings'),
            __('Chat widget'),
            __('Appointment settings'),
            __('Zoom'),
            __('Google Calendar & Meet'),
            __('Meta Ads'),
            __('Social media (Meta)'),
        ];
        $salesChannels          = SalesChannel::orderBy('id')->get();
        $salesChannelFields     = [];
        /** @var SalesChannel $channel */
        foreach ($salesChannels as $channel) {
            if ($channel->type == SalesChannelTypeEnum::WEBSITE || $channel->type == SalesChannelTypeEnum::NA) {
                continue;
            }
            $salesChannelFields['sales_channel_'.$channel->id] = [
                'label'       => __($channel->name),
                'type'        => 'toggle',
                'value'       => $shop->salesChannels->contains($channel->id),
                'information' => __('Enable the :name sales channel. Active means it is available for this shop; inactive means it is not available for this shop.', ['name' => $channel->name]),
            ];
        }

        $formData = [
            'blueprint' => [
                [
                    'label'  => __('Shop details'),
                    'icon'   => 'fa-light fa-id-card',
                    'fields' => [
                        'code'  => [
                            'type'     => 'input',
                            'label'    => __('Code'),
                            'value'    => $shop->code,
                            'required' => true,
                        ],
                        'name'  => [
                            'type'     => 'input',
                            'label'    => __('Name'),
                            'value'    => $shop->name,
                            'required' => true,
                        ],
                        'short_name' => [
                            'type'        => 'input',
                            'label'       => __('Short name'),
                            'information' => __('Shown where space is tight, like the permissions grid'),
                            'value'       => $shop->short_name,
                        ],
                        "image" => [
                            "type"  => "avatar",
                            "label" => __("Logo"),
                            "value" => $shop->imageSources(320, 320)
                        ],

                        'contact_name'        => [
                            'type'  => 'input',
                            'label' => __('Contact name'),
                            'value' => $shop->contact_name,
                        ],
                        'company_name'        => [
                            'type'  => 'input',
                            'label' => __('Company name'),
                            'value' => $shop->company_name,
                        ],
                        'email'               => [
                            'type'    => 'input',
                            'label'   => __('Email'),
                            'value'   => $shop->email,
                            'options' => [
                                'inputType' => 'email'
                            ]
                        ],
                        'phone'               => [
                            'type'  => 'phone',
                            'label' => __('Telephone'),
                            'value' => $shop->phone,
                        ],
                        'address'             => [
                            'type'    => 'address',
                            'label'   => __('Address'),
                            'value'   => AddressFormFieldsResource::make($shop->address)->getArray(),
                            'options' => [
                            ]
                        ],
                        'collection_address'  => [
                            'type'    => 'address',
                            'label'   => __('Collection address'),
                            'value'   => AddressFormFieldsResource::make($shop->collectionAddress)->getArray(),
                            'options' => [
                            ]
                        ],
                        'registration_number' => [
                            'type'  => 'input',
                            'label' => __('Registration number'),
                            'value' => $shop->data['registration_number'] ?? '',
                        ],
                        'vat_number'          => [
                            'type'  => 'input',
                            'label' => __('VAT number'),
                            'value' => $shop->data['vat_number'] ?? '',
                        ],
                    ]
                ],
                [
                    'label' => __('Verba'),
                    'icon' => 'fal fa-comments',
                    'fields' => [
                        'staff_chat_crm_user_ids' => [
                            'type' => 'multiselect-tags',
                            'label' => __('Ask CRM goes to'),
                            'options' => User::where('group_id', $shop->group_id)->where('status', true)->orderBy('contact_name')->get(['id', 'contact_name', 'username'])->map(fn ($user) => ['id' => $user->id, 'name' => $user->chatName()]),
                            'labelProp' => 'name',
                            'valueProp' => 'id',
                            'value' => Arr::get($shop->settings, 'staff_chat.crm_user_ids', []),
                        ],
                        'staff_chat_crm_backup_user_ids' => [
                            'type' => 'multiselect-tags',
                            'label' => __('Ask CRM backup'),
                            'options' => User::where('group_id', $shop->group_id)->where('status', true)->orderBy('contact_name')->get(['id', 'contact_name', 'username'])->map(fn ($user) => ['id' => $user->id, 'name' => $user->chatName()]),
                            'labelProp' => 'name',
                            'valueProp' => 'id',
                            'value' => Arr::get($shop->settings, 'staff_chat.crm_backup_user_ids', []),
                        ],
                        'staff_chat_warehouse_user_ids' => [
                            'type' => 'multiselect-tags',
                            'label' => __('Ask warehouse goes to'),
                            'options' => User::where('group_id', $shop->group_id)->where('status', true)->orderBy('contact_name')->get(['id', 'contact_name', 'username'])->map(fn ($user) => ['id' => $user->id, 'name' => $user->chatName()]),
                            'labelProp' => 'name',
                            'valueProp' => 'id',
                            'value' => Arr::get($shop->settings, 'staff_chat.warehouse_user_ids', []),
                        ],
                        'staff_chat_warehouse_backup_user_ids' => [
                            'type' => 'multiselect-tags',
                            'label' => __('Ask warehouse backup'),
                            'options' => User::where('group_id', $shop->group_id)->where('status', true)->orderBy('contact_name')->get(['id', 'contact_name', 'username'])->map(fn ($user) => ['id' => $user->id, 'name' => $user->chatName()]),
                            'labelProp' => 'name',
                            'valueProp' => 'id',
                            'value' => Arr::get($shop->settings, 'staff_chat.warehouse_backup_user_ids', []),
                        ],
                    ],
                ],
                [
                    'label'  => __('Properties'),
                    'icon'   => 'fa-light fa-fingerprint',
                    'fields' => [
                        'country_id'  => [
                            'type'        => 'select',
                            'label'       => __('Country'),
                            'placeholder' => __('Select your country'),
                            'value'       => $shop->country_id,
                            'options'     => GetCountriesOptions::run(),
                            'searchable'  => true
                        ],
                        'currency_id' => [
                            'type'        => 'select',
                            'label'       => __('Currency'),
                            'placeholder' => __('Select your currency'),
                            'required'    => true,
                            'value'       => $shop->currency_id,
                            'options'     => GetCurrenciesOptions::run(),
                            'searchable'  => true
                        ],
                    ],
                ],
                $shop->organisation->is_manufacturing_hub ? [
                    'label'  => __('Production'),
                    'icon'   => 'fal fa-industry',
                    'fields' => [
                        'send_orders_before_filled' => [
                            'label'       => __('Send orders to the warehouse before their bottles are filled'),
                            'type'        => 'toggle',
                            'value'       => SendOrderToWarehouse::sendsBeforeFilled($shop),
                            'information' => __('On: a paid order goes to the warehouse straight away and production fills its bottles meanwhile. Off: the order waits in submitted until every bottle is filled.'),
                        ],
                    ],
                ] : [],
                $shop->masterShop ? [
                    'label'  => __('Catalogue'),
                    'icon'   => 'fal fa-books',
                    'fields' => [
                        'collection_follow_master'                 => [
                            'label'       => __('Collection Content Follow Master'),
                            'type'        => 'toggle',
                            'value'       => data_get($shop->settings, 'catalog.collection_follow_master', false),
                            'information' => __('This would force all Collections under this shop to follow any updates done on master'),
                            'warningText' => __('Changing this would determine whether or not local changes will be overwritten when the master is updated. Are you sure you want to change it?')
                        ],
                        'department_follow_master'                 => [
                            'label'       => __('Department Content Follow Master'),
                            'type'        => 'toggle',
                            'value'       => data_get($shop->settings, 'catalog.department_follow_master', false),
                            'information' => __('This would force all Departments under this shop to follow any updates done on master'),
                            'warningText' => __('Changing this would determine whether or not local changes will be overwritten when the master is updated. Are you sure you want to change it?')
                        ],
                        'sub_department_follow_master'             => [
                            'label'       => __('Sub Department Content Follow Master'),
                            'type'        => 'toggle',
                            'value'       => data_get($shop->settings, 'catalog.sub_department_follow_master', false),
                            'information' => __('This would force all Sub Departments under this shop to follow any updates done on master'),
                            'warningText' => __('Changing this would determine whether or not local changes will be overwritten when the master is updated. Are you sure you want to change it?')
                        ],
                        'family_follow_master'                     => [
                            'label'       => __('Family Content Follow Master'),
                            'type'        => 'toggle',
                            'value'       => data_get($shop->settings, 'catalog.family_follow_master', false),
                            'information' => __('This would force all Families under this shop to follow any updates done on master'),
                            'warningText' => __('Changing this would determine whether or not local changes will be overwritten when the master is updated. Are you sure you want to change it?')
                        ],
                        'product_follow_master'                    => [
                            'label'       => __('Product Content Follow Master'),
                            'type'        => 'toggle',
                            'value'       => data_get($shop->settings, 'catalog.product_follow_master', false),
                            'information' => __('This would force all Products under this shop to follow any updates done on master'),
                            'warningText' => __('Changing this would determine whether or not local changes will be overwritten when the master is updated. Are you sure you want to change it?')
                        ],
                        'shopkeeper_in_charge_id'                  => [
                            'type'        => 'select',
                            'label'       => __('Shopkeeper in charge'),
                            'information' => __('Gets the tasks to update this shop\'s products when the master changes something the shop keeps its own copy of, such as the unit. Empty sends them to the products department.'),
                            'options'     => User::where('group_id', $shop->group_id)->where('status', true)->orderBy('contact_name')->get(['id', 'contact_name', 'username'])->map(fn ($user) => ['id' => $user->id, 'name' => $user->chatName()]),
                            'labelProp'   => 'name',
                            'valueProp'   => 'id',
                            'searchable'  => true,
                            'value'       => data_get($shop->settings, 'catalog.shopkeeper_in_charge_id'),
                        ],
                        'family_indexing_follow_master'            => [
                            'label'       => __('Family Page Product Index Follow Master'),
                            'type'        => 'toggle',
                            'value'       => data_get($shop->settings, 'catalog.family_indexing_follow_master', true),
                            'information' => __('This would force all Products under this shop to follow the family indexing updates done on master'),
                            'warningText' => __('Changing this would determine whether or not local changes will be overwritten when the master is updated. Are you sure you want to change it?')
                        ],
                        'family_order_follow_master'               => [
                            'label'       => __('Family Order In Website Follow Master'),
                            'type'        => 'toggle',
                            'value'       => data_get($shop->settings, 'catalog.family_order_follow_master', true),
                            'information' => __('This would force the order the families are listed in on the department, sub department and collection pages of this shop to follow the order set on master'),
                            'warningText' => __('Changing this would determine whether or not local changes will be overwritten when the master is updated. Are you sure you want to change it?')
                        ],
                        'collection_product_order_follow_master'   => [
                            'label'       => __('Collection Order In Website Follow Master'),
                            'type'        => 'toggle',
                            'value'       => data_get($shop->settings, 'catalog.collection_product_order_follow_master', true),
                            'information' => __('This would force the order the products and families are listed in on the collection pages of this shop to follow the order set on the master collection'),
                            'warningText' => __('Changing this would determine whether or not local changes will be overwritten when the master is updated. Are you sure you want to change it?')
                        ],
                        'related_product_follow_master'            => [
                            'label'            => __('Related Product Follow Master'),
                            'type'             => 'toggle',
                            'value'            => data_get($shop->settings, 'catalog.related_product_follow_master', false),
                            'information'      => __('This would force related products under this shop to follow any updates done on master'),
                            'warningText'      => __('Changing this would determine whether or not local changes will be overwritten when the master is updated. Are you sure you want to change it?'),
                            'description'      => [
                                __('Related products are the products that are recommended to customers when they view a product category page.'),
                                __('Enabling this would force all of this shop related products to follow master shop related products.'),
                                $firstMasterFamily ? __('You can setup the products listed in @manage_related_products@ (Family :familyCode)', ['familyCode' => $firstMasterFamily->code]) : '',
                            ],
                            'descriptionLinks' => [
                                'manage_related_products' => [
                                    'label' => __('related products tab'),
                                    'route' => $firstMasterFamily ? [
                                        'name'       => 'grp.masters.master_shops.show.master_families.show',
                                        'parameters' => [
                                            'masterShop'   => $shop->masterShop->slug,
                                            'masterFamily' => $firstMasterFamily->slug,
                                            'tab'          => 'related_products',
                                        ],
                                    ] : null,
                                ],
                            ],
                        ],
                        'related_product_categories_follow_master' => [
                            'label'       => __('Related Product Category Follow Master'),
                            'type'        => 'toggle',
                            'value'       => data_get($shop->settings, 'catalog.related_product_categories_follow_master', true),
                            'information' => __('This would force related product categories under this shop to follow any updates done on master'),
                            'warningText' => __('Changing this would determine whether or not local changes will be overwritten when the master is updated. Are you sure you want to change it?')
                        ],
                        'allow_stocks_to_be_shown_on_iris'  => [
                            'label'       => __('Show Stock on Iris'),
                            'type'        => 'toggle',
                            'value'       => data_get($shop->settings, 'catalog.allow_stocks_to_be_shown_on_iris', true),
                            'information' => __('This would allow customers to view current stock when they hover on the stock status'),
                        ],
                        'allow_incoming_stocks_to_be_shown_on_iris'  => [
                            'label'       => __('Show Incoming Stock on Iris'),
                            'type'        => 'toggle',
                            'value'       => data_get($shop->settings, 'catalog.allow_incoming_stocks_to_be_shown_on_iris', true),
                            'information' => __('This would allow customers to view incoming stock when they hover on the stock status'),
                        ]
                    ]
                ] : [],
                [
                    'label'  => __('Pricing'),
                    'icon'   => 'fa-light fa-money-bill',
                    'fields' => [
                        'follow_master_pricing'           => [
                            'label'       => __('Follow Master Pricing'),
                            'type'        => 'toggle',
                            'value'       => data_get($shop->settings, 'catalog.follow_master_pricing', true),
                            'information' => __('All products under this shop would follow price sets up on Master'),
                            'warningText' => __('Modifying this setting would cause products to either diverge/follow master').
                                '. '.__(':__amountProducts Products would be affected', ['__amountProducts' => $shop->products()->count()]).'. '.__('Are you sure you want to do this?'),
                        ],
                        'product_price_currency_exchange' => [
                            'type'             => 'input_number',
                            'bind'             => [
                                'step'              => '0.5',
                                'maxFractionDigits' => 3,
                                'min'               => 0
                            ],
                            'saveConfirmation' => [
                                'title'       => __('Are you sure want to update currency exchange?'),
                                'description' => __("This will affect all products in the shop, including the product that in customer's basket. Products that already purchased in Order will not affected."),
                                'yesLabel'    => __('Yes, update currency exchange')
                            ],
                            'label'            => __('Product Currency Exchange'),
                            'placeholder'      => __('Product Currency Exchange'),
                            'required'         => true,
                            'hidden'           => app()->isProduction(),
                            'value'            => $shop->product_price_currency_exchange
                                ?? GetCurrencyExchange::run($shop->currency, $shop->currency),
                        ]
                    ]
                ],
                [
                    'label'  => __('Customers'),
                    'icon'   => 'fal fa-user',
                    'fields' => [
                        'identity_document_number_label'     => [
                            'type'        => 'input',
                            'label'       => __('Identity Document Number Label'),
                            'information' => __('The label would replace all of the Identity Document Number text under this shop'),
                            'value'       => data_get($shop->settings, 'customer.identity_document_number', ''),
                        ],
                        'identity_document_number_alt_label' => [
                            'type'        => 'input',
                            'label'       => __('Identity Document Number Alt. Label'),
                            'information' => __('The label would replace all of the Identity Document Number Alt. text under this shop'),
                            'value'       => data_get($shop->settings, 'customer.identity_document_number_alt', ''),
                        ],
                        'customer_losing_after_days'         => [
                            'type'        => 'input_number',
                            'bind'        => [
                                'min' => 1,
                                'max' => 3650,
                            ],
                            'label'       => __('Potential Comebacks after (days)'),
                            'information' => __('A customer whose last invoice is older than this many days becomes Potential Comebacks. A customer who has never been invoiced stays Registered. Applied at the next daily update.'),
                            'value'       => GetCustomerStateByLastInvoice::make()->losingAfterDays($shop),
                        ],
                        'customer_lost_after_days'           => [
                            'type'        => 'input_number',
                            'bind'        => [
                                'min' => 2,
                                'max' => 3650,
                            ],
                            'label'       => __('Dormant after (days)'),
                            'information' => __('A customer whose last invoice is older than this many days becomes Dormant. Has to be more than the Potential Comebacks days. Applied at the next daily update.'),
                            'value'       => GetCustomerStateByLastInvoice::make()->lostAfterDays($shop),
                        ],
                    ],
                ],
                [
                    'label'  => __('Registration'),
                    'icon'   => 'fal fa-transporter',
                    'fields' => [
                        'required_approval'     => [
                            'type'  => 'toggle',
                            'label' => __('Require approval'),
                            'value' => Arr::get($shop->settings, 'registration.require_approval', false),
                        ],
                        'required_phone_number' => [
                            'type'  => 'toggle',
                            'label' => __('Require phone number'),
                            'value' => Arr::get($shop->settings, 'registration.require_phone_number', false),
                        ],

                        'marketing_opt_in_label'   => [
                            'type'        => 'input',
                            'label'       => __('Marketing opt-in label'),
                            'placeholder' => __('Opt in to our newsletter for updates and offers.'),
                            'value'       => Arr::get($shop->settings, 'registration.marketing_opt_in_label', ''),
                        ],
                        'marketing_opt_in_default' => [
                            'type'  => 'toggle',
                            'label' => __('Marketing opt-in set as checked'),
                            'value' => Arr::get($shop->settings, 'registration.marketing_opt_in_default', false),
                        ],

                        'whatsapp_newsletter_label'   => [
                            'type'        => 'input',
                            'label'       => __('WhatsApp newsletter opt-in label'),
                            'placeholder' => __('Opt in to receive our newsletter and offers via WhatsApp.'),
                            'value'       => Arr::get($shop->settings, 'registration.whatsapp_newsletter_label', ''),
                        ],
                        'whatsapp_newsletter_default' => [
                            'type'  => 'toggle',
                            'label' => __('WhatsApp newsletter opt-in set as checked'),
                            'value' => Arr::get($shop->settings, 'registration.whatsapp_newsletter_default', false),
                        ],
                    ],
                ],
                [
                    'label'  => __('Payments'),
                    'icon'   => 'fal fa-coins',
                    'fields' => [
                        'payment_settlement_tolerance' => [
                            'type'        => 'input_number',
                            'bind'        => [
                                'step'              => '0.01',
                                'maxFractionDigits' => 2,
                                'min'               => 0,
                                'max'               => 1
                            ],
                            'label'       => __('Settlement tolerance'),
                            'information' => __('Orders and invoices short by up to this amount are treated as paid, so tiny differences are not chased. Maximum 1.'),
                            'value'       => paymentSettlementTolerance($shop),
                        ],
                    ],
                ],
                [
                    'label'  => __('Invoice numbers'),
                    'icon'   => 'fal fa-file-invoice',
                    'fields' => [
                        'invoice_serial_references' => [
                            'type'    => 'invoice_serial_references',
                            'options' => [
                                [
                                    'type'     => [
                                        'label'     => __('Standalone invoice numbers'),
                                        'key_value' => 'stand_alone_invoice_numbers'
                                    ],
                                    'format'   => [
                                        'label'     => __('Format'),
                                        'key_value' => 'stand_alone_invoice_numbers_format'
                                    ],
                                    'sequence' => [
                                        'label'     => __('Last incremental number'),
                                        'key_value' => 'stand_alone_invoice_numbers_serial'
                                    ],
                                ],
                                [
                                    'type'     => [
                                        'label'     => __('Standalone refunds numbers'),
                                        'key_value' => 'stand_alone_refund_numbers'
                                    ],
                                    'format'   => [
                                        'label'     => __('Format'),
                                        'key_value' => 'stand_alone_refund_numbers_format'
                                    ],
                                    'sequence' => [
                                        'label'     => __('Last incremental number'),
                                        'key_value' => 'stand_alone_refund_numbers_serial'
                                    ],
                                ],
                            ],
                            'label'   => __('Invoice numbers'),
                            'value'   => [
                                'stand_alone_invoice_numbers'        => Arr::get($shop->settings, 'invoicing.stand_alone_invoice_numbers', false),
                                'stand_alone_invoice_numbers_format' => $invoiceSerialReference->format,
                                'stand_alone_invoice_numbers_serial' => $invoiceSerialReference->serial,
                                'stand_alone_refund_numbers'         => Arr::get($shop->settings, 'invoicing.stand_alone_refund_numbers', false),
                                'stand_alone_refund_numbers_format'  => $refundSerialReference?->format,
                                'stand_alone_refund_numbers_serial'  => $refundSerialReference?->serial,
                            ]
                        ],
                    ],
                ],
                [
                    'label'  => __('Money given back'),
                    'icon'   => 'fa-light fa-rotate-left',
                    'fields' => [
                        'excess_refund_mode' => [
                            'type'        => 'select',
                            'label'       => __('Items not shipped and cancelled orders'),
                            'information' => __('What happens to money paid by card when an order is invoiced for less than was paid or is cancelled. Staff can choose otherwise when cancelling, and a customer can be set to differ from the shop. Other payment methods, and a card refund that Checkout.com refuses, leave the money as customer credit.'),
                            'value'       => Arr::get($shop->settings, 'excess_refund.mode', 'credit'),
                            'options'     => [
                                ['label' => __('Keep as customer credit'), 'value' => 'credit'],
                                ['label' => __('Refund to the card automatically'), 'value' => 'refund'],
                            ],
                        ],
                    ],
                ],
                [
                    'label'  => __('Proforma footer'),
                    'icon'   => 'fa-light fa-shoe-prints',
                    'fields' => [
                        'proforma_footer' => [
                            'type'  => 'textEditor',
                            'label' => __('Proforma footer'),
                            'full'  => true,
                            'value' => $shop->proforma_footer
                        ],
                    ],
                ],
                [
                    'label'  => __('Invoices footer'),
                    'icon'   => 'fa-light fa-shoe-prints',
                    'fields' => [
                        'invoice_footer' => [
                            'type'  => 'textEditor',
                            'label' => __('Invoice footer'),
                            'full'  => true,
                            'value' => $shop->invoice_footer
                        ],
                        'zero_tax_invoice_footer' => [
                            'type'        => 'textEditor',
                            'label'       => __('Invoice footer when no VAT is charged'),
                            'information' => __('Optional. Used instead of the invoice footer on invoices with 0 VAT, e.g. a reverse charge note. When empty, every invoice uses the invoice footer.'),
                            'full'        => true,
                            'value'       => $shop->zero_tax_invoice_footer
                        ],
                    ],
                ],
                ...(PdfCustomerLetterOfAuthorisation::isOffered($shop) ? [[
                    'label'       => __('Letter of authorisation'),
                    'icon'        => 'fal fa-file-signature',
                    'information' => PdfCustomerLetterOfAuthorisation::isSigned($shop)
                        ? __('Customers download this letter from their account settings to show marketplaces they are an authorised reseller. Staff can download it from the customer page.')
                        : __('Draft: customers cannot download this letter until an organisation or group admin uploads the signature, even when switched on.'),
                    'fields'      => array_filter([
                        'letter_of_authorisation_enabled'      => [
                            'type'  => 'toggle',
                            'label' => __('Customers can download it'),
                            'value' => PdfCustomerLetterOfAuthorisation::isEnabled($shop),
                        ],
                        'letter_of_authorisation_logo'         => [
                            'type'        => 'file_upload',
                            'label'       => __('Letterhead logo'),
                            'information' => __('Without one the shop logo is used.'),
                            'accept'      => 'image/png,image/jpeg',
                            'value'       => $letterLogo?->name,
                            'media_ulid'  => $letterLogo?->ulid,
                        ],
                        'letter_of_authorisation_company_name' => [
                            'type'        => 'input',
                            'label'       => __('Company name on the letter'),
                            'placeholder' => $shop->organisation->name,
                            'value'       => Arr::get($shop->settings, 'letter_of_authorisation.company_name', ''),
                        ],
                        'letter_of_authorisation_body'         => [
                            'type'        => 'textEditor',
                            'label'       => __('Text'),
                            'information' => __('These are replaced with the account details: :placeholders', ['placeholders' => implode(' ', PdfCustomerLetterOfAuthorisation::PLACEHOLDERS)]),
                            'full'        => true,
                            'value'       => Arr::get($shop->settings, 'letter_of_authorisation.body') ?: PdfCustomerLetterOfAuthorisation::defaultBody($shop),
                        ],
                        'letter_of_authorisation_footer'       => [
                            'type'  => 'textEditor',
                            'label' => __('Footer'),
                            'full'  => true,
                            'value' => Arr::get($shop->settings, 'letter_of_authorisation.footer') ?: PdfCustomerLetterOfAuthorisation::defaultFooter($shop),
                        ],
                        'letter_of_authorisation_signatory'    => [
                            'type'        => 'input',
                            'label'       => __('Signed by'),
                            'placeholder' => __('Name, position'),
                            'value'       => Arr::get($shop->settings, 'letter_of_authorisation.signatory', ''),
                        ],
                        'letter_of_authorisation_signature'    => PdfCustomerLetterOfAuthorisation::canSign($request->user(), $shop) ? [
                            'type'       => 'file_upload',
                            'label'      => __('Signature'),
                            'required'   => true,
                            'accept'     => 'image/png,image/jpeg',
                            'value'      => $signature?->name,
                            'media_ulid' => $signature?->ulid,
                        ] : null,
                    ]),
                ]] : []),
                [
                    'label'       => __('Bank Transfer Instructions for Email'),
                    'icon'        => 'fa-light fa-envelope',
                    'information' => __('This information will be appended to the order confirmation email when the customer selects bank transfer as the payment method'),
                    'fields'      => [
                        'bank_transfer_instructions_for_email' => [
                            'type'  => 'textEditor',
                            'label' => __('Bank Transfer Instructions for Email'),
                            'full'  => true,
                            'value' => $shop->settings['bank_transfer_instructions_for_email'] ?? ''
                        ],
                    ],
                ],
                [
                    'label'  => __('Invoice PDF columns'),
                    'icon'   => 'fal fa-columns',
                    'fields' => [
                        'download_pdf_columns' => [
                            'type'        => 'checkbox',
                            'label'       => __('Data to display in PDF'),
                            'information' => __('Default data to include in invoice PDF'),
                            'value'       => (function () use ($shop): array {
                                $savedColumns = Arr::get($shop->settings, 'invoicing.download_pdf_columns', []);
                                $columns      = [
                                    ['label' => __('Pro mode'), 'key' => 'pro_mode'],
                                    ['label' => __('Recommended retail prices'), 'key' => 'rrp'],
                                    ['label' => __('Parts'), 'key' => 'parts'],
                                    ['label' => __('Commodity Codes'), 'key' => 'commodity_codes'],
                                    ['label' => __('Barcode'), 'key' => 'barcode'],
                                    ['label' => __('Weight'), 'key' => 'weight'],
                                    ['label' => __('Country of Origin'), 'key' => 'country_of_origin'],
                                    ['label' => __('Hide Payment Status'), 'key' => 'hide_payment_status'],
                                    ['label' => __('CPNP'), 'key' => 'cpnp'],
                                    ['label' => __('Group by Tariff Code'), 'key' => 'group_by_tariff_code'],
                                    ['label' => __('Export invoice: one line per tariff code & origin'), 'key' => 'export_by_tariff_code'],
                                    ['label' => __('Show Dispatch Totals (SKO & Units)'), 'key' => 'show_dispatch_totals'],
                                    ['label' => __('Out of stock items in a separate block'), 'key' => 'separate_out_of_stock'],
                                    ['label' => __('Discounts'), 'key' => 'show_discounts'],
                                ];

                                return array_map(fn ($col) => [
                                    'label' => $col['label'],
                                    'key'   => $col['key'],
                                    'value' => (bool)Arr::get($savedColumns, $col['key'], in_array($col['key'], ['separate_out_of_stock', 'show_discounts'])),
                                ], $columns);
                            })(),
                        ],
                    ],
                ],
                [
                    'label'  => __('Languages'),
                    'icon'   => 'fa-light fa-language',
                    'fields' => [
                        'language_id' => [
                            'type'        => 'select',
                            'label'       => __('Main language'),
                            'placeholder' => __('Select your language'),
                            'required'    => true,
                            'value'       => $shop->language_id,
                            'options'     => GetLanguagesOptions::make()->all(),
                            'searchable'  => true
                        ],
                        'enabled_languages' => [
                            'type'        => 'multiselect-tags',
                            'label'       => __('Languages customers can choose on the website'),
                            'information' => __('The main language is always included. With more than one language the website shows a language switch.'),
                            'options'     => array_values(array_map(fn ($language) => ['id' => $language['id'], 'name' => $language['name']], GetLanguagesOptions::make()->translated())),
                            'labelProp'   => 'name',
                            'valueProp'   => 'id',
                            'value'       => $shop->enabledLanguageIds(),
                        ],
                        'preview_languages' => [
                            'type'        => 'multiselect-tags',
                            'label'       => __('Languages staff can preview on the website'),
                            'information' => __('Not offered to customers. Staff open any page with ?locale= and the language code (e.g. ?locale=de), and staff customer accounts can choose them in their profile. Move a language to the list above when it is ready.'),
                            'options'     => array_values(array_map(fn ($language) => ['id' => $language['id'], 'name' => $language['name']], GetLanguagesOptions::make()->translated())),
                            'labelProp'   => 'name',
                            'valueProp'   => 'id',
                            'value'       => $shop->previewLanguageIds(),
                        ],
                        'language_readiness' => [
                            'type'         => 'language_readiness',
                            'label'        => __('Products with texts per language'),
                            'information'  => __('Active products with a name and a description in each language, to check a language is ready before customers can choose it.'),
                            'noSaveButton' => true,
                            'full'         => true,
                            'value'        => GetShopLanguageReadiness::run($shop),
                        ],
                        ...($shop->type === ShopTypeEnum::DROPSHIPPING ? [
                            'channel_languages' => [
                                'type'        => 'toggle',
                                'label'       => __('Customers can choose a language per channel'),
                                'information' => __('Customers pick one of the languages above for each of their sales channels, and products they add to it get their name and description in that language. Products already in their stores keep their texts.'),
                                'value'       => $shop->customersChooseChannelLanguage(),
                            ],
                            'document_languages' => [
                                'type'        => 'toggle',
                                'label'       => __('Invoices and other documents in the customer\'s language'),
                                'information' => __('New invoices, their credit notes, pro formas, top-up receipts and packing lists are in the language the customer chose, when it is one of the languages above. Invoices already issued do not change. The invoice footer stays as written in the shop settings. Ask Accounting before switching it on.'),
                                'value'       => $shop->issuesDocumentsInCustomerLanguage(),
                            ],
                            'email_languages' => [
                                'type'        => 'toggle',
                                'label'       => __('Emails in the customer\'s language'),
                                'information' => __('Order, delivery, payment and account emails go to each customer in the website language they use, when it is one of the languages above and the email has been translated. Until then they are in the shop\'s language.'),
                                'value'       => $shop->sendsEmailsInCustomerLanguage(),
                            ],
                            'display_currencies' => [
                                'type'        => 'multiselect-tags',
                                'label'       => __('Currencies customers can see prices in'),
                                'information' => __('Prices in these currencies are indicative, converted with the daily exchange rate; customers are always charged in the shop currency. With more than one currency the customer area shows a currency switch.'),
                                'options'     => array_map(fn (string $code) => ['code' => $code], Shop::currencyCodesWithExchangeRate()),
                                'labelProp'   => 'code',
                                'valueProp'   => 'code',
                                'value'       => $shop->displayCurrencyCodes(),
                            ],
                        ] : []),
                    ],
                ],

                [
                    'label' => __('Banned Countries').' ('.__('territories').')',
                    'icon'  => 'fa-light fa-ban',

                    'fields' => [
                        'banned_countries' => [
                            'full'     => true,
                            'type'     => 'banned-countries',
                            'label'    => __('Banned Countries'),
                            'required' => true,
                            'value'    => [
                                'banned_list'                        => $mergedBannedCountryRegions,
                                'is_follow_organisation_banned_list' => Arr::get($shop->settings, 'banned_countries.is_follow_organisation_banned_list', false),
                            ],
                            'options'  => GetCountriesOptions::run(true, true),
                        ],
                    ],
                ],

                in_array($shop->type, [ShopTypeEnum::B2B, ShopTypeEnum::DROPSHIPPING]) ? $this->preOrderSettingsFields($shop) : [],

                in_array($shop->type, [ShopTypeEnum::B2B, ShopTypeEnum::DROPSHIPPING]) ? $this->preOrderTextFields($shop) : [],

                in_array($shop->type, [ShopTypeEnum::B2B, ShopTypeEnum::DROPSHIPPING]) && $request->user()->authTo('org-admin.'.$shop->organisation_id) ? $this->claimSettingsFields($shop) : [],

                in_array($shop->type, [ShopTypeEnum::B2B, ShopTypeEnum::DROPSHIPPING]) ? $this->customerReturnSettingsFields($shop) : [],

                $shop->type === ShopTypeEnum::B2B ? [
                    'label'  => __('Unpaid bank transfer orders'),
                    'icon'   => 'fal fa-clock',
                    'fields' => [
                        'unpaid_bank_orders_enabled'              => [
                            'type'        => 'toggle',
                            'label'       => __('Remind and cancel unpaid bank transfer orders'),
                            'value'       => $shop->cancelsUnpaidBankOrders(),
                            'information' => __('Orders the customer chose to pay by bank transfer get a reminder every few days and a final reminder the day before they are cancelled, and are cancelled if still unpaid. No email is sent when the order is placed. Cash on delivery, PastPay and customers with a credit limit or marked as credit customers are never reminded or cancelled. Any money already paid goes back to the customer balance.'),
                        ],
                        'unpaid_bank_orders_reminder_every_days'  => [
                            'type'  => 'input_number',
                            'bind'  => ['step' => '1', 'maxFractionDigits' => 0, 'min' => 1, 'max' => 60],
                            'label' => __('Send a reminder every (days)'),
                            'value' => $shop->unpaidBankOrderSetting('reminder_every_days'),
                        ],
                        'unpaid_bank_orders_cancel_after_days'    => [
                            'type'        => 'input_number',
                            'bind'        => ['step' => '1', 'maxFractionDigits' => 0, 'min' => 2, 'max' => 180],
                            'label'       => __('Cancel unpaid order (days after the order)'),
                            'information' => __('The final reminder is sent the day before, telling the customer to pay by that day.'),
                            'value'       => $shop->unpaidBankOrderSetting('cancel_after_days'),
                        ],
                        'unpaid_bank_orders_preview_reminder'       => [
                            'type'     => 'email_preview',
                            'readonly' => true,
                            'label'    => __('Reminder email'),
                            'value'    => SendOrderPaymentReminderEmail::make()->previewHtml($shop, SendOrderPaymentReminderEmail::REMINDER),
                        ],
                        'unpaid_bank_orders_preview_final_reminder' => [
                            'type'     => 'email_preview',
                            'readonly' => true,
                            'label'    => __('Final reminder email'),
                            'value'    => SendOrderPaymentReminderEmail::make()->previewHtml($shop, SendOrderPaymentReminderEmail::FINAL_REMINDER),
                        ],
                    ],
                ] : [],

                $shop->type === ShopTypeEnum::DROPSHIPPING ? [
                    'label'  => __('Unpaid channel orders'),
                    'icon'   => 'fal fa-clock',
                    'fields' => [
                        'unpaid_channel_orders_enabled'            => [
                            'type'        => 'toggle',
                            'label'       => __('Remind and cancel unpaid channel orders'),
                            'value'       => $shop->cancelsUnpaidChannelOrders(),
                            'information' => __('Orders from a sales channel we could not charge get a reminder, then a final reminder giving the date by which to pay, and are cancelled if still unpaid after that. Any money already paid goes back to the customer balance. While off, the customer gets one reminder after 7 days and nothing is cancelled.'),
                        ],
                        'unpaid_channel_orders_reminder_day'       => [
                            'type'  => 'input_number',
                            'bind'  => ['step' => '1', 'maxFractionDigits' => 0, 'min' => 1, 'max' => 60],
                            'label' => __('Reminder (days after the order)'),
                            'value' => $shop->unpaidChannelOrderSetting('reminder_day'),
                        ],
                        'unpaid_channel_orders_final_reminder_day' => [
                            'type'  => 'input_number',
                            'bind'  => ['step' => '1', 'maxFractionDigits' => 0, 'min' => 2, 'max' => 90],
                            'label' => __('Final reminder (days after the order)'),
                            'value' => $shop->unpaidChannelOrderSetting('final_reminder_day'),
                        ],
                        'unpaid_channel_orders_cancel_after_days'      => [
                            'type'        => 'input_number',
                            'bind'        => ['step' => '1', 'maxFractionDigits' => 0, 'min' => 3, 'max' => 120],
                            'label'       => __('Cancel unpaid order (days after the order)'),
                            'information' => __('The final reminder tells the customer to pay by the day before this, and the order is cancelled the next morning.'),
                            'value'       => $shop->unpaidChannelOrderSetting('cancel_after_days'),
                        ],
                        'unpaid_channel_orders_preview_notice'         => [
                            'type'     => 'email_preview',
                            'readonly' => true,
                            'label'    => __('Email when the order comes in'),
                            'value'    => SendChannelOrderOnHoldEmail::make()->previewHtml($shop, SendChannelOrderOnHoldEmail::NOTICE),
                        ],
                        'unpaid_channel_orders_preview_reminder'       => [
                            'type'     => 'email_preview',
                            'readonly' => true,
                            'label'    => __('Reminder email'),
                            'value'    => SendChannelOrderOnHoldEmail::make()->previewHtml($shop, SendChannelOrderOnHoldEmail::REMINDER),
                        ],
                        'unpaid_channel_orders_preview_final_reminder' => [
                            'type'     => 'email_preview',
                            'readonly' => true,
                            'label'    => __('Final reminder email'),
                            'value'    => SendChannelOrderOnHoldEmail::make()->previewHtml($shop, SendChannelOrderOnHoldEmail::FINAL_REMINDER),
                        ],
                    ],
                ] : [],

                [
                    'label'  => __('Shipping to be confirmed'),
                    'icon'   => 'fa-light fa-truck',
                    'fields' => [
                        'hold_orders_until_shipping_paid' => [
                            'label'       => __('Hold orders until the shipping is paid'),
                            'type'        => 'toggle',
                            'value'       => SendOrderToWarehouse::holdsUntilShippingPaid($shop),
                            'information' => __('For delivery zones whose shipping is to be confirmed. On: the order waits in submitted until you enter the shipping agreed with the customer and they pay it, then it goes to the warehouse by itself. Off: it goes to the warehouse when the goods are paid and you enter the shipping before invoicing.'),
                        ],
                    ],
                ],

                $shop->type === ShopTypeEnum::DROPSHIPPING ? [
                    'label'  => __('Packaging & Inserts'),
                    'icon'   => 'fa-light fa-box-open',
                    'fields' => [
                        'packaging_and_inserts_enabled' => [
                            'type'        => 'toggle',
                            'label'       => __('Enable packaging & inserts'),
                            'value'       => $shop->hasPackagingAndInserts(),
                            'information' => __('Lets customers choose packaging and add printed inserts to an order. While off, none of it is shown or required: no packaging preferences, no insert add-ons at checkout, no packaging or insert columns in the warehouse, and delivery notes are never held back for unprinted inserts.'),
                        ],
                    ],
                ] : [],

                $shop->type === ShopTypeEnum::DROPSHIPPING ? [
                    'label'  => __('Stock from other warehouses'),
                    'icon'   => 'fa-light fa-warehouse',
                    'fields' => [
                        'stock_from_other_warehouses' => [
                            'type'        => 'stock_from_other_warehouses',
                            'label'       => __('Warehouses of other companies'),
                            'information' => __('Products out of stock here can be sold from these warehouses when they hold the same product in the same pack. The safety margin is the number of SKOs kept back in each warehouse. Only companies switched on for this company in Dispatch from other warehouses can be added, and a warehouse across a customs border (UK and EU) counts only when the pair allows customs crossings there. A product shows what the best single warehouse can ship, never the sum of all of them, because an order is never split between warehouses.'),
                            'warning'     => UpdateShop::STOCK_FROM_OTHER_WAREHOUSES_IS_LIVE ? null : UpdateShop::stockFromOtherWarehousesNotLiveMessage(),
                            'readonly'    => !UpdateShop::STOCK_FROM_OTHER_WAREHOUSES_IS_LIVE,
                            'full'        => true,
                            'value'       => Arr::get($shop->settings, 'stock_from_other_warehouses') ?? [],
                            'options'     => $shop->crossDispatchDirections()->load('partner')->map(fn ($direction) => [
                                'organisation_id' => $direction->partner_id,
                                'name'            => $direction->partner->name,
                                'enabled'         => $direction->isCrossDispatchEnabled(),
                            ])->values()->all(),
                        ],
                        'stock_elsewhere_only_elsewhere' => [
                            'type'        => 'select',
                            'label'       => __('When only another warehouse can ship the whole order'),
                            'information' => __('The first warehouse of the list above that can ship it whole, after its safety margin, gets the order. A held order waits on the order page, where staff send it there, send it home or cancel it, and it is sent again by itself when the stock it needs arrives. TikTok and collection orders always stay home.'),
                            'value'       => $shop->stockElsewhereSetting('only_elsewhere'),
                            'options'     => [
                                ['label' => __('Send it there by itself'), 'value' => 'send'],
                                ['label' => __('Hold it for staff'), 'value' => 'hold'],
                            ],
                        ],
                        'stock_elsewhere_mixed' => [
                            'type'        => 'select',
                            'label'       => __('When no single warehouse can ship the whole order'),
                            'information' => __('Some lines are only here and others only in another warehouse. Held, staff see the reason on the order; sent home, it waits in this warehouse for the missing stock.'),
                            'value'       => $shop->stockElsewhereSetting('mixed'),
                            'options'     => [
                                ['label' => __('Hold it for staff with the reason'), 'value' => 'hold'],
                                ['label' => __('Send it home as today'), 'value' => 'home'],
                            ],
                        ],
                        'stock_elsewhere_marks_new' => [
                            'type'        => 'toggle',
                            'label'       => __('Stock in other warehouses can mark products as new'),
                            'information' => __('Off: a product sold only from another warehouse is not shown as new and is not announced as a new arrival; that happens when stock arrives here.'),
                            'value'       => (bool) $shop->stockElsewhereSetting('marks_new'),
                        ],
                    ],
                ] : [],

                $shop->type === ShopTypeEnum::DROPSHIPPING ? [
                    'label'  => __('Warehouse router'),
                    'icon'   => 'fa-light fa-route',
                    'fields' => [
                        'warehouse_router_mode' => [
                            'type'        => 'select',
                            'required'    => true,
                            'label'       => __('Choose the warehouse of each order'),
                            'information' => __('Suggest only: orders go home as today, and the order page shows the best warehouse and why. Automatic: orders go to that warehouse, and staff can bring them back until picking starts. Only companies switched on for this one can get orders. TikTok, pre-order and collection orders, and orders with inserts or other packaging than the default, stay home.'),
                            'value'       => $shop->warehouseRouterMode(),
                            'options'     => [
                                ['label' => __('Switched off'), 'value' => Shop::WAREHOUSE_ROUTER_OFF],
                                ['label' => __('Suggest only'), 'value' => Shop::WAREHOUSE_ROUTER_SUGGEST],
                                ['label' => __('Automatic'), 'value' => Shop::WAREHOUSE_ROUTER_AUTOMATIC],
                            ],
                        ],
                        'warehouse_router_rules' => [
                            'type'        => 'warehouse_router_rules',
                            'label'       => __('Rules, most important first'),
                            'information' => __('Drag to reorder. Each rule narrows down the warehouses, and a tie stays home. Another company must always have the whole order in stock. While the shipping cost rule is on and a cost is not known, days of stock never takes an order away from home.'),
                            'full'        => true,
                            'value'       => $shop->warehouseRouterRules(),
                            'options'     => array_map(fn (WarehouseRouterRuleEnum $rule) => ['value' => $rule->value, 'label' => $rule->label()], WarehouseRouterRuleEnum::cases()),
                        ],
                    ],
                ] : [],

                $shop->type === ShopTypeEnum::DROPSHIPPING ? [
                    'label'  => __('Ebay Redirect Key'),
                    'icon'   => 'fa-light fa-key',
                    'fields' => [
                        'ebay_redirect_key'      => [
                            'type'  => 'input',
                            'label' => __('Ebay Redirect Key'),
                            'value' => Arr::get($shop->settings, 'ebay.redirect_key', ''),
                        ],
                        'ebay_marketplace_id'    => [
                            'type'  => 'input',
                            'label' => __('Ebay Marketplace Id'),
                            'value' => Arr::get($shop->settings, 'ebay.marketplace_id', ''),
                        ],
                        'ebay_warehouse_city'    => [
                            'type'  => 'input',
                            'label' => __('Ebay Warehouse City'),
                            'value' => Arr::get($shop->settings, 'ebay.warehouse_city', ''),
                        ],
                        'ebay_warehouse_state'   => [
                            'type'  => 'input',
                            'label' => __('Ebay Warehouse State'),
                            'value' => Arr::get($shop->settings, 'ebay.warehouse_state', ''),
                        ],
                        'ebay_warehouse_country' => [
                            'type'    => 'select',
                            'label'   => __('Ebay Warehouse Country'),
                            'value'   => Arr::get($shop->settings, 'ebay.warehouse_country', ''),
                            'options' => GetCountriesOptions::run(),
                            'mode'    => 'single'
                        ],
                    ],
                ] : [],
                $shop->type === ShopTypeEnum::EXTERNAL ?
                    match ($shop->engine) {
                        ShopEngineEnum::FAIRE => [
                            'label'  => __('Faire Settings'),
                            'icon'   => 'fa-light fa-key',
                            'fields' => [
                                'faire_access_token'                                      => [
                                    'type'         => 'input_with_warning',
                                    'label'        => __('Faire Access Token'),
                                    'value'        => Arr::get($shop->settings, 'faire.access_token', ''),
                                    'showWarning'  => !is_null($shop->external_shop_connection_failed_at),
                                    'warningTitle' => __('We are having troubles connecting to the platform'),
                                    'warningBody'  => __('Error Message').": ".$shop->external_shop_connection_error
                                ],
                                'faire_order_from_days'                                   => [
                                    'type'        => 'input_number',
                                    'label'       => __('Working days to dispatch'),
                                    'value'       => (int) Arr::get($shop->settings, 'faire.order_from_days', 6),
                                    'bind'        => [
                                        'min'               => 1,
                                        'max'               => 21,
                                        'maxFractionDigits' => 0,
                                        'suffix'            => ' '.__('days'),
                                        'disabled'          => !$request->user()->authTo('org-admin.'.$shop->organisation_id),
                                    ],
                                    'information' => __('Working days from accepting a Faire order to the dispatch date we promise on Faire. Weekends and the days in HR → Holidays are skipped. Default 6. Only organisation admins can change it.'),
                                ],
                                'faire_is_shipping_by_external'                           => [
                                    'type'  => 'toggle',
                                    'label' => __('Shipping by external service'),
                                    'value' => Arr::get($shop->settings, 'faire.is_shipping_by_external', false)
                                ],
                                'faire_dont_send_first_orders_automatically_to_warehouse' => [
                                    'type'  => 'toggle',
                                    'label' => __('Do not send first orders to warehouse'),
                                    'value' => Arr::get($shop->settings, 'faire.dont_send_first_orders_automatically_to_warehouse', false)
                                ],
                                'faire_funded_shipping_rates'                             => [
                                    'type'        => 'textarea',
                                    'label'       => __('Faire-funded shipping rates'),
                                    'rows'        => 8,
                                    'placeholder' => 'SK 5.04 6.49',
                                    'value'       => (string)Arr::get($shop->settings, 'faire.funded_shipping_rates', ''),
                                    'information' => __('Charged on orders whose shipping Faire pays, per parcel, in :currency: one line per country with its code, the price per parcel up to 3 kg and the price per parcel over 3 kg. Countries not listed are left to be entered by hand.', ['currency' => $shop->currency->code])
                                ]
                            ],
                        ],
                        ShopEngineEnum::WIX => [
                            'label'  => __('Wix Settings'),
                            'icon'   => 'fa-light fa-key',
                            'fields' => [
                                'wix_site_url'        => [
                                    'type'         => 'input_with_warning',
                                    'readonly'     => true,
                                    'label'        => __('Wix Site Url'),
                                    'value'        => Arr::get($shop->settings, 'wix.site_url', ''),
                                    'showWarning'  => !is_null($shop->external_shop_connection_failed_at),
                                    'warningTitle' => __('We are having troubles connecting to the platform'),
                                    'warningBody'  => __('Error Message').": ".$shop->external_shop_connection_error
                                ],
                                'wix_install_url'     => [
                                    'type'        => 'input',
                                    'disabled'    => true,
                                    'label'       => __('Wix connect link'),
                                    'value'       => $wixInstallUrl,
                                    'information' => __('Open this link to connect or reconnect a Wix site to this shop. It is valid for 2 hours.'),
                                ],
                                'wix__connect'        => [
                                    'type'        => 'action',
                                    'label'       => __('Wix site'),
                                    'information' => $isWixConnected
                                        ? __('Connected to :site.', ['site' => Arr::get($shop->settings, 'wix.site_url', '')])
                                        : __('Not connected yet.'),
                                    'action'      => [
                                        'type'  => 'button',
                                        'style' => $isWixConnected ? 'tertiary' : 'save',
                                        'label' => $isWixConnected ? __('Reconnect Wix site') : __('Connect Wix site'),
                                        'route' => [
                                            'url'       => $wixInstallUrl,
                                            'openBlank' => true,
                                        ],
                                    ],
                                ],
                                'wix_order_from_days' => [
                                    'type'  => 'input',
                                    'label' => __('Wix Order From Days'),
                                    'value' => Arr::get($shop->settings, 'wix.order_from_days', '30')
                                ],
                            ],
                        ],
                        ShopEngineEnum::SHOPIFY => [
                            'label'  => __('Shopify Settings'),
                            'icon'   => 'fa-light fa-key',
                            'fields' => [
                                'shopify_store'           => [
                                    'type'               => 'input_with_warning',
                                    'label'              => __('Shopify store'),
                                    'placeholder'        => 'your-store.myshopify.com',
                                    'value'              => Arr::get($shop->settings, 'shopify.shop_url') ?: ($externalShopifyUser?->name ?? ''),
                                    'information'        => __('The store\'s .myshopify.com address or its admin link. Saving links the store and opens the Shopify app install in a new tab; finish it logged in as the store owner.'),
                                    'updateRoute'        => [
                                        'name'       => 'grp.models.org.shop.shopify.connect',
                                        'parameters' => [
                                            'organisation' => $shop->organisation_id,
                                            'shop'         => $shop->id,
                                        ],
                                    ],
                                    'revisit_after_save' => true,
                                    'showWarning'        => $shopifyBlockedReason || !is_null($shop->external_shop_connection_failed_at),
                                    'warningTitle'       => $shopifyBlockedReason
                                        ? __('Orders, stock and shipping are not synced')
                                        : __('We are having troubles connecting to the platform'),
                                    'warningBody'        => $shopifyBlockedReason ?: __('Error Message').": ".$shop->external_shop_connection_error
                                ],
                                ...($shopifyAuthUrl ? [
                                    'shopify__connect' => [
                                        'type'        => 'action',
                                        'label'       => __('Shopify store'),
                                        'information' => $isShopifyConnected
                                            ? __('Connected to :store.', ['store' => Arr::get($shop->settings, 'shopify.shop_url', '')])
                                            : __('Not connected yet. Open the link logged in as the store owner to install the app.'),
                                        'action'      => [
                                            'type'  => 'button',
                                            'style' => $isShopifyConnected ? 'tertiary' : 'save',
                                            'label' => $isShopifyConnected ? __('Reconnect Shopify store') : __('Connect Shopify store'),
                                            'route' => [
                                                'url'       => $shopifyAuthUrl,
                                                'openBlank' => true,
                                            ],
                                        ],
                                    ],
                                ] : []),
                                'shopify_order_from_days' => [
                                    'type'  => 'input',
                                    'label' => __('Shopify Order From Days'),
                                    'value' => (string) Arr::get($shop->settings, 'shopify.order_from_days', GetShopifyOrdersInShop::DEFAULT_ORDER_FROM_DAYS)
                                ],
                                'shopify_location_id'     => [
                                    'type'        => 'input',
                                    'label'       => __('Shopify stock location'),
                                    'value'       => Arr::get($shop->settings, 'shopify.location_id', ''),
                                    'information' => __('The Shopify location (gid://shopify/Location/…) whose stock Aiku keeps up to date. Left empty, the store\'s primary location is used.'),
                                ],
                            ],
                        ],
                        default => []
                    } : [],
                /*
                 * An external shop's customers usually write on the marketplace rather than to us,
                 * so chat is off by type. A shop running our widget on its own storefront turns it
                 * on here, which is also what creates the chat permissions its agents need.
                 */
                $shop->type === ShopTypeEnum::EXTERNAL ? [
                    'label'  => __('Chat widget'),
                    'icon'   => 'fa-light fa-comments',
                    'fields' => [
                        'chat_enabled'    => [
                            'type'        => 'toggle',
                            'label'       => __('Enable chat on this shop'),
                            'value'       => (bool) Arr::get($shop->settings, 'chat.enabled', false),
                            'information' => __('Lets this shop be worked in the chat inbox and serves the widget to its storefront.'),
                        ],
                        'chat_widget_key' => [
                            'type'        => 'input',
                            'disabled'    => true,
                            'label'       => __('Widget key'),
                            'value'       => Arr::get($shop->settings, 'chat.widget_key', ''),
                            'information' => __('Paste this key into the storefront embed. It is created when chat is enabled.'),
                        ],
                        ...Arr::get($shop->settings, 'chat.enabled', false) ? [
                            'chat_email_offline_replies' => [
                                'type'        => 'toggle',
                                'label'       => __('Answer offline messages by email'),
                                'information' => __('When nobody is on cover the widget asks the visitor for an email address. With this on, the conversation becomes an email one, so the answer written later is sent to them rather than left in a widget they have closed. Needs a mailbox connected to this shop.'),
                                'value'       => (bool) Arr::get($shop->settings, 'chat.email_offline_replies', false),
                            ],
                        ] : [],
                    ],
                ] : [],
                ...$this->appointmentSettingsBlueprint($shop, $request),
                [
                    'label'  => __('Newsletter'),
                    'icon'   => 'fal fa-newspaper',
                    'fields' => [
                        'newsletter_to_suppliers' => [
                            'type'        => 'toggle',
                            'label'       => __('Send the newsletter to suppliers too'),
                            'value'       => $shop->sendsNewsletterToSuppliers(),
                            'information' => __('Every newsletter of this shop also goes to the emails of active suppliers (main and other emails). Suppliers can unsubscribe from the email, and an email already subscribed as a customer gets it once.'),
                        ],
                    ],
                ],
                [
                    'label'  => __('AWS-SES configuration'),
                    'icon'   => 'fa-light fa-key',
                    'fields' => SesConfigurationBlueprint::make(
                        $shop->settings ?? [],
                        ['failover', 'customer_notification']
                    ),
                ],
                [
                    'label'  => __('Chat'),
                    'icon'   => 'fal fa-comment-alt',
                    'fields' => [
                        'enable_chat'         => [
                            'type'        => 'toggle',
                            'information' => __('If active, will enable the Chat feature on this shop website'),
                            'label'       => __('Enable Chat Feature'),
                            'value'       => Arr::get($shop->settings, 'chat.enable_chat', false),
                        ],
                        'chat_hours_start'    => [
                            'type'        => 'select',
                            'mode'        => 'single',
                            'label'       => __('Chat opens at'),
                            'placeholder' => __('When work starts'),
                            'information' => __('Leave empty to open the chat when the working hours start.'),
                            'options'     => $this->chatTimeOptions($shop),
                            'value'       => Arr::get($shop->settings, 'chat.hours.start'),
                        ],
                        'chat_hours_end'      => [
                            'type'        => 'select',
                            'mode'        => 'single',
                            'label'       => __('Chat closes at'),
                            'placeholder' => __(':minutes minutes before work ends', ['minutes' => IsWithinWorkingHours::CHAT_CLOSES_EARLY_MINUTES]),
                            'information' => __('Leave empty to close the chat :minutes minutes before the working hours end, so the team can sign off for the day.', ['minutes' => IsWithinWorkingHours::CHAT_CLOSES_EARLY_MINUTES]),
                            'options'     => $this->chatTimeOptions($shop),
                            'value'       => Arr::get($shop->settings, 'chat.hours.end'),
                        ],
                        'view_contact_options_panel' => [
                            'type'        => 'toggle',
                            'label'       => __('View Contact Options Panel'),
                            'information' => __('If active, will display the contact options panel on the shop website'),
                            'value'       => $viewContactOptionsPanel,
                        ],
                        ...$viewContactOptionsPanel ? [
                            'data_contact_options_panel' => [
                                'type'        => 'contact_options_panel',
                                'label'       => __('Contact Options Panel'),
                                'information' => __('display the contact options panel on the shop website'),
                                'value'       => Arr::get($shop->settings, 'chat.data_contact_options_panel') ?? [],
                            ],
                        ] : [],
                        'chat_unclaimed_website_seconds'  => [
                            'type'        => 'input_number',
                            'bind'        => ['step' => '30', 'maxFractionDigits' => 0, 'min' => 0],
                            'label'       => __('Website chat unclaimed after (seconds)'),
                            'information' => __('How long a website conversation may sit with nobody holding it before it joins the unclaimed queue everybody sees. Leave empty or zero to follow the group default.'),
                            'value'       => Arr::get($shop->settings, 'chat.unclaimed_after_seconds.website') ?? '',
                        ],
                        'chat_unclaimed_whatsapp_seconds' => [
                            'type'        => 'input_number',
                            'bind'        => ['step' => '60', 'maxFractionDigits' => 0, 'min' => 0],
                            'label'       => __('WhatsApp unclaimed after (seconds)'),
                            'information' => __('Leave empty or zero to follow the group default.'),
                            'value'       => Arr::get($shop->settings, 'chat.unclaimed_after_seconds.whatsapp') ?? '',
                        ],
                        'chat_email_offline_replies' => [
                            'type'        => 'toggle',
                            'label'       => __('Answer offline messages by email'),
                            'information' => __('When nobody is on cover the widget asks the visitor for an email address. With this on, the conversation becomes an email one, so the answer written later is sent to them rather than left in a widget they have closed. Needs a mailbox connected to this shop.'),
                            'value'       => (bool) Arr::get($shop->settings, 'chat.email_offline_replies', false),
                        ],
                        'chat_whatsapp_offline_replies' => [
                            'type'        => 'toggle',
                            'label'       => __('Tell customers on WhatsApp when an offline message is answered'),
                            'information' => __('When staff first answer an offline message from a logged in customer, the "Chat notification to customer" WhatsApp is sent too, with the link back to the chat. Only customers who opted in to WhatsApp updates get it, and only while that WhatsApp outbox is active.'),
                            'value'       => (bool) Arr::get($shop->settings, 'chat.whatsapp_offline_replies', false),
                        ],
                        'send_chat_ai_suggestions' => [
                            'type'        => 'toggle',
                            'label'       => __('Aiku reply suggestions'),
                            'information' => __('Aiku drafts a reply for the chats and emails waiting in this shop, for staff to check and send. Turn it off when staff answer outside aiku or do not use the drafts.'),
                            'value'       => $shop->send_chat_ai_suggestions,
                        ],
                        ...($shop->type === ShopTypeEnum::DROPSHIPPING ? ['chat_instant_drafts' => [
                            'type'        => 'toggle',
                            'label'       => __('Instant reply suggestions on website chat'),
                            'information' => __('Seconds after a customer writes in the website chat about dropshipping terms, where their order is, shipping or connecting their store, Aiku drafts the reply for staff to check and send. Only for the first message of a chat in team hours; everything else waits for the usual suggestions. Needs Aiku reply suggestions on.'),
                            'value'       => (bool) Arr::get($shop->settings, 'chat.instant_drafts', false),
                        ]] : []),
                        'enable_whatsapp' => [
                            'type'        => 'toggle',
                            'label'       => __('Enable WhatsApp Channel'),
                            'information' => __('If active, the WhatsApp channel will be available in the chat inbox for this shop'),
                            'value'       => $enableWhatsapp,
                        ],
                        ...$enableWhatsapp ? [
                            'whatsapp' => [
                                'type'         => 'field_group',
                                'label'        => __('WhatsApp Connection'),
                                'noTitle'      => true,
                                'noSaveButton' => true,
                                'fields'       => [
                                    'whatsapp_phone_number_id' => [
                                        'type'     => 'input',
                                        'label'    => __('Phone Number ID'),
                                        'required' => true,
                                        'value'    => Arr::get($shop->settings, 'whatsapp.phone_number_id', ''),
                                    ],
                                    'whatsapp_waba_id'         => [
                                        'type'     => 'input',
                                        'label'    => __('WABA ID'),
                                        'required' => true,
                                        'value'    => Arr::get($shop->settings, 'whatsapp.waba_id', ''),
                                    ],
                                    'whatsapp_phone_number'    => [
                                        'type'     => 'phone',
                                        'label'    => __('Phone Number'),
                                        'required' => true,
                                        'value'    => Arr::get($shop->settings, 'whatsapp.phone_number', ''),
                                    ],
                                ],
                            ],
                            'whatsapp_phone_status' => [
                                'type'         => 'whatsapp_phone_status',
                                'label'        => __('Phone Number Status'),
                                'information'  => __('Ask Meta whether this number is live. A number that is not connected can be brought online here.'),
                                'noSaveButton' => true,
                                'value'        => $whatsappLastStatusCheck,
                                'mode'         => Arr::get($shop->settings, 'whatsapp.mode', 'cloud_api'),
                                'embedded_signup' => [
                                    'app_id'      => Arr::get($shop->organisation->settings, 'meta.app_id'),
                                    'config_id'   => Arr::get($shop->organisation->settings, 'meta.embedded_signup_config_id'),
                                    'api_version' => config('meta.whatsapp.api_version'),
                                ],
                                'routes'       => [
                                    'embedded_signup' => ['name' => 'grp.org.shops.show.chat.whatsapp_embedded_signup', 'parameters' => $whatsappRouteParameters],
                                    'status'       => ['name' => 'grp.org.shops.show.chat.whatsapp_phone.status', 'parameters' => $whatsappRouteParameters],
                                    'request_code' => ['name' => 'grp.org.shops.show.chat.whatsapp_phone.request_code', 'parameters' => $whatsappRouteParameters],
                                    'verify_code'  => ['name' => 'grp.org.shops.show.chat.whatsapp_phone.verify_code', 'parameters' => $whatsappRouteParameters],
                                    'register'     => ['name' => 'grp.org.shops.show.chat.whatsapp_phone.register', 'parameters' => $whatsappRouteParameters],
                                    'subscribed_apps' => ['name' => 'grp.org.shops.show.chat.whatsapp_app.subscribed', 'parameters' => $whatsappRouteParameters],
                                    'subscribe_app'   => ['name' => 'grp.org.shops.show.chat.whatsapp_app.subscribe', 'parameters' => $whatsappRouteParameters],
                                ],
                            ],
                        ] : [],
                    ],
                ],
                $this->customerMailboxBlueprint($shop, $request),
                [
                    'label'       => __('Google Ads'),
                    'icon'        => 'fa-brands fa-google',
                    'information' => ($isGoogleAdsConnected
                        ? __('This shop is connected to Google Ads. Set the Customer ID and User List ID below to sync customers to your Google Ads user list.')
                        : __('Connect your Google account to authorize syncing customers, then set the Customer ID and User List ID below.')) . $googleAdsLastSyncInformation,
                    'fields'      => [
                        'gads__connect'          => [
                            'type'        => 'action',
                            'label'       => __('Google Account'),
                            'information' => $isGoogleAdsConnected
                                ? __('Connected.')
                                : __('Not connected yet.'),
                            'action'      => [
                                'type'  => 'button',
                                'style' => $isGoogleAdsConnected ? 'tertiary' : 'save',
                                'icon'  => ['fab', 'fa-google'],
                                'label' => $isGoogleAdsConnected ? __('Reconnect Google account') : __('Connect Google account'),
                                'route' => [
                                    'url' => ConnectShopGoogleAds::run($shop)
                                ],
                            ],
                        ],
                        'gads_customer_id'       => [
                            'type'        => 'input',
                            'label'       => __('Customer ID'),
                            'placeholder' => '123-456-7890',
                            'value'       => Arr::get($shop->settings, 'google_ads.customer_id', ''),
                        ],
                        'gads_login_customer_id' => [
                            'type'        => 'input',
                            'label'       => __('Manager (MCC) ID'),
                            'placeholder' => __('Only if the account is accessed through a manager account'),
                            'value'       => Arr::get($shop->settings, 'google_ads.login_customer_id', ''),
                        ],
                        'gads_user_list_id'      => [
                            'type'  => 'input',
                            'label' => __('User List ID'),
                            'value' => Arr::get($shop->settings, 'google_ads.user_list_id', ''),
                        ],
                        'gads_audience_scope'    => [
                            'type'        => 'select',
                            'label'       => __('Who to sync'),
                            'value'       => Arr::get($shop->settings, 'google_ads.audience_scope', 'subscribed'),
                            'options'     => [
                                ['value' => 'subscribed', 'label' => __('Customers subscribed to marketing (recommended)')],
                                ['value' => 'all', 'label' => __('All customers')],
                            ],
                            'information' => __('All customers uploads people who did not agree to marketing. Only use this if you have another lawful basis.'),
                        ],
                    ],
                ],
                [
                    'label'       => __('Meta Ads'),
                    'icon'        => 'fa-brands fa-facebook',
                    'information' => __('Aiku pulls this shop\'s Facebook and Instagram spend nightly. Leave the token empty to use the system user token configured for the whole installation.'),
                    'fields'      => [
                        'meta_ads_ad_account_id'        => [
                            'type'        => 'input',
                            'label'       => __('Ad Account ID'),
                            'placeholder' => __('Digits only, without the act_ prefix'),
                            'value'       => Arr::get($shop->settings, 'meta_ads.ad_account_id', ''),
                        ],
                        'meta_ads_access_token'         => [
                            'type'        => 'input',
                            'label'       => __('Access Token'),
                            'placeholder' => __('Only when this ad account belongs to another business manager'),
                            'value'       => Arr::get($shop->settings, 'meta_ads.access_token', ''),
                        ],
                        'meta_ads_campaign_name_prefix' => [
                            'type'        => 'input',
                            'label'       => __('Campaign Name Prefix'),
                            'placeholder' => __('Only when the ad account also advertises another shop'),
                            'value'       => Arr::get($shop->settings, 'meta_ads.campaign_name_prefix', ''),
                        ],
                    ],
                ],
                [
                    'label'       => __('Social media (Meta)'),
                    'icon'        => 'fa-brands fa-facebook',
                    'information' => __('Aiku pulls this shop\'s Facebook Page and Instagram posts, reach and followers nightly into Marketing > Social media. Leave the token empty to use the Meta Ads one.'),
                    'fields'      => [
                        'meta_social_facebook_page_id'     => [
                            'type'        => 'input',
                            'label'       => __('Facebook Page ID'),
                            'value'       => Arr::get($shop->settings, 'meta_social.facebook_page_id', ''),
                        ],
                        'meta_social_instagram_account_id' => [
                            'type'        => 'input',
                            'label'       => __('Instagram account ID'),
                            'placeholder' => __('The Instagram professional account ID, digits only'),
                            'value'       => Arr::get($shop->settings, 'meta_social.instagram_account_id', ''),
                        ],
                        'meta_social_access_token'         => [
                            'type'        => 'input',
                            'label'       => __('Access Token'),
                            'placeholder' => __('Only when the page belongs to another business manager'),
                            'value'       => Arr::get($shop->settings, 'meta_social.access_token', ''),
                        ],
                    ],
                ],
                [
                    'label'  => __('HELP Portal'),
                    'icon'   => 'fal fa-life-ring',
                    'fields' => $helpPortalFields,
                ],
                [
                    'label'  => __('Sales Channels'),
                    'icon'   => 'fal fa-shopping-cart',
                    'fields' => $salesChannelFields,
                ],
                $shop->salesChannels->contains('code', 'zentrada') ? $this->zentradaFeedSettingsFields($shop) : [],
                [
                    'label'  => __('Bundle Discount'),
                    'icon'   => 'fal fa-shopping-cart',
                    'fields' => [
                        'bundle_discount_percentage' => [
                            'type'  => 'input',
                            'label' => __('Bundle Discount Percentage'),
                            'value' => Arr::get($shop->settings, 'discount.bundle_discount_percentage', ''),
                        ],
                    ],
                ],

                [
                    'label'  => __('Reviews'),
                    'icon'   => 'fal fa-star',
                    'fields' => [
                        'reviews'                        => [
                            'type'        => 'toggle',
                            'label'       => __('Enable reviews'),
                            'information' => __('Enable the reviews feature for this shop.'),
                            'value'       => $shop->settings['reviews']['enabled'] ?? true,
                        ],
                        'review_rating_labels'           => [
                            'type'  => 'review_rating_labels',
                            'label' => __('Review rating labels'),
                            'value' => $this->loadReviewRatingLabels($shop),
                        ],
                        'review_visibility'              => [
                            'type'        => 'review_visibility',
                            'label'       => __('Visibility'),
                            'information' => __('Visibility modes available to customers (one or both).'),
                            'value'       => [
                                'visibility' => [
                                    'private' => Arr::get($shop->settings, 'reviews.visibility.private', false),
                                    'public'  => Arr::get($shop->settings, 'reviews.visibility.public', true),
                                ],
                            ],
                        ],
                        'review_publishing'              => [
                            'type'        => 'review_publishing',
                            'label'       => __('Publishing'),
                            'information' => __('When public reviews are published after submission.'),
                            'options'     => ReviewAutoPublishingEnum::selectOptions(),
                            'value'       => [
                                'auto_publishing' => [
                                    'mode'        => Arr::get($shop->settings, 'reviews.auto_publishing.mode', ReviewAutoPublishingEnum::IMMEDIATELY->value),
                                    'delay_hours' => Arr::get($shop->settings, 'reviews.auto_publishing.delay_hours', 24),
                                ],
                            ],
                        ],
                        'review_approval_required'       => [
                            'type'        => 'toggle',
                            'label'       => __('Require approval before publishing'),
                            'information' => __('When enabled, customer reviews must be approved by an admin before they are published.'),
                            'value'       => Arr::get($shop->settings, 'reviews.data.approval_required', false),
                        ],
                        'review_hours_after_dispatched'  => [
                            'type'        => 'input_number',
                            'label'       => __('Hours after dispatch before review is available'),
                            'information' => __('Number of hours after an order is dispatched before the review menu appears to the customer.'),
                            'value'       => Arr::get($shop->settings, 'reviews.data.hours_after_dispatched', 24),
                            'min'         => 1,
                        ],
                        'review_public_rating_threshold' => [
                            'type'        => 'input_number',
                            'label'       => __('Public rating threshold'),
                            'information' => __('If a customer rates higher than this value, the review is automatically made public.'),
                            'bind'        => [
                                'min' => 1,
                                'max' => 5,
                            ],
                            'value'       => Arr::get($shop->settings, 'reviews.public_rating_threshold', 3),
                        ],
                        'review_minimum_rating_to_show'  => [
                            'type'        => 'input_number',
                            'label'       => __('Minimum rating to show on website'),
                            'information' => __('Only reviews with a rating equal to or above this value are shown on the website.'),
                            'bind'        => [
                                'min' => 1,
                                'max' => 5,
                            ],
                            'value'       => Arr::get($shop->settings, 'reviews.minimum_rating_to_show', 3),
                        ],
                        'review_minimum_reviews_to_show' => [
                            'type'        => 'input_number',
                            'label'       => __('Minimum number of reviews to show on website'),
                            'information' => __('The reviews section is only shown on the website when there are at least this many reviews.'),
                            'bind'        => [
                                'min' => 0,
                            ],
                            'value'       => Arr::get($shop->settings, 'reviews.minimum_reviews_to_show', 0),
                        ],
                        'review_allow_reactions'         => [
                            'type'        => 'toggle',
                            'label'       => __('Allow likes/dislikes'),
                            'information' => __('Allow customers to like or dislike reviews left by other customers.'),
                            'value'       => Arr::get($shop->settings, 'reviews.allow_reactions', true),
                        ],
                        'review_allow_reply_reactions'   => [
                            'type'        => 'toggle',
                            'label'       => __('Allow likes/dislikes on replies'),
                            'information' => __('Allow customers to like or dislike replies to reviews.'),
                            'value'       => Arr::get($shop->settings, 'reviews.allow_reply_reactions', true),
                        ],
                        'review_show_staff_who_reply'    => [
                            'type'        => 'toggle',
                            'label'       => __('Show staff who reply'),
                            'information' => __('Show the name of the staff member who replied to a review.'),
                            'value'       => Arr::get($shop->settings, 'reviews.show_staff_who_reply', false),
                        ],
                        'review_validation_scope'   => [
                            'type'        => 'review_validation_scope',
                            'label'       => __('Include other shops'),
                            'information' => __('Here you can configure whether you want to include other shops reviews.'),
                            'value'       => $this->loadReviewValidationScopes($shop),
                        ],
                    ],
                ],

                []
            ],
            'args'      => [
                'updateRoute' => [
                    'name'       => 'grp.models.org.shop.update',
                    'parameters' => [
                        'organisation' => $shop->organisation_id,
                        'shop'         => $shop->id,
                    ],
                ],
            ],
        ];

        if ($shop->type === ShopTypeEnum::DIGITAL_AGENCY) {
            $allowedBlueprintLabels = [
                __('Shop details'),
                __('Appointment settings'),
                __('Zoom'),
                __('Google Calendar & Meet'),
                __('Gmail inbox'),
            ];
        }

        if ($isExternal || $shop->type === ShopTypeEnum::DIGITAL_AGENCY) {
            if (!isset($formData['blueprint'])) {
                $formData['blueprint'] = [];
            }

            if ($isExternal && Arr::get($shop->settings, 'chat.enabled', false)) {
                $allowedBlueprintLabels[] = __('Gmail inbox');
            }

            $filteredBlueprint = [];

            foreach ($formData['blueprint'] as $section) {
                if (
                    is_array($section)
                    && isset($section['label'])
                    && is_string($section['label'])
                    && in_array($section['label'], $allowedBlueprintLabels, true)
                ) {
                    $filteredBlueprint[] = $section;
                }
            }

            $formData['blueprint'] = array_values($filteredBlueprint);
        }

        return Inertia::render(
            'EditModel',
            [
                'title'       => __('Edit shop'),
                'breadcrumbs' => $this->getBreadcrumbs($request->route()->getName(), $request->route()->originalParameters()),

                'pageHead' => [
                    'title'   => $shop->name,
                    'icon'    => [
                        'title' => __('Shop'),
                        'icon'  => 'fal fa-store-alt'
                    ],
                    'actions' => [
                        [
                            'type'  => 'button',
                            'style' => 'exitEdit',
                            'route' => [
                                'name'       => 'grp.org.shops.show.dashboard.show',
                                'parameters' => array_values($request->route()->originalParameters())
                            ]
                        ]
                    ]
                ],

                'formData' => $formData,

            ]
        );
    }

    /**
     * Every quarter of an hour, written the way the shop's organisation writes times.
     *
     * @return array<int, array{value: string, label: string}>
     */
    private function chatTimeOptions(Shop $shop): array
    {
        $midnight = Carbon::today();

        return collect(range(0, 95))
            ->map(fn (int $quarter) => $midnight->copy()->addMinutes($quarter * 15))
            ->map(fn (Carbon $time) => ['value' => $time->format('H:i'), 'label' => $shop->organisation->formatClockTime($time)])
            ->all();
    }

    private function loadReviewRatingLabels(Shop $shop): array
    {
        $stored = ReviewRatingLabel::query()
            ->where('model_type', 'shop')
            ->where('model_id', $shop->id)
            ->get()
            ->groupBy(fn ($item) => $item->review_context instanceof ReviewContextEnum
                ? $item->review_context->value
                : (string)$item->review_context)
            ->map(fn ($items) => $items->mapWithKeys(fn ($item) => [
                $item->dimension instanceof ReviewRatingDimensionEnum
                    ? $item->dimension->value
                    : (string)$item->dimension => $item->label,
            ])->all())
            ->all();

        $emptyDimensions = array_fill_keys(ReviewRatingDimensionEnum::values(), '');

        $tabLabels = $shop->getCustomReviewCategoryLabel();
        $reviewLabel = collect(ReviewContextEnum::values())
            ->mapWithKeys(fn (string $context) => [
                $context => [
                    ...$emptyDimensions,
                    ...($stored[$context] ?? []),
                    'label_tab' => data_get($tabLabels, $context)
                ],
            ])
            ->all();

        return $reviewLabel;
    }

    /**
     * @return array<int, array{context: string, label: string, enabled: bool, scope: string}>
     */
    private function loadReviewValidationScopes(Shop $shop): array
    {
        $tabLabels = $shop->getCustomReviewCategoryLabel();

        $contexts = [
            ReviewContextEnum::SHOP->value,
            ReviewContextEnum::FAMILY->value,
            ReviewContextEnum::PRODUCT->value,
        ];

        return collect($contexts)
            ->map(fn (string $context) => [
                'context' => $context,
                'label'   => data_get($tabLabels, $context, Arr::get(ReviewContextEnum::shortLabels(), $context, $context)),
                'enabled' => (bool)Arr::get($shop->settings, "reviews.validation_scope.$context.enabled", false),
                'scope'   => Arr::get($shop->settings, "reviews.validation_scope.$context.scope", ReviewValidationScopeEnum::ORGANISATION->value),
            ])
            ->all();
    }

    public function getBreadcrumbs(string $routeName, array $routeParameters): array
    {
        return match ($routeName) {
            'grp.org.shops.show.settings.edit' =>
            array_merge(
                ShowShop::make()->getBreadcrumbs($routeParameters),
                [
                    [
                        'type'   => 'simple',
                        'simple' => [
                            'route' => [
                                'name'       => 'grp.org.shops.show.settings.edit',
                                'parameters' => $routeParameters
                            ],
                            'label' => __('Settings')
                        ]
                    ]
                ]
            ),
            default => []
        };
    }

    /**
     * Every pre-order text customers read, per shop language. Empty uses the default shown greyed
     * out (HELP-3678).
     *
     * @return array<string, mixed>
     */
    private function preOrderTextFields(Shop $shop): array
    {
        $texts   = GetPreOrderText::make();
        $locales = $texts->locales($shop);
        $fields  = [];

        foreach ($locales as $locale) {
            foreach (GetPreOrderText::TEXTS as $key => [$label, $default]) {
                $fields["pre_order_text__{$locale}__$key"] = [
                    'type'        => 'textarea',
                    'label'       => __($label).(count($locales) > 1 ? ' ('.$locale.')' : ''),
                    'placeholder' => $texts->default($key, $locale),
                    'rows'        => substr_count($default, "\n") + max(2, (int) ceil(strlen($default) / 90)),
                    'value'       => (string) Arr::get($shop->settings, "pre_orders.texts.$locale.$key", ''),
                    'information' => $this->preOrderTextInformation($default),
                ];
            }
        }

        return [
            'label'  => __('Pre-order texts'),
            'icon'   => 'fa-light fa-language',
            'fields' => $fields,
        ];
    }

    private function preOrderTextInformation(string $default): string
    {
        $information = __('Leave empty to use the default shown in grey. Orders already placed keep the terms they accepted.');
        if (str_contains($default, "\n")) {
            $information .= ' '.__('Separate paragraphs with an empty line.');
        }

        preg_match_all('/\{\w+\}/', $default, $placeholders);
        if ($placeholders[0]) {
            $information .= ' '.__('Filled in automatically: :placeholders', ['placeholders' => implode(' ', array_unique($placeholders[0]))]);
        }

        return $information;
    }

    /**
     * @return array<string, mixed>
     */
    private function zentradaFeedSettingsFields(Shop $shop): array
    {
        $percentage = ['min' => 0, 'max' => 99.99, 'maxFractionDigits' => 2, 'suffix' => ' %'];

        $fields = [
            'zentrada_promotion_discount' => [
                'type'        => 'input_number',
                'label'       => __('Promotion discount'),
                'bind'        => $percentage,
                'value'       => (float) Arr::get($shop->settings, 'zentrada.promotion_discount', 0),
                'information' => __('Taken off every product in the Zentrada feed, including its volume prices. Zentrada only lets a promotion be removed 10 days or more after it was set. 0 for none.'),
            ],
        ];

        foreach (range(1, ZentradaWebApi::MAX_VOLUME_TIERS) as $tier) {
            $fields["zentrada_tier_{$tier}_quantity"] = [
                'type'  => 'input_number',
                'label' => __('Volume price :tier: from packing units', ['tier' => $tier]),
                'bind'  => ['min' => 2, 'step' => '1', 'maxFractionDigits' => 0],
                'value' => Arr::get($shop->settings, "zentrada.tier_{$tier}_quantity"),
            ];
            $fields["zentrada_tier_{$tier}_discount"] = [
                'type'  => 'input_number',
                'label' => __('Volume price :tier: discount', ['tier' => $tier]),
                'bind'  => $percentage,
                'value' => Arr::get($shop->settings, "zentrada.tier_{$tier}_discount"),
            ];
        }

        $fields['zentrada_tier_1_quantity']['information'] = __('Volume prices are sent only when both the packing units and the discount are set. Up to 3, ordered by packing units.');

        $fields['zentrada_import_orders'] = [
            'type'        => 'toggle',
            'label'       => __('Import orders from TradeSafe emails'),
            'value'       => (bool) Arr::get($shop->settings, 'zentrada.import_orders', false),
            'information' => __('Turns each "Delivery order transaction" email from TradeSafe that reaches this shop\'s mailbox into an order, sent to the warehouse when every line matches the feed and is in stock.'),
        ];
        $fields['zentrada_customer_reference'] = [
            'type'        => 'input',
            'label'       => __('Customer billed for Zentrada orders'),
            'placeholder' => '27227',
            'value'       => (string) Arr::get($shop->settings, 'zentrada.customer_reference', ''),
            'information' => __('Each order is billed to the customer with the VAT number Zentrada invoices it under. When several customers share that VAT number, this one is billed.'),
        ];
        $fields['zentrada_non_eu_customer_reference'] = [
            'type'        => 'input',
            'label'       => __('Customer billed for deliveries outside the EU'),
            'placeholder' => '61482',
            'value'       => (string) Arr::get($shop->settings, 'zentrada.non_eu_customer_reference', ''),
            'information' => __('Used instead of the customer above for deliveries outside the EU when several customers share Zentrada\'s VAT number. Empty bills them to the customer above.'),
        ];
        $fields['zentrada_orders_user_id'] = [
            'type'        => 'select',
            'label'       => __('Person checking Zentrada orders'),
            'information' => __('Gets a task when an order cannot be imported or is held back. Empty sends it to customer services.'),
            'options'     => User::where('group_id', $shop->group_id)->where('status', true)->orderBy('contact_name')->get(['id', 'contact_name', 'username'])->map(fn ($user) => ['id' => $user->id, 'name' => $user->chatName()]),
            'labelProp'   => 'name',
            'valueProp'   => 'id',
            'searchable'  => true,
            'value'       => Arr::get($shop->settings, 'zentrada.orders_user_id'),
        ];

        return [
            'label'  => __('Zentrada feed'),
            'icon'   => 'fal fa-badge-percent',
            'fields' => $fields,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function preOrderSettingsFields(Shop $shop): array
    {
        $currency = $shop->currency->code;
        $integer  = fn (int $min) => ['step' => '1', 'maxFractionDigits' => 0, 'min' => $min];
        $isTrade  = $shop->type === ShopTypeEnum::B2B;

        return [
            'label'  => __('Pre-orders'),
            'icon'   => 'fa-light fa-hourglass-half',
            'fields' => array_filter([
                'pre_order_enabled'                           => [
                    'type'        => 'toggle',
                    'label'       => __('Enable pre-orders'),
                    'value'       => $shop->hasPreOrders(),
                    'information' => __('While off, products marked back-order or made-to-order behave like any other product: out of stock means they cannot be bought.'),
                ],
                'pre_order_default_lead_time_days'            => [
                    'type'        => 'input_number',
                    'bind'        => $integer(1),
                    'label'       => __('Default lead time (days)'),
                    'information' => __('Used when neither the product nor its supplier has a pre-order lead time.'),
                    'value'       => $shop->preOrderSetting('default_lead_time_days'),
                ],
                'pre_order_dispatch_range_weeks'              => [
                    'type'        => 'input_number',
                    'bind'        => $integer(0),
                    'label'       => __('Dispatch estimate range (weeks)'),
                    'information' => __('The website shows a range, e.g. a 12 week lead time with a range of 2 shows "estimated dispatch 12–14 weeks".'),
                    'value'       => $shop->preOrderSetting('dispatch_range_weeks'),
                ],
                'pre_order_deposit_percentage'                => $isTrade ? [
                    'type'        => 'input_number',
                    'bind'        => ['step' => '1', 'maxFractionDigits' => 2, 'min' => 0, 'max' => 100],
                    'label'       => __('Made-to-order deposit (%)'),
                    'information' => __('Paid at checkout on made-to-order items. A product can set its own. Back-orders and dropshipping always pay in full.'),
                    'value'       => $shop->preOrderSetting('deposit_percentage'),
                ] : null,
                'pre_order_full_payment_below'                => $isTrade ? [
                    'type'        => 'input_number',
                    'bind'        => ['step' => '1', 'maxFractionDigits' => 2, 'min' => 0],
                    'label'       => __('Pay in full below (:currency)', ['currency' => $currency]),
                    'information' => __('Made-to-order items worth less than this in an order are paid in full, no deposit.'),
                    'value'       => $shop->preOrderSetting('full_payment_below'),
                ] : null,
                'pre_order_balance_due_days'                  => $isTrade ? [
                    'type'        => 'input_number',
                    'bind'        => $integer(1),
                    'label'       => __('Balance due within (days)'),
                    'information' => __('The balance is requested by email with a payment link when the goods reach our warehouse.'),
                    'value'       => $shop->preOrderSetting('balance_due_days'),
                ] : null,
                'pre_order_balance_first_reminder_day'        => $isTrade ? [
                    'type'  => 'input_number',
                    'bind'  => $integer(1),
                    'label' => __('First balance reminder (day)'),
                    'value' => $shop->preOrderSetting('balance_first_reminder_day'),
                ] : null,
                'pre_order_balance_second_reminder_day'       => $isTrade ? [
                    'type'  => 'input_number',
                    'bind'  => $integer(1),
                    'label' => __('Second balance reminder (day)'),
                    'value' => $shop->preOrderSetting('balance_second_reminder_day'),
                ] : null,
                'pre_order_balance_cancel_after_days'         => $isTrade ? [
                    'type'        => 'input_number',
                    'bind'        => $integer(1),
                    'label'       => __('Cancel unpaid balance after (days)'),
                    'information' => __('The order is cancelled, the deposit is kept and the goods go back into stock.'),
                    'value'       => $shop->preOrderSetting('balance_cancel_after_days'),
                ] : null,
                'pre_order_free_cancellation_working_days'    => $isTrade ? [
                    'type'        => 'input_number',
                    'bind'        => $integer(0),
                    'label'       => __('Free cancellation of made-to-order (working days)'),
                    'information' => __('Until the supplier order is placed. After that the deposit is not refunded.'),
                    'value'       => $shop->preOrderSetting('free_cancellation_working_days'),
                ] : null,
                'pre_order_late_cancellation_days'            => [
                    'type'        => 'input_number',
                    'bind'        => $integer(1),
                    'label'       => __('Full refund when late by (days)'),
                    'information' => __('If we are this late past the promised date, or the supplier cannot supply, the customer can cancel for a full refund.'),
                    'value'       => $shop->preOrderSetting('late_cancellation_days'),
                ],
                'pre_order_pallet_weight_kg'                  => [
                    'type'        => 'input_number',
                    'bind'        => ['step' => '1', 'maxFractionDigits' => 1, 'min' => 0],
                    'label'       => __('Pallet delivery above weight (kg)'),
                    'information' => __('Products heavier than this are marked pallet delivery. Leave empty to not use weight.'),
                    'value'       => $shop->preOrderSetting('pallet_weight_kg'),
                ],
                'pre_order_pallet_longest_side_cm'            => [
                    'type'        => 'input_number',
                    'bind'        => ['step' => '1', 'maxFractionDigits' => 1, 'min' => 0],
                    'label'       => __('Pallet delivery above longest side (cm)'),
                    'information' => __('Products with a longer side than this are marked pallet delivery. Leave empty to not use size.'),
                    'value'       => $shop->preOrderSetting('pallet_longest_side_cm'),
                ],
                'pre_order_pallet_quote_tolerance_percentage' => $isTrade ? [
                    'type'        => 'input_number',
                    'bind'        => ['step' => '1', 'maxFractionDigits' => 0, 'min' => 0, 'max' => 100],
                    'label'       => __('Pallet quote tolerance (%)'),
                    'information' => __('If the final pallet quote is more than this above the estimate, the customer can cancel and get the deposit back.'),
                    'value'       => $shop->preOrderSetting('pallet_quote_tolerance_percentage'),
                ] : null,
                'pre_order_pallet_rates'                      => [
                    'type'     => 'dynamic_list',
                    'full'     => true,
                    'label'    => __('Pallet rate per country (:currency)', ['currency' => $currency]),
                    'value'    => $shop->preOrderSetting('pallet_rates'),
                    'fields'   => [
                        [
                            'key'         => 'country_code',
                            'label'       => __('Country'),
                            'placeholder' => __('Select country'),
                            'options'     => collect(GetCountriesOptions::run())->map(fn ($option) => [
                                'value' => $option['code'],
                                'label' => $option['label'],
                            ])->values()->all(),
                        ],
                        ['key' => 'amount', 'label' => __('Approx. rate'), 'placeholder' => __('Amount')],
                    ],
                    'addLabel' => __('Add country'),
                ],
            ]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function customerReturnSettingsFields(Shop $shop): array
    {
        return [
            'label'  => __('Returns'),
            'icon'   => 'fal fa-exchange',
            'fields' => [
                'customer_returns_enabled'     => [
                    'type'        => 'toggle',
                    'label'       => __('Customers can return orders themselves'),
                    'value'       => $shop->acceptsCustomerReturns(),
                    'information' => __('Customers send products back at their own cost; the return waits in Goods In until the parcel arrives.'),
                ],
                'customer_returns_window_days' => [
                    'type'        => 'input_number',
                    'bind'        => ['min' => 1, 'max' => 365, 'maxFractionDigits' => 0, 'suffix' => ' '.__('days')],
                    'label'       => __('Returns taken for'),
                    'information' => __('How many days after an order is dispatched customers can still return it.'),
                    'value'       => $shop->customerReturnSetting('window_days'),
                ],
            ],
        ];
    }

    /**
     * The same claim settings as the Claims dashboard's Settings dialog (HELP-4869), here too because
     * Edit shop is where admins look first. The one-way "claims only" switch stays on the dashboard.
     *
     * @return array<string, mixed>
     */
    public function claimSettingsFields(Shop $shop): array
    {
        $settings = GetCustomerClaimSettings::for($shop);
        $currency = $shop->currency->code;

        return [
            'label'  => __('Claims'),
            'icon'   => 'fal fa-box-open',
            'fields' => [
                'claims_self_service'         => [
                    'type'        => 'toggle',
                    'label'       => __('Customers can claim themselves'),
                    'value'       => $settings['self_service'],
                    'information' => __('Merlin, the customer account, the dispatch email and the website chat open the claim form when a customer reports damaged, missing or wrong items.'),
                ],
                'claims_auto_approve'         => [
                    'type'        => 'toggle',
                    'label'       => __('Approve small claims automatically'),
                    'value'       => $settings['auto_approve'],
                    'information' => __('A claim is approved with no person when it is no bigger than the largest claim, the customer made fewer claims than the most claims, and everything approved automatically for them, this claim included, stays within the larger allowance. Claims a person approves do not count. Lost parcels always go to a person.'),
                ],
                'claims_max_claim_amount'     => [
                    'type'  => 'input_number',
                    'bind'  => ['min' => 0, 'max' => 100000, 'maxFractionDigits' => 2, 'suffix' => ' '.$currency],
                    'label' => __('Largest claim approved automatically'),
                    'value' => $settings['max_claim_amount'],
                ],
                'claims_window_days'          => [
                    'type'  => 'input_number',
                    'bind'  => ['min' => 1, 'max' => 365, 'maxFractionDigits' => 0, 'suffix' => ' '.__('days')],
                    'label' => __('Days counted'),
                    'value' => $settings['window_days'],
                ],
                'claims_allowance_floor'      => [
                    'type'  => 'input_number',
                    'bind'  => ['min' => 0, 'max' => 100000, 'maxFractionDigits' => 2, 'suffix' => ' '.$currency],
                    'label' => __('Allowance at least'),
                    'value' => $settings['allowance_floor'],
                ],
                'claims_allowance_share'      => [
                    'type'  => 'input_number',
                    'bind'  => ['min' => 0, 'max' => 100, 'maxFractionDigits' => 1, 'suffix' => '%'],
                    'label' => __('Or % of what they bought'),
                    'value' => $settings['allowance_share'],
                ],
                'claims_max_claims_in_window' => [
                    'type'  => 'input_number',
                    'bind'  => ['min' => 1, 'max' => 1000, 'maxFractionDigits' => 0],
                    'label' => __('Most claims'),
                    'value' => $settings['max_claims_in_window'],
                ],
                'claims_claim_days'           => [
                    'type'        => 'input_number',
                    'bind'        => ['min' => 1, 'max' => CheckClaimCompensation::MAX_AGE_DAYS, 'maxFractionDigits' => 0, 'suffix' => ' '.__('days')],
                    'label'       => __('Claims taken for'),
                    'information' => __('How many days after an order is dispatched customers can still claim on it.'),
                    'value'       => $settings['claim_days'],
                ],
                'claims_reply_hours'          => [
                    'type'        => 'input_number',
                    'bind'        => ['min' => 1, 'max' => 720, 'maxFractionDigits' => 0, 'suffix' => ' '.__('hours')],
                    'label'       => __('We answer claims within'),
                    'information' => __('Working hours promised in the email a customer gets when their claim waits for customer services.'),
                    'value'       => $settings['reply_hours'],
                ],
            ],
        ];
    }
}
