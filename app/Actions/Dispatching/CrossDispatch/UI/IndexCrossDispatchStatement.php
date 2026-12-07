<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\CrossDispatch\UI;

use App\Actions\Dispatching\CrossDispatch\GetCrossDispatchSettlement;
use App\Actions\Dispatching\CrossDispatch\IssueCrossDispatchInvoice;
use App\Actions\OrgAction;
use App\Http\Resources\Dispatching\CrossDispatchStatementResource;
use App\InertiaTable\InertiaTable;
use App\Models\Accounting\Invoice;
use App\Models\Dispatching\CrossDispatchCharge;
use App\Models\Dispatching\CrossDispatchCredit;
use App\Models\Procurement\OrgPartner;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class IndexCrossDispatchStatement extends OrgAction
{
    private OrgPartner $orgPartner;

    public static function canBeViewedBy(User $user, Organisation $organisation): bool
    {
        return $user->authTo(["accounting.$organisation->id.view", 'org-admin.'.$organisation->id, 'organisations.edit']);
    }

    public function authorize(ActionRequest $request): bool
    {
        return in_array($this->organisation->id, [$this->orgPartner->organisation_id, $this->orgPartner->partner_id], true)
            && self::canBeViewedBy($request->user(), $this->organisation);
    }

    /**
     * INI-487. Every note the dispatching company shipped for the ordering company, newest first, with what it was
     * charged, what came back and the invoice that billed it.
     */
    public function handle(OrgPartner $orgPartner, ?string $prefix = null): LengthAwarePaginator
    {
        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        $query = CrossDispatchCharge::query()
            ->where('cross_dispatch_charges.organisation_id', $orgPartner->partner_id)
            ->where('cross_dispatch_charges.ordering_organisation_id', $orgPartner->organisation_id)
            ->leftJoin('orders', 'orders.id', 'cross_dispatch_charges.order_id')
            ->leftJoin('delivery_notes', 'delivery_notes.id', 'cross_dispatch_charges.delivery_note_id')
            ->leftJoin('invoices', 'invoices.id', 'cross_dispatch_charges.invoice_id')
            ->select([
                'cross_dispatch_charges.*',
                'orders.reference as order_reference',
                'orders.slug as order_slug',
                'delivery_notes.reference as delivery_note_reference',
                'invoices.reference as invoice_reference',
                'invoices.slug as invoice_slug',
                'invoices.pay_status as invoice_pay_status',
                DB::raw('(SELECT COALESCE(SUM(goods_amount), 0) FROM cross_dispatch_credits WHERE cross_dispatch_credits.cross_dispatch_charge_id = cross_dispatch_charges.id) as credited_amount'),
            ]);

        return QueryBuilder::for($query)
            ->defaultSort('-dispatched_at')
            ->allowedSorts(['dispatched_at', 'goods_amount', 'order_reference'])
            ->allowedFilters([$this->globalSearch()])
            ->withPaginator($prefix, tableName: request()->route()->getName())
            ->withQueryString();
    }

    private function globalSearch(): \Spatie\QueryBuilder\AllowedFilter
    {
        return \Spatie\QueryBuilder\AllowedFilter::callback('global', function ($query, $value) {
            $query->where(fn ($query) => $query->whereStartWith('orders.reference', $value)->orWhereStartWith('delivery_notes.reference', $value));
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(OrgPartner $orgPartner): array
    {
        $charges = CrossDispatchCharge::where('organisation_id', $orgPartner->partner_id)->where('ordering_organisation_id', $orgPartner->organisation_id);
        $open    = (clone $charges)->where('state', 'open');
        $credits = CrossDispatchCredit::where('organisation_id', $orgPartner->partner_id)->where('ordering_organisation_id', $orgPartner->organisation_id)
            ->whereHas('charge', fn ($query) => $query->where('state', 'open'));

        $invoiceIds = (clone $charges)->whereNotNull('invoice_id')->distinct()->pluck('invoice_id');
        $invoices   = Invoice::whereIn('id', $invoiceIds)->get(['id', 'total_amount', 'payment_amount']);

        $settlement = GetCrossDispatchSettlement::make()->handle($orgPartner);
        $issuer     = request()->user() && $this->organisation->id === $orgPartner->partner_id && IssueCrossDispatchInvoice::canBeIssuedBy(request()->user(), $this->organisation);

        return [
            'currency_code'     => $orgPartner->partner->currency->code,
            'notes_shipped'     => (clone $open)->count(),
            'charged'           => round((float) (clone $open)->whereNotNull('costed_at')->sum(DB::raw('COALESCE(goods_amount, 0) + COALESCE(dispatch_fee, 0) + COALESCE(shipping_amount, 0)')), 2),
            'credited'          => round((float) $credits->sum('goods_amount'), 2),
            'invoiced'          => round((float) $invoices->sum('total_amount'), 2),
            'paid'              => round((float) $invoices->sum('payment_amount'), 2),
            'ready'             => [
                'until'            => $settlement['until']->copy()->setTimezone($orgPartner->partner->timezone?->name ?? 'UTC')->subSecond()->toDateString(),
                'notes'            => $settlement['charges']->count(),
                'credits'          => $settlement['credits']->count(),
                'total'            => $settlement['total'],
                'without_shipping' => $settlement['charges']->whereNull('shipping_amount')->count(),
                'waiting_for_cost' => $settlement['waiting_for_cost']->count(),
                'can_issue'        => $issuer && $settlement['charges']->isNotEmpty() && $settlement['total'] > 0,
                'issue_route'      => $issuer ? [
                    'name'       => 'grp.org.settings.cross_dispatch.issue_invoice',
                    'parameters' => [$this->organisation->slug, $orgPartner->id],
                ] : null,
            ],
            'invoice_automatically' => $orgPartner->crossDispatchSettings()['invoice_automatically'],
        ];
    }

    public function tableStructure(?string $prefix = null): Closure
    {
        return function (InertiaTable $table) use ($prefix) {
            if ($prefix) {
                $table->name($prefix)->pageName($prefix.'Page');
            }

            $table
                ->withGlobalSearch()
                ->withEmptyState(['title' => __('Nothing shipped between these companies yet')])
                ->column(key: 'dispatched_at', label: __('Shipped'), canBeHidden: false, sortable: true)
                ->column(key: 'order_reference', label: __('Order'), canBeHidden: false, sortable: true)
                ->column(key: 'delivery_note_reference', label: __('Delivery note'), canBeHidden: false)
                ->column(key: 'goods_amount', label: __('Goods'), canBeHidden: false, sortable: true, align: 'right')
                ->column(key: 'dispatch_fee', label: __('Dispatch'), canBeHidden: false, align: 'right')
                ->column(key: 'shipping_amount', label: __('Shipping'), canBeHidden: false, align: 'right')
                ->column(key: 'credited_amount', label: __('Came back'), canBeHidden: false, align: 'right')
                ->column(key: 'invoice_reference', label: __('Invoice'), canBeHidden: false);
        };
    }

    public function asController(Organisation $organisation, OrgPartner $orgPartner, ActionRequest $request): LengthAwarePaginator
    {
        $this->orgPartner = $orgPartner;
        $this->initialisation($organisation, $request);

        return $this->handle($orgPartner);
    }

    public function htmlResponse(LengthAwarePaginator $charges, ActionRequest $request): Response
    {
        $title = __(':origin orders shipped by :dispatcher', ['origin' => $this->orgPartner->organisation->name, 'dispatcher' => $this->orgPartner->partner->name]);

        return Inertia::render(
            'Org/Dispatching/CrossDispatchStatement',
            [
                'breadcrumbs' => $this->getBreadcrumbs($request->route()->originalParameters()),
                'title'       => $title,
                'pageHead'    => [
                    'icon'  => ['icon' => ['fal', 'fa-file-invoice-dollar'], 'title' => __('Statement')],
                    'model' => __('Statement'),
                    'title' => $title,
                ],
                'summary'     => $this->summary($this->orgPartner),
                'data'        => CrossDispatchStatementResource::collection($charges),
            ]
        )->table($this->tableStructure());
    }

    public function getBreadcrumbs(array $routeParameters): array
    {
        return array_merge(
            IndexCrossDispatchSettings::make()->getBreadcrumbs(['organisation' => $routeParameters['organisation']]),
            [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'route' => [
                            'name'       => 'grp.org.settings.cross_dispatch.statement',
                            'parameters' => $routeParameters,
                        ],
                        'label' => __('Statement'),
                    ],
                ],
            ]
        );
    }
}
