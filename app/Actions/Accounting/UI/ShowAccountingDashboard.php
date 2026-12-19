<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 07 May 2025 12:26:31 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Accounting\UI;

use App\Actions\Accounting\BankBalance\UI\ShowCashFlow;
use App\Actions\Accounting\Invoice\UI\GetInvoiceCountriesPeriods;
use App\Actions\Accounting\ProfitAndLoss\UI\ShowProfitAndLoss;
use App\Actions\Accounting\Payment\UI\GetPaymentMethodsPeriods;
use App\Actions\Procurement\GetUncostedStockDeliveriesCard;
use App\Actions\Catalogue\Shop\UI\ShowShop;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithAccountingAuthorisation;
use App\Actions\UI\Dashboards\ShowGroupDashboard;
use App\Models\SysAdmin\Organisation;
use App\Enums\DateIntervals\DateIntervalEnum;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowAccountingDashboard extends OrgAction
{
    use WithAccountingAuthorisation;

    public function asController(Organisation $organisation, ActionRequest $request): Organisation
    {
        $this->initialisation($organisation, $request);

        return $organisation;
    }


    public function htmlResponse(Organisation $organisation, ActionRequest $request): Response
    {
        $userSettings = $request->user()->settings;
        if (!in_array(DateIntervalEnum::tryFrom((string) Arr::get($userSettings, 'selected_interval')), GetPaymentMethodsPeriods::PERIODS)) {
            $userSettings['selected_interval'] = DateIntervalEnum::ONE_MONTH->value;
        }
        $parameters = $request->route()->originalParameters();

        return Inertia::render(
            'Org/Accounting/AccountingDashboard',
            [
                'breadcrumbs' => $this->getBreadcrumbs(
                    $request->route()->getName(),
                    $request->route()->originalParameters()
                ),
                'title'       => __('Accounting'),
                'pageHead'    => [
                    'icon'      => [
                        'icon'  => ['fal', 'fa-abacus'],
                        'title' => __('Accounting')
                    ],
                    'iconRight' => [
                        'icon'  => ['fal', 'fa-chart-network'],
                        'title' => __('Accounting')
                    ],
                    'title'     => __('Accounting'),
                ],


                'payment_methods' => fn () => [
                    'periods' => GetPaymentMethodsPeriods::run($organisation),
                    'route'   => [
                        'name'       => 'grp.org.accounting.payments.methods.index',
                        'parameters' => ['organisation' => $organisation->slug],
                    ],
                ],
                'invoice_countries' => fn () => [
                    'periods' => GetInvoiceCountriesPeriods::run($organisation),
                    'route'   => [
                        'name'       => 'grp.org.accounting.invoices_by_country.index',
                        'parameters' => ['organisation' => $organisation->slug],
                    ],
                ],
                'uncostedStockDeliveries' => fn () => GetUncostedStockDeliveriesCard::run($organisation),
                'currency'                => $organisation->currency->code,
                'routes'                  => collect([
                    'cash'          => 'grp.org.accounting.cash.index',
                    'cash_flow'     => 'grp.org.accounting.cash_flow.index',
                    'bank_incoming' => 'grp.org.accounting.bank_incoming.index',
                    'bank_outgoing' => 'grp.org.accounting.bank_outgoing.index',
                    'needs_in'      => 'grp.org.accounting.bank_incoming.needs_person',
                    'needs_out'     => $request->user()->canSeeItemisedBankOutgoing($organisation) ? 'grp.org.accounting.bank_outgoing.needs_person' : 'grp.org.accounting.bank_outgoing.index',
                    'payouts'       => 'grp.org.accounting.payouts.index',
                    'receivables'   => 'grp.org.accounting.receivables.index',
                    'payables'      => 'grp.org.accounting.payables.index',
                    'profit_and_loss' => 'grp.org.accounting.profit_and_loss.index',
                    'balances'      => 'grp.org.accounting.balances.index',
                ])->map(fn (string $name) => ['name' => $name, 'parameters' => ['organisation' => $organisation->slug]])->all(),
                'financials'              => Inertia::defer(fn () => ShowFinancialsDashboard::make()->handle($organisation, collect([$organisation]), $request->user()), 'financials'),
                'cashFlow'                => Inertia::defer(fn () => ShowCashFlow::make()->handle($organisation), 'cash_flow'),
                'profitAndLoss'           => Inertia::defer(fn () => ShowProfitAndLoss::make()->handle($organisation, collect([$organisation])), 'profit_and_loss'),
                'intervals' => ['value' => $userSettings['selected_interval']],
                'settings'  => [],
                'flatTreeMaps' => [
                    [

                        [
                            'name'         => __('Accounts'),
                            'icon'         => ['fal', 'fa-money-check-alt'],
                            'route'        => [
                                'name'       => 'grp.org.accounting.payment-accounts.index',
                                'parameters' => $parameters
                            ],
                            'index'        => [
                                'number' => $organisation->accountingStats->number_payment_accounts
                            ],
                            'rightSubLink' => [
                                'tooltip'    => __('Payment methods'),
                                'icon'       => ['fal', 'fa-cash-register'],
                                'labelStyle' => 'bordered',
                                'route'      => [
                                    'name'       => 'grp.org.accounting.org_payment_service_providers.index',
                                    'parameters' => $parameters
                                ],

                            ]

                        ],
                        [
                            'name'  => __('Payments'),
                            'icon'  => ['fal', 'fa-coins'],
                            'route' => [
                                'name'       => 'grp.org.accounting.payments.index',
                                'parameters' => $parameters
                            ],
                            'index' => [
                                'number' => $organisation->accountingStats->number_payments
                            ]


                        ],


                    ],
                    [
                        [
                            'name'         => __('Invoices categories'),
                            'tooltip'    => __('Invoice categories'),
                            'route'      => [
                                'name'       => 'grp.org.accounting.invoice-categories.index',
                                'parameters' => $parameters
                            ],
                            'index'        => [
                                'number' => $organisation->accountingStats->number_invoice_categories
                            ],

                        ],
                        [
                            'name'         => __('Invoices'),
                            'icon'         => ['fal', 'fa-file-invoice-dollar'],
                            'route'        => [
                                'name'       => 'grp.org.accounting.invoices.index',
                                'parameters' => $parameters
                            ],
                            'index'        => [
                                'number' => $organisation->orderingStats->number_invoices
                            ],
                        ],
                    ],
                    [
                        [
                            'name'  => __('Credit Transactions'),
                            'icon'  => ['fal', 'fa-piggy-bank'],
                            'route' => [
                                'name'       => 'grp.org.accounting.credit_transactions.index',
                                'parameters' => $parameters
                            ],
                            'index' => [
                                'number' => $organisation->accountingStats->number_credit_transactions
                            ]


                        ],
                        [
                            'name'  => __('Bank fees'),
                            'icon'  => ['fal', 'fa-percent'],
                            'route' => [
                                'name'       => 'grp.org.accounting.bank_fees.index',
                                'parameters' => $parameters
                            ],
                        ],
                    ]
                ]

            ]
        );
    }

    public function getBreadcrumbs(string $routeName, array $routeParameters): array
    {
        return match ($routeName) {
            'grp.org.accounting.shops.show.dashboard' =>
            array_merge(
                ShowShop::make()->getBreadcrumbs($routeParameters),
                [
                    [
                        'type'   => 'simple',
                        'simple' => [
                            'route' => [
                                'name'       => 'grp.org.accounting.shops.show.dashboard',
                                'parameters' => $routeParameters
                            ],
                            'label' => __('Accounting'),
                        ]
                    ]
                ]
            ),
            default =>
            array_merge(
                ShowGroupDashboard::make()->getBreadcrumbs(),
                [
                    [
                        'type'   => 'simple',
                        'simple' => [
                            'route' => [
                                'name'       => 'grp.org.accounting.dashboard',
                                'parameters' => $routeParameters
                            ],
                            'label' => __('Accounting'),
                        ]
                    ]
                ]
            )
        };
    }
}
