<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 04 Mar 2025 14:46:46 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\UI\Grp\Layout;

use App\Actions\Accounting\EInvoice\UI\IndexCustomersMissingPeppolId;
use App\Actions\Accounting\EInvoice\UI\ShowCompanyDetailsRequests;
use App\Actions\Dispatching\ExportProof\UI\IndexExportsWithoutOurShipment;
use App\Enums\SysAdmin\Organisation\OrganisationTypeEnum;
use App\Models\HumanResources\LeaveApprover;
use App\Models\Inventory\Warehouse;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use App\Models\Accounting\ReceivedEInvoice;
use Illuminate\Support\Arr;

trait WithLayoutNavigation
{
    public function getWarehouseNavs(User $user, Organisation $organisation, array $navigation): array
    {
        if ($user->authTo([
            'org-supervisor.'.$organisation->id,
            'warehouses-view.'.$organisation->id,
            'inventory.'.$organisation->id.'.view',
        ])) {
            $navigation['warehouses_index'] = [
                'label'   => __('Warehouses'),
                'scope'   => 'warehouses',
                'icon'    => ['fal', 'fa-warehouse-alt'],
                'root'    => 'grp.org.warehouses.index',
                'route'   => [
                    'name'       => 'grp.org.warehouses.index',
                    'parameters' => [$organisation->slug],
                ],
                'topMenu' => [
                    'links' => [
                        [
                            'label'   => __('Dashboard'),
                            'tooltip' => __('Dashboard'),
                        ]
                    ]
                ]
            ];
        }

        $navigation['warehouses_navigation'] = [];

        /** @var Warehouse $warehouse */
        foreach ($user->authorisedWarehouses()->where('organisation_id', $organisation->id)->get() as $warehouse) {
            if ($warehouse->organisation->type == OrganisationTypeEnum::AGENT) {
                $navigation['warehouses_navigation'][$warehouse->slug] = GetAgentWarehouseNavigation::run($warehouse, $user);
            } else {
                $navigation['warehouses_navigation'][$warehouse->slug] = GetWarehouseNavigation::run($warehouse, $user);
            }
        }

        return $navigation;
    }

