<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 12 Nov 2026 09:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Accounting\BankTransaction;

use App\Enums\Accounting\BankTransaction\BankTransactionDirectionEnum;
use App\Enums\Accounting\BankTransaction\BankTransactionMatchStateEnum;
use App\Enums\Accounting\BankTransaction\BankTransactionStatusEnum;
use App\Enums\Accounting\Payment\PaymentStateEnum;
use App\Enums\Accounting\Payment\PaymentStatusEnum;
use App\Enums\Accounting\PaymentAccount\PaymentAccountTypeEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Accounting\Invoice\InvoicePayStatusEnum;
use App\Enums\Accounting\Invoice\InvoiceTypeEnum;
use App\Models\Catalogue\Shop;
use App\Models\CRM\Customer;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Models\Accounting\BankConnection;
use App\Actions\Helpers\CurrencyExchange\GetCurrencyExchange;
use App\Actions\Ordering\Order\UpdateOrderPaymentsStatus;
use App\Actions\Dropshipping\Orderchamp\GetOrderchampSettlement;
use App\Models\Accounting\BankTransaction;
use App\Models\Accounting\Invoice;
use App\Models\Accounting\Payment;
use App\Models\Helpers\Currency;
use App\Models\Ordering\Order;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Nightwatch\Facades\Nightwatch;
use Lorisleiva\Actions\Concerns\AsAction;
use Sentry;
use Throwable;

/**
 * Decides, for each booked incoming customer transfer not yet looked at, which order it pays. Nothing is paid here.
 * matched means safe to pay automatically: one order named in the reference, same currency, order submitted or later
 * and not cancelled, no payment on it yet, no other bank line already matched to it, and the amount covers what is
 * still owed within a bank-fee tolerance. A payment step must still decide again at pay time, under a lock, because
 * the order can change after this label is written.
 */
class MatchBankTransactions
{
    use AsAction;

    /** Bank line types that are money sent to us by someone else. */
    public const array CUSTOMER_TRANSFER_TYPES = ['TRANSFER'];

    public string $commandSignature = 'bank-transactions:match {bankConnection : id} {--reset : forget earlier decisions on lines that paid nothing} {--unmatched : decide again only the lines left unmatched}';

    /**
     * @return array<string, int> lines per match state
     */
    public function handle(BankConnection $bankConnection): array
    {
        $counts = [];

        BankTransaction::where('bank_connection_id', $bankConnection->id)
            ->where('direction', BankTransactionDirectionEnum::IN)
            ->where('status', BankTransactionStatusEnum::BOOKED)
            ->whereIn('provider_type', self::CUSTOMER_TRANSFER_TYPES)
            ->whereNull('match_state')
            ->chunkById(500, function ($bankTransactions) use (&$counts) {
                foreach ($bankTransactions as $bankTransaction) {
                    try {
                        $decision = $this->decide($bankTransaction);
                        $state    = isset($decision[2]['hand_payment_ids'])
                            ? DB::transaction(fn () => $this->saveDecision($bankTransaction, $this->decideUnderCustomerLock($bankTransaction, $decision)))
                            : $this->saveDecision($bankTransaction, $decision);
                    } catch (Throwable $exception) {
                        Sentry::captureException($exception);
                        $state = $this->saveDecision($bankTransaction, [BankTransactionMatchStateEnum::REVIEW, null, ['reason' => 'error while matching: '.mb_substr($exception->getMessage(), 0, 200)]]);
                    }

                    if ($state === BankTransactionMatchStateEnum::PAID_BY_MARKETPLACE) {
                        $this->refreshMarketplaceOrders($bankTransaction->settledOrderIds());
                    }
                    $counts[$state->value] = ($counts[$state->value] ?? 0) + 1;
                }
            });

        BankTransaction::where('bank_connection_id', $bankConnection->id)
            ->where('match_state', BankTransactionMatchStateEnum::REVIEW)
            ->whereNull('payment_id')
            ->chunkById(500, function ($bankTransactions) use (&$counts) {
                foreach ($bankTransactions as $bankTransaction) {
                    if ($this->paidByHandSinceReview($bankTransaction)) {
                        $counts[BankTransactionMatchStateEnum::ALREADY_PAID->value] = ($counts[BankTransactionMatchStateEnum::ALREADY_PAID->value] ?? 0) + 1;
                    }
                }
            });

        return $counts;
    }

    /**
     * @param array{0: BankTransactionMatchStateEnum, 1: Order|null, 2: array<string, mixed>} $decision
     */
    private function saveDecision(BankTransaction $bankTransaction, array $decision): BankTransactionMatchStateEnum
    {
        [$state, $order, $matchData] = $decision;
        $bankTransaction->update([
            'match_state' => $state,
            'order_id'    => $order?->id,
            'match_data'  => $matchData,
            'matched_at'  => now(),
        ]);

        return $state;
    }

    /**
     * A decision that takes payments recorded by hand is taken again under their customer's lock, which staff marking a
     * line already paid take too, so two lines never take the same payment at once.
     *
     * @param array{0: BankTransactionMatchStateEnum, 1: Order|null, 2: array<string, mixed>} $decision
     *
     * @return array{0: BankTransactionMatchStateEnum, 1: Order|null, 2: array<string, mixed>}
     */
    private function decideUnderCustomerLock(BankTransaction $bankTransaction, array $decision): array
    {
        if (!isset($decision[2]['hand_payment_ids'])) {
            return $decision;
        }
        Customer::lockForUpdate()->findOrFail($decision[2]['customer_id']);

        return $this->decide($bankTransaction);
    }

    /**
     * A line waiting in review leaves the queue only when staff have since recorded, by hand, bank payments of this
     * amount on the orders it names. An order settled by other money (a card, the customer's balance) leaves the line
     * where it is. A review line only ever becomes already paid here, never matched: a person may have pulled it back
     * from auto-pay on purpose.
     */
    private function paidByHandSinceReview(BankTransaction $bankTransaction): bool
    {
        try {
            return DB::transaction(function () use ($bankTransaction) {
                $bankTransaction = BankTransaction::lockForUpdate()->find($bankTransaction->id);
                if (!$bankTransaction || $bankTransaction->payment_id || $bankTransaction->match_state !== BankTransactionMatchStateEnum::REVIEW) {
                    return false;
                }

                [$state, $order, $matchData] = $this->decideUnderCustomerLock($bankTransaction, $this->decide($bankTransaction));
                if ($state !== BankTransactionMatchStateEnum::ALREADY_PAID) {
                    return false;
                }

                $orders = $order ? collect([$order]) : Order::whereIn('id', $matchData['order_ids'] ?? [])->get();
                if (!isset($matchData['invoice_ids']) && !$this->explainedByHandBankPayments($orders, $bankTransaction)) {
                    return false;
                }

                $bankTransaction->update([
                    'match_state' => $state,
                    'order_id'    => $order?->id ?? $bankTransaction->order_id,
                    'match_data'  => $matchData,
                    'matched_at'  => now(),
                ]);

                return true;
            });
        } catch (Throwable $exception) {
            Sentry::captureException($exception);

            return false;
        }
    }

    /**
     * Bank payments recorded on these orders (or invoices) that no other bank line already accounts for add up to what
     * this line received, within the bank fee tolerance.
     */
    private function explainedByHandBankPayments(Collection $orders, BankTransaction $bankTransaction, string $modelType = 'Order', ?\DateTimeInterface $recordedSince = null): bool
    {
        if ($orders->isEmpty()) {
            return false;
        }

        $received = round((float)$bankTransaction->amount, 2);
        $recorded = (float)Payment::query()
            ->whereIn('payments.id', DB::table('model_has_payments')->where('model_type', $modelType)->whereIn('model_id', $orders->pluck('id'))->select('payment_id'))
            ->where('payments.currency_id', $bankTransaction->currency_id)
            ->where('payments.status', PaymentStatusEnum::SUCCESS)
            ->whereNot('payments.state', PaymentStateEnum::CANCELLED)
            ->whereHas('paymentAccount', fn ($query) => $query->where('type', PaymentAccountTypeEnum::BANK))
            ->whereNotIn('payments.id', BankTransaction::whereNotNull('payment_id')->where('id', '!=', $bankTransaction->id)->select('payment_id'))
            ->when($recordedSince, fn ($query) => $query->where('payments.date', '>=', $recordedSince))
            ->sum('payments.amount');

        return $recorded > 0 && abs(round($recorded - $received, 2)) <= max(0.01, $this->feeTolerance($received, $bankTransaction));
    }

    /**
     * Already paid only when no other bank line of the same amount already accounts for the payment on those orders,
     * such as one staff confirmed from a suggestion: one payment recorded by hand never explains two transfers.
     *
     * @return array{0: BankTransactionMatchStateEnum, 1: Order|null, 2: array<string, mixed>}
     */
    public function decide(BankTransaction $bankTransaction): array
    {
        [$state, $order, $matchData] = $this->decideLine($bankTransaction);
        $orderIds = $order ? [$order->id] : ($matchData['order_ids'] ?? []);
        if ($state !== BankTransactionMatchStateEnum::ALREADY_PAID || !$orderIds) {
            return [$state, $order, $matchData];
        }

        $received = round((float)$bankTransaction->amount, 2);
        $claimed  = BankTransaction::where('id', '!=', $bankTransaction->id)
            ->where('direction', BankTransactionDirectionEnum::IN)
            ->where('match_state', BankTransactionMatchStateEnum::ALREADY_PAID)
            ->whereBetween('amount', [$received - 0.01, $received + 0.01])
            ->where(fn ($query) => $query->whereIn('order_id', $orderIds)
                ->orWhere(fn ($query) => collect($orderIds)->each(fn (int $orderId) => $query->orWhereRaw("match_data->'order_ids' @> to_jsonb(?::bigint)", [$orderId]))))
            ->exists();

        return $claimed
            ? [BankTransactionMatchStateEnum::REVIEW, $order, array_merge($matchData, ['reason' => 'another bank line already accounts for the payment of this amount on the order'])]
            : [$state, $order, $matchData];
    }

