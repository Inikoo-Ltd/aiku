<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 13 Nov 2026 15:50:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Accounting\BankTransaction\Json;

use App\Actions\Accounting\BankTransaction\MatchBankTransactions;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithAccountingPagesAuthorisation;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Enums\Accounting\BankTransaction\BankTransactionDirectionEnum;
use App\Models\Accounting\BankTransaction;
use App\Models\Accounting\Invoice;
use App\Models\Accounting\Payment;
use App\Models\Catalogue\Shop;
use App\Models\Ordering\Order;
use App\Models\SysAdmin\Organisation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\ActionRequest;

/**
 * Orders a bank line could pay, for the Pay order dialog of the bank review: orders of this organisation in the line's
 * currency, submitted or later and not cancelled, that still owe money, found by order number or customer name.
 * Searching by the payer looks for the first word of its name without the legal form ("Mahoni" for "Mahoni Health
 * GmbH"). Orders owing this amount within the bank fee come first, then those submitted nearest the day it arrived.
 * Only suggestions: paying still goes through the same checks. With paid, orders that already carry a payment instead
 * and fulfilment invoices, which have no order, whose bank payments recorded by hand are free, for marking a line
 * already paid.
 */
class GetBankTransactionOrderCandidates extends OrgAction
{
    use WithAccountingPagesAuthorisation;

