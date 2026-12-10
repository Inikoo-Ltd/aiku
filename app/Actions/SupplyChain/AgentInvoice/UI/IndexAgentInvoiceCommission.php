<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-10 10:06
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Actions\SupplyChain\AgentInvoice\UI;

use App\Actions\OrgAction;
use App\Actions\Procurement\WithAgentOrganisation;
use App\Actions\SupplyChain\AgentInvoice\UpdateAgentInvoiceCharges;
use App\Actions\SupplyChain\AgentPayment\UI\ShowAgentAccountingDashboard;
use App\Actions\Traits\Authorisations\WithProcurementAuthorisation;
use App\Models\SupplyChain\Agent;
use App\Models\SupplyChain\AgentInvoice;
use App\Models\SysAdmin\Organisation;
use Carbon\CarbonImmutable;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

/**
 * The commission the agent charged on its container invoices dated in one month or a range of months: each invoice's
 * commission charges against its goods, with totals per currency.
 */
class IndexAgentInvoiceCommission extends OrgAction
{
    use WithAgentOrganisation;
    use WithProcurementAuthorisation;

    /**
     * @return array{from: string, to: string, invoices: array<int, array<string, mixed>>, totals: array<int, array{currency_code: string, invoices: int, goods_amount: float, commission_amount: float, percentage: float|null}>}
     */
    public function handle(Agent $agent, CarbonImmutable $fromMonth, CarbonImmutable $toMonth): array
    {
        $invoices = AgentInvoice::query()
            ->where('agent_id', $agent->id)
            ->whereBetween('date', [$fromMonth->startOfMonth()->toDateString(), $toMonth->endOfMonth()->toDateString()])
            ->with(['currency:id,code', 'organisation:id,name', 'stockDelivery:id,slug,reference'])
            ->orderBy('date')
            ->orderBy('id')
            ->get()
            ->map(function (AgentInvoice $invoice) {
                $commissionCharges = collect($invoice->charges ?? [])
                    ->filter(fn (array $charge) => UpdateAgentInvoiceCharges::isCommissionCharge((string) ($charge['description'] ?? '')))
                    ->values();
                $commission = round((float) $commissionCharges->sum('amount'), 2);
                $goods      = (float) $invoice->goods_amount;

                return [
                    'id'                => $invoice->id,
                    'reference'         => $invoice->reference,
                    'date'              => $invoice->date->toDateString(),
                    'organisation'      => $invoice->organisation?->name,
                    'currency_code'     => $invoice->currency->code,
                    'goods_amount'      => round($goods, 2),
                    'commission_amount' => $commission,
                    'percentage'        => $goods > 0 ? round($commission / $goods * 100, 2) : null,
                    'charges'           => $commissionCharges->map(fn (array $charge) => [
                        'description' => $charge['description'],
                        'amount'      => round((float) $charge['amount'], 2),
                    ])->all(),
                    'pdf_route'         => [
                        'name'       => 'grp.org.agent.agent_invoices.pdf',
                        'parameters' => [$this->organisation->slug, $invoice->id],
                    ],
                    'container'         => [
                        'reference' => $invoice->stockDelivery->reference,
                        'route'     => [
                            'name'       => 'grp.org.procurement.stock_deliveries.show',
                            'parameters' => [$this->organisation->slug, $invoice->stockDelivery->slug],
                        ],
                    ],
                ];
            });

        $totals = $invoices
            ->groupBy('currency_code')
            ->map(function ($rows, string $currencyCode) {
                $goods      = round((float) $rows->sum('goods_amount'), 2);
                $commission = round((float) $rows->sum('commission_amount'), 2);

                return [
                    'currency_code'     => $currencyCode,
                    'invoices'          => $rows->count(),
                    'goods_amount'      => $goods,
                    'commission_amount' => $commission,
                    'percentage'        => $goods > 0 ? round($commission / $goods * 100, 2) : null,
                ];
            })
            ->values()
            ->all();

        return [
            'from'     => $fromMonth->format('Y-m'),
            'to'       => $toMonth->format('Y-m'),
            'invoices' => $invoices->all(),
            'totals'   => $totals,
        ];
    }

    public function asController(Organisation $organisation, ActionRequest $request): array
    {
        $this->initialisation($organisation, $request);
        $agent = $this->getOrganisationAgent($organisation);
        abort_unless($agent, 404);

        $fromMonth = $this->parseMonth($request->string('from')->value()) ?? CarbonImmutable::now()->startOfMonth();
        $toMonth   = $this->parseMonth($request->string('to')->value()) ?? $fromMonth;

        if ($toMonth->lessThan($fromMonth)) {
            [$fromMonth, $toMonth] = [$toMonth, $fromMonth];
        }

        return $this->handle($agent, $fromMonth, $toMonth);
    }

    private function parseMonth(string $value): ?CarbonImmutable
    {
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value)) {
            return null;
        }

        return CarbonImmutable::createFromFormat('!Y-m', $value)->startOfMonth();
    }

    public function htmlResponse(array $commission, ActionRequest $request): Response
    {
        return Inertia::render(
            'Org/Procurement/AgentInvoiceCommission',
            [
                'title'       => __('Invoice commission'),
                'breadcrumbs' => array_merge(
                    ShowAgentAccountingDashboard::make()->getBreadcrumbs($request->route()->originalParameters()),
                    [
                        [
                            'type'   => 'simple',
                            'simple' => [
                                'label' => __('Invoice commission'),
                                'route' => [
                                    'name'       => 'grp.org.agent.accounting.invoice_commission.index',
                                    'parameters' => [$this->organisation->slug],
                                ],
                            ],
                        ],
                    ]
                ),
                'pageHead'    => [
                    'icon'  => [
                        'title' => __('Invoice commission'),
                        'icon'  => 'fal fa-file-invoice-dollar',
                    ],
                    'title' => __('Invoice commission'),
                ],
                'from'        => $commission['from'],
                'to'          => $commission['to'],
                'invoices'    => $commission['invoices'],
                'totals'      => $commission['totals'],
            ]
        );
    }
}