    /**
     * @return array{0: BankTransactionMatchStateEnum, 1: Order|null, 2: array<string, mixed>}
     */
    private function decideLine(BankTransaction $bankTransaction): array
    {
        $payoutId = $this->cardProcessorPayoutId($bankTransaction);
        if ($payoutId) {
            return [BankTransactionMatchStateEnum::CARD_PROCESSOR_PAYOUT, null, ['provider' => 'checkout', 'payout_id' => $payoutId]];
        }

        $codCarrier = ReconcileCodPayouts::carrier($bankTransaction->counterparty_name);
        if ($codCarrier) {
            return [BankTransactionMatchStateEnum::CARD_PROCESSOR_PAYOUT, null, ['provider' => 'cod', 'carrier' => $codCarrier]];
        }

        if (preg_match('/^pastpay\b/i', (string)$bankTransaction->counterparty_name)) {
            return $this->decidePastpayPayout($bankTransaction);
        }

        if (preg_match('/^orderchamp\b/i', (string)$bankTransaction->counterparty_name)) {
            return $this->decideOrderchampPayout($bankTransaction);
        }

        if (preg_match('/^stripe\b/i', (string)$bankTransaction->counterparty_name) && preg_match('/^ankorstore\b/i', (string)$bankTransaction->reference)) {
            return [BankTransactionMatchStateEnum::UNMATCHED, null, ['provider' => 'ankorstore', 'reason' => 'Ankorstore payout']];
        }

        $marketplaceOrderReference = $this->marketplaceOrderReference($bankTransaction);
        if ($marketplaceOrderReference) {
            return $this->decideMarketplacePayout($bankTransaction, $marketplaceOrderReference);
        }

        $tokens = $this->orderReferenceTokens($bankTransaction->reference) ?: $this->variableSymbolOrderReferences($bankTransaction);
        if (!$tokens) {
            return $this->decideInvoice($bankTransaction, []);
        }

        $orders = Order::where('organisation_id', $bankTransaction->organisation_id)->whereIn('reference', $tokens)->get();
        if ($orders->isEmpty()) {
            $orders = $this->invoicedOrders($bankTransaction, $tokens);
        }
        if ($orders->isEmpty()) {
            return $this->decideInvoice($bankTransaction, $tokens);
        }
        $releasedFromThisLine = Payment::query()
            ->whereIn('payments.id', DB::table('model_has_payments')->where('model_type', 'Order')->whereIn('model_id', $orders->pluck('id'))->select('payment_id'))
            ->where('payments.state', PaymentStateEnum::CANCELLED)
            ->where('payments.data->bank_transaction_id', $bankTransaction->id)
            ->exists();

        if ($orders->count() > 1) {
            $orderIds = $orders->pluck('id')->all();

            return !$releasedFromThisLine && $this->explainedByHandBankPayments($orders, $bankTransaction)
                ? [BankTransactionMatchStateEnum::ALREADY_PAID, null, ['reason' => 'the orders named carry bank payments of this amount', 'order_ids' => $orderIds]]
                : [BankTransactionMatchStateEnum::REVIEW, null, ['reason' => 'several orders named', 'order_ids' => $orderIds]];
        }

        $order = $orders->first();

        if ($releasedFromThisLine) {
            return [BankTransactionMatchStateEnum::REVIEW, $order, ['reason' => 'a payment from this line on this order was cancelled']];
        }

        if ($order->currency_id !== $bankTransaction->currency_id) {
            return [BankTransactionMatchStateEnum::REVIEW, $order, ['reason' => 'currency differs from the order']];
        }

        $received            = round((float)$bankTransaction->amount, 2);
        $successfulPayments  = $this->successfulPayments($order);
        $sameAmountPaymentId = (clone $successfulPayments)->whereBetween('payments.amount', [$received - 0.01, $received + 0.01])->value('payments.id');
        $secondTransfer      = $sameAmountPaymentId && BankTransaction::where('payment_id', $sameAmountPaymentId)->where('id', '!=', $bankTransaction->id)->exists();
        $paymentsThroughBank = (clone $successfulPayments)->whereHas('paymentAccount', fn ($query) => $query->whereIn('type', [PaymentAccountTypeEnum::BANK, PaymentAccountTypeEnum::CASH_ON_DELIVERY]));
        $doublePayment       = 'order already paid by card or another method, this transfer may be a second payment';

        if ($order->state === OrderStateEnum::CANCELLED) {
            return $this->explainedByHandBankPayments($orders, $bankTransaction)
                ? [BankTransactionMatchStateEnum::ALREADY_PAID, $order, ['reason' => 'a bank payment of this amount is already on the order']]
                : [BankTransactionMatchStateEnum::REVIEW, $order, ['reason' => 'order cancelled']];
        }
        if ($order->state === OrderStateEnum::CREATING) {
            return [BankTransactionMatchStateEnum::REVIEW, $order, ['reason' => 'order still in the basket']];
        }

        $owed       = $order->amountStillToPay();
        $difference = round($received - $owed, 2);
        $matchData  = ['owed' => $owed, 'received' => $received, 'difference' => $difference];

        if ($secondTransfer) {
            return [BankTransactionMatchStateEnum::REVIEW, $order, array_merge($matchData, ['reason' => 'a second transfer of the same amount, the first one already paid this order'])];
        }
        if ($sameAmountPaymentId) {
            return (clone $paymentsThroughBank)->whereBetween('payments.amount', [$received - 0.01, $received + 0.01])->exists()
                ? [BankTransactionMatchStateEnum::ALREADY_PAID, $order, array_merge($matchData, ['reason' => 'a payment of this amount is already on the order'])]
                : [BankTransactionMatchStateEnum::REVIEW, $order, array_merge($matchData, ['reason' => $doublePayment])];
        }
        $hasSuccessfulPayment = (clone $successfulPayments)->exists();
        if ($owed <= 0.01 && $order->absorbedBankFees() > 0) {
            return [BankTransactionMatchStateEnum::REVIEW, $order, array_merge($matchData, ['reason' => 'a bank fee was absorbed on this order, the customer may be paying it'])];
        }
        if ($owed <= 0.01) {
            $paysTheTotal = abs($received - (float)$order->total_amount) <= max(0.01, $this->feeTolerance($received, $bankTransaction));

            return match (true) {
                !$hasSuccessfulPayment => [BankTransactionMatchStateEnum::REVIEW, $order, array_merge($matchData, ['reason' => 'order owes nothing but has no payment'])],
                $paysTheTotal && !$paymentsThroughBank->exists() => [BankTransactionMatchStateEnum::REVIEW, $order, array_merge($matchData, ['reason' => $doublePayment])],
                $paysTheTotal,
                $this->explainedByHandBankPayments($orders, $bankTransaction) => [BankTransactionMatchStateEnum::ALREADY_PAID, $order, array_merge($matchData, ['reason' => 'order already settled'])],
                default => [BankTransactionMatchStateEnum::REVIEW, $order, array_merge($matchData, ['reason' => 'order already settled by payments of another amount, the reference may name the wrong order'])],
            };
        }
        if ($hasSuccessfulPayment) {
            return [BankTransactionMatchStateEnum::REVIEW, $order, array_merge($matchData, ['reason' => 'order already has a payment'])];
        }

        $alreadyMatched = BankTransaction::where('order_id', $order->id)
            ->where('id', '!=', $bankTransaction->id)
            ->where('match_state', BankTransactionMatchStateEnum::MATCHED)
            ->exists();
        if ($alreadyMatched) {
            return [BankTransactionMatchStateEnum::REVIEW, $order, array_merge($matchData, ['reason' => 'another bank line is already matched to this order'])];
        }

        if ($difference > $this->overpayTolerance($owed, $bankTransaction)) {
            return [BankTransactionMatchStateEnum::REVIEW, $order, array_merge($matchData, ['reason' => 'pays more than owed'])];
        }
        if (-$difference > $this->feeTolerance($owed, $bankTransaction)) {
            return [BankTransactionMatchStateEnum::REVIEW, $order, array_merge($matchData, ['reason' => 'pays less than owed'])];
        }

        return [BankTransactionMatchStateEnum::MATCHED, $order, $matchData];
    }

