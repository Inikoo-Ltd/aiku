<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 05 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\SupplyChain\AgentInvoice\UI;

use App\Actions\OrgAction;
use App\Actions\Procurement\WithAgentOrganisation;
use App\Actions\SupplyChain\AgentMonthlyInvoice\CalculateAgentCommission;
use App\Actions\SupplyChain\AgentMonthlyInvoice\MarkAgentMonthlyInvoicePaid;
use App\Actions\SupplyChain\AgentPayment\UI\ShowAgentAccountingDashboard;
use App\Actions\Traits\Authorisations\WithProcurementAuthorisation;
use App\Enums\SupplyChain\AgentMonthlyInvoice\AgentMonthlyInvoiceTypeEnum;
use App\InertiaTable\InertiaTable;
use App\Models\Procurement\OrgAgent;
use App\Models\SupplyChain\Agent;
use App\Models\SupplyChain\AgentMonthlyInvoice;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use App\Services\QueryBuilder;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Spatie\QueryBuilder\AllowedFilter;

/**
 * Every commission and retainer invoice of an agent billed monthly, newest first, with chips by type, to open the PDF
 * and mark paid. What the latest ones add up to is on the accounting dashboard.
 */
class ShowAgentCommissionInvoice extends OrgAction
{
    use WithAgentOrganisation;
    use WithProcurementAuthorisation;

    private Agent $agent;

    public function asController(Organisation $organisation, ActionRequest $request): LengthAwarePaginator
    {
        $this->initialisation($organisation, $request);
        $agent = $this->getOrganisationAgent($organisation);
        abort_unless($agent?->issuesMonthlyInvoices() || $agent?->monthlyInvoices()->exists(), 404);
        $this->agent = $agent;

        return $this->handle($agent, $request->user());
    }

    /**
     * The invoices of the agent, or only those to one client organisation when shown on its agent page.
     */
    public function handle(Agent $agent, User $user, ?OrgAgent $client = null, ?string $prefix = null): LengthAwarePaginator
    {
        $query = QueryBuilder::for(AgentMonthlyInvoice::class)
            ->where('agent_monthly_invoices.agent_id', $agent->id)
            ->when($client, fn ($query) => $query->where('agent_monthly_invoices.organisation_id', $client->organisation_id));
        $query->whereElementGroup(
            key: 'type',
            allowedElements: array_keys(AgentMonthlyInvoiceTypeEnum::labels()),
            engine: fn ($query, $elements) => $query->whereIn('agent_monthly_invoices.type', $elements),
            prefix: $prefix,
        );
        $inAgent = $user->authTo("procurement.{$agent->organisation_id}.view");
        $pdfUrl  = fn (AgentMonthlyInvoice $invoice) => $inAgent || !$client
            ? route('grp.org.agent.accounting.monthly_invoices.pdf', [$agent->organisation->slug, $invoice->id])
            : route('grp.org.procurement.org_agents.show.monthly_invoices.pdf', [$client->organisation->slug, $client->slug, $invoice->id]);

        return $query
            ->with(['organisation:id,code', 'currency:id,code', 'paymentMedia:id,ulid', 'agent:id,organisation_id'])
            ->defaultSort('-month')
            ->allowedSorts(['month', 'amount', 'paid_at'])
            ->allowedFilters([AllowedFilter::callback('global', fn ($query, $value) => $query->whereAnyWordStartWith('agent_monthly_invoices.reference', $value))])
            ->orderBy('agent_monthly_invoices.type')
            ->withPaginator($prefix, tableName: request()->route()?->getName())
            ->withQueryString()
            ->through(fn (AgentMonthlyInvoice $invoice) => [
                'id'                => $invoice->id,
                'reference'         => $invoice->reference,
                'type'              => AgentMonthlyInvoiceTypeEnum::labels()[$invoice->type->value],
                'month'             => $invoice->month->toDateString(),
                'organisation_code' => $invoice->organisation->code,
                'amount'            => (float) $invoice->amount,
                'currency_code'     => $invoice->currency->code,
                'notified_at'       => $invoice->data['notified_at'] ?? null,
                'notified'          => implode(', ', $invoice->data['notified'] ?? []),
                'paid_at'           => $invoice->paid_at?->toDateString(),
                'proof_url'         => $invoice->paymentMedia ? route('grp.media.download', ['media' => $invoice->paymentMedia->ulid, 'inline' => true]) : null,
                'pdf_url'           => $pdfUrl($invoice),
                'pay_url'           => MarkAgentMonthlyInvoicePaid::canPay($invoice, $user) ? route('grp.models.agent_monthly_invoice.paid', $invoice->id) : null,
            ]);
    }

