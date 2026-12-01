<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 12 Nov 2026 15:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Accounting\BankTransaction;

use App\Actions\Accounting\Traits\AuthorizesAccountingEdit;
use App\Actions\OrgAction;
use App\Enums\Accounting\BankTransaction\BankTransactionDirectionEnum;
use App\Enums\Accounting\BankTransaction\BankTransactionMatchStateEnum;
use App\Enums\Accounting\BankTransaction\BankTransactionStatusEnum;
use App\Models\Accounting\BankTransaction;
use App\Models\Accounting\Invoice;
use App\Models\Accounting\Payment;
use App\Models\CRM\Customer;
use App\Models\Ordering\Order;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

/**
 * From the bank review queue: the line pays no order (a marketplace payout, a refund) and leaves the queue with the
 * reason, or, marked already paid, its order or fulfilment invoice already carries the payment staff recorded by hand. Matching never takes it
 * up again.
 */
class DismissBankTransaction extends OrgAction
{
    use AuthorizesAccountingEdit;

    private ?User $user = null;

    public function handle(BankTransaction $bankTransaction, array $modelData): BankTransaction
    {
        return DB::transaction(function () use ($bankTransaction, $modelData) {
            $bankTransaction = BankTransaction::lockForUpdate()->findOrFail($bankTransaction->id);

            $alreadyPaid = (bool) ($modelData['already_paid'] ?? false);
            $namedOrder  = $alreadyPaid && isset($modelData['order_id'])
                && in_array($bankTransaction->match_state, [BankTransactionMatchStateEnum::UNMATCHED, BankTransactionMatchStateEnum::REVIEW, BankTransactionMatchStateEnum::MATCHED], true)
                ? Order::where('organisation_id', $bankTransaction->organisation_id)->lockForUpdate()->find($modelData['order_id'])
                : null;
            if ($alreadyPaid && isset($modelData['order_id']) && !$namedOrder) {
                throw ValidationException::withMessages(['note' => __('This order cannot be used for this bank payment')]);
            }
            $namedInvoice = $alreadyPaid && isset($modelData['invoice_id']) ? $this->pickedInvoice($bankTransaction, $modelData['invoice_id']) : null;
            if ($namedOrder) {
                ($modelData['from_suggestion'] ?? false)
                    ? $this->checkHandPaymentOn($namedOrder, $bankTransaction)
                    : $this->checkPickedOrder($namedOrder, $bankTransaction);
                $bankTransaction->order_id = $namedOrder->id;
                $bankTransaction->setRelation('order', $namedOrder);
            }

            $problem = match (true) {
                $bankTransaction->payment_id !== null => __('This bank payment is already recorded on an order'),
                $bankTransaction->direction !== BankTransactionDirectionEnum::IN || $bankTransaction->status !== BankTransactionStatusEnum::BOOKED => __('Only money received and booked by the bank is reviewed here'),
                $namedInvoice !== null => null,
                $alreadyPaid && !$bankTransaction->order => __('No order is named in this bank payment'),
                $alreadyPaid && $bankTransaction->order->payment_amount <= 0 => __('No payment is recorded on :order yet', ['order' => $bankTransaction->order->reference]),
                default => null,
            };
            if ($problem) {
                throw ValidationException::withMessages(['note' => $problem]);
            }

            $bankTransaction->update([
                'match_state' => $alreadyPaid ? BankTransactionMatchStateEnum::ALREADY_PAID : BankTransactionMatchStateEnum::DISMISSED,
                'order_id'    => $namedInvoice ? null : $bankTransaction->order_id,
                'match_data'  => array_merge($namedInvoice ? $this->invoiceMatchData($namedInvoice, $bankTransaction) : Arr::except($bankTransaction->match_data, $namedOrder ? ['order_ids', 'reason'] : []), [
                    'dismissed_note' => $modelData['note'],
                    'dismissed_by'   => $this->user?->contact_name ?? $this->user?->username ?? 'staff',
                    'dismissed_at'   => now()->toIso8601String(),
                ]),
                'matched_at'  => now(),
            ]);
            $bankTransaction->recordDecision($alreadyPaid ? 'marked_already_paid' : 'set_aside', array_filter([
                'order'   => $namedInvoice ? null : $bankTransaction->order?->reference,
                'invoice' => $namedInvoice?->reference,
                'note'  => $modelData['note'],
            ]));

            return $bankTransaction;
        });
    }