    /**
     * Fulfilment customers pay their account, not one invoice (HELP-4797): they name an invoice (EUFi221181, often
     * upper-cased or written twice), an old one, or none. The line is matched to the customer, from the invoices named
     * or from the payer's name; auto-pay then adds the money to their credit and pays their open invoices, the ones
     * named first and then the oldest. A line explained by bank payments staff recorded by hand is already paid; other
     * hand payments around its date send it to review. A
     * customer whose invoices do not reflect what they paid (a bank payment on no invoice, an invoice paid twice) goes
     * to review, so the money is not spent on an invoice already paid. Banks cut the payer's name ("ITM POWER UK
     * LIMIT"): a name that is only the start of one customer's is already paid or goes to review, never matched, so
     * auto-pay never moves money on part of a name.
     *
     * @param list<string> $tokens
     *
     * @return array{0: BankTransactionMatchStateEnum, 1: null, 2: array<string, mixed>}
     */
    public function decideInvoice(BankTransaction $bankTransaction, array $tokens): array
    {
        $fulfilmentShops = Shop::where('organisation_id', $bankTransaction->organisation_id)->where('type', ShopTypeEnum::FULFILMENT)->select('id');

        $invoices = $tokens ? Invoice::where('organisation_id', $bankTransaction->organisation_id)
            ->whereIn('shop_id', $fulfilmentShops)
            ->where('type', InvoiceTypeEnum::INVOICE)
            ->whereIn(DB::raw('upper(reference)'), $tokens)
            ->get() : collect();
        $invoiceIds  = $invoices->pluck('id')->all();
        $customerIds = $invoices->isNotEmpty()
            ? $invoices->pluck('customer_id')->unique()->values()->all()
            : $this->fulfilmentCustomerIds($bankTransaction->organisation_id)[$this->payerKey($bankTransaction->counterparty_name)] ?? [];
        $cutNameCustomerId = $customerIds ? null : $this->customerIdOfCutName($bankTransaction);
        if ($cutNameCustomerId) {
            $customerIds = [$cutNameCustomerId];
        }

        if (!$customerIds) {
            return [BankTransactionMatchStateEnum::UNMATCHED, null, $tokens ? ['reason' => 'order number not found', 'tokens' => $tokens] : ['reason' => 'no order number in the reference']];
        }
        if (count($customerIds) > 1) {
            return [BankTransactionMatchStateEnum::REVIEW, null, ['reason' => 'several fulfilment customers', 'customer_ids' => $customerIds, 'invoice_ids' => $invoiceIds]];
        }
        if (!$invoiceIds && !$cutNameCustomerId && $this->payerIsCustomerOfAnotherShop($bankTransaction, $fulfilmentShops)) {
            return [BankTransactionMatchStateEnum::REVIEW, null, ['reason' => 'the payer is also a customer of another shop', 'customer_id' => $customerIds[0], 'invoice_ids' => []]];
        }

        $customer  = Customer::findOrFail($customerIds[0]);
        $received  = round((float)$bankTransaction->amount, 2);
        $matchData = ['customer_id' => $customer->id, 'invoice_ids' => $invoiceIds, 'matched_by' => $invoiceIds ? 'invoice named' : 'payer', 'received' => $received];
        if ($cutNameCustomerId) {
            $matchData = array_merge($matchData, ['matched_by' => 'start of the payer name', 'customer_name' => $customer->company_name ?: $customer->name]);
        }

        if ($this->releasedFromLine($bankTransaction, $customer)) {
            return [BankTransactionMatchStateEnum::REVIEW, null, array_merge($matchData, ['reason' => 'a payment from this line was cancelled'])];
        }
        if ($invoices->isNotEmpty() && $this->explainedByHandBankPayments($invoices, $bankTransaction, 'Invoice')) {
            $handPaymentIds = Payment::whereIn('id', DB::table('model_has_payments')->where('model_type', 'Invoice')->whereIn('model_id', $invoiceIds)->select('payment_id'))
                ->whereNot('state', PaymentStateEnum::CANCELLED)
                ->whereHas('paymentAccount', fn ($query) => $query->where('type', PaymentAccountTypeEnum::BANK))
                ->pluck('id')
                ->all();
            if (Payment::whereIn('id', $handPaymentIds)->whereIn('id', $this->paymentsOfOtherAlreadyPaidLines($bankTransaction))->exists()
                || Invoice::whereIn('id', $invoiceIds)->whereIn('id', $this->invoicesOfOlderAlreadyPaidLines($bankTransaction))->exists()) {
                return [BankTransactionMatchStateEnum::REVIEW, null, array_merge($matchData, ['reason' => 'another bank line already accounts for the payment on the invoices named'])];
            }

            return [BankTransactionMatchStateEnum::ALREADY_PAID, null, array_merge($matchData, ['reason' => 'the invoices named carry bank payments of this amount', 'hand_payment_ids' => $handPaymentIds])];
        }
        $handPayments = $this->unclaimedHandPayments($bankTransaction, $customer);
        if ($handPayments->isNotEmpty()) {
            $tolerance = $cutNameCustomerId ? 0.01 : max(0.01, $this->feeTolerance($received, $bankTransaction));
            $matches   = fn (float $amount) => abs(round($amount - $received, 2)) <= $tolerance;
            $free      = Payment::whereIn('id', $handPayments->pluck('id'))
                ->whereDoesntHave('invoices', fn ($query) => $query->whereIn('invoices.id', $this->invoicesOfOlderAlreadyPaidLines($bankTransaction)))
                ->orderBy('date')
                ->get(['id', 'amount']);
            $single    = $free->first(fn (Payment $payment) => $matches((float)$payment->amount));
            $explained = $single ? collect([$single]) : ($free->isNotEmpty() && $matches((float)$free->sum('amount')) ? $free : null);

            return $explained
                ? [BankTransactionMatchStateEnum::ALREADY_PAID, null, array_merge($matchData, ['reason' => 'bank payments of this amount were recorded by hand for this customer', 'hand_payment_ids' => $explained->pluck('id')->all()])]
                : [BankTransactionMatchStateEnum::REVIEW, null, array_merge($matchData, ['reason' => 'staff recorded other bank payments for this customer around this date', 'unexplained_hand_payment_ids' => $handPayments->pluck('id')->all()])];
        }
        if ($customer->shop->currency_id !== $bankTransaction->currency_id) {
            return [BankTransactionMatchStateEnum::REVIEW, null, array_merge($matchData, ['reason' => 'currency differs from the customer'])];
        }

        $problem = $this->fulfilmentAccountProblem($customer);
        if ($problem) {
            return [BankTransactionMatchStateEnum::REVIEW, null, array_merge($matchData, $problem)];
        }

        $owed = round(array_sum(array_column($this->fulfilmentOpenInvoices($customer), 'owed')), 2);
        if ($owed <= 0.01) {
            return [BankTransactionMatchStateEnum::REVIEW, null, array_merge($matchData, ['reason' => 'the customer owes nothing', 'owed' => 0])];
        }
        if ($cutNameCustomerId) {
            return [BankTransactionMatchStateEnum::REVIEW, null, array_merge($matchData, ['reason' => 'check the customer before placing this payment', 'owed' => $owed])];
        }

        return [BankTransactionMatchStateEnum::MATCHED, null, array_merge($matchData, ['owed' => $owed, 'difference' => round($received - $owed, 2)])];
    }

    /**
     * What each open invoice of a fulfilment customer still owes, net of credit notes issued against it and not yet
     * settled, the invoices in $firstIds first and then the oldest.
     *
     * @param list<int> $firstIds
     *
     * @return list<array{invoice: Invoice, owed: float}>
     */
    public function fulfilmentOpenInvoices(Customer $customer, array $firstIds = []): array
    {
        $unsettledCredit = DB::table('invoices as credit_notes')
            ->where('credit_notes.type', InvoiceTypeEnum::REFUND->value)
            ->where('credit_notes.in_process', false)
            ->whereNull('credit_notes.deleted_at')
            ->whereColumn('credit_notes.original_invoice_id', 'invoices.id')
            ->selectRaw('coalesce(sum(credit_notes.total_amount - credit_notes.payment_amount), 0)');

        return Invoice::where('customer_id', $customer->id)
            ->where('type', InvoiceTypeEnum::INVOICE)
            ->where('in_process', false)
            ->where(fn ($query) => $query->whereNull('pay_status')->orWhereNot('pay_status', InvoicePayStatusEnum::UNKNOWN))
            ->where('currency_id', $customer->shop->currency_id)
            ->select('invoices.*')
            ->selectSub($unsettledCredit, 'unsettled_credit')
            ->orderBy('date')
            ->orderBy('id')
            ->get()
            ->map(fn (Invoice $invoice) => ['invoice' => $invoice, 'owed' => round((float)$invoice->total_amount - (float)$invoice->payment_amount + (float)$invoice->unsettled_credit, 2)])
            ->filter(fn (array $open) => $open['owed'] > 0.01)
            ->sortBy(fn (array $open) => in_array($open['invoice']->id, $firstIds, true) ? 0 : 1)
            ->values()
            ->all();
    }

    /**
     * Signs that the customer's invoices do not show what they paid, so paying the oldest one could pay it twice: a
     * bank payment of theirs on no invoice and not added to their credit, or an invoice paid more than its total.
     *
     * @return array<string, mixed>|null
     */
    public function fulfilmentAccountProblem(Customer $customer): ?array
    {
        $paymentsOnNoInvoice = Payment::where('customer_id', $customer->id)
            ->where('status', PaymentStatusEnum::SUCCESS)
            ->where('state', PaymentStateEnum::COMPLETED)
            ->where('amount', '>', 0)
            ->whereHas('paymentAccount', fn ($query) => $query->whereNot('type', PaymentAccountTypeEnum::ACCOUNT))
            ->whereDoesntHave('invoices')
            ->whereDoesntHave('orders')
            ->whereDoesntHave('creditTransaction')
            ->pluck('id')
            ->all();
        if ($paymentsOnNoInvoice) {
            return ['reason' => 'payments of this customer are on no invoice: put them on their invoices first', 'payment_ids' => $paymentsOnNoInvoice];
        }

        $overpaidInvoices = Invoice::where('customer_id', $customer->id)
            ->where('type', InvoiceTypeEnum::INVOICE)
            ->whereRaw('payment_amount > total_amount + 0.01')
            ->pluck('id')
            ->all();

        return $overpaidInvoices
            ? ['reason' => 'invoices of this customer are paid more than their total: correct them first', 'overpaid_invoice_ids' => $overpaidInvoices]
            : null;
    }

