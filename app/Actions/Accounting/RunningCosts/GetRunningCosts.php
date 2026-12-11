<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 11 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Accounting\RunningCosts;

use App\Enums\Accounting\BankPayee\BankPayeeCategoryEnum;
use App\Enums\Accounting\ReceivedEInvoice\ReceivedEInvoiceMatchStateEnum;
use App\Models\Helpers\Currency;
use App\Models\SysAdmin\Organisation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * What it costs to run an organisation, read from the invoices its suppliers send (accounts payable mailbox and
 * Peppol), by the month of the invoice and the category of its vendor. Amounts are net of VAT, converted to the
 * organisation's currency at the invoice date; credit notes take away. Each document counts once (copies point to
 * their original), set-aside documents never, and neither does what is stock: a document matched to a supplier,
 * purchase order or delivery, or from a vendor that is a stock supplier or one of our companies, is already in the
 * cost of goods or between our companies. Tax invoices are shown apart, as in Profit and loss. A document in a
 * currency that is not known or has no exchange rate on its date is not counted and is listed as waiting, as is one
 * whose date or net amount was not read. A document without a currency is taken in the organisation's. Accrual, not cash:
 * it is not added to Profit and loss, which reads what the banks paid.
 */
class GetRunningCosts
{
    use AsAction;

    public const array COST_LINES = ['services', 'other', 'bank_fees', 'unassigned'];

    /**
     * @return array<string, mixed>
     */
    public function handle(Organisation $organisation, Carbon $from, Carbon $to): array
    {
        $from = $from->copy()->startOfMonth();
        $to   = $to->copy()->endOfMonth();

        $pivot     = (int) Currency::where('code', config('app.currency_exchange.pivot'))->value('id');
        $target    = (int) $organisation->currency_id;
        $rate      = fn (string $currencyId) => "case when $currencyId = $pivot then 1 else (select ce.exchange from currency_exchanges ce where ce.currency_id = $currencyId and ce.date <= received_e_invoices.issue_date order by ce.date desc limit 1) end";
        $signed    = "case when received_e_invoices.document_type = 'credit_note' then -abs(received_e_invoices.net_amount) else received_e_invoices.net_amount end";
        $amount    = "case when received_e_invoices.currency_code is null or currencies.id = $target then $signed when currencies.id is null then null else $signed * ({$rate((string) $target)}) / nullif(({$rate('currencies.id')}), 0) end";
        $category  = "case
            when ($amount) is null then 'not_converted'
            when received_e_invoices.supplier_id is not null or received_e_invoices.purchase_order_id is not null or received_e_invoices.stock_delivery_id is not null
                or bank_payees.category in ('".BankPayeeCategoryEnum::SUPPLIERS->value."', '".BankPayeeCategoryEnum::OWN_COMPANIES->value."') then 'left_out'
            when bank_payees.category is null then 'unassigned'
            when bank_payees.category in ('".BankPayeeCategoryEnum::SERVICES->value."', '".BankPayeeCategoryEnum::BANK_FEES->value."', '".BankPayeeCategoryEnum::TAX->value."') then bank_payees.category
            else 'other' end";

        $counted = DB::table('received_e_invoices')
            ->leftJoin('bank_payees', 'bank_payees.id', '=', 'received_e_invoices.bank_payee_id')
            ->leftJoin('currencies', 'currencies.code', '=', 'received_e_invoices.currency_code')
            ->where('received_e_invoices.organisation_id', $organisation->id)
            ->where('received_e_invoices.match_state', '!=', ReceivedEInvoiceMatchStateEnum::IGNORED->value)
            ->whereNull('received_e_invoices.duplicate_of_id')
            ->whereIn('received_e_invoices.document_type', ['invoice', 'credit_note'])
            ->whereNotNull('received_e_invoices.net_amount')
            ->whereBetween('received_e_invoices.issue_date', [$from->toDateString(), $to->toDateString()]);

        $byMonth = (clone $counted)
            ->selectRaw("to_char(received_e_invoices.issue_date, 'YYYY-MM') as month, $category as line, sum($amount) as amount, count(*) as documents")
            ->groupBy('month', 'line')
            ->get()
            ->groupBy('month');

        $months = [];
        for ($month = $from->copy(); $month->lte($to); $month->addMonth()) {
            $key   = $month->format('Y-m');
            $lines = $byMonth->get($key, collect())->keyBy('line');
            $row   = ['month' => $key];
            foreach ([...self::COST_LINES, 'tax', 'left_out'] as $line) {
                $row[$line] = round((float) ($lines->get($line)?->amount ?? 0), 2);
            }
            $row['total']     = round(collect(self::COST_LINES)->sum(fn (string $line) => $row[$line]), 2);
            $row['documents'] = (int) $lines->whereIn('line', self::COST_LINES)->sum('documents');
            $months[]         = $row;
        }

        $vendors = (clone $counted)
            ->whereRaw("$category in ('".implode("', '", self::COST_LINES)."')")
            ->selectRaw("received_e_invoices.bank_payee_id, coalesce(bank_payees.name, max(received_e_invoices.supplier_name), max(received_e_invoices.sender_name)) as name, $category as line")
            ->selectRaw("sum($amount) as amount, count(*) as documents, max(received_e_invoices.issue_date) as last_issue_date")
            ->selectRaw("sum($amount) filter (where received_e_invoices.issue_date >= ?) as last_three_months", [$to->copy()->startOfMonth()->subMonths(2)->toDateString()])
            ->groupByRaw("received_e_invoices.bank_payee_id, bank_payees.name, line, case when received_e_invoices.bank_payee_id is null then coalesce(received_e_invoices.supplier_tax_id, received_e_invoices.supplier_name, received_e_invoices.sender_name) end")
            ->orderByRaw('sum('.$amount.') desc')
            ->limit(25)
            ->get()
            ->map(fn ($vendor) => [
                'bank_payee_id'     => $vendor->bank_payee_id,
                'name'              => $vendor->name,
                'line'              => $vendor->line,
                'amount'            => round((float) $vendor->amount, 2),
                'last_three_months' => round((float) $vendor->last_three_months, 2),
                'documents'         => (int) $vendor->documents,
                'last_issue_date'   => $vendor->last_issue_date,
            ])
            ->all();

        $open = DB::table('received_e_invoices')
            ->where('organisation_id', $organisation->id)
            ->where('match_state', '!=', ReceivedEInvoiceMatchStateEnum::IGNORED->value);

        return [
            'currency' => $organisation->currency->code,
            'months'   => $months,
            'vendors'  => $vendors,
            'waiting'  => [
                'without_vendor' => (clone $open)->whereNull('duplicate_of_id')->whereNull('bank_payee_id')->whereNull('supplier_id')->whereIn('document_type', ['invoice', 'credit_note'])->count(),
                'not_read'       => (clone $open)->where(fn ($query) => $query->whereNotNull('parse_error')->orWhereNull('document_type')->orWhereNull('net_amount')->orWhereNull('issue_date'))->whereNull('duplicate_of_id')->count(),
                'not_converted'  => (int) $byMonth->flatten(1)->where('line', 'not_converted')->sum('documents'),
                'copies'         => (clone $open)->whereNotNull('duplicate_of_id')->count(),
            ],
            'first_received_at' => DB::table('received_e_invoices')->where('organisation_id', $organisation->id)->min('received_at'),
        ];
    }
}
