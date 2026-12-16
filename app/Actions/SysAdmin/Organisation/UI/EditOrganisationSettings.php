<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 12 Jul 2024 23:57:50 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\SysAdmin\Organisation\UI;

use App\Actions\Accounting\EInvoice\SendEInvoice;
use App\Actions\Helpers\Country\UI\GetCountriesOptions;
use App\Models\Helpers\Country;
use App\Actions\Helpers\GoogleDrive\Traits\WithTokenPath;
use App\Actions\Helpers\TimeZone\UI\GetTimeZonesOptions;
use App\Actions\Catalogue\PreferredShipping\WithPreferredShipperResolver;
use App\Actions\OrgAction;
use App\Actions\UI\Dashboards\ShowGroupDashboard;
use App\Enums\Catalogue\Shop\ShopStateEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Http\Resources\Helpers\AddressFormFieldsResource;
use App\Models\Dispatching\Shipper;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use App\Support\Forms\SesConfigurationBlueprint;
use App\Actions\Procurement\PurchaseOrder\SendPurchaseOrderToSupplier;
use App\Actions\Procurement\PurchaseOrder\UI\GetPurchaseOrderCompliance;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Carbon\Carbon;

class EditOrganisationSettings extends OrgAction
{
    use WithTokenPath;
    use WithPreferredShipperResolver;

    public function authorize(ActionRequest $request): bool
    {
        return $request->user()->authTo(
            [
                'organisations.edit',
                'org-admin.' . $this->organisation->id
            ]
        );
    }


    public function asController(Organisation $organisation, ActionRequest $request): Organisation
    {
        $this->initialisation($organisation, $request);

        return $organisation;
    }