    /**
     * Bank payments staff recorded by hand for this customer from three days before the line arrived to thirty days
     * after, that no other bank line already accounts for. Staff record one payment per invoice, so a transfer that
     * paid several invoices shows up as several of them.
     *
     * @return Collection<int, Payment>
     */
    private function unclaimedHandPayments(BankTransaction $bankTransaction, Customer $customer): Collection
    {
        return Payment::where('customer_id', $customer->id)
            ->where(fn ($query) => $this->onlyUnclaimedHandPayments($query, $bankTransaction))
            ->whereBetween('date', [$bankTransaction->booked_at->copy()->subDays(3), $bankTransaction->booked_at->copy()->addDays(30)])
            ->orderBy('date')
            ->get(['id', 'amount']);
    }

    private function onlyUnclaimedHandPayments(Builder|MorphToMany $query, BankTransaction $bankTransaction): void
    {
        $query->where('payments.currency_id', $bankTransaction->currency_id)
            ->where('payments.status', PaymentStatusEnum::SUCCESS)
            ->whereNot('payments.state', PaymentStateEnum::CANCELLED)
            ->where('payments.amount', '>', 0)
            ->whereHas('paymentAccount', fn ($query) => $query->where('type', PaymentAccountTypeEnum::BANK))
            ->whereNull('payments.data->bank_transaction_id')
            ->whereNotIn('payments.id', BankTransaction::whereNotNull('payment_id')->select('payment_id'))
            ->whereNotIn('payments.id', $this->paymentsOfOtherAlreadyPaidLines($bankTransaction));
    }

    private function paymentsOfOtherAlreadyPaidLines(BankTransaction $bankTransaction): Builder
    {
        return BankTransaction::where('id', '!=', $bankTransaction->id)
            ->where('match_state', BankTransactionMatchStateEnum::ALREADY_PAID)
            ->whereNotNull('match_data->hand_payment_ids')
            ->selectRaw("jsonb_array_elements_text(match_data->'hand_payment_ids')::bigint");
    }

    /**
     * Lines marked already paid before they named the payments account for every payment on their invoices.
     */
    private function invoicesOfOlderAlreadyPaidLines(BankTransaction $bankTransaction): Builder
    {
        return BankTransaction::where('id', '!=', $bankTransaction->id)
            ->where('match_state', BankTransactionMatchStateEnum::ALREADY_PAID)
            ->whereNull('match_data->hand_payment_ids')
            ->whereNotNull('match_data->invoice_ids')
            ->selectRaw("jsonb_array_elements_text(match_data->'invoice_ids')::bigint");
    }

    /**
     * Fulfilment invoices a person may say this line already paid: in its currency and carrying bank payments recorded
     * by hand that no other line accounts for, which come loaded as their payments.
     */
    public function handPaidFulfilmentInvoices(BankTransaction $bankTransaction): Builder
    {
        $fulfilmentShops = Shop::where('organisation_id', $bankTransaction->organisation_id)->where('type', ShopTypeEnum::FULFILMENT)->pluck('id');
        $unclaimed       = fn (Builder|MorphToMany $query) => $this->onlyUnclaimedHandPayments($query->whereIn('payments.shop_id', $fulfilmentShops), $bankTransaction);

        return Invoice::query()
            ->where('invoices.organisation_id', $bankTransaction->organisation_id)
            ->where('invoices.currency_id', $bankTransaction->currency_id)
            ->where('invoices.type', InvoiceTypeEnum::INVOICE)
            ->whereIn('invoices.shop_id', $fulfilmentShops)
            ->whereNotIn('invoices.id', $this->invoicesOfOlderAlreadyPaidLines($bankTransaction))
            ->whereHas('payments', $unclaimed)
            ->with(['payments' => $unclaimed]);
    }

    /**
     * A payer named like a fulfilment customer who also buys in another shop may be paying an order there.
     */
    private function payerIsCustomerOfAnotherShop(BankTransaction $bankTransaction, \Illuminate\Database\Eloquent\Builder $fulfilmentShops): bool
    {
        $normalised = fn (string $column) => "lower(regexp_replace($column collate \"C\", '[^a-zA-Z0-9]', '', 'g')) = ?";
        $payerKey   = $this->payerKey($bankTransaction->counterparty_name);

        return Customer::where('organisation_id', $bankTransaction->organisation_id)
            ->whereNotIn('shop_id', $fulfilmentShops)
            ->where(fn ($query) => $query->whereRaw($normalised('company_name'), [$payerKey])->orWhereRaw($normalised('name'), [$payerKey]))
            ->exists();
    }

    private const int CUT_NAME_MIN_LENGTH = 8;

    /**
     * The one fulfilment customer whose name starts with the payer's, when no customer of another shop's does.
     */
    private function customerIdOfCutName(BankTransaction $bankTransaction): ?int
    {
        $organisationId = $bankTransaction->organisation_id;
        $payerKey       = $this->payerKey($bankTransaction->counterparty_name);
        if (strlen($payerKey) < self::CUT_NAME_MIN_LENGTH) {
            return null;
        }

        $customerIds = collect($this->fulfilmentCustomerIds($organisationId))
            ->filter(fn (array $ids, int|string $key) => str_starts_with((string)$key, $payerKey))
            ->flatten()
            ->unique();
        if ($customerIds->count() !== 1) {
            return null;
        }

        $startsWithPayer = fn (string $column) => "lower(regexp_replace($column collate \"C\", '[^a-zA-Z0-9]', '', 'g')) like ?";
        $inAnotherShop   = Cache::remember("bank-cut-payer-in-another-shop:$organisationId:$payerKey", 3600, fn () => Customer::where('organisation_id', $organisationId)
            ->whereNotIn('shop_id', Shop::where('organisation_id', $organisationId)->where('type', ShopTypeEnum::FULFILMENT)->select('id'))
            ->where(fn ($query) => $query->whereRaw($startsWithPayer('company_name'), [$payerKey.'%'])->orWhereRaw($startsWithPayer('name'), [$payerKey.'%']))
            ->exists() ? 'yes' : 'no');

        return $inAnotherShop === 'no' ? $customerIds->first() : null;
    }

    private function releasedFromLine(BankTransaction $bankTransaction, Customer $customer): bool
    {
        return Payment::where('customer_id', $customer->id)
            ->where('state', PaymentStateEnum::CANCELLED)
            ->where('data->bank_transaction_id', $bankTransaction->id)
            ->exists();
    }

    /** @var array<int, array<string, list<int>>> */
    private array $fulfilmentCustomerIds = [];

    /**
     * @return array<string, list<int>> fulfilment customer ids by payer key of their company name and of their name
     */
    private function fulfilmentCustomerIds(int $organisationId): array
    {
        return $this->fulfilmentCustomerIds[$organisationId] ??= (function () use ($organisationId) {
            $byKey = [];
            $customers = Customer::where('organisation_id', $organisationId)
                ->whereIn('shop_id', Shop::where('organisation_id', $organisationId)->where('type', ShopTypeEnum::FULFILMENT)->select('id'))
                ->get(['id', 'name', 'company_name']);
            foreach ($customers as $customer) {
                foreach (array_unique(array_filter([$this->payerKey($customer->company_name), $this->payerKey($customer->name)])) as $key) {
                    $byKey[$key][] = $customer->id;
                }
            }

            return $byKey;
        })();
    }

    /**
     * "Remata s. r. o." and "REMATA s.r.o." are the same payer; keys under 4 characters name nobody.
     */
    public function payerKey(?string $name): string
    {
        $key = preg_replace('/[^a-z0-9]/', '', mb_strtolower((string)$name));

        return strlen($key) >= 4 ? $key : '';
    }

    /**
     * Legal forms left out when comparing a payer with a customer ("Mahoni Health GmbH" against "Mahoni").
     */
    private const array LEGAL_FORM_WORDS = ['gmbh', 'ltd', 'limited', 'llc', 'inc', 'plc', 'ug', 'ag', 'kg', 'bv', 'nv', 'sa', 'sas', 'sarl', 'srl', 'sl', 'spa', 'sro', 'kft', 'oy', 'ab', 'as', 'aps', 'doo', 'ltda', 'co', 'sp', 'oo', 'zoo', 'eu', 'uk'];

