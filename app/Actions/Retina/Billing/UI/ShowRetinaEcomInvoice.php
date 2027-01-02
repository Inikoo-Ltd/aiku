<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 28 Aug 2025 14:56:22 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Retina\Billing\UI;

use App\Actions\Accounting\InvoiceTransaction\UI\IndexInvoiceTransactions;
use App\Actions\Retina\Accounting\Payment\UI\IndexRetinaPayments;
use App\Actions\RetinaAction;
use App\Enums\UI\Accounting\RetinaEcomInvoiceTabsEnum;
use App\Http\Resources\Accounting\InvoiceResource;
use App\Http\Resources\Accounting\ItemizedInvoiceTransactionsResource;
use App\Http\Resources\Accounting\PaymentsResource;
use App\Models\Accounting\Invoice;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowRetinaEcomInvoice extends RetinaAction
{
    public function handle(Invoice $invoice): Invoice
    {
        return $invoice;
    }

    public function authorize(ActionRequest $request): bool
    {
        $invoice = $request->route()->parameter('invoice');

        return $this->customer->id == $invoice->customer_id && !$invoice->in_process;
    }

    public function asController(Invoice $invoice, ActionRequest $request): Invoice
    {
        $this->initialisation($request)->withTab(RetinaEcomInvoiceTabsEnum::values());

        return $this->handle($invoice);
    }

    public function htmlResponse(Invoice $invoice, ActionRequest $request): Response
    {
        $toPayAmount = round($invoice->total_amount - $invoice->payment_amount, 2);

        return Inertia::render(
            'Billing/RetinaInvoice',
            [
                'title'       => __('Invoice'),
                'breadcrumbs' => $this->getBreadcrumbs(
                    $invoice,
                    $request->route()->getName(),
                    $request->route()->originalParameters()
                ),
                'navigation'  => [
                    'previous' => $this->getPrevious($invoice, $request),
                    'next'     => $this->getNext($invoice, $request),
                ],
                'pageHead'    => [
                    'model' => __('invoice'),
                    'title' => $invoice->reference,
                    'icon'  => [
                        'icon'  => ['fal', 'fa-file-invoice-dollar'],
                        'title' => $invoice->reference
                    ]
                ],
                'tabs'        => [
                    'current'    => $this->tab,
                    'navigation' => RetinaEcomInvoiceTabsEnum::navigation()
                ],

                'order_summary' => [
                    [
                        [
                            'label'       => __('Physical Goods'),
                            'price_total' => $invoice->goods_amount
                        ],
                    ],
                    [
                        [
                            'label'       => __('Charges'),
                            'price_total' => $invoice->charges_amount
                        ],
                        [
                            'label'       => __('Shipping'),
                            'price_total' => $invoice->shipping_amount
                        ],
                        ...((float)$invoice->amount_off != 0 ? [
                            [
                                'label'       => __('Amount off'),
                                'price_total' => -$invoice->amount_off
                            ]
                        ] : []),
                        [
                            'label'       => __('Insurance'),
                            'price_total' => $invoice->insurance_amount
                        ],
                        [
                            'label'       => __('Tax'),
                            'information' => '(vat)',
                            'price_total' => $invoice->tax_amount
                        ],

                    ],
                    [
                        [
                            'label'       => __('Total'),
                            'price_total' => $invoice->total_amount
                        ],
                    ],
                ],

                'exportPdfRoute' => [
                    'name'       => 'retina.ecom.invoices.pdf',
                    'parameters' => [
                        'invoice' => $invoice->slug
                    ]
                ],

                'box_stats' => [
                    'customer'    => [
                        'slug'         => $invoice->customer->slug,
                        'reference'    => $invoice->customer->reference,
                        'contact_name' => $invoice->customer->contact_name,
                        'company_name' => $invoice->customer->company_name,
                        'location'     => $invoice->customer->location,
                        'phone'        => $invoice->customer->phone,
                    ],
                    'information' => [
                        'routes'      => [
                        ],
                        'paid_amount' => $invoice->payment_amount,
                        'pay_amount'  => $toPayAmount
                    ]
                ],

                'invoice' => InvoiceResource::make($invoice),

                RetinaEcomInvoiceTabsEnum::INVOICE_TRANSACTIONS->value => $this->tab == RetinaEcomInvoiceTabsEnum::INVOICE_TRANSACTIONS->value
                    ?
                    fn () => tap(
                        ItemizedInvoiceTransactionsResource::collection(IndexInvoiceTransactions::run($invoice, RetinaEcomInvoiceTabsEnum::INVOICE_TRANSACTIONS->value)),
                        function ($resource) {
                            $resource->collection->map(fn (ItemizedInvoiceTransactionsResource $item) => $item->additional([
                                'isRetina' => true
                            ]));
                        }
                    )
                    : Inertia::optional(
                        fn () => tap(
                            ItemizedInvoiceTransactionsResource::collection(IndexInvoiceTransactions::run($invoice, RetinaEcomInvoiceTabsEnum::INVOICE_TRANSACTIONS->value)),
                            function ($resource) {
                                $resource->collection->map(fn (ItemizedInvoiceTransactionsResource $item) => $item->additional([
                                    'isRetina' => true
                                ]));
                            }
                        )
                    ),

                RetinaEcomInvoiceTabsEnum::PAYMENTS->value => $this->tab == RetinaEcomInvoiceTabsEnum::PAYMENTS->value ?
                    fn () => PaymentsResource::collection(IndexRetinaPayments::run($invoice))
                    : Inertia::optional(fn () => PaymentsResource::collection(IndexRetinaPayments::run($invoice))),


            ]
        )->table(IndexRetinaPayments::make()->tableStructure($invoice, [], RetinaEcomInvoiceTabsEnum::PAYMENTS->value))
            ->table(IndexInvoiceTransactions::make()->tableStructure(RetinaEcomInvoiceTabsEnum::INVOICE_TRANSACTIONS->value));
    }


    public function getBreadcrumbs(Invoice $invoice, string $routeName, array $routeParameters, string $suffix = ''): array
    {
        $headCrumb = function (Invoice $invoice, array $routeParameters, string $suffix) {
            return [
                [

                    'type'           => 'modelWithIndex',
                    'modelWithIndex' => [
                        'index' => [
                            'route' => $routeParameters['index'],
                            'label' => __('Invoices')
                        ],
                        'model' => [
                            'route' => $routeParameters['model'],
                            'label' => $invoice->reference,
                        ],

                    ],
                    'suffix'         => $suffix

                ],
            ];
        };


        return match ($routeName) {
            'retina.ecom.invoices.show' =>
            array_merge(
                IndexRetinaEcomInvoices::make()->getBreadcrumbs(),
                $headCrumb(
                    $invoice,
                    [
                        'index' => [
                            'name'       => 'retina.ecom.invoices.index',
                            'parameters' => $routeParameters
                        ],
                        'model' => [
                            'name'       => 'retina.ecom.invoices.show',
                            'parameters' => $routeParameters
                        ]
                    ],
                    $suffix
                ),
            ),
            default => []
        };
    }


    public function getPrevious(Invoice $invoice, ActionRequest $request): ?array
    {
        $previous = Invoice::where('reference', '<', $invoice->reference)
            ->where('invoices.customer_id', $invoice->customer_id)
            ->where('invoices.in_process', false)
            ->orderBy('reference', 'desc')->first();

        return $this->getNavigation($previous, $request->route()->getName());
    }

    public function getNext(Invoice $invoice, ActionRequest $request): ?array
    {
        $next = Invoice::where('reference', '>', $invoice->reference)
            ->where('invoices.customer_id', $invoice->customer_id)
            ->where('invoices.in_process', false)
            ->orderBy('reference')->first();

        return $this->getNavigation($next, $request->route()->getName());
    }

    private function getNavigation(?Invoice $invoice, string $routeName): ?array
    {
        if (!$invoice) {
            return null;
        }

        return match ($routeName) {
            'retina.ecom.invoices.show' => [
                'label' => $invoice->reference,
                'route' => [
                    'name'       => $routeName,
                    'parameters' => [
                        'invoice' => $invoice->slug
                    ]

                ]
            ],
        };
    }
}
