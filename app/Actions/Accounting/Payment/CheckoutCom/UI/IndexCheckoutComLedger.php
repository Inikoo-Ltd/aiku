<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 16 Dec 2026 18:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Accounting\Payment\CheckoutCom\UI;

use App\Actions\Accounting\BankTransaction\UI\ShowPayouts;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithAccountingAuthorisation;
use App\InertiaTable\InertiaTable;
use App\Models\Accounting\CheckoutFinancialAction;
use App\Models\SysAdmin\Organisation;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedSort;

/**
 * Checkout.com's own ledger (checkout_financial_actions) payment by payment: what was captured and refunded, what
 * Checkout kept on it, and the payment, order and invoice it is in aiku. A balance top-up has neither order nor
 * invoice: the invoices it ends up paying are paid from the customer's balance. "Not in aiku" keeps the payments Checkout
 * captured that aiku has no record of. Payouts are left out of the rows; the totals count them. Refunded is all the
 * money Checkout took back on the payment; when that was not a refund (a chargeback), the row names what it was.
 */
class IndexCheckoutComLedger extends OrgAction
{
    use WithAccountingAuthorisation;

    public const array VIEWS = ['payments', 'not_in_aiku', 'fees_only'];

    private const string CAPTURED_SQL = 'coalesce(sum(checkout_financial_actions.amount) filter (where checkout_financial_actions.amount > 0), 0)';

    private const string REFUNDED_SQL = 'coalesce(-sum(checkout_financial_actions.amount) filter (where checkout_financial_actions.amount < 0), 0)';

    private string $from;

    private string $to;

    private string $view;

    public function handle(Organisation $organisation, string $from, string $to, string $view = 'payments'): LengthAwarePaginator
    {
        $captured = self::CAPTURED_SQL;
        $refunded = self::REFUNDED_SQL;

        $payments = $this->actions($organisation, $from, $to)
            ->where('checkout_financial_actions.action_type', '!=', 'Merchant Payout')
            ->whereNotNull('checkout_financial_actions.payment_reference')
            ->groupBy('checkout_financial_actions.payment_reference', 'checkout_financial_actions.currency_id')
            ->selectRaw('checkout_financial_actions.payment_reference, checkout_financial_actions.currency_id')
            ->selectRaw('min(checkout_financial_actions.processed_at) as processed_at, max(checkout_financial_actions.payment_id) as payment_id, max(checkout_financial_actions.reference) as reference')
            ->selectRaw("$captured as captured, $refunded as refunded, -sum(checkout_financial_actions.fee_amount) as fees")
            ->selectRaw("string_agg(distinct checkout_financial_actions.action_type, ', ') filter (where checkout_financial_actions.amount < 0 and checkout_financial_actions.action_type not ilike '%refund%') as taken_back_as")
            ->havingRaw(match ($view) {
                'not_in_aiku' => "$captured > 0 and max(checkout_financial_actions.payment_id) is null",
                'fees_only'   => "$captured = 0 and $refunded = 0",
                default       => "$captured > 0 or $refunded > 0",
            });

        $linked = fn (string $table, string $type) => DB::table('model_has_payments')
            ->join($table, "$table.id", '=', 'model_has_payments.model_id')
            ->whereColumn('model_has_payments.payment_id', 'checkout_payments.payment_id')
            ->where('model_has_payments.model_type', $type)
            ->orderBy("$table.id")
            ->limit(1)
            ->select("$table.reference");

        $query = CheckoutFinancialAction::query()
            ->fromSub($payments, 'checkout_payments')
            ->join('currencies', 'currencies.id', '=', 'checkout_payments.currency_id')
            ->leftJoin('payments', 'payments.id', '=', 'checkout_payments.payment_id')
            ->select([
                'checkout_payments.payment_reference',
                'checkout_payments.processed_at',
                'checkout_payments.reference',
                'checkout_payments.captured',
                'checkout_payments.refunded',
                'checkout_payments.taken_back_as',
                'checkout_payments.fees',
                'checkout_payments.payment_id',
                'payments.organisation_id as payment_organisation_id',
                'currencies.code as currency_code',
            ])
            ->selectRaw('case when checkout_payments.captured > 0 then round(checkout_payments.fees / checkout_payments.captured * 100, 2) end as fee_percentage')
            ->selectRaw('exists (select 1 from top_ups where top_ups.payment_id = checkout_payments.payment_id) as is_top_up')
            ->selectSub($linked('orders', 'Order'), 'order_reference')
            ->selectSub($linked('invoices', 'Invoice'), 'invoice_reference');

        $search = AllowedFilter::callback('global', function (Builder $query, mixed $value) {
            $value = '%'.trim((string) $value).'%';
            $linkedReference = fn (string $table, string $type) => fn (\Illuminate\Database\Query\Builder $query) => $query
                ->from('model_has_payments')
                ->join($table, "$table.id", '=', 'model_has_payments.model_id')
                ->whereColumn('model_has_payments.payment_id', 'checkout_payments.payment_id')
                ->where('model_has_payments.model_type', $type)
                ->where("$table.reference", 'ilike', $value);
            $query->where(fn (Builder $query) => $query
                ->where('checkout_payments.payment_reference', 'ilike', $value)
                ->orWhere('checkout_payments.reference', 'ilike', $value)
                ->orWhereExists($linkedReference('orders', 'Order'))
                ->orWhereExists($linkedReference('invoices', 'Invoice')));
        });
        $byCurrency = fn (string $column) => AllowedSort::callback($column, fn (Builder $query, bool $descending) => $query->orderBy('currencies.code')->orderBy("checkout_payments.$column", $descending ? 'desc' : 'asc'));
        $nullsLast  = fn (string $column) => AllowedSort::callback($column, fn (Builder $query, bool $descending) => $query->orderByRaw("$column ".($descending ? 'desc' : 'asc').' nulls last'));

        return QueryBuilder::for($query)
            ->defaultSort('-processed_at')
            ->allowedSorts(['processed_at', $byCurrency('captured'), $byCurrency('refunded'), $byCurrency('fees'), $nullsLast('fee_percentage')])
            ->allowedFilters([$search])
            ->withPaginator(null, tableName: request()->route()?->getName())
            ->withQueryString();
    }