    public function tableStructure(?string $prefix = null): Closure
    {
        return function (InertiaTable $table) use ($prefix) {
            if ($prefix) {
                $table->name($prefix)->pageName($prefix.'Page');
            }
            $table->elementGroup(key: 'type', label: __('Type'), elements: collect(AgentMonthlyInvoiceTypeEnum::labels())->map(fn (string $label) => [$label, null])->all())
                ->withGlobalSearch()
                ->withEmptyState(['title' => __('No commission or retainer invoices yet'), 'description' => __('They are issued automatically on the invoice day set in agent settings')])
                ->column(key: 'reference', label: __('Invoice'), canBeHidden: false)
                ->column(key: 'type', label: __('Type'), canBeHidden: false)
                ->column(key: 'month', label: __('Month'), canBeHidden: false, sortable: true)
                ->column(key: 'organisation_code', label: __('To'), canBeHidden: false)
                ->column(key: 'amount', label: __('Amount'), canBeHidden: false, sortable: true, align: 'right')
                ->column(key: 'notified', label: __('Sent to'), canBeHidden: false)
                ->column(key: 'paid_at', label: __('Paid'), canBeHidden: false, sortable: true)
                ->column(key: 'actions', label: '', canBeHidden: false, align: 'right')
                ->defaultSort('-month');
        };
    }

    public function htmlResponse(LengthAwarePaginator $invoices, ActionRequest $request): Response
    {
        $title = __('Commission & retainer');

        return Inertia::render(
            'Org/Procurement/AgentCommission',
            [
                'title'       => $title,
                'breadcrumbs' => array_merge(
                    ShowAgentAccountingDashboard::make()->getBreadcrumbs($request->route()->originalParameters()),
                    [
                        [
                            'type'   => 'simple',
                            'simple' => [
                                'label' => $title,
                                'route' => [
                                    'name'       => 'grp.org.agent.accounting.commission.index',
                                    'parameters' => [$this->organisation->slug],
                                ],
                            ],
                        ],
                    ]
                ),
                'pageHead'    => [
                    'icon'  => ['title' => $title, 'icon' => 'fal fa-percent'],
                    'title' => $title,
                ],
                'data'        => $invoices,
                'commission_now' => $this->commissionNow($this->agent, $request),
            ]
        )->table($this->tableStructure());
    }

    /**
     * The commission of the orders dispatched so far that no invoice charged yet, which the agent can invoice now
     * instead of waiting for its invoice day.
     *
     * @return array{amount: float|null, currency_code: string|null, store_route: array{name: string, parameters: array<int, int>}|null}|null
     */
    private function commissionNow(Agent $agent, ActionRequest $request): ?array
    {
        if (!$agent->chargesAgentFeeMonthly()) {
            return null;
        }
        $data = CalculateAgentCommission::invoiceData($agent, CarbonImmutable::now(), null, CarbonImmutable::now());

        return [
            'amount'        => $data['converted']['commission'] ?? null,
            'currency_code' => $data['currency_code'],
            'store_route'   => $request->user()->authTo("procurement.{$agent->organisation_id}.edit") ? ['name' => 'grp.models.agent.commission_invoice.store', 'parameters' => [$agent->id]] : null,
        ];
    }
}