    /**
     * For a line left unmatched because it names no order, the one order it can only be. The payer must name exactly
     * one customer of the organisation: theirs is the only one whose company, name or contact name starts with the
     * payer's first word ("Mahoni" for "Mahoni Health GmbH"; never a "Sarah", a "De Jong" or a "Smith" shared by two),
     * and their words start the payer's or the other way round. Their order, submitted from 30 days before to 14 days
     * after the money arrived, in the line's currency and named by no other bank line, either has no payment and owes
     * exactly this amount, or already carries a bank payment of exactly this amount recorded by hand around that day.
     * Two such orders suggest nothing. A payment must never land on the wrong customer: staff confirm it, and matching
     * never acts on it.
     *
     * @return list<array{id: int, reference: string, customer: string|null, owed: float, total: float, date: string|null, kind: 'pay'|'already_paid'}>
     */
    public function suggestedOrders(BankTransaction $bankTransaction): array
    {
        $payer = $this->nameWords($bankTransaction->counterparty_name);
        if (!$payer || !$bankTransaction->booked_at
            || $bankTransaction->match_state !== BankTransactionMatchStateEnum::UNMATCHED
            || ($bankTransaction->match_data['reason'] ?? null) !== 'no order number in the reference') {
            return [];
        }

        $customer = $this->onlyCustomerNamed($bankTransaction->organisation_id, $payer);
        if (!$customer) {
            return [];
        }

        $received = round((float)$bankTransaction->amount, 2);
        $bookedAt = $bankTransaction->booked_at;

        $suggestions = Order::query()
            ->where('orders.customer_id', $customer->id)
            ->where('orders.organisation_id', $bankTransaction->organisation_id)
            ->where('orders.currency_id', $bankTransaction->currency_id)
            ->whereNotIn('orders.state', [OrderStateEnum::CANCELLED, OrderStateEnum::CREATING])
            ->whereBetween('orders.submitted_at', [$bookedAt->copy()->subDays(30), $bookedAt->copy()->addDays(14)])
            ->where(fn ($query) => $query
                ->whereRaw('abs(orders.total_amount - orders.payment_amount - ?) <= 0.01', [$received])
                ->orWhereExists(fn ($query) => $query->from('model_has_payments')
                    ->join('payments', 'payments.id', 'model_has_payments.payment_id')
                    ->where('model_has_payments.model_type', 'Order')
                    ->whereColumn('model_has_payments.model_id', 'orders.id')
                    ->whereRaw('abs(payments.amount - ?) <= 0.01', [$received])))
            ->whereNotExists(fn ($query) => $query->from('bank_transactions as others')
                ->where('others.id', '!=', $bankTransaction->id)
                ->where('others.direction', BankTransactionDirectionEnum::IN)
                ->where(fn ($query) => $query->whereNull('others.match_state')->orWhereNotIn('others.match_state', [BankTransactionMatchStateEnum::DISMISSED, BankTransactionMatchStateEnum::UNMATCHED]))
                ->where(fn ($query) => $query->whereColumn('others.order_id', 'orders.id')
                    ->orWhereRaw("others.match_data->'order_ids' @> to_jsonb(orders.id)")))
            ->get()
            ->map(function (Order $order) use ($bankTransaction, $received, $customer) {
                $owed = $order->amountStillToPay();
                $kind = match (true) {
                    abs($owed - $received) <= 0.01 && !$this->successfulPayments($order)->exists() => 'pay',
                    $this->handBankPaymentOf($order, $bankTransaction, $received) !== null => 'already_paid',
                    default => null,
                };

                return $kind ? [
                    'id'        => $order->id,
                    'reference' => $order->reference,
                    'customer'  => $customer->company_name ?: $customer->name,
                    'owed'      => $owed,
                    'total'     => (float)$order->total_amount,
                    'date'      => $order->submitted_at?->toDateString(),
                    'kind'      => $kind,
                ] : null;
            })
            ->filter()
            ->values();

        return $suggestions->count() === 1 ? $suggestions->all() : [];
    }

    /**
     * A successful bank-account payment of exactly this amount on the order, in this currency, recorded from 3 days
     * before to 30 days after the money arrived, that no other bank line accounts for.
     */
    public function handBankPaymentOf(Order $order, BankTransaction $bankTransaction, float $received): ?int
    {
        return Payment::query()
            ->whereIn('payments.id', DB::table('model_has_payments')->where('model_type', 'Order')->where('model_id', $order->id)->select('payment_id'))
            ->where('payments.currency_id', $bankTransaction->currency_id)
            ->where('payments.status', PaymentStatusEnum::SUCCESS)
            ->whereNot('payments.state', PaymentStateEnum::CANCELLED)
            ->whereHas('paymentAccount', fn ($query) => $query->where('type', PaymentAccountTypeEnum::BANK))
            ->whereRaw('abs(payments.amount - ?) <= 0.01', [$received])
            ->whereBetween('payments.date', [$bankTransaction->booked_at->copy()->subDays(3), $bankTransaction->booked_at->copy()->addDays(30)])
            ->whereNotIn('payments.id', BankTransaction::whereNotNull('payment_id')->where('id', '!=', $bankTransaction->id)->select('payment_id'))
            ->value('payments.id');
    }