    public function getAccountingNavs(User $user, Organisation $organisation, array $navigation): array
    {
        if ($user->authTo("accounting.$organisation->id.view")) {
            $navigation['accounting'] = [
                'root'  => 'grp.org.accounting',
                'scope' => 'shops',
                'label' => __('Accounting'),
                'icon'  => ['fal', 'fa-abacus'],
                'route' => [
                    'name'       => 'grp.org.accounting.dashboard',
                    'parameters' => [$organisation->slug],
                ],


                'topMenu' => [
                    'subSections' => [
                        [
                            'label'   => null,
                            'tooltip' => __('Dashboard'),
                            'icon'    => ['fal', 'fa-tachometer-alt'],
                            'root'    => 'grp.org.accounting.dashboard',
                            'route' => [
                                'name'       => 'grp.org.accounting.dashboard',
                                'parameters' => [$organisation->slug],
                            ]
                        ],
                        /*
                        [
                            'label' => __('Providers'),
                            'icon'  => ['fal', 'fa-cash-register'],
                            'root'  => 'grp.org.accounting.org_payment_service_providers.',
                            'route' => [
                                'name'       => 'grp.org.accounting.org_payment_service_providers.index',
                                'parameters' => [$organisation->slug],

                            ]
                        ],
                        */
                        [
                            'label'   => null,
                            'tooltip' => __('Accounts'),
                            'icon'  => ['fal', 'fa-money-check-alt'],
                            'root'  => 'grp.org.accounting.payment-accounts.',
                            'route' => [
                                'name'       => 'grp.org.accounting.payment-accounts.index',
                                'parameters' => [$organisation->slug],

                            ]
                        ],
                        [
                            'label'   => null,
                            'tooltip' => __('Payments'),
                            'icon'  => ['fal', 'fa-coins'],
                            'root'  => 'grp.org.accounting.payments.',
                            'route' => [
                                'name'       => 'grp.org.accounting.payments.index',
                                'parameters' => [$organisation->slug],

                            ]
                        ],
                        [
                            'label'   => null,
                            'tooltip' => __('Invoices'),
                            'icon'  => ['fal', 'fa-file-invoice-dollar'],
                            'root'  => 'grp.org.accounting.invoices.',
                            'route' => [
                                'name'       => 'grp.org.accounting.invoices.index',
                                'parameters' => [$organisation->slug],

                            ]
                        ],
                        [
                            'label'   => null,
                            'tooltip' => __('Customers Balances'),
                            'icon'  => ['fal', 'fa-piggy-bank'],
                            'root'  => 'grp.org.accounting.balances.',
                            'route' => [
                                'name'       => 'grp.org.accounting.balances.index',
                                'parameters' => [$organisation->slug],

                            ]
                        ],
                        [
                            'label' => __('Bank'),
                            'icon'  => ['fal', 'fa-university'],
                            'root'  => 'grp.org.accounting.bank_incoming.',
                            'roots' => ['grp.org.accounting.bank_outgoing.'],
                            'route' => [
                                'name'       => 'grp.org.accounting.bank_incoming.index',
                                'parameters' => [$organisation->slug],
                            ],
                            'parts' => [
                                ['label' => __('In'), 'root' => 'grp.org.accounting.bank_incoming.', 'route' => ['name' => 'grp.org.accounting.bank_incoming.index', 'parameters' => [$organisation->slug]]],
                                ['label' => __('Out'), 'root' => 'grp.org.accounting.bank_outgoing.', 'route' => ['name' => 'grp.org.accounting.bank_outgoing.index', 'parameters' => [$organisation->slug]]],
                            ],
                        ],
                        [
                            'label' => __('Cash'),
                            'icon'  => ['fal', 'fa-coins'],
                            'root'  => 'grp.org.accounting.cash.',
                            'roots' => ['grp.org.accounting.cash_flow.'],
                            'route' => [
                                'name'       => 'grp.org.accounting.cash.index',
                                'parameters' => [$organisation->slug],
                            ]
                        ],
                        [
                            'label' => __('Payouts'),
                            'icon'  => ['fal', 'fa-hand-holding-box'],
                            'root'  => 'grp.org.accounting.payouts.',
                            'route' => [
                                'name'       => 'grp.org.accounting.payouts.index',
                                'parameters' => [$organisation->slug],
                            ]
                        ],
                        [
                            'label' => __('Receivables'),
                            'icon'  => ['fal', 'fa-hand-holding-usd'],
                            'root'  => 'grp.org.accounting.receivables.',
                            'route' => [
                                'name'       => 'grp.org.accounting.receivables.index',
                                'parameters' => [$organisation->slug],
                            ]
                        ],
                        [
                            'label' => __('Payables'),
                            'icon'  => ['fal', 'fa-file-invoice'],
                            'root'  => 'grp.org.accounting.payables.',
                            'route' => [
                                'name'       => 'grp.org.accounting.payables.index',
                                'parameters' => [$organisation->slug],
                            ]
                        ],
                        ...(Arr::get($organisation->settings, 'e_invoicing.countries') || Arr::get($organisation->settings, 'accounts_payable.gmail.email') || ReceivedEInvoice::where('organisation_id', $organisation->id)->exists() ? [[
                            'label' => __('E-invoices received'),
                            'icon'  => ['fal', 'fa-inbox-in'],
                            'root'  => 'grp.org.accounting.received_e_invoices.',
                            'route' => [
                                'name'       => 'grp.org.accounting.received_e_invoices.index',
                                'parameters' => [$organisation->slug],
                            ]
                        ], [
                            'label' => __('Running costs'),
                            'icon'  => ['fal', 'fa-receipt'],
                            'root'  => 'grp.org.accounting.running_costs.',
                            'route' => [
                                'name'       => 'grp.org.accounting.running_costs.index',
                                'parameters' => [$organisation->slug],
                            ]
                        ]] : []),
                        ...(IndexCustomersMissingPeppolId::appliesTo($organisation) ? [[
                            'label' => IndexCustomersMissingPeppolId::asksForNif($organisation) ? __('NIFs missing') : __('Peppol IDs missing'),
                            'icon'  => ['fal', 'fa-address-card'],
                            'root'  => 'grp.org.accounting.customers_missing_peppol_id.',
                            'route' => [
                                'name'       => 'grp.org.accounting.customers_missing_peppol_id.index',
                                'parameters' => [$organisation->slug],
                            ]
                        ]] : []),
                        ...(IndexExportsWithoutOurShipment::appliesTo($organisation) ? [[
                            'label'   => __('Export proofs'),
                            'tooltip' => __('Zero-rated exports the customer\'s own courier took, and their proof of export'),
                            'icon'    => ['fal', 'fa-passport'],
                            'root'  => 'grp.org.accounting.export_proof.',
                            'route' => [
                                'name'       => IndexExportsWithoutOurShipment::ACCOUNTING_ROUTE,
                                'parameters' => [$organisation->slug],
                            ]
                        ]] : []),
                        ...(ShowCompanyDetailsRequests::appliesTo($organisation) ? [[
                            'label' => __('Company details requests'),
                            'icon'  => ['fal', 'fa-envelope-open-text'],
                            'root'  => 'grp.org.accounting.company_details_requests.',
                            'route' => [
                                'name'       => 'grp.org.accounting.company_details_requests.index',
                                'parameters' => [$organisation->slug],
                            ]
                        ]] : []),
                        [
                            'label' => __('Profit and loss'),
                            'icon'  => ['fal', 'fa-balance-scale'],
                            'root'  => 'grp.org.accounting.profit_and_loss.',
                            'route' => [
                                'name'       => 'grp.org.accounting.profit_and_loss.index',
                                'parameters' => [$organisation->slug],
                            ]
                        ],

                    ],
                ]
            ];
        }

        return $navigation;
    }