    /**
     * @return list<array{id: int, type: 'order'|'invoice', reference: string, customer: string|null, shop: string|null, owed: float, total: float, currency_code: string, date: string|null, amount_matches: bool}>
     */
    public function handle(BankTransaction $bankTransaction, string $search, bool $byPayer = false, bool $paid = false, ?Shop $shop = null): array
    {
        $matcher = MatchBankTransactions::make();
        $search  = $byPayer ? ($matcher->nameWords($bankTransaction->counterparty_name)[0] ?? '') : trim($search);
        if (mb_strlen($search) < 2) {
            return [];
        }
        $received  = round((float)$bankTransaction->amount, 2);
        $tolerance = max(0.01, $matcher->feeTolerance($received, $bankTransaction));
        $bookedAt  = $bankTransaction->booked_at ?? now();

        $orders = Order::query()
            ->where('orders.organisation_id', $bankTransaction->organisation_id)
            ->where('orders.currency_id', $bankTransaction->currency_id)
            ->when($shop, fn (Builder $query) => $query->where('orders.shop_id', $shop->id))
            ->whereNotIn('orders.state', [OrderStateEnum::CANCELLED, OrderStateEnum::CREATING])
            ->when(
                $paid,
                fn (Builder $query) => $query->where('orders.payment_amount', '>', 0),
                fn (Builder $query) => $query->whereRaw('orders.total_amount - orders.payment_amount > 0.01')
            )
            ->join('customers', 'customers.id', 'orders.customer_id')
            ->join('shops', 'shops.id', 'orders.shop_id')
            ->join('currencies', 'currencies.id', 'orders.currency_id')
            ->where(function (Builder $query) use ($search) {
                $query->whereStartWith('orders.reference', $search)
                    ->orWhere(fn (Builder $query) => $this->whereNameHasWordStartingWith($query, $search));
            })
            ->orderByDesc('orders.date')
            ->limit(60)
            ->get([
                'orders.id',
                'orders.reference',
                'orders.date',
                'orders.submitted_at',
                'orders.total_amount',
                'orders.payment_amount',
                'customers.name as customer_name',
                'shops.code as shop_code',
                'currencies.code as currency_code',
            ])
            ->map(function (Order $order) use ($received, $tolerance, $bookedAt, $paid) {
                $owed = round((float)$order->total_amount - (float)$order->payment_amount, 2);

                return [
                    'id'             => $order->id,
                    'type'           => 'order',
                    'reference'      => $order->reference,
                    'customer'       => $order->customer_name,
                    'shop'           => $order->shop_code,
                    'owed'           => $owed,
                    'paid'           => (float)$order->payment_amount,
                    'total'          => (float)$order->total_amount,
                    'currency_code'  => $order->currency_code,
                    'date'           => $order->date?->toDateString(),
                    'amount_matches' => abs(($paid ? (float)$order->payment_amount : $owed) - $received) <= $tolerance,
                    'days_away'      => abs($bookedAt->diffInDays($order->submitted_at ?? $order->date ?? $bookedAt)),
                ];
            });

        return collect($orders)
            ->concat($paid ? $this->handPaidInvoices($matcher, $bankTransaction, $search, $tolerance) : [])
            ->sortBy([['amount_matches', 'desc'], ['days_away', 'asc']])
            ->take(15)
            ->map(fn (array $candidate) => collect($candidate)->except('days_away')->all())
            ->values()
            ->all();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function handPaidInvoices(MatchBankTransactions $matcher, BankTransaction $bankTransaction, string $search, float $tolerance): Collection
    {
        $received = round((float)$bankTransaction->amount, 2);
        $bookedAt = $bankTransaction->booked_at ?? now();

        return $matcher->handPaidFulfilmentInvoices($bankTransaction)
            ->join('customers', 'customers.id', 'invoices.customer_id')
            ->join('shops', 'shops.id', 'invoices.shop_id')
            ->join('currencies', 'currencies.id', 'invoices.currency_id')
            ->where(function (Builder $query) use ($search) {
                $query->whereStartWith('invoices.reference', $search)
                    ->orWhere(fn (Builder $query) => $this->whereNameHasWordStartingWith($query, $search));
            })
            ->orderByDesc('invoices.date')
            ->limit(60)
            ->get([
                'invoices.id',
                'invoices.reference',
                'invoices.date',
                'invoices.total_amount',
                'invoices.payment_amount',
                'customers.name as customer_name',
                'shops.code as shop_code',
                'currencies.code as currency_code',
            ])
            ->toBase()
            ->map(function (Invoice $invoice) use ($received, $tolerance, $bookedAt) {
                $paid = round((float)$invoice->payments->sum('amount'), 2);

                return [
                    'id'             => $invoice->id,
                    'type'           => 'invoice',
                    'reference'      => $invoice->reference,
                    'customer'       => $invoice->customer_name,
                    'shop'           => $invoice->shop_code,
                    'owed'           => round((float)$invoice->total_amount - (float)$invoice->payment_amount, 2),
                    'paid'           => $paid,
                    'total'          => (float)$invoice->total_amount,
                    'currency_code'  => $invoice->currency_code,
                    'date'           => $invoice->date?->toDateString(),
                    'amount_matches' => $invoice->payments->pluck('amount')->push($paid)->contains(fn ($amount) => abs((float)$amount - $received) <= $tolerance),
                    'days_away'      => $invoice->payments->min(fn (Payment $payment) => abs($bookedAt->diffInDays($payment->date))),
                ];
            });
    }

    private function whereNameHasWordStartingWith(Builder $query, string $search): void
    {
        $query->whereRaw('extensions.remove_accents(customers.name) collate "C" ~* (\'\\m\' || extensions.remove_accents(?))', [preg_quote($search)]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function asController(Organisation $organisation, BankTransaction $bankTransaction, ActionRequest $request): array
    {
        $this->initialisation($organisation, $request);
        abort_unless($bankTransaction->organisation_id === $organisation->id && $bankTransaction->direction === BankTransactionDirectionEnum::IN, 404);

        return $this->handle($bankTransaction, (string)$request->query('search', ''), $request->boolean('payer'), $request->boolean('paid'));
    }

    /**
     * Unpaid orders of one shop, for its Bank payments page.
     *
     * @return list<array<string, mixed>>
     */
    public function inShop(Organisation $organisation, Shop $shop, BankTransaction $bankTransaction, ActionRequest $request): array
    {
        $this->initialisationFromShop($shop, $request);
        abort_unless($shop->organisation_id === $organisation->id && $bankTransaction->organisation_id === $organisation->id && $bankTransaction->direction === BankTransactionDirectionEnum::IN, 404);

        return $this->handle($bankTransaction, (string)$request->query('search', ''), $request->boolean('payer'), shop: $shop);
    }
}