    /**
     * @return list<string> the words of a name, lower-cased, without legal forms or single letters ("s. r. o.")
     */
    public function nameWords(?string $name): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower(str_replace('.', '', (string)$name)), -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_filter($words, fn (string $word) => mb_strlen($word) > 1 && !in_array($word, self::LEGAL_FORM_WORDS, true)));
    }

    /**
     * The words of one name start the other, and those shared words come to 5 letters or more.
     *
     * @param list<string> $payer
     * @param list<string> $customer
     */
    private function namesAlike(array $payer, array $customer): bool
    {
        [$shorter, $longer] = count($payer) <= count($customer) ? [$payer, $customer] : [$customer, $payer];

        return $shorter && array_slice($longer, 0, count($shorter)) === $shorter && mb_strlen(implode('', $shorter)) >= 5;
    }

    /** @var array<string, Customer|null> */
    private array $onlyCustomerNamed = [];

    /**
     * The one customer of the organisation the payer names, or null when no customer or several start with the
     * payer's first word. The database only narrows the search to names holding that word, also spelt with dots or
     * spaces between its letters ("M.A.H.O.N.I"), and more than a hundred is taken as several; the words are compared
     * here, as namesAlike does.
     *
     * @param list<string> $payer
     */
    private function onlyCustomerNamed(int $organisationId, array $payer): ?Customer
    {
        $key = $organisationId.'|'.implode(' ', $payer);
        if (array_key_exists($key, $this->onlyCustomerNamed)) {
            return $this->onlyCustomerNamed[$key];
        }

        return $this->onlyCustomerNamed[$key] = (function () use ($organisationId, $payer) {
            $letters  = mb_str_split($payer[0]);
            $spellings = array_unique(['%'.$payer[0].'%', '%'.implode('.', $letters).'%', '%'.implode(' ', $letters).'%']);
            $holding  = Customer::where('organisation_id', $organisationId)
                ->where(function ($query) use ($spellings) {
                    foreach (['company_name', 'name', 'contact_name'] as $column) {
                        foreach ($spellings as $spelling) {
                            $query->orWhereRaw("lower($column::text) COLLATE \"C\" like ?", [$spelling]);
                        }
                    }
                })
                ->limit(101)
                ->get(['id', 'name', 'company_name', 'contact_name']);
            if ($holding->count() > 100) {
                return null;
            }

            $startingWithIt = $holding->filter(fn (Customer $customer) => collect([$customer->company_name, $customer->name, $customer->contact_name])
                ->contains(fn (?string $name) => ($this->nameWords($name)[0] ?? null) === $payer[0]));
            if ($startingWithIt->count() !== 1) {
                return null;
            }
            $customer = $startingWithIt->first();

            return collect([$customer->company_name, $customer->name, $customer->contact_name])
                ->contains(fn (?string $name) => $this->namesAlike($payer, $this->nameWords($name))) ? $customer : null;
        })();
    }

    /**
     * Checkout.com pays out the card payments it collected, less its fees, in one transfer per day and currency from
     * Checkout SAS, referenced with its 12 character payout id (some banks put a space inside it). Those payments are
     * already on their orders, so the line pays no order.
     */
    public function cardProcessorPayoutId(BankTransaction $bankTransaction): ?string
    {
        if (!preg_match('/^checkout sas\b/i', (string)$bankTransaction->counterparty_name)) {
            return null;
        }
        $payoutId = strtoupper(str_replace(' ', '', (string)$bankTransaction->reference));

        return preg_match('/^[0-9A-Z]{12}$/', $payoutId) ? $payoutId : null;
    }

    /**
     * PastPay's fees on the payouts it has sent us, per currency: its rates (60 and 30 day terms, under each contract
     * so far), the fixed fees it may also keep from a transfer, how close each order's share comes (forints are whole)
     * and how many orders one transfer has been seen to pay. Only forints and lei come several to a transfer; with the
     * many rates and orders of the other currencies a sum of a few totals would fit by chance.
     */
    public const array PASTPAY_FEES = [
        'HUF'     => ['rates' => [0.031, 0.057], 'fixed' => [0], 'tolerance' => 1.0, 'max_orders' => 4],
        'RON'     => ['rates' => [0.0525, 0.0285], 'fixed' => [0, 18.80], 'tolerance' => 0.01, 'max_orders' => 4],
        'PLN'     => ['rates' => [0.0485, 0.0425, 0.022], 'fixed' => [0], 'tolerance' => 0.01, 'max_orders' => 1],
        'default' => ['rates' => [0.0425, 0.022, 0.046, 0.033, 0.0185, 0.0356, 0.0197, 0.0256], 'fixed' => [0], 'tolerance' => 0.01, 'max_orders' => 1],
    ];

    /** ponytail: several orders in one transfer are only looked for among this many candidates (forints and lei have had 9 at most); beyond it a chance fit gets likely and the search slow. */
    public const int PASTPAY_MULTI_ORDER_POOL = 20;

    /**
     * PastPay pays the orders it financed, their totals less its fee, referenced only with our own tax number and the
     * payout date: usually one order per transfer, in HUF and RON sometimes up to four. The orders are the one set of
     * PastPay orders from the last 90 days, not claimed by another payout line, whose totals less PastPay's fees are
     * what arrived. Their PastPay payments are already on the orders, so like a card payout the line pays nothing; it
     * only records which payments it settled.
     *
     * @return array{0: BankTransactionMatchStateEnum, 1: Order|null, 2: array<string, mixed>}
     */
    private function decidePastpayPayout(BankTransaction $bankTransaction): array
    {
        $received   = round((float)$bankTransaction->amount, 2);
        $fees       = self::PASTPAY_FEES[$bankTransaction->currency?->code] ?? self::PASTPAY_FEES['default'];
        $candidates = Payment::query()
            ->join('payment_accounts', 'payment_accounts.id', 'payments.payment_account_id')
            ->join('model_has_payments', fn ($join) => $join->on('model_has_payments.payment_id', 'payments.id')->where('model_has_payments.model_type', 'Order'))
            ->join('orders', 'orders.id', 'model_has_payments.model_id')
            ->where('payment_accounts.type', PaymentAccountTypeEnum::PASTPAY)
            ->where('payments.organisation_id', $bankTransaction->organisation_id)
            ->where('payments.currency_id', $bankTransaction->currency_id)
            ->where('payments.status', PaymentStatusEnum::SUCCESS)
            ->whereNot('payments.state', PaymentStateEnum::CANCELLED)
            ->where('payments.amount', '>', 0)
            ->whereBetween('payments.date', [$bankTransaction->booked_at->copy()->subDays(90), $bankTransaction->booked_at])
            ->get(['payments.id', 'payments.payment_account_id', 'orders.id as order_id', 'orders.reference as order_reference', 'orders.total_amount'])
            ->unique('id');
        $claimed    = BankTransaction::where('organisation_id', $bankTransaction->organisation_id)
            ->where('match_state', BankTransactionMatchStateEnum::CARD_PROCESSOR_PAYOUT)
            ->where('id', '!=', $bankTransaction->id)
            ->where('match_data->provider', 'pastpay')
            ->pluck('match_data')
            ->flatMap(fn ($matchData) => (is_array($matchData) ? $matchData : json_decode((string)$matchData, true))['payment_ids'] ?? [])
            ->flip();
        $candidates = $candidates->reject(fn (Payment $payment) => $claimed->has($payment->id))
            ->sortBy(fn (Payment $payment) => (float)$payment->total_amount)
            ->values()
            ->all();

        $solutions = [];
        $maxOrders = count($candidates) <= self::PASTPAY_MULTI_ORDER_POOL ? $fees['max_orders'] : 1;
        for ($size = 1; $size <= $maxOrders; $size++) {
            $this->searchPastpayPayout($candidates, 0, $size, [], 0.0, $received, $fees, $solutions);
        }

        if (count($solutions) !== 1) {
            return [BankTransactionMatchStateEnum::UNMATCHED, null, [
                'reason'      => $solutions ? 'PastPay payout, several PastPay orders of this amount' : 'PastPay payout, no PastPay order of this amount',
                'payment_ids' => collect($solutions)->flatMap(fn (array $solution) => collect($solution['picks'])->pluck('payment.id'))->unique()->values()->all(),
            ]];
        }

        ['picks' => $picks, 'fixed' => $fixed] = reset($solutions);
        $payments = collect($picks)->pluck('payment');
        $gross    = round($payments->sum(fn (Payment $payment) => (float)$payment->total_amount), 2);

        return [BankTransactionMatchStateEnum::CARD_PROCESSOR_PAYOUT, count($picks) === 1 ? Order::find($payments->first()->order_id) : null, [
            'provider'           => 'pastpay',
            'reason'             => null,
            'reconciled_at'      => now()->toIso8601String(),
            'fee_rate'           => count($picks) === 1 ? $picks[0]['rate'] : null,
            'fee_rates'          => collect($picks)->mapWithKeys(fn (array $pick) => [$pick['payment']->order_reference => $pick['rate']])->all(),
            'fixed_fee'          => $fixed,
            'payout_total'       => $received,
            'gross'              => $gross,
            'processor_fees'     => round($gross - $received, 2),
            'bank_fee'           => 0,
            'payment_ids'        => $payments->pluck('id')->all(),
            'order_ids'          => $payments->pluck('order_id')->all(),
            'order_references'   => $payments->pluck('order_reference')->all(),
            'payments_in_payout' => count($picks),
            'refunds_in_payout'  => 0,
            'payments_missing'   => [],
            'payment_account_id' => $payments->first()->payment_account_id,
        ]];
    }

    /**
     * Collects, keyed by their payment ids, the sets of $size candidates (sorted by total) whose totals less one of
     * PastPay's rates each, less one of its fixed fees, come to what arrived. Every size is searched, so a set is only
     * taken when no set of another size fits too.
     *
     * @param  list<Payment>  $candidates
     * @param  list<array{payment: Payment, rate: float}>  $picks
     * @param  array{rates: list<float>, fixed: list<float>, tolerance: float}  $fees
     * @param  array<string, array{picks: list<array{payment: Payment, rate: float}>, fixed: float}>  $solutions
     */
    private function searchPastpayPayout(array $candidates, int $from, int $size, array $picks, float $sum, float $received, array $fees, array &$solutions): void
    {
        if (count($picks) === $size) {
            foreach ($fees['fixed'] as $fixed) {
                if (round(abs($sum - $fixed - $received), 2) <= $fees['tolerance'] * $size) {
                    $solutions[collect($picks)->pluck('payment.id')->sort()->implode(',')] ??= ['picks' => $picks, 'fixed' => $fixed];
                }
            }

            return;
        }

        $ceiling = $received + max($fees['fixed']) + $fees['tolerance'] * $size;
        for ($i = $from; $i < count($candidates); $i++) {
            if ($sum + (float)$candidates[$i]->total_amount * (1 - max($fees['rates'])) > $ceiling) {
                break;
            }
            foreach ($fees['rates'] as $rate) {
                $net = round((float)$candidates[$i]->total_amount * (1 - $rate), 2);
                if ($sum + $net <= $ceiling) {
                    $this->searchPastpayPayout($candidates, $i + 1, $size, [...$picks, ['payment' => $candidates[$i], 'rate' => $rate]], $sum + $net, $received, $fees, $solutions);
                }
            }
        }
    }

    public const float ORDERCHAMP_TOLERANCE = 0.50;

    public const int ORDERCHAMP_DAYS = 75;

    /**
     * Orderchamp pays weekly per entity ("Orderchamp NL payment: STL233240-1"), naming its own payout number, never
     * the orders, and staff record each order paid by hand. A payout is linked only when it is surely one order: the
     * entity's customer (named "Orderchamp … (NL)") has exactly one order from the last 75 days, settled and claimed by
     * no other line, within 0.50 of the amount, and no two or three such orders add up to it as well. Anything else
     * stays unmatched for staff.
     *
     * @return array{0: BankTransactionMatchStateEnum, 1: Order|null, 2: array<string, mixed>}
     */
    private function decideOrderchampPayout(BankTransaction $bankTransaction): array
    {
        $settled = $this->decideOrderchampSettlement($bankTransaction);
        if ($settled) {
            return $settled;
        }

        $received = round((float)$bankTransaction->amount, 2);
        if (!preg_match('/orderchamp ([A-Z]{2}) payment/i', (string)$bankTransaction->reference, $matches)) {
            return [BankTransactionMatchStateEnum::UNMATCHED, null, ['provider' => 'orderchamp', 'reason' => 'Orderchamp payout without its country']];
        }
        $country = strtolower($matches[1]);

        $customerIds = Customer::where('organisation_id', $bankTransaction->organisation_id)
            ->whereRaw('lower(name::text) like ?', ['orderchamp%('.$country.')'])
            ->pluck('id');

        $claimed = BankTransaction::where('id', '!=', $bankTransaction->id)
            ->whereNotNull('order_id')
            ->whereIn('match_state', [BankTransactionMatchStateEnum::ALREADY_PAID, BankTransactionMatchStateEnum::MATCHED])
            ->select('order_id');

        $candidates = Order::whereIn('customer_id', $customerIds)
            ->where('currency_id', $bankTransaction->currency_id)
            ->whereNotIn('state', [OrderStateEnum::CANCELLED, OrderStateEnum::CREATING])
            ->whereBetween('date', [$bankTransaction->booked_at->copy()->subDays(self::ORDERCHAMP_DAYS), $bankTransaction->booked_at])
            ->whereNotIn('id', $claimed)
            ->get()
            ->filter(fn (Order $order) => $order->amountStillToPay() <= 0.01)
            ->values();

        $fits = [];
        foreach ([1, 2, 3] as $size) {
            foreach ($this->combinations($candidates->all(), $size) as $orders) {
                if (abs(round(collect($orders)->sum('total_amount') - $received, 2)) <= self::ORDERCHAMP_TOLERANCE) {
                    $fits[] = $orders;
                }
            }
        }

        if (count($fits) !== 1 || count($fits[0]) !== 1) {
            return [BankTransactionMatchStateEnum::UNMATCHED, null, [
                'provider' => 'orderchamp',
                'reason'   => $fits ? 'several Orderchamp orders could make this amount' : 'no Orderchamp order of this amount',
                'order_ids' => collect($fits)->flatten()->pluck('id')->unique()->values()->all(),
            ]];
        }

        $order = $fits[0][0];

        return [BankTransactionMatchStateEnum::ALREADY_PAID, $order, [
            'provider'   => 'orderchamp',
            'reason'     => 'the only Orderchamp order of this amount, already paid by hand',
            'owed'       => round((float)$order->total_amount, 2),
            'received'   => $received,
            'difference' => round($received - (float)$order->total_amount, 2),
        ]];
    }

    /**
     * With the organisation connected to Orderchamp, the settlement the line names says exactly which orders it pays.
     * Orders imported from Orderchamp carry no payment and become paid by the marketplace, all of them on this one
     * line; orders keyed in by hand and paid by hand (their payment referenced with the Orderchamp number) make the
     * line already paid. A settlement Orderchamp cannot find falls back to matching by amount; an API failure throws, so
     * the line waits in review instead of being guessed by amount.
     *
     * @return array{0: BankTransactionMatchStateEnum, 1: Order|null, 2: array<string, mixed>}|null
     */
    private function decideOrderchampSettlement(BankTransaction $bankTransaction): ?array
    {
        if (!preg_match('/\b(STL\d+)/i', (string)$bankTransaction->reference, $matches)) {
            return null;
        }
        $settlementNumber = strtoupper($matches[1]);

        $settlement = null;
        $shop       = null;
        foreach (Shop::where('organisation_id', $bankTransaction->organisation_id)->whereNotNull('settings->orderchamp->access_token')->get() as $shop) {
            $settlement = GetOrderchampSettlement::run($shop, $settlementNumber);
            if ($settlement) {
                break;
            }
        }
        if (!$settlement || !$settlement['orders']) {
            return null;
        }

        $orderNumbers = array_keys($settlement['orders']);
        $orders       = Order::where('shop_id', $shop->id)->whereIn('external_id', $orderNumbers)->get()->keyBy('external_id');
        $handKeyed    = DB::table('payments')
            ->join('model_has_payments', fn ($join) => $join->on('model_has_payments.payment_id', 'payments.id')->where('model_has_payments.model_type', 'Order'))
            ->where('payments.organisation_id', $bankTransaction->organisation_id)
            ->whereIn('payments.reference', array_diff($orderNumbers, $orders->keys()->all()))
            ->pluck('model_has_payments.model_id', 'payments.reference');
        foreach ($handKeyed as $orderNumber => $orderId) {
            $orders->put($orderNumber, Order::find($orderId));
        }

        $received  = round((float)$bankTransaction->amount, 2);
        $matchData = [
            'provider'          => 'orderchamp',
            'settlement'        => $settlement['number'],
            'order_ids'         => $orders->pluck('id')->values()->all(),
            'order_references'  => $orders->pluck('reference')->values()->all(),
            'orderchamp_orders' => $orderNumbers,
            'owed'              => $settlement['amount'],
            'received'          => $received,
            'difference'        => round($received - $settlement['amount'], 2),
            'commission'        => round($orders->sum(fn (Order $order) => (float)$order->commission_amount), 2),
        ];
        $firstOrder = $orders->first();

        $missing = array_diff($orderNumbers, $orders->keys()->all());
        if ($missing) {
            return [BankTransactionMatchStateEnum::UNMATCHED, null, array_merge($matchData, ['reason' => 'Orderchamp orders not found: '.implode(', ', $missing)])];
        }

        $imported = $orders->filter(fn (Order $order) => $order->isFromOrderchamp() && $this->successfulPayments($order)->doesntExist());
        $paid     = $orders->filter(fn (Order $order) => !$order->isFromOrderchamp() && $order->amountStillToPay() <= 0.01);
        $otherPayout = $orders->contains(fn (Order $order) => BankTransaction::paidByMarketplaceFor($order->id)->where('id', '!=', $bankTransaction->id)->exists());

        $reason = match (true) {
            $orders->contains(fn (Order $order) => $order->currency_id !== $bankTransaction->currency_id) => 'currency differs from the orders',
            $orders->contains(fn (Order $order) => $order->state === OrderStateEnum::CANCELLED) => 'an order of the settlement is cancelled',
            $otherPayout => 'another marketplace payout is already on these orders',
            abs($matchData['difference']) >= 0.01 => 'the transfer is not the settlement amount',
            default => null,
        };

        return match (true) {
            $reason !== null => [BankTransactionMatchStateEnum::REVIEW, $firstOrder, array_merge($matchData, ['reason' => $reason])],
            $imported->count() === $orders->count() => [BankTransactionMatchStateEnum::PAID_BY_MARKETPLACE, $firstOrder, $matchData],
            $paid->count() === $orders->count() => [BankTransactionMatchStateEnum::ALREADY_PAID, $firstOrder, array_merge($matchData, ['reason' => 'Orderchamp orders already paid by hand'])],
            default => [BankTransactionMatchStateEnum::REVIEW, $firstOrder, array_merge($matchData, ['reason' => 'the settlement mixes orders paid by hand and orders to be paid by Orderchamp'])],
        };
    }

    /**
     * @param list<Order> $items
     *
     * @return \Generator<list<Order>>
     */
    private function combinations(array $items, int $size, int $from = 0): \Generator
    {
        if ($size === 0) {
            yield [];

            return;
        }
        for ($i = $from; $i <= count($items) - $size; $i++) {
            foreach ($this->combinations($items, $size - 1, $i + 1) as $rest) {
                yield [$items[$i], ...$rest];
            }
        }
    }

    /**
     * Faire pays each order in its own transfer, referenced "Faire <order code>". GBP payouts come through Adyen,
     * referenced "FAIRE <order code>" with two more characters glued on.
     */
    public function marketplaceOrderReference(BankTransaction $bankTransaction): ?string
    {
        $counterpartyName = (string)$bankTransaction->counterparty_name;
        $pattern          = match (true) {
            (bool)preg_match('/^faire\b/i', $counterpartyName) => '/(?<![A-Za-z0-9])Faire ([A-Za-z0-9]{8,12})(?![A-Za-z0-9])/i',
            (bool)preg_match('/^adyen\b/i', $counterpartyName) => '/(?<![A-Za-z0-9])Faire ([A-Za-z0-9]{10})[A-Za-z0-9]{2}(?![A-Za-z0-9])/i',
            default => null,
        };

        return $pattern && preg_match($pattern, (string)$bankTransaction->reference, $matches)
            ? strtoupper($matches[1])
            : null;
    }

    /**
     * Faire keeps the shipping it charged the retailer on its own label, as it paid for the label, so
     * that shipping is not in its payout, while the VAT on it is (HELP-5093). Its label shipments are
     * the '-faire' shippers.
     */
    public function getMarketplacePayoutOwed(Order $order): float
    {
        $isOnFaireLabel = $order->deliveryNotes()
            ->whereHas('shipments', fn ($query) => $query->whereHas('shipper', fn ($shipperQuery) => $shipperQuery->where('code', 'like', '%-faire')))
            ->exists();

        return round((float)$order->total_amount - (float)$order->commission_amount - ($isOnFaireLabel ? (float)$order->shipping_amount : 0), 2);
    }

    /**
     * A marketplace payout pays its order whatever the amount: the marketplace decides what it pays. No customer
     * payment is recorded, as the retailer paid the marketplace. The difference from what the marketplace owes is
     * kept on the line, to report payouts that came in short.
     *
     * @return array{0: BankTransactionMatchStateEnum, 1: Order|null, 2: array<string, mixed>}
     */
    private function decideMarketplacePayout(BankTransaction $bankTransaction, string $orderReference): array
    {
        $order = Order::where('organisation_id', $bankTransaction->organisation_id)
            ->where('reference', $orderReference)
            ->whereHas('shop', fn ($query) => $query->where('type', ShopTypeEnum::EXTERNAL))
            ->get()
            ->first(fn (Order $order) => $order->shop->isFaire());
        if (!$order) {
            return [BankTransactionMatchStateEnum::UNMATCHED, null, ['reason' => 'marketplace order not found', 'tokens' => [$orderReference]]];
        }

        $received  = round((float)$bankTransaction->amount, 2);
        $owed      = $this->getMarketplacePayoutOwed($order);
        $matchData = ['owed' => $owed, 'received' => $received, 'difference' => round($received - $owed, 2), 'commission' => round((float)$order->commission_amount, 2)];

        $otherPayout = BankTransaction::where('order_id', $order->id)
            ->where('id', '!=', $bankTransaction->id)
            ->where('match_state', BankTransactionMatchStateEnum::PAID_BY_MARKETPLACE)
            ->exists();

        $reason = match (true) {
            $order->currency_id !== $bankTransaction->currency_id => 'currency differs from the order',
            $order->state === OrderStateEnum::CANCELLED => 'order cancelled',
            $otherPayout => 'another marketplace payout is already on this order',
            default => null,
        };

        return $reason
            ? [BankTransactionMatchStateEnum::REVIEW, $order, array_merge($matchData, ['reason' => $reason])]
            : [BankTransactionMatchStateEnum::PAID_BY_MARKETPLACE, $order, $matchData];
    }

    /**
     * A Faire order reads as paid by the marketplace only while a payout line is linked to it, so it is worked out
     * again whenever a line is linked or its decision is forgotten.
     *
     * @param array<int, int|null> $orderIds
     */
    public function refreshMarketplaceOrders(array $orderIds): void
    {
        foreach (Order::whereIn('id', array_filter($orderIds))->get() as $order) {
            try {
                UpdateOrderPaymentsStatus::run($order);
            } catch (Throwable $exception) {
                Sentry::captureException($exception);
            }
        }
    }

    private function successfulPayments(Order $order): \Illuminate\Database\Eloquent\Relations\MorphToMany
    {
        return $order->payments()
            ->where('payments.status', PaymentStatusEnum::SUCCESS)
            ->whereNot('payments.state', PaymentStateEnum::CANCELLED)
            ->whereHas('paymentAccount', fn ($query) => $query->whereNot('type', PaymentAccountTypeEnum::BANK_FEE));
    }

    public const float DEFAULT_FEE_CEILING_EUR = 10;

    public const float OVERPAY_CEILING_EUR = 5;

    /** @var array<int, float> */
    private array $euroRates = [];

    /**
     * Banks take small fees off incoming transfers (0.2-0.8% seen on Wise): accept up to 1% short, never more than the
     * connection's ceiling (10 EUR by default, the largest fee seen was 9.95) in the line's currency. A line short by more goes to review.
     */
    public function feeTolerance(float $owed, BankTransaction $bankTransaction): float
    {
        $ceilingEur = (float)($bankTransaction->bankConnection->settings['fee_ceiling_eur'] ?? self::DEFAULT_FEE_CEILING_EUR);

        return round(min($owed * 0.01, $ceilingEur * $this->euroRate($bankTransaction)), 2);
    }

    /**
     * A transfer rounded up (whole forints) pays the order on its own when it is over by at most 0.5%, never more
     * than 5 EUR in the line's currency; the extra stays on the order. A bigger overpayment goes to review.
     */
    public function overpayTolerance(float $owed, BankTransaction $bankTransaction): float
    {
        return round(min($owed * 0.005, self::OVERPAY_CEILING_EUR * $this->euroRate($bankTransaction)), 2);
    }

    private function euroRate(BankTransaction $bankTransaction): float
    {
        return $this->euroRates[$bankTransaction->currency_id] ??= (function () use ($bankTransaction) {
            $euro = Currency::where('code', 'EUR')->firstOrFail();

            return (float)($bankTransaction->currency_id === $euro->id ? 1.0 : GetCurrencyExchange::run($euro, $bankTransaction->currency));
        })();
    }

    /**
     * Customers often quote the invoice instead of the order (ARi2216969 for order AR26463): the order of the shop
     * invoice of that number. Fulfilment invoices have no order and are decided by decideInvoice.
     *
     * @param list<string> $tokens
     *
     * @return Collection<int, Order>
     */
    private function invoicedOrders(BankTransaction $bankTransaction, array $tokens): Collection
    {
        $invoiceReferences = array_values(array_filter(array_map(fn (string $token) => preg_match('/^([A-Z]{1,4})I([0-9]+)$/', $token, $match) ? $match[1].'i'.$match[2] : null, $tokens)));
        if (!$invoiceReferences) {
            return collect();
        }

        return Order::where('organisation_id', $bankTransaction->organisation_id)
            ->whereIn('id', Invoice::where('organisation_id', $bankTransaction->organisation_id)
                ->where('type', InvoiceTypeEnum::INVOICE)
                ->whereIn('reference', $invoiceReferences)
                ->whereNotNull('order_id')
                ->select('order_id'))
            ->get();
    }

    /**
     * Czech and Slovak payers (and DPD CZ cash on delivery) put the order number without its shop prefix in the
     * variable symbol (VS 20921 for CZ20921), which Fio keeps in column 5 and Tatra in variableSymbol. It names the orders of this organisation
     * in the line's currency whose number is a prefix and those digits; when several shops have that number, the one order owing exactly the
     * amount received (DPD SK pays SK29284 as VS 29284 while AWS29284 and FR29284 exist too), else the one whose total is that amount
     * rounded to 5 cents, as cash on delivery is (113.00 for SK24958 of 112.98, already paid), else the one already paid that amount (DPD
     * collected 327.71 on SK26391 of 344.49). Some payers write the symbols into the message instead, as /VS29298/SS/KS.
     *
     * @return list<string>
     */
    public function variableSymbolOrderReferences(BankTransaction $bankTransaction): array
    {
        preg_match('~/VS([0-9]{3,8})(?:/|$)~i', (string)$bankTransaction->reference, $referenceSymbol);
        $variableSymbol = (string)($bankTransaction->data['movement']['column5']['value'] ?? $bankTransaction->data['transaction']['variableSymbol'] ?? null) ?: ($referenceSymbol[1] ?? '');
        if (!preg_match('/^[0-9]{3,8}$/', $variableSymbol)) {
            return [];
        }

        $orders = Order::where('organisation_id', $bankTransaction->organisation_id)
            ->where('currency_id', $bankTransaction->currency_id)
            ->whereRaw('reference ~ ?', ['^[A-Z]{2,5}'.$variableSymbol.'$'])
            ->get(['reference', 'total_amount', 'payment_amount']);

        $received        = (float)$bankTransaction->amount;
        $owingThisAmount = $orders->filter(fn (Order $order) => abs((float)$order->total_amount - (float)$order->payment_amount - $received) <= 0.01);
        $ofThisTotal     = $orders->filter(fn (Order $order) => abs((float)$order->total_amount - $received) <= 0.05);
        $paidThisAmount  = $orders->filter(fn (Order $order) => abs((float)$order->payment_amount - $received) <= 0.05);

        return (match (true) {
            $owingThisAmount->count() === 1 => $owingThisAmount,
            $ofThisTotal->count() === 1 => $ofThisTotal,
            $paidThisAmount->count() === 1 => $paidThisAmount,
            default => $orders,
        })->pluck('reference')->values()->all();
    }

    /**
     * Slovak payment symbols written into the message (/VSSK29298/SS/KS, as GLS SK pays cash on delivery) lose their
     * VS, SS and KS markers first, so the order number stands on its own.
     *
     * @return list<string> upper-cased order-number-shaped words, e.g. PL31515 or DEU123456; customers sometimes write PL 31515 or PL-31515
     */
    public function orderReferenceTokens(?string $reference): array
    {
        $reference = preg_replace('~/(?:VS|SS|KS)(?=[A-Za-z0-9])~i', '/ ', (string)$reference);
        preg_match_all('/(?<![A-Za-z0-9])([A-Za-z]{2,5})[ -]?([0-9]{3,8})(?![A-Za-z0-9])/', (string)$reference, $matches, PREG_SET_ORDER);
        preg_match_all('/(?<![A-Za-z0-9])([A-Za-z]{1,4}[iI])([0-9]{2,4}) ([0-9]{2,4})(?![A-Za-z0-9])/', (string)$reference, $spacedInvoices, PREG_SET_ORDER);

        return array_values(array_unique(array_merge(
            array_map(fn (array $match) => strtoupper($match[1].$match[2]), $matches),
            array_map(fn (array $match) => strtoupper($match[1].$match[2].$match[3]), $spacedInvoices)
        )));
    }

    public function asCommand(Command $command): int
    {
        Nightwatch::dontSample();

        $bankConnection = BankConnection::findOrFail($command->argument('bankConnection'));

        $lock = Cache::lock('bank-connection-sync:'.$bankConnection->id, 6 * 3600);
        if (!$lock->get()) {
            $command->error('This bank connection is syncing, try again later');

            return 1;
        }

        try {
            $forgottenMarketplaceOrderIds = [];
            if ($command->option('reset')) {
                $forgottenMarketplaceOrderIds = BankTransaction::where('bank_connection_id', $bankConnection->id)
                    ->where('match_state', BankTransactionMatchStateEnum::PAID_BY_MARKETPLACE)
                    ->whereNull('payment_id')
                    ->get()
                    ->flatMap(fn (BankTransaction $bankTransaction) => $bankTransaction->settledOrderIds())
                    ->all();
                BankTransaction::where('bank_connection_id', $bankConnection->id)
                    ->whereIn('provider_type', self::CUSTOMER_TRANSFER_TYPES)
                    ->whereNull('payment_id')
                    ->where(fn ($query) => $query->whereNull('match_state')->orWhere('match_state', '!=', BankTransactionMatchStateEnum::DISMISSED))
                    ->whereNull('match_data->dismissed_at')
                    ->update(['match_state' => null, 'order_id' => null, 'match_data' => '{}', 'matched_at' => null]);
            }

            if ($command->option('unmatched')) {
                BankTransaction::where('bank_connection_id', $bankConnection->id)
                    ->whereNull('payment_id')
                    ->where('match_state', BankTransactionMatchStateEnum::UNMATCHED)
                    ->update(['match_state' => null, 'order_id' => null, 'match_data' => '{}', 'matched_at' => null]);
            }

            foreach ($this->handle($bankConnection) as $state => $lines) {
                $command->info("$state: $lines");
            }
            $this->refreshMarketplaceOrders($forgottenMarketplaceOrderIds);
        } finally {
            $lock->release();
        }

        return 0;
    }
}