    /**
     * What Checkout took in, gave back, kept and paid out in the period, per currency it holds the money in.
     *
     * @return list<array{currency: string, captured: float, refunded: float, fees: float, fee_percentage: float|null, paid_out: float, not_in_aiku: int}>
     */
    public function totals(Organisation $organisation, string $from, string $to): array
    {
        $captured = self::CAPTURED_SQL;
        $payout   = "checkout_financial_actions.action_type = 'Merchant Payout'";

        $notInAiku = $this->actions($organisation, $from, $to)
            ->where('checkout_financial_actions.action_type', '!=', 'Merchant Payout')
            ->whereNotNull('checkout_financial_actions.payment_reference')
            ->groupBy('checkout_financial_actions.payment_reference', 'checkout_financial_actions.currency_id')
            ->havingRaw("$captured > 0 and max(checkout_financial_actions.payment_id) is null")
            ->select('checkout_financial_actions.currency_id')
            ->get()
            ->countBy('currency_id');

        return $this->actions($organisation, $from, $to)
            ->join('currencies', 'currencies.id', '=', 'checkout_financial_actions.currency_id')
            ->groupBy('checkout_financial_actions.currency_id', 'currencies.code')
            ->orderBy('currencies.code')
            ->selectRaw('checkout_financial_actions.currency_id, currencies.code')
            ->selectRaw("coalesce(sum(checkout_financial_actions.amount) filter (where checkout_financial_actions.amount > 0 and not $payout), 0) as captured")
            ->selectRaw("coalesce(-sum(checkout_financial_actions.amount) filter (where checkout_financial_actions.amount < 0 and not $payout), 0) as refunded")
            ->selectRaw("coalesce(-sum(checkout_financial_actions.amount) filter (where $payout), 0) as paid_out")
            ->selectRaw('-sum(checkout_financial_actions.fee_amount) as fees')
            ->get()
            ->map(fn (object $row) => [
                'currency'       => $row->code,
                'captured'       => round((float) $row->captured, 2),
                'refunded'       => round((float) $row->refunded, 2),
                'fees'           => round((float) $row->fees, 2),
                'fee_percentage' => (float) $row->captured > 0 ? round((float) $row->fees / (float) $row->captured * 100, 2) : null,
                'paid_out'       => round((float) $row->paid_out, 2),
                'not_in_aiku'    => (int) ($notInAiku[$row->currency_id] ?? 0),
            ])
            ->all();
    }

    private function actions(Organisation $organisation, string $from, string $to): \Illuminate\Database\Query\Builder
    {
        return DB::table('checkout_financial_actions')
            ->where('checkout_financial_actions.organisation_id', $organisation->id)
            ->whereBetween('checkout_financial_actions.report_date', [$from, $to]);
    }