    /**
     * Read again under its customer's lock, so a stale page cannot put a second transfer on the same hand payment.
     */
    private function pickedInvoice(BankTransaction $bankTransaction, int $invoiceId): Invoice
    {
        $invoices   = MatchBankTransactions::make()->handPaidFulfilmentInvoices($bankTransaction);
        $customerId = (clone $invoices)->whereKey($invoiceId)->value('customer_id');
        $invoice    = null;
        if ($customerId && in_array($bankTransaction->match_state, [BankTransactionMatchStateEnum::UNMATCHED, BankTransactionMatchStateEnum::REVIEW, BankTransactionMatchStateEnum::MATCHED], true)) {
            Customer::lockForUpdate()->findOrFail($customerId);
            $invoice = $invoices->find($invoiceId);
        }
        if (!$invoice) {
            throw ValidationException::withMessages(['note' => __('This invoice has no bank payment recorded by hand that is free for this one')]);
        }

        return $invoice;
    }

    /**
     * The line accounts for the hand payment of its amount, or for all of the invoice's when none is.
     *
     * @return array<string, mixed>
     */
    private function invoiceMatchData(Invoice $invoice, BankTransaction $bankTransaction): array
    {
        $received   = round((float)$bankTransaction->amount, 2);
        $sameAmount = $invoice->payments->first(fn (Payment $payment) => abs((float)$payment->amount - $received) <= 0.01);

        return [
            'customer_id'      => $invoice->customer_id,
            'invoice_ids'      => [$invoice->id],
            'matched_by'       => 'staff',
            'received'         => $received,
            'hand_payment_ids' => $sameAmount ? [$sameAmount->id] : $invoice->payments->pluck('id')->all(),
        ];
    }

    /**
     * Picking the order from a suggestion: decided again under the lock, it must still be the one order suggested as
     * already paid, so a stale page cannot put a second transfer on the same hand payment.
     */
    private function checkHandPaymentOn(Order $order, BankTransaction $bankTransaction): void
    {
        $stillSuggested = collect(MatchBankTransactions::make()->suggestedOrders($bankTransaction))
            ->contains(fn (array $suggestion) => $suggestion['id'] === $order->id && $suggestion['kind'] === 'already_paid');
        if (!$stillSuggested) {
            throw ValidationException::withMessages(['note' => __('No bank payment of this amount is recorded on :order for this payer', ['order' => $order->reference])]);
        }
    }

    /**
     * Picking the order by hand: a transfer of the same amount already paid onto the order, or already marked as paid on
     * it, means this one is a second transfer, not the payment recorded by hand.
     */
    private function checkPickedOrder(Order $order, BankTransaction $bankTransaction): void
    {
        $received = round((float)$bankTransaction->amount, 2);
        $problem  = match (true) {
            $order->currency_id !== $bankTransaction->currency_id => __(':order is in another currency', ['order' => $order->reference]),
            BankTransaction::where('id', '!=', $bankTransaction->id)
                ->where('direction', BankTransactionDirectionEnum::IN)
                ->where(fn ($query) => $query->where('match_state', BankTransactionMatchStateEnum::ALREADY_PAID)->orWhereNotNull('payment_id'))
                ->where(fn ($query) => $query->where('order_id', $order->id)->orWhereRaw("match_data->'order_ids' @> to_jsonb(?::bigint)", [$order->id]))
                ->whereBetween('amount', [$received - 0.01, $received + 0.01])
                ->exists() => __('Another bank payment of this amount is already marked as paid on :order', ['order' => $order->reference]),
            default => null,
        };
        if ($problem) {
            throw ValidationException::withMessages(['note' => $problem]);
        }
    }

    public function rules(): array
    {
        return [
            'note' => ['required', 'string', 'max:500'],
            'already_paid' => ['sometimes', 'boolean'],
            'order_id' => ['sometimes', 'nullable', 'integer'],
            'invoice_id' => ['sometimes', 'nullable', 'integer', 'prohibits:order_id'],
            'from_suggestion' => ['sometimes', 'boolean'],
        ];
    }

    public function asController(Organisation $organisation, BankTransaction $bankTransaction, ActionRequest $request): BankTransaction
    {
        $this->user = $request->user();
        $this->initialisation($organisation, $request);
        abort_unless($bankTransaction->organisation_id === $organisation->id, 404);

        return $this->handle($bankTransaction, $this->validatedData);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