    public function htmlResponse(Organisation $organisation): Response
    {
        $title = __('Organisation settings');
        $workSchedule = $organisation->workSchedules()->first();

        $scheduleData = [];
        $metadata = [
            'group_weekdays' => false,
            'group_weekend' => false,
        ];

        if ($workSchedule) {
            $hasWeekdays = $workSchedule->days()->whereIn('day_of_week', [1, 2, 3, 4, 5])->exists();
            $hasWeekend = $workSchedule->days()->whereIn('day_of_week', [6, 7])->exists();

            $metadata = [
                'group_weekdays' => $hasWeekdays,
                'group_weekend' => $hasWeekend,
            ];

            foreach ($workSchedule->days()->with('breaks')->get() as $day) {
                $key = (string)$day->day_of_week;
                $s = $day->start_time ? Carbon::today()->setTimeFromTimeString($day->start_time)->toIso8601String() : null;
                $e = $day->end_time ? Carbon::today()->setTimeFromTimeString($day->end_time)->toIso8601String() : null;

                $breaks = $day->breaks->map(fn ($break) => [
                    's' => $break->start_time?->format('H:i'),
                    'e' => $break->end_time?->format('H:i'),
                    'n' => $break->break_name,
                    'p' => $break->is_paid,
                ])->values();

                $scheduleData[$key] = [
                    's' => $s,
                    'e' => $e,
                    'b' => $breaks
                ];
            }
        }

        $allowWaiting = Arr::get($organisation->settings, 'orders.allow_waiting', false);

        $pickingFields = [
            'allow_waiting' => [
                'type'  => 'toggle',
                'label' => __('Waiting delivery notes'),
                'value' => $allowWaiting,
            ],
        ];

        if ($allowWaiting) {
            $pickingFields['allow_picker_set_not_picked'] = [
                'type'  => 'toggle',
                'label' => __('Allow picker set out of stocks'),
                'value' => Arr::get($organisation->settings, 'orders.allow_picker_set_not_picked', false),
            ];
            $pickingFields['allow_stock_controller_set_not_picked'] = [
                'type'  => 'toggle',
                'label' => __('Allow stock controller to set out of stocks'),
                'value' => Arr::get($organisation->settings, 'orders.allow_stock_controller_set_not_picked', false),
            ];
        }

        $pickingFields['allow_picker_choose_location'] = [
            'type'        => 'toggle',
            'label'       => __('Allow pickers to choose the location'),
            'information' => __('When off, pickers can only pick from the designated picking location'),
            'icon'        => 'fal fa-inventory',
            'value'       => Arr::get($organisation->settings, 'orders.allow_picker_choose_location', false),
        ];

        $pickingFields['allow_scan_to_pick'] = [
            'type'        => 'toggle',
            'label'       => __('Allow pickers to scan items to pick them'),
            'information' => __('Scan the items using scanner'),
            'warning'     => __('Delivery Notes only, the picker need to activate it on each Delivery Note to able to scan. Picking Sessions is not available yet.'),
            'icon'        => 'fal fa-scanner',
            'value'       => Arr::get($organisation->settings, 'orders.allow_scan_to_pick', false),
        ];

        $pickingFields['allow_scan_to_pack'] = [
            'type'  => 'toggle',
            'label' => __('Allow packers to scan items to pack them'),
            'information'   => __('Scan the items using scanner'),
            'icon'  => 'fal fa-scanner',
            'value' => Arr::get($organisation->settings, 'orders.allow_scan_to_pack', false),
        ];
        $preferredShippingRows = $organisation->preferredShippings()->with(['shipper', 'country'])->get();
        $usedShipperIds        = $preferredShippingRows->pluck('shipper_id')->filter()->all();

        $accountsEditors = SendEInvoice::accountsEditors($organisation);

        $routeParameters = request()->route()->originalParameters();

        return Inertia::render(
            'EditModel',
            [
                'breadcrumbs' => $this->getBreadcrumbs($routeParameters),
                'title' => $title,
                'pageHead' => [
                    'title' => $title,
                ],
                "formData" => [
                    "blueprint" => [
                        [
                            "label" => __("Details"),
                            "icon" => "fa-light fa-fingerprint",
                            "fields" => [
                                "name" => [
                                    "type" => "input",
                                    "label" => __("Name"),
                                    "value" => $organisation->name,
                                ],
                                "contact_name" => [
                                    "type" => "input",
                                    "label" => __("Contact name"),
                                    "value" => $organisation->contact_name
                                ],
                                "email" => [
                                    "type" => "input",
                                    "label" => __("Email"),
                                    "value" => $organisation->email
                                ],
                                "phone" => [
                                    "type" => "input",
                                    "label" => __("Phone"),
                                    "value" => $organisation->phone
                                ],
                                'address' => [
                                    'type' => 'address',
                                    'label' => __('Address'),
                                    'value' => AddressFormFieldsResource::make($organisation->address)->getArray(),
                                    'options' => [
                                    ]
                                ],
                            ],
                        ],
                        [
                            "label" => __("Branding"),
                            "icon" => "fa-light fa-copyright",
                            "fields" => [
                                "ui_name" => [
                                    "type" => "input",
                                    "label" => __("UI display name"),
                                    "value" => Arr::get($organisation->settings, 'ui.name', $organisation->name)
                                ],
                                "logo" => [
                                    "type" => "avatar",
                                    "label" => __("logo"),
                                    "value" => $organisation->imageSources(320, 320),
                                ],
                            ],
                        ],
                        [
                            "label" => __("Invoicing"),
                            "icon" => "fa-light fa-file-invoice",
                            "fields" => [
                                'show_tax_liability_date' => [
                                    'type' => 'toggle',
                                    'label' => __('Show tax liability date'),
                                    'value' => Arr::get($organisation->settings, 'invoicing.show_tax_liability_date', false),
                                ],
                                'attach_isdoc_to_pdf' => [
                                    'type' => 'toggle',
                                    'label' => __('Attach ISDoc to PDF'),
                                    'value' => Arr::get($organisation->settings, 'invoice_export.attach_isdoc_to_pdf', false),
                                ],
                                'show_omega' => [
                                    'type' => 'toggle',
                                    'label' => __('Show Omega'),
                                    'value' => Arr::get($organisation->settings, 'invoice_export.show_omega', false),
                                ],
                                'e_invoice_countries' => [
                                    'type' => 'multiselect-tags',
                                    'label' => __('Peppol e-invoice countries'),
                                    'information' => __('Invoices and refunds to business customers with an invoice address in these countries are sent as Peppol e-invoices. Empty: none are sent.'),
                                    'options' => Country::orderBy('name')->get(['code', 'name'])->map(fn (Country $country) => ['code' => $country->code, 'name' => $country->name]),
                                    'labelProp' => 'name',
                                    'valueProp' => 'code',
                                    'value' => Arr::get($organisation->settings, 'e_invoicing.countries', []),
                                ],
                                'e_invoice_starts_on' => [
                                    'type' => 'date',
                                    'modelType' => 'yyyy-MM-dd',
                                    'label' => __('Peppol e-invoices start on'),
                                    'information' => __('Invoices and refunds dated before this day are not sent, and fetching supplier e-invoices starts on this day. Set it before the countries. Empty: from now.'),
                                    'value' => Arr::get($organisation->settings, 'e_invoicing.starts_on'),
                                ],
                                'e_invoice_alert_user_ids' => [
                                    'type' => 'multiselect-tags',
                                    'label' => __('E-invoice problem alerts go to'),
                                    'information' => __('Told when an e-invoice could not be sent or delivered, or the customer refused it. Only people who can edit the accounts can be chosen. Leave empty to tell all of them.'),
                                    'placeholder' => __('Choose people'),
                                    'options' => $accountsEditors->map(fn (User $user) => ['id' => $user->id, 'name' => $user->contact_name ?: $user->username])->sortBy('name')->values(),
                                    'labelProp' => 'name',
                                    'valueProp' => 'id',
                                    'value' => $accountsEditors->pluck('id')->intersect(Arr::get($organisation->settings, 'e_invoicing.alert_user_ids') ?: [])->values(),
                                ],
                            ],
                        ],
                        [
                            'label'  => __('Accounts payable mailbox'),
                            'icon'   => 'fa-light fa-envelope',
                            'fields' => [
                                'accounts_payable_mailbox' => [
                                    'type'         => 'mailbox_connect',
                                    'noTitle'      => true,
                                    'noSaveButton' => true,
                                    'value'        => [
                                        'connected'        => filled(Arr::get($organisation->settings, 'accounts_payable.gmail.email')),
                                        'email'            => Arr::get($organisation->settings, 'accounts_payable.gmail.email'),
                                        'connected_at'     => Arr::get($organisation->settings, 'accounts_payable.gmail.connected_at'),
                                        'revoked_at'       => Arr::get($organisation->settings, 'accounts_payable.gmail.revoked_at'),
                                        'connect_url'      => route('grp.org.settings.accounts_payable_mailbox.connect', [$organisation->slug]),
                                        'connected_query'  => 'accounts_payable_mailbox_connected',
                                        'disconnect_route' => [
                                            'name'       => 'grp.org.settings.accounts_payable_mailbox.disconnect',
                                            'parameters' => [$organisation->slug],
                                        ],
                                        'texts'            => [
                                            'connected'          => __('Suppliers send the invoices this organisation has to pay to this mailbox.'),
                                            'not_connected'      => __('Sign in with the address suppliers send their invoices to, for example accounts@ of this organisation, not with your own account. The account you pick is the inbox that gets connected.'),
                                            'success'            => __('This organisation\'s accounts payable mailbox is now connected.'),
                                            'confirm_disconnect' => __('Disconnect the accounts payable mailbox?'),
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        [
                            'label'  => __('Procurement'),
                            'icon'   => 'fa-light fa-clipboard-check',
                            'fields' => [
                                'compliance_buffer_days' => [
                                    'type'        => 'input_number',
                                    'label'       => __('Compliance documents due, days before arrival'),
                                    'information' => __('A purchase order\'s compliance documents are due this many days before its arrival estimate.'),
                                    'value'       => (int) Arr::get($organisation->settings, 'procurement.compliance_buffer_days', GetPurchaseOrderCompliance::DEADLINE_BUFFER_DAYS),
                                ],
                                'purchase_order_cc' => [
                                    'type'        => 'input',
                                    'label'       => __('Copy purchase order emails to'),
                                    'information' => __('Every purchase order emailed to a supplier or agent is copied to these addresses. Separate them with commas.'),
                                    'value'       => implode(', ', SendPurchaseOrderToSupplier::copyToEmails($organisation)),
                                ],
                            ],
                        ],
                        [
                            'label'  => __('AWS-SES configuration'),
                            'icon'   => 'fa-light fa-key',
                            'fields' => SesConfigurationBlueprint::make(
                                $organisation->settings ?? [],
                                ['failover', 'customer_notification']
                            ),
                        ],
                        [
                            'label'  => __('Meta-configuration'),
                            'icon'   => 'fa-brands fa-meta',
                            'fields' => [
                                'meta_access_key' => [
                                    'type'  => 'input',
                                    'label' => __('Access Key'),
                                    'value' => Arr::get($organisation->settings, 'meta.access_key', ''),
                                ],
                                'meta_app_id'     => [
                                    'type'        => 'input',
                                    'label'       => __('App ID'),
                                    'information' => __('The Meta app this organisation uses. Needed to upload the sample files WhatsApp templates are reviewed with.'),
                                    'value'       => Arr::get($organisation->settings, 'meta.app_id', ''),
                                ],
                                'meta_app_secret' => [
                                    'type'                  => 'password',
                                    'label'                 => __('App Secret'),
                                    'information'           => __('Used to verify that incoming WhatsApp webhooks really come from Meta.'),
                                    'value'                 => Arr::get($organisation->settings, 'meta.app_secret', ''),
                                    'use_generate_password' => false,
                                ],
                                'meta_embedded_signup_config_id' => [
                                    'type'        => 'input',
                                    'label'       => __('Embedded Signup configuration ID'),
                                    'information' => __('The Facebook Login for Business configuration that opens WhatsApp Embedded Signup. Needed to connect a number that stays on the WhatsApp Business app.'),
                                    'value'       => Arr::get($organisation->settings, 'meta.embedded_signup_config_id', ''),
                                ],
                            ],
                        ],
                        [
                            "label" => __("google drive"),
                            "icon" => "fab fa-google",
                            "button" => [
                                "title" => !file_exists($this->getTokenPath($organisation)) ? "Authorize" : "Authorized",
                                "route" => [
                                    'name' => 'grp.models.org.google_drive.authorize',
                                    'parameters' => [$organisation->id]
                                ],
                                "disable" => file_exists($this->getTokenPath($organisation))
                            ],

                            "fields" => [
                                "google_client_id" => [
                                    "type" => "password",
                                    "label" => __("client ID"),
                                    "value" => Arr::get($organisation->settings, 'google.id'),
                                    "use_generate_password" => false
                                ],
                                "google_client_secret" => [
                                    "type" => "password",
                                    "label" => __("client secret"),
                                    "value" => Arr::get($organisation->settings, 'google.secret'),
                                    "use_generate_password" => false
                                ],
                                /*"google_drive_folder_key" => [
                                    "type"  => "password",
                                    "label" => __("google drive main folder key"),
                                    "value" => Arr::get($organisation->settings, 'google.drive.folder'),
                                    "use_generate_password" => false
                                ],*/
                                "google_redirect_uri" => [
                                    "type" => "input",
                                    "label" => __("google redirect URI"),
                                    "value" => url('/'),
                                    "readonly" => true,
                                    "copyButton" => true,
                                ]
                            ],
                        ],
                        [
                            'label' => __('Picking'),
                            'icon' => 'fa-light fa-dolly-flatbed-alt',
                            'fields' => $pickingFields,
                        ],
                        [
                            'label' => __('Order release'),
                            'icon' => 'fal fa-hand-paper',
                            'fields' => [
                                'order_release' => [
                                    'type' => 'order_release',
                                    'noSaveButton' => true,
                                    'label' => __('Orders that wait for the office'),
                                    'information' => __('With "Apply only for new customers" on, only customers with no earlier order invoiced or dispatched wait; regular customers and partners go to the warehouse as before. A waiting order stays submitted until someone in the office opens it and presses "Send to warehouse". Any order can also be held with "Do not pick" on the order. No countries chosen: nothing waits.'),
                                    'current' => $this->orderReleaseSummary($organisation),
                                    'saveConfirmation' => [
                                        'title' => __('Change which orders wait for the office?'),
                                        'yesLabel' => __('Yes, I checked it, save'),
                                    ],
                                    'options' => Country::orderBy('name')->get(['code', 'name'])->map(fn (Country $country) => ['code' => $country->code, 'name' => $country->name]),
                                    'value' => [
                                        'except_countries' => (bool)Arr::get($organisation->settings, 'order_release.except_countries', false),
                                        'countries' => Arr::get($organisation->settings, 'order_release.hold_countries') ?: [],
                                        'new_customers_only' => (bool)Arr::get($organisation->settings, 'order_release.new_customers_only', true),
                                        'exclude_dropshipping' => (bool)Arr::get($organisation->settings, 'order_release.exclude_dropshipping', false),
                                    ],
                                ],
                            ],
                        ],
                        [
                            'label' => __('Verba'),
                            'icon' => 'fal fa-comments',
                            'fields' => [
                                'staff_chat_warehouse_user_ids' => [
                                    'type' => 'multiselect-tags',
                                    'label' => __('Ask warehouse goes to'),
                                    'information' => __('Default recipients of "Ask warehouse" messages, used when the shop has no list of its own. If empty, all warehouse role holders are used.'),
                                    'options' => User::where('group_id', $organisation->group_id)->where('status', true)->orderBy('contact_name')->get(['id', 'contact_name', 'username'])->map(fn ($user) => ['id' => $user->id, 'name' => $user->chatName()]),
                                    'labelProp' => 'name',
                                    'valueProp' => 'id',
                                    'value' => Arr::get($organisation->settings, 'staff_chat.warehouse_user_ids', []),
                                ],
                                'staff_chat_warehouse_backup_user_ids' => [
                                    'type' => 'multiselect-tags',
                                    'label' => __('Ask warehouse backup'),
                                    'information' => __('Used when nobody in "Ask warehouse goes to" is currently active.'),
                                    'options' => User::where('group_id', $organisation->group_id)->where('status', true)->orderBy('contact_name')->get(['id', 'contact_name', 'username'])->map(fn ($user) => ['id' => $user->id, 'name' => $user->chatName()]),
                                    'labelProp' => 'name',
                                    'valueProp' => 'id',
                                    'value' => Arr::get($organisation->settings, 'staff_chat.warehouse_backup_user_ids', []),
                                ],
                            ],
                        ],
                        ...(request()->user()->authTo('sysadmin.edit') ? [[
                            'label'  => __('GPSR'),
                            'icon'   => 'fa-light fa-shield-check',
                            'fields' => $this->getGpsrFields($organisation),
                        ]] : []),
                        [
                            'label' => __('Margins'),
                            'icon' => 'fa-light fa-percent',
                            'fields' => [
                                'margin_break_even_pct' => [
                                    'type'        => 'input',
                                    'label'       => __('Break-even margin (%)'),
                                    'information' => __('Orders with a margin below this are flagged as unprofitable once staff, rent and other running costs are counted. Industry guideline for this kind of shop is around 30%.'),
                                    'value'       => Arr::get($organisation->settings, 'margins.break_even_pct', 30),
                                ],
                            ],
                        ],
                        [
                            'label' => __('Preferred Shipping'),
                            'icon' => 'fa-light fa-truck',
                            'fields' => [
                                'preferred_shipping' => [
                                    'full'    => true,
                                    'type'    => 'preferred_shipping',
                                    'label'   => __('Preferred Shipping'),
                                    'value'   => $preferredShippingRows->map(fn ($preferredShipping) => [
                                        'id'           => $preferredShipping->id,
                                        'shipper_id'   => $preferredShipping->shipper_id,
                                        'shipper_name' => $preferredShipping->shipper?->name,
                                        'shop_id'      => $preferredShipping->shop_id,
                                        'country_id'   => $preferredShipping->country_id,
                                        'country_name' => $preferredShipping->country?->name,
                                        'postcode'     => $preferredShipping->postcode,
                                        'important'    => $preferredShipping->important,
                                        'priority_only' => $preferredShipping->priority_only,
                                        'trade_scope'  => $preferredShipping->trade_scope,
                                        'min_weight'   => $preferredShipping->min_weight,
                                        'max_weight'   => $preferredShipping->max_weight,
                                        'volumetric_divisor' => $preferredShipping->volumetric_divisor,
                                    ])->all(),
                                    'options' => [
                                        'scope_shops' => $organisation->shops()
                                            ->whereNot('state', ShopStateEnum::CLOSED)
                                            ->orderBy('code')
                                            ->get(['id', 'code', 'name', 'type'])
                                            ->groupBy(fn ($shop) => $this->tradeScopeForShopType($shop->type))
                                            ->map(fn ($shops) => $shops->map(fn ($shop) => ['id' => $shop->id, 'code' => $shop->code, 'name' => $shop->name])->values()),
                                        'shippers'  => Shipper::where('organisation_id', $organisation->id)
                                            ->where(function ($query) use ($usedShipperIds) {
                                                $query->where('status', true)->orWhereIn('id', $usedShipperIds);
                                            })
                                            ->orderBy('name')
                                            ->get(['id', 'name', 'code', 'api_shipper']),
                                        'countries' => GetCountriesOptions::run(),
                                    ],
                                ],
                            ],
                        ],
                        [
                            'label' => __('Packing list by box'),
                            'icon' => 'fa-light fa-boxes',
                            'fields' => [
                                'box_packing_list' => [
                                    'type'        => 'toggle',
                                    'label'       => __('Packing list by box'),
                                    'information' => __('Master switch. When off, no delivery note needs a packing list by box, whatever the destinations below.'),
                                    'value'       => (bool)Arr::get($organisation->settings, 'dispatching.box_packing_list', false),
                                ],
                                'box_packing_list_destinations' => [
                                    'full'    => true,
                                    'type'    => 'box_packing_list_destinations',
                                    'label'   => __('Packing list by box'),
                                    'value'   => Arr::get($organisation->settings, 'dispatching.box_packing_list_destinations', []),
                                    'options' => [
                                        'shops'     => $organisation->shops()
                                            ->whereNot('state', ShopStateEnum::CLOSED)
                                            ->where('type', ShopTypeEnum::B2B)
                                            ->orderBy('code')
                                            ->get(['code', 'name']),
                                        'countries' => GetCountriesOptions::run(),
                                    ],
                                ],
                            ],
                        ],
                        [
                            'label' => __('Banned Countries') . ' (' . __('territories') . ')',
                            'icon' => 'fa-light fa-ban',
                            'fields' => [
                                'banned_countries' => [
                                    'full' => true,
                                    'hidden' => app()->environment('production'),
                                    'type' => 'banned-countries',
                                    'label' => __('Banned Countries'),
                                    'required' => true,
                                    'hideFollowOrganisation' => true,
                                    'value' => [
                                        'banned_list' => $organisation->banned_country_regions,
                                    ],
                                    'options' => GetCountriesOptions::run(true, true),
                                ],
                            ],
                        ],
                        [
                            'label' => __('Working Hours'),
                            'icon' => 'fa-light fa-clock',
                            'fields' => [
                                'working_hours' => [
                                    'type' => 'working-hours',
                                    'value' => [
                                        'metadata' => $metadata,
                                        'data' => (object)$scheduleData,
                                    ]

                                ]
                            ],
                        ],
                        [
                            'label' => __('Timezone'),
                            'icon' => 'fa-light fa-clock',
                            'fields' => [
                                'timezone_id' => [
                                    'type' => 'select',
                                    'options' => GetTimezonesOptions::run(),
                                    'label' => __('Timezone'),
                                    'value' => $organisation->timezone_id,
                                ],
                                'time_format' => [
                                    'type'        => 'select',
                                    'mode'        => 'single',
                                    'label'       => __('Time format'),
                                    'information' => __('How times of day are written, e.g. the working hours customers see in the chat.'),
                                    'options'     => [
                                        ['value' => '24h', 'label' => __('24-hour · 08:00, 16:04')],
                                        ['value' => '12h', 'label' => __('12-hour · 8:00 am, 4:04 pm')],
                                        ['value' => '12h_short', 'label' => __('Short 12-hour · 8am, 4:30pm')],
                                    ],
                                    'value'       => Arr::get($organisation->settings, 'time_format', '24h'),
                                ],
                            ],
                        ],
                        [
                            'label' => __('Leave Quota'),
                            'icon' => 'fa-light fa-calendar-check',
                            'fields' => [
                                'hr_annual_leave_days' => [
                                    'type' => 'input',
                                    'label' => __('Default Annual Leave Days'),
                                    'value' => $organisation->getDefaultAnnualLeaveDays(),
                                ],
                                'hr_leave_from_age' => [
                                    'type' => 'input',
                                    'label' => __('Age for more annual leave'),
                                    'information' => __('Employees who reach this age during the calendar year, or are older, get the days below. Leave empty if the law has no age rule.'),
                                    'value' => Arr::get($organisation->settings, 'hr.leave_quota.from_age'),
                                ],
                                'hr_leave_days_from_age' => [
                                    'type' => 'input',
                                    'label' => __('Annual leave days from that age'),
                                    'value' => Arr::get($organisation->settings, 'hr.leave_quota.days_from_age'),
                                ],
                                'hr_leave_child_carer_days' => [
                                    'type' => 'input',
                                    'label' => __('Annual leave days for employees caring for a child'),
                                    'information' => __('For employees marked as permanently caring for a child, whatever their age. Leave empty if the law has no such rule.'),
                                    'value' => Arr::get($organisation->settings, 'hr.leave_quota.child_carer_days'),
                                ],
                                'hr_probation_period_days' => [
                                    'type' => 'input',
                                    'label' => __('Probation Period (Days)'),
                                    'value' => $organisation->getDefaultProbationDays(),
                                ],
                            ],
                        ],
                    ],
                    "args" => [
                        "updateRoute" => [
                            "name" => "grp.models.org.settings.update",
                            "parameters" => [$organisation->id],
                        ],
                    ],
                ],


            ]
        );
    }


    public function getBreadcrumbs(array $routeParameters): array
    {
        $organisationRouteParameters = Arr::only($routeParameters, 'organisation');

        return
            array_merge(
                ShowGroupDashboard::make()->getBreadcrumbs(),
                [
                    [
                        'type' => 'simple',
                        'simple' => [
                            'route' => [
                                'name' => 'grp.org.settings.edit',
                                'parameters' => $organisationRouteParameters
                            ],
                            'label' => __('Organisation settings'),
                        ]
                    ]
                ]
            );
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function getGpsrFields(Organisation $organisation): array
    {
        $operator      = (array) data_get($organisation->settings, 'gpsr.operator', []);
        $organisations = Organisation::where('group_id', $organisation->group_id)->orderBy('id')->get(['id', 'name', 'settings'])
            ->filter(fn (Organisation $candidate) => $candidate->getGpsrOperator())
            ->map(fn (Organisation $candidate) => ['value' => $candidate->id, 'label' => $candidate->getGpsrOperator()['name']])
            ->values()
            ->all();

        $responsibleField = fn (string $market, string $label) => [
            'type'        => 'select',
            'label'       => $label,
            'information' => __('Leave empty to use the group default.'),
            'placeholder' => __('Group default: :name', ['name' => $organisation->group->getGpsrResponsiblePerson($market)['name'] ?? __('none')]),
            'options'     => $organisations,
            'value'       => data_get($organisation->settings, "gpsr.{$market}_responsible_organisation_id"),
        ];

        return [
            'gpsr_operator_name'    => [
                'type'        => 'input',
                'label'       => __('Importer legal name'),
                'information' => __('Printed on labels and product pages as the importer, and as the responsible person when another organisation points at this one.'),
                'value'       => $operator['name'] ?? null,
            ],
            'gpsr_operator_address' => [
                'type'        => 'input',
                'label'       => __('Importer registered address'),
                'information' => __('One line, as printed on the label. This is the registered address, not the warehouse address.'),
                'value'       => $operator['address'] ?? null,
            ],
            'gpsr_operator_email'   => [
                'type'  => 'input',
                'label' => __('Importer contact email'),
                'value' => $operator['email'] ?? null,
            ],
            'gpsr_operator_role'    => [
                'type'        => 'input',
                'label'       => __('Label wording before the name'),
                'information' => __('E.g. "Imported by:" or "Importado por:".'),
                'value'       => $operator['role'] ?? null,
            ],
            'gpsr_operator_short'   => [
                'type'        => 'input',
                'label'       => __('Short name on SKO labels'),
                'value'       => $operator['short'] ?? null,
            ],
            'gpsr_operator_code'    => [
                'type'        => 'input',
                'label'       => __('Code on unified labels'),
                'information' => __('E.g. UK, ES, SK.'),
                'value'       => $operator['code'] ?? null,
            ],
            'gpsr_operator_position' => [
                'type'        => 'input_number',
                'label'       => __('Order on unified labels'),
                'value'       => $operator['position'] ?? null,
            ],
            'gpsr_eu_responsible_organisation_id' => $responsibleField('eu', __('EU responsible person')),
            'gpsr_uk_responsible_organisation_id' => $responsibleField('uk', __('UK responsible person')),
        ];
    }

    /** What the warehouse does today, in plain words, so a wrong setting is seen before an order stops */
    private function orderReleaseSummary(Organisation $organisation): string
    {
        $countryCodes = Arr::get($organisation->settings, 'order_release.hold_countries') ?: [];
        $names        = Country::whereIn('code', $countryCodes)->orderBy('name')->pluck('name');
        if ($names->isEmpty()) {
            return __('No order waits, every order goes to the warehouse.');
        }

        $countries = ['countries' => $names->count() <= 10
            ? $names->implode(', ')
            : __(':countries + :count other countries', ['countries' => $names->take(10)->implode(', '), 'count' => $names->count() - 10])];
        $except    = (bool)Arr::get($organisation->settings, 'order_release.except_countries', false);

        $outcome = $this->orderReleaseOutcome($countries, $except, (bool)Arr::get($organisation->settings, 'order_release.new_customers_only', true));

        return Arr::get($organisation->settings, 'order_release.exclude_dropshipping', false)
            ? $outcome.' '.__('Dropshipping orders do not wait.')
            : $outcome;
    }

    /** @param array{countries: string} $countries */
    private function orderReleaseOutcome(array $countries, bool $except, bool $newCustomersOnly): string
    {
        if ($newCustomersOnly) {
            return $except
                ? __('EVERY new customer\'s order waits for the office, except orders to :countries.', $countries)
                : __('New customers\' orders to :countries wait for the office, every other order goes to the warehouse.', $countries);
        }

        return $except
            ? __('EVERY order waits for the office, except orders to :countries.', $countries)
            : __('Orders to :countries wait for the office, every other order goes to the warehouse.', $countries);
    }
}