    public function tableStructure(): Closure
    {
        return function (InertiaTable $table) {
            $table
                ->withGlobalSearch()
                ->withLabelRecord([__('payment'), __('payments')])
                ->withEmptyState([
                    'title' => match ($this->view) {
                        'not_in_aiku' => __('Every payment Checkout.com captured in this period is in Aiku'),
                        'fees_only'   => __('No attempt that only cost a fee in this period'),
                        default       => __('No Checkout.com payment read for this period'),
                    },
                    'count' => 0,
                ])
                ->column(key: 'processed_at', label: __('Date'), sortable: true)
                ->column(key: 'payment_reference', label: __('Checkout payment'))
                ->column(key: 'order_reference', label: __('Order'))
                ->column(key: 'invoice_reference', label: __('Invoice'));

            if ($this->view !== 'fees_only') {
                $table
                    ->column(key: 'captured', label: __('Captured'), sortable: true, align: 'right')
                    ->column(key: 'refunded', label: __('Refunded'), sortable: true, align: 'right');
            }

            $table->column(key: 'fees', label: __('Fees'), sortable: true, align: 'right');

            if ($this->view !== 'fees_only') {
                $table->column(key: 'fee_percentage', label: __('Fee %'), sortable: true, align: 'right');
            }
        };
    }

    public function asController(Organisation $organisation, ActionRequest $request): LengthAwarePaginator
    {
        $this->initialisation($organisation, $request);

        $valid = fn (mixed $date): ?string => is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4)) ? $date : null;

        $to   = $valid($request->query('to')) ?? now()->toDateString();
        $from = $valid($request->query('from')) ?? Carbon::parse($to)->subDays(29)->toDateString();

        [$this->from, $this->to] = $from <= $to ? [$from, $to] : [$to, $from];
        $this->view              = in_array($request->query('view'), self::VIEWS, true) ? $request->query('view') : 'payments';

        return $this->handle($organisation, $this->from, $this->to, $this->view);
    }

    public function htmlResponse(LengthAwarePaginator $payments, ActionRequest $request): Response
    {
        $title = __('Checkout.com payments');

        return Inertia::render(
            'Org/Accounting/CheckoutComLedger',
            [
                'breadcrumbs' => $this->getBreadcrumbs($request->route()->originalParameters()),
                'title'       => $title,
                'pageHead'    => [
                    'icon'  => ['fal', 'fa-credit-card'],
                    'title' => $title,
                ],
                'range'       => ['from' => $this->from, 'to' => $this->to],
                'view'        => $this->view,
                'totals'      => $this->totals($this->organisation, $this->from, $this->to),
                'lastDayRead' => DB::table('checkout_financial_actions')->where('organisation_id', $this->organisation->id)->max('report_date'),
                'data'        => $payments->through(fn (CheckoutFinancialAction $payment) => [
                    'id'                => $payment->payment_reference.$payment->currency_code,
                    'processed_at'      => $payment->processed_at,
                    'payment_reference' => $payment->payment_reference,
                    'reference'         => $payment->reference,
                    'order_reference'   => $payment->order_reference,
                    'invoice_reference' => $payment->invoice_reference,
                    'is_top_up'         => (bool) $payment->is_top_up,
                    'currency_code'     => $payment->currency_code,
                    'captured'          => (float) $payment->captured,
                    'refunded'          => (float) $payment->refunded,
                    'taken_back_as'     => $payment->taken_back_as,
                    'fees'              => round((float) $payment->fees, 2),
                    'fee_percentage'    => $payment->fee_percentage === null ? null : (float) $payment->fee_percentage,
                    'in_aiku'           => $payment->payment_id !== null,
                    'payment_route'     => $payment->payment_id && $payment->payment_organisation_id === $this->organisation->id ? [
                        'name'       => 'grp.org.accounting.payments.show',
                        'parameters' => [$this->organisation->slug, $payment->payment_id],
                    ] : null,
                ]),
            ]
        )->table($this->tableStructure());
    }

    public function getBreadcrumbs(array $routeParameters): array
    {
        return array_merge(
            ShowPayouts::make()->getBreadcrumbs(false, $routeParameters),
            [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'route' => ['name' => 'grp.org.accounting.payouts.checkout', 'parameters' => $routeParameters],
                        'label' => __('Checkout.com payments'),
                    ],
                ],
            ]
        );
    }
}