    public function getHumanResourcesNavs(User $user, Organisation $organisation, array $navigation): array
    {
        if ($user->authTo("human-resources.$organisation->id.view")) {
            $navigation['hr'] = [
                'label'   => __('Human Resources'),
                'icon'    => ['fal', 'fa-user-hard-hat'],
                'root'    => 'grp.org.hr',
                'route'   => [
                    'name'       => 'grp.org.hr.dashboard',
                    'parameters' => [$organisation->slug],
                ],
                'topMenu' => [
                    'subSections' => [
                        [
                            'label'   => __('Dashboard'),
                            'tooltip' => __('Dashboard'),
                            'icon'    => ['fal', 'fa-chart-network'],
                            'root'    => 'grp.org.hr.dashboard',
                            'route'   => [
                                'name'       => 'grp.org.hr.dashboard',
                                'parameters' => [$organisation->slug],
                            ],
                        ],
                        [
                            'label'   => __('Employees'),
                            'tooltip' => __('Employees'),
                            'icon'    => ['fal', 'fa-users'],
                            'root'    => 'grp.org.hr.employees.',
                            'route'   => [
                                'name'       => 'grp.org.hr.employees.index',
                                'parameters' => [$organisation->slug],
                            ],
                        ],
                        [
                            'label'   => __('Timesheets'),
                            'tooltip' => __('Timesheets'),
                            'icon'    => ['fal', 'fa-stopwatch'],
                            'root'    => 'grp.org.hr.timesheets.',
                            'route'   => [
                                'name'       => 'grp.org.hr.timesheets.index',
                                'parameters' => [$organisation->slug],
                            ],
                        ],
                        [
                            'label'   => __('Clocking machines'),
                            'tooltip' => __('Clocking machines'),
                            'icon'    => ['fal', 'fa-chess-clock'],
                            'root'    => 'grp.org.hr.clocking_machines.',
                            'route'   => [
                                'name'       => 'grp.org.hr.clocking_machines.index',
                                'parameters' => [$organisation->slug],
                            ],
                        ],
                        [
                            'label'   => __('Working place'),
                            'tooltip' => __('Working place'),
                            'icon'    => ['fal', 'fa-building'],
                            'root'    => 'grp.org.hr.workplaces.',
                            'route'   => [
                                'name'       => 'grp.org.hr.workplaces.index',
                                'parameters' => [$organisation->slug],
                            ],
                        ],
                        [
                            'label'   => __('Responsibilities'),
                            'tooltip' => __('Responsibilities'),
                            'icon'    => ['fal', 'fa-sitemap'],
                            'root'    => 'grp.org.hr.job_positions.',
                            'route'   => [
                                'name'       => 'grp.org.hr.job_positions.index',
                                'parameters' => [$organisation->slug],
                            ],
                        ],
                        [
                            'label'   => __('Absence cover'),
                            'tooltip' => __('Who is sick or on leave and who covers them'),
                            'icon'    => ['fal', 'fa-user-friends'],
                            'root'    => 'grp.org.hr.covers.',
                            'route'   => [
                                'name'       => 'grp.org.hr.covers.index',
                                'parameters' => [$organisation->slug],
                            ],
                        ],
                        [
                            'label'   => __('Holidays'),
                            'tooltip' => __('Holidays'),
                            'icon'    => ['fal', 'fa-umbrella'],
                            'root'    => 'grp.org.hr.holidays.',
                            'roots'   => [
                                'grp.org.hr.calendars.',
                                'grp.org.hr.holiday_years.',
                                'grp.org.hr.restricted_periods.',
                            ],
                            'route'   => [
                                'name'       => 'grp.org.hr.holidays.index',
                                'parameters' => [$organisation->slug],
                            ],
                        ],
                        [
                            'label'   => __('Overtime'),
                            'tooltip' => __('Overtime'),
                            'icon'    => ['fal', 'fa-stopwatch'],
                            'root'    => 'grp.org.hr.overtime.',
                            'roots'   => [
                                'grp.org.hr.overtime_types.',
                                'grp.org.hr.overtime_requests.',
                            ],
                            'route'   => [
                                'name'       => 'grp.org.hr.overtime.index',
                                'parameters' => [$organisation->slug],
                            ],
                        ],
                        [
                            'label'   => __('Leave Requests'),
                            'tooltip' => __('Leave Requests'),
                            'icon'    => ['fas', 'fa-house-leave'],
                            'root'    => 'grp.org.hr.leaves.',
                            'roots'   => [
                                'grp.org.hr.leave_approvers.',
                                'grp.org.hr.leave_concurrency_rules.',
                            ],
                            'route'   => [
                                'name'       => 'grp.org.hr.leaves.index',
                                'parameters' => [$organisation->slug],
                            ],
                        ],
                        [
                            'label'   => __('Clocking adjustment'),
                            'tooltip' => __('Clocking adjustment'),
                            'icon'    => ['fal', 'fa-clock'],
                            'icon_layers' => [['fal', 'fa-clock'], ['fal', 'fa-pencil']],
                            'root'    => 'grp.org.hr.adjustments.',
                            'route'   => [
                                'name'       => 'grp.org.hr.adjustments.index',
                                'parameters' => [$organisation->slug],
                            ],
                        ],
                        [
                            'label'   => __('Analytics'),
                            'tooltip' => __('Analytics'),
                            'icon'    => ['fal', 'fa-chart-line'],
                            'root'    => 'grp.org.hr.analytics.',
                            'route'   => [
                                'name'       => 'grp.org.hr.analytics.index',
                                'parameters' => [$organisation->slug],
                            ],
                        ],
                        [
                            'label'   => __('Shift Schedules'),
                            'tooltip' => __('Shift Schedules'),
                            'icon'    => ['fal', 'fa-calendar-check'],
                            'root'    => 'grp.org.hr.shift_schedules.',
                            'route'   => [
                                'name'       => 'grp.org.hr.shift_schedules.index',
                                'parameters' => [$organisation->slug],
                            ],
                        ],
                        [
                            'label'   => __('Chat stats'),
                            'tooltip' => __('Chat stats'),
                            'icon'    => ['fal', 'fa-comments-alt'],
                            'root'    => 'grp.org.hr.staff_chat.',
                            'route'   => [
                                'name'       => 'grp.org.hr.staff_chat.index',
                                'parameters' => [$organisation->slug],
                            ],
                        ],
                        [
                            'label'   => __('Bulk emails'),
                            'tooltip' => __('Bulk emails'),
                            'icon'    => ['fal', 'fa-mail-bulk'],
                            'root'    => 'grp.org.hr.bulk_emails.',
                            'route'   => [
                                'name'       => 'grp.org.hr.bulk_emails.index',
                                'parameters' => [$organisation->slug],
                            ],
                        ],
                    ],
                ],
            ];
        } elseif (LeaveApprover::where('organisation_id', $organisation->id)->where('user_id', $user->permissionsHolder()->id)->where('is_active', true)->exists()) {
            $navigation['hr'] = [
                'label' => __('Leave Requests'),
                'icon'  => ['fal', 'fa-user-hard-hat'],
                'root'  => 'grp.org.hr.leaves.',
                'route' => [
                    'name'       => 'grp.org.hr.leaves.index',
                    'parameters' => [$organisation->slug],
                ],
            ];
        }

        return $navigation;
    }

    public function getReportsNavs(User $user, Organisation $organisation, array $navigation): array
    {
        if ($user->authTo('org-reports.'.$organisation->id)) {
            $navigation['reports'] = [
                'label' => __('Reports'),
                'icon'  => ['fal', 'fa-chart-line'],
                'root'  => 'grp.org.reports',

                'route' => [
                    'name'       => 'grp.org.reports.index',
                    'parameters' => [$organisation->slug],
                ],

                'topMenu' => [

                    'subSections' => [

                    ]
                ],
            ];
        }

        return $navigation;
    }

    public function getSettingsNavs(User $user, Organisation $organisation, array $navigation): array
    {
        if ($user->authTo('org-supervisor.'.$organisation->id)) {
            $navigation['setting'] = [
                "root"    => "grp.org.settings.",
                "icon"    => ["fal", "fa-sliders-h"],
                "label"   => __("Settings"),
                "route"   => [
                    "name"       => 'grp.org.settings.edit',
                    "parameters" => [$organisation->slug],
                ],
                "topMenu" => [
                    "subSections" => [

                    ],
                ],
            ];
        }

        return $navigation;
    }

    public function getLocationsNavs(User $user, Warehouse $warehouse, array $navigation)
    {
        if ($user->hasPermissionTo("locations.$warehouse->id.view")) {
            $navigation["warehouse"] = [
                "root"    => "grp.org.warehouses.show.infrastructure.",
                "label"   => __("Locations"),
                "icon"    => ["fal", "fa-inventory"],
                "route"   => [
                    "name"       => "grp.org.warehouses.show.infrastructure.dashboard",
                    "parameters" => [$warehouse->organisation->slug, $warehouse->slug],
                ],
                "topMenu" => [
                    "subSections" => [
                        [
                            "root"    => "grp.org.warehouses.show.infrastructure.dashboard",
                            "tooltip" => __("warehouses"),
                            "icon"    => ["fal", "fa-warehouse-alt"],
                            "route"   => [
                                "name"       => "grp.org.warehouses.show.infrastructure.dashboard",
                                "parameters" => [$warehouse->organisation->slug, $warehouse->slug],
                            ],
                            "label"   => null,
                        ],
                        [
                            "root"    => "grp.org.warehouses.show.infrastructure.warehouse_areas.",
                            "label"   => __("Areas"),
                            "tooltip" => __("Warehouse Areas"),
                            "icon"    => ["fal", "fa-map-signs"],
                            "route"   => [
                                "name"       =>
                                    "grp.org.warehouses.show.infrastructure.warehouse_areas.index",
                                "parameters" => [$warehouse->organisation->slug, $warehouse->slug],
                            ],
                        ],
                        [
                            "root"  => "grp.org.warehouses.show.infrastructure.locations.",
                            "label" => __("Locations"),
                            "icon"  => ["fal", "fa-inventory"],
                            "route" => [
                                "name"       => "grp.org.warehouses.show.infrastructure.locations.index",
                                "parameters" => [$warehouse->organisation->slug, $warehouse->slug],
                            ],
                        ],
                    ],
                ],
            ];
        }

        return $navigation;
    }

}
