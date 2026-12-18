<?php

/*
 * author Arya Permana - Kirin
 * created on 04-07-2025-12h-40m
 * github: https://github.com/KirinZero0
 * copyright 2025
*/

namespace App\Actions\Ordering\Order;

use App\Actions\Accounting\EInvoice\SendEInvoice;
use App\Actions\Accounting\CreditTransaction\StoreCreditTransaction;
use App\Actions\Accounting\Invoice\CalculateInvoiceTotals;
use App\Actions\Accounting\Invoice\StoreInvoice;
use App\Actions\Accounting\Invoice\UpdateInvoicePaymentState;
use App\Actions\Accounting\InvoiceTransaction\ProcessStoredInvoiceTransactions;
use App\Actions\Accounting\InvoiceTransaction\StoreInvoiceTransaction;
use App\Actions\Accounting\InvoiceTransaction\StoreInvoiceTransactionFromAdjustment;
use App\Actions\Accounting\InvoiceTransaction\StoreInvoiceTransactionFromCharge;
use App\Actions\Accounting\InvoiceTransaction\StoreInvoiceTransactionFromShipping;
use App\Actions\Accounting\Payment\CancelPayment;
use App\Actions\Accounting\Payment\PastPay\FinalizeOrderWithPastpay;
use App\Models\Accounting\BankTransaction;
use App\Actions\Accounting\Payment\StorePayment;
use App\Actions\OrgAction;
use App\Actions\Traits\WithActionUpdate;
use App\Actions\Traits\WithLineTaxCategories;
use App\Enums\Accounting\CreditTransaction\CreditTransactionReasonEnum;
use App\Enums\Accounting\CreditTransaction\CreditTransactionTypeEnum;
use App\Enums\Accounting\Invoice\InvoiceTypeEnum;
use App\Enums\Accounting\Payment\PaymentStateEnum;
use App\Enums\Accounting\Payment\PaymentStatusEnum;
use App\Enums\Accounting\Payment\PaymentTypeEnum;
use App\Enums\Accounting\PaymentAccount\PaymentAccountTypeEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteTypeEnum;
use App\Enums\Dispatching\DeliveryNoteItem\DeliveryNoteItemStateEnum;
use App\Enums\Ordering\PreOrder\PreOrderStateEnum;
use App\Models\Accounting\Invoice;
use App\Models\Accounting\Payment;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Catalogue\Product;
use App\Models\Helpers\Address;
use App\Models\Helpers\TaxCategory;
use App\Models\Ordering\Adjustment;
use App\Models\Ordering\Order;
use App\Models\Accounting\CreditTransaction;
use App\Models\Ordering\PreOrder;
use App\Models\Ordering\Transaction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use App\Actions\Traits\Authorisations\Ordering\WithOrderPaymentAuthorisation;

class GenerateInvoiceFromOrder extends OrgAction
{
    use WithActionUpdate;
    use WithLineTaxCategories;
    use HasOrderHydrators;
    use WithOrderPaymentAuthorisation;
    /** HELP-5173: FinaliseOrder holds the customer's credit notice while the missing lines may still go out from the sister company's warehouse */
    public bool $holdCreditNotice = false;

    public bool $heldCreditNotice = false;

    public ?CreditTransaction $heldCreditTransaction = null;

    /** @var array<int, array{parts: Collection, sale: object|null, isIndivisible: bool}> */
    private array $loadedLines = [];

    /** @var array<int, array<string, mixed>> */
    private array $lineTotals = [];

    /**
     * HELP-4361. Once invoiced the "to be confirmed" shipping can no longer be entered, which
     * leaves the delivery note blocked from getting a label (HELP-4309). Orders without goods
     * to send have no delivery note and are not held.
     *
     * @throws \Throwable
     */
    public function handle(Order $order): Invoice
    {
        if ($order->deliveryNotes()->where('type', DeliveryNoteTypeEnum::ORDER)->exists()
            && UpdateOrderIsShippingTBC::make()->isAwaitingShippingAmount($order)) {
            throw ValidationException::withMessages([
                'shipping_tbc_amount' => __('The shipping of this order is to be confirmed. Enter the shipping amount agreed with the customer before invoicing.'),
            ]);
        }

        return DB::transaction(function () use ($order) {
            $order->setRawAttributes(Order::withTrashed()->lockForUpdate()->findOrFail($order->id)->getAttributes(), true);
            $billingAddress = $order->billingAddress;
            $updatedData    = [];

            /** HELP-5342: an invoice deleted to be re-issued follows the order's current addresses, e.g. a delivery moved to the UK */
            if ($order->awaitsReissuedInvoice()) {
                UpdateOrderReCalculateVAT::make()->handle($order);
                $order->unsetRelation('taxCategory');
            }

            $this->applyLineTaxCategories($order);
            $order->unsetRelation('transactions');

            /** @var DeliveryNote $deliveryNote */
            $deliveryNote = $order->deliveryNotes()->where('type', DeliveryNoteTypeEnum::ORDER)->where('state', '!=', DeliveryNoteItemStateEnum::CANCELLED)->first();

            $transactions = $this->loadTransactions($order, $deliveryNote);

            $quantitiesPicked = collect($this->loadedLines)->flatMap(fn (array $line) => $line['parts'])->pluck('quantity_picked');
            if ($deliveryNote?->hasNothingPicked($quantitiesPicked)) {
                throw ValidationException::withMessages([
                    'picking' => DeliveryNote::nothingPickedMessage(),
                ]);
            }

            $this->checkTaxCategories($transactions);
            $this->lineTotals = $this->recalculateTransactionsTotals($transactions->where('model_type', 'Product'), $deliveryNote);
            $hasItemsNotShipped = $transactions->where('model_type', 'Product')->contains(
                fn (Transaction $transaction) => !$transaction->is_gift
                    && round((float)$this->lineTotals[$transaction->id]['quantity'], 3) < round((float)$transaction->quantity_ordered + (float)$transaction->quantity_bonus, 3)
            );

            if ($deliveryNote) {
                $updatedData = $this->recalculateTotals($order, $deliveryNote, $transactions);
            }

            $orderNetAmount = Arr::get($updatedData, 'net_amount', $order->net_amount);
            $order->update([
                'net_amount'     => $orderNetAmount,
                'org_net_amount' => $orderNetAmount * $order->org_exchange,
                'grp_net_amount' => $orderNetAmount * $order->grp_exchange,
                'total_amount'   => Arr::get($updatedData, 'total_amount', $order->total_amount),
                'gross_amount' => Arr::get($updatedData, 'gross_amount', $order->gross_amount),
                'goods_amount' => Arr::get($updatedData, 'goods_amount', $order->goods_amount),
            ]);


            $invoiceData = [
                'in_process'                => false,
                'currency_id'               => $order->currency_id,
                'billing_address'           => new Address($billingAddress->getFields()),
                'type'                      => InvoiceTypeEnum::INVOICE,
                'net_amount'                => Arr::get($updatedData, 'net_amount', $order->net_amount),
                'total_amount'              => Arr::get($updatedData, 'total_amount', $order->total_amount),
                'gross_amount'              => Arr::get($updatedData, 'gross_amount', $order->gross_amount),
                'rental_amount'             => 0,
                'goods_amount'              => Arr::get($updatedData, 'goods_amount', $order->goods_amount),
                'services_amount'           => $order->services_amount,
                'charges_amount'            => $order->charges_amount,
                'shipping_amount'           => $order->shipping_amount,
                'insurance_amount'          => $order->insurance_amount,
                'packaging_amount'          => $order->packaging_amount,
                'leaflet_amount'            => $order->leaflet_amount,
                'amount_off'                => $order->amount_off,
                'tax_amount'                => Arr::get($updatedData, 'tax_amount', $order->tax_amount),
                'customer_sales_channel_id' => $order->customer_sales_channel_id,
                'platform_id'               => $order->platform_id,
                'shipping_zone_schema_id'   => $order->shipping_zone_schema_id,
                'shipping_zone_id'          => $order->shipping_zone_id,
                'has_insurance'             => $order->has_insurance,
            ];

            $shop = $order->shop;
            if (!Arr::get($shop->settings, 'invoicing.stand_alone_invoice_numbers')) {
                $invoiceData['reference'] = $order->reference;
            }


            $invoice = StoreInvoice::make()->action(parent: $order, modelData: $invoiceData);

            $this->storeLines($invoice, $transactions, $deliveryNote);
            $this->lineTotals = [];


            /**
             * The header is a function of the lines that were actually stored, never of a parallel
             * calculation: whatever recalculateTotals estimated above, the figures the customer and
             * the tax return see are re-derived here from the invoice's own rows (HELP-3081).
             */
            CalculateInvoiceTotals::make()->action($invoice);
            $invoice->refresh();
            $order->update([
                'net_amount'     => $invoice->net_amount,
                'org_net_amount' => $invoice->net_amount * $order->org_exchange,
                'grp_net_amount' => $invoice->net_amount * $order->grp_exchange,
                'tax_amount'     => $invoice->tax_amount,
                'total_amount' => $invoice->total_amount,
            ]);
            $orderInvoicedAmount = (float)$invoice->total_amount;

            $preOrderOrder = $shop->hasPreOrders() ? $this->paidPreOrderToInvoiceWith($order) : null;
            if ($preOrderOrder) {
                $this->addPreOrderLines($invoice, $preOrderOrder);
            }

            $successfulPayments = $order->payments()
                ->where('payments.status', PaymentStatusEnum::SUCCESS)
                ->whereNot('payments.state', PaymentStateEnum::CANCELLED)
                ->with('paymentAccount')
                ->get();
            $totalPaid = $successfulPayments->sum('amount');

            /** A bank fee we absorbed was never received: it is never credited back, and it is cut to what the
             * invoice still needs once the money received is known against the final total */
            $absorbedBankFees = $successfulPayments->filter(fn (Payment $payment) => $payment->paymentAccount?->type === PaymentAccountTypeEnum::BANK_FEE);
            $totalPaid -= $absorbedBankFees->sum('amount');
            $amountToCredit = round($totalPaid - $orderInvoicedAmount, 2);
            $bankFeeStillNeeded = round(min((float)$absorbedBankFees->sum('amount'), max(0, -$amountToCredit)), 2);

            if ($absorbedBankFees->isNotEmpty() && $bankFeeStillNeeded < round((float)$absorbedBankFees->sum('amount'), 2)) {
                $bankFeeAccount   = $absorbedBankFees->first()->paymentAccount;
                $bankFeeLineIds   = BankTransaction::whereIn('bank_fee_payment_id', $absorbedBankFees->pluck('id'))->pluck('id');
                foreach ($absorbedBankFees as $absorbedBankFee) {
                    CancelPayment::make()->handle($absorbedBankFee);
                }
                $order->refresh();
                if ($bankFeeStillNeeded > 0) {
                    $bankFeePayment = StorePayment::make()->action($order->customer, $bankFeeAccount, [
                        'amount'    => $bankFeeStillNeeded,
                        'reference' => $absorbedBankFees->first()->reference,
                        'status'    => PaymentStatusEnum::SUCCESS,
                        'state'     => PaymentStateEnum::COMPLETED,
                        'data'      => $absorbedBankFees->first()->data,
                    ]);
                    AttachPaymentToOrder::make()->action($order, $bankFeePayment, []);
                    BankTransaction::whereIn('id', $bankFeeLineIds)->update(['bank_fee_payment_id' => $bankFeePayment->id]);
                    $order->refresh();
                }
            }

            $hasPaymentSettledAtInvoicing = $successfulPayments->contains(
                fn (Payment $payment) => in_array($payment->paymentAccount?->type, PaymentAccountTypeEnum::SETTLED_AT_INVOICING, true)
            );

            if ($amountToCredit > 0 && !$hasPaymentSettledAtInvoicing) {
                /** @var \App\Models\Accounting\PaymentAccountShop $paymentAccountShop */
                $paymentAccountShop = $order->shop->paymentAccountShops()->where('type', PaymentAccountTypeEnum::ACCOUNT)->first();
                $paymentData        = [
                    'reference'               => 'cu-'.Str::ulid(),
                    'amount'                  => -$amountToCredit,
                    'status'                  => PaymentStatusEnum::SUCCESS,
                    'state'                   => PaymentStateEnum::COMPLETED,
                    'type'                    => PaymentTypeEnum::REFUND,
                    'payment_account_shop_id' => $paymentAccountShop->id
                ];


                $creditPayment = StorePayment::make()->action($order->customer, $paymentAccountShop->paymentAccount, $paymentData);
                AttachPaymentToOrder::run($order, $creditPayment, [
                    'amount' => $creditPayment->amount,
                ]);

                $this->heldCreditNotice = $this->holdCreditNotice;
                $creditTransaction = StoreCreditTransaction::make()->action($invoice->customer, [
                    'amount'     => $amountToCredit,
                    'type'       => CreditTransactionTypeEnum::FROM_EXCESS,
                    'reason'     => CreditTransactionReasonEnum::OTHER,
                    'notes'      => $hasItemsNotShipped
                        ? __('Refund for items not shipped in order :reference', ['reference' => $order->reference], $order->shop->language?->code)
                        : __('Overpayment on order :reference', ['reference' => $order->reference], $order->shop->language?->code),
                    'payment_id' => $creditPayment->id,
                    'date'       => now()
                ], notifyCustomer: !$this->heldCreditNotice);
                $this->heldCreditTransaction = $this->heldCreditNotice ? $creditTransaction : null;
                RefundExcessToCard::dispatchIfRefund($order, $amountToCredit);
            }
            $order->refresh();

            foreach ($order->payments->merge($preOrderOrder?->payments ?? []) as $payment) {
                $isCancelledBankFee = $payment->state === PaymentStateEnum::CANCELLED && $payment->paymentAccount->type === PaymentAccountTypeEnum::BANK_FEE;
                if ($payment->status == PaymentStatusEnum::SUCCESS && !$isCancelledBankFee) {
                    $invoice->payments()->attach($payment);
                }
            }
            UpdateInvoicePaymentState::run($invoice);


            $invoice->refresh();
            SendEInvoice::dispatchIfEnabled($invoice);

            if ($invoice->is_pastpay) {
                DB::afterCommit(function () use ($invoice) {
                    try {
                        FinalizeOrderWithPastpay::run($invoice->fresh());
                    } catch (\Throwable $e) {
                        \Sentry::captureException($e);
                    }
                });
            }

            return $invoice;
        });
    }

    /**
     * @param  EloquentCollection<int, Transaction>  $transactions
     *
     * @return array<int, int>
     */
    private function storeLines(Invoice $invoice, EloquentCollection $transactions, ?DeliveryNote $deliveryNote, bool $isPreOrder = false): array
    {
        $storeInvoiceTransaction = StoreInvoiceTransaction::make();
        $storedLineIds           = [];

        foreach ($transactions as $transaction) {
            $data = [
                'tax_category_id' => $transaction->tax_category_id,
                'quantity'        => $transaction->quantity_ordered ?? 0,
                'gross_amount'    => $transaction->gross_amount,
                'net_amount'      => $transaction->net_amount,
            ];
            if ($isPreOrder) {
                $data['order_id']       = $transaction->order_id;
                $data['transaction_id'] = $transaction->id;
            }

            if ($transaction->model_type == 'Adjustment') {
                /** @var Adjustment $adjustment */
                $adjustment = Adjustment::find($transaction->model_id);

                StoreInvoiceTransactionFromAdjustment::make()->action($invoice, $adjustment, $data);
            } elseif ($transaction->model_type == 'Charge') {
                StoreInvoiceTransactionFromCharge::make()->action(
                    invoice: $invoice,
                    charge: $transaction->model,
                    modelData: $data
                );
            } elseif ($transaction->model_type == 'ShippingZone') {
                StoreInvoiceTransactionFromShipping::make()->action($invoice, $transaction->model, $data);
            } elseif (in_array($transaction->model_type, ['Packaging', 'Leaflet'])) {
                $storedLineIds[] = $storeInvoiceTransaction->action($invoice, $transaction, $data, taxCategoryChecked: true, dispatchJobs: false)->id;
            } else {
                $invoiceTransactionData = $this->recalculateTransactionTotals($transaction, $deliveryNote);
                $storedLineIds[]        = $storeInvoiceTransaction->action($invoice, $transaction, $invoiceTransactionData, taxCategoryChecked: true, dispatchJobs: false)->id;
                if (!$isPreOrder) {
                    $transaction->update([
                        'quantity_picked' => $invoiceTransactionData['quantity'],
                    ]);
                }
            }
        }

        if ($storedLineIds) {
            ProcessStoredInvoiceTransactions::dispatch($storedLineIds)->afterCommit()->delay(5);
        }

        return $storedLineIds;
    }

    /**
     * HELP-4853. The accountant: a basket paid in one go is invoiced in full the first time, not
     * once now and again when the pre-order arrives. So the pre-order split off this order goes on
     * its invoice, at the price it was sold at, when it is paid in full and nothing about its price
     * is still to come (no balance, no pallet quote). Anything else keeps its own invoice at dispatch.
     */
    public function paidPreOrderToInvoiceWith(Order $order): ?Order
    {
        $preOrder = PreOrder::where('parent_order_id', $order->id)
            ->whereIn('state', PreOrderStateEnum::open())
            ->where('has_pallet_delivery', false)
            ->lockForUpdate()
            ->first();

        $preOrderOrder = $preOrder ? Order::whereKey($preOrder->order_id)->lockForUpdate()->first() : null;
        if (!$preOrderOrder
            || (float)$preOrder->deferred_amount > 0
            || round((float)$preOrderOrder->payment_amount - (float)$preOrderOrder->total_amount, 2) < 0
            || $preOrderOrder->billingInvoice()) {
            return null;
        }

        return $preOrderOrder;
    }

    private function addPreOrderLines(Invoice $invoice, Order $preOrderOrder): void
    {
        $this->applyLineTaxCategories($preOrderOrder);
        $preOrderOrder->unsetRelation('transactions');

        $transactions = $this->loadTransactions($preOrderOrder, null);
        $this->checkTaxCategories($transactions);

        $this->storeLines($invoice, $transactions, null, isPreOrder: true);

        CalculateInvoiceTotals::make()->action($invoice);
        $invoice->refresh();
        $invoice->update(collect(['shipping_amount', 'charges_amount', 'insurance_amount', 'packaging_amount', 'leaflet_amount'])
            ->mapWithKeys(fn (string $column) => [$column => (float)$invoice->{$column} + (float)$preOrderOrder->{$column}])
            ->all());
    }

    /**
     * INI-203. Every product line used to read its historic asset, delivery note parts, sale and
     * whether it is indivisible one query at a time, twice: once for the header estimate and once
     * for the line itself. They are read here once for the whole order; the arithmetic in
     * recalculateTransactionTotals is unchanged, and a transaction not loaded here (a caller
     * pricing a single line) still reads its own rows.
     *
     * @return EloquentCollection<int, Transaction>
     */
    public function loadTransactions(Order $order, ?DeliveryNote $deliveryNote): EloquentCollection
    {
        $transactions = $order->transactions()->get();
        $products     = $transactions->where('model_type', 'Product');

        $products->load([
            'historicAsset.model' => fn (MorphTo $morphTo) => $morphTo->morphWith([Product::class => ['brands', 'masterProduct']]),
        ]);

        $transactionIds = $products->pluck('id')->all();

        $parts = $deliveryNote
            ? DB::table('delivery_note_items')
                ->leftJoin('org_stocks', 'org_stocks.id', 'delivery_note_items.org_stock_id')
                ->whereIn('delivery_note_items.transaction_id', $transactionIds)
                ->where('delivery_note_items.delivery_note_id', $deliveryNote->id)
                ->orderBy('delivery_note_items.id')
                ->get(['delivery_note_items.transaction_id', 'delivery_note_items.quantity_required', 'delivery_note_items.quantity_picked', 'org_stocks.sku_commercial_value'])
                ->groupBy('transaction_id')
            : collect();

        $sales = DB::table('transactions')->whereIn('id', $transactionIds)->get([
            'id',
            'current_discount_factor',
            'submitted_discount_factor',
            'submitted_net_amount',
            'submitted_quantity_ordered',
        ])->keyBy('id');

        $indivisible = DB::table('products')->whereIn('id', $products->pluck('model_id')->unique()->all())->pluck('is_indivisible', 'id');

        $this->loadedLines = [];
        foreach ($products as $transaction) {
            $this->loadedLines[$transaction->id] = [
                'parts'         => $parts->get($transaction->id, collect()),
                'sale'          => $sales->get($transaction->id),
                'isIndivisible' => (bool)$indivisible->get($transaction->model_id),
            ];
        }

        return $transactions;
    }

    /**
     * The tax category of each line is checked once for the invoice instead of once per line.
     *
     * @param  EloquentCollection<int, Transaction>  $transactions
     */
    public function checkTaxCategories(EloquentCollection $transactions): void
    {
        $taxCategoryIds = $transactions->pluck('tax_category_id')->reject(fn ($taxCategoryId) => $taxCategoryId === null)->unique();

        if (TaxCategory::whereIn('id', $taxCategoryIds->all())->count() !== $taxCategoryIds->count()) {
            throw ValidationException::withMessages([
                'tax_category_id' => __('validation.exists', ['attribute' => 'tax category id']),
            ]);
        }
    }

    /**
     * @param  EloquentCollection<int, Transaction>|null  $transactions
     */
    public function recalculateTotals(Order $order, DeliveryNote $deliveryNote, ?EloquentCollection $transactions = null): array
    {
        $itemsGross = 0;
        $lines      = collect();

        $products = $transactions
            ? $transactions->where('model_type', 'Product')
            : $order->transactions()->where('model_type', 'Product')->get();

        foreach ($products as $transaction) {
            $totals     = $this->recalculateTransactionTotals($transaction, $deliveryNote);
            $itemsGross += $totals['gross_amount'];
            $lines->push((object)[
                'tax_category_id' => $totals['tax_category_id'],
                'net_amount'      => $totals['net_amount'],
            ]);
        }

        $itemsNet = $lines->sum('net_amount');

        /**
         * Shipping and charges are read from the same transactions that become invoice lines,
         * never from the order's shipping_amount / charges_amount columns: those columns lag the
         * lines at dispatch, and a header computed from them while the lines were stored from the
         * transactions is how invoices ended up with a VAT figure their own rows did not add up
         * to (HELP-3081).
         */
        $modelTypes = ['Service', 'Charge', 'Adjustment', 'Packaging', 'Leaflet'];
        if (!$order->collection_address_id) {
            $modelTypes[] = 'ShippingZone';
        }

        foreach ($order->transactions()->whereIn('model_type', $modelTypes)->get(['tax_category_id', 'net_amount']) as $line) {
            $lines->push((object)[
                'tax_category_id' => $line->tax_category_id,
                'net_amount'      => $line->net_amount,
            ]);
        }

        $taxBreakdown = $this->getTaxBreakdown($lines, $order->amount_off);

        $netAmount   = round(array_sum(array_column($taxBreakdown, 'net_amount')), 2);
        $taxAmount   = round(array_sum(array_column($taxBreakdown, 'tax_amount')), 2);
        $totalAmount = $netAmount + $taxAmount;

        return [
            'net_amount'    => $netAmount,
            'total_amount'  => $totalAmount,
            'tax_amount'    => $taxAmount,
            'goods_amount'  => $itemsNet,
            'gross_amount'  => $itemsGross,
            'tax_breakdown' => $taxBreakdown,
        ];
    }

    /**
     * HELP-4953. Lines discounted by the same offer are discounted once on their combined gross, as
     * the basket does, so a line split in two (half picked, a substitute added for the rest) does not
     * move the discount by a penny from the single line the customer paid for. A group whose lines
     * all go out exactly as sold keeps the prices they were sold at.
     *
     * @param  iterable<Transaction>  $transactions
     *
     * @return array<int, array<string, mixed>>
     */
    public function recalculateTransactionsTotals(iterable $transactions, ?DeliveryNote $deliveryNote): array
    {
        $this->lineTotals = [];
        $totals           = [];
        foreach ($transactions as $transaction) {
            $totals[$transaction->id] = $this->recalculateTransactionTotals($transaction, $deliveryNote);
        }

        $groups = collect($transactions)
            ->filter(fn (Transaction $transaction) => $transaction->agreed_unit_price === null
                && !$transaction->is_gift
                && (float)$transaction->quantity_bonus == 0
                && Arr::get($transaction->offers_data, 'o.t') === 'percentage'
                && (float)$transaction->current_discount_factor < 1)
            ->sortBy('id')
            ->groupBy(fn (Transaction $transaction) => Arr::get($transaction->offers_data, 'o.oa').'|'.(float)$transaction->current_discount_factor.'|'.$transaction->tax_category_id)
            ->filter(fn ($group) => $group->count() > 1 && $group->contains(
                fn (Transaction $transaction) => !$this->goesOutAsSold($transaction, (float)$totals[$transaction->id]['quantity'])
            ));

        foreach ($groups as $group) {
            $discounts = discountAmountsOffGrossGroup(
                $group->mapWithKeys(fn (Transaction $transaction) => [$transaction->id => (float)$totals[$transaction->id]['gross_amount']])->all(),
                (float)$group->first()->current_discount_factor
            );

            foreach ($group as $transaction) {
                $net = $totals[$transaction->id]['gross_amount'] - $discounts[$transaction->id];

                $totals[$transaction->id]['net_amount']     = $net;
                $totals[$transaction->id]['org_net_amount'] = $net * $transaction->org_exchange;
                $totals[$transaction->id]['grp_net_amount'] = $net * $transaction->grp_exchange;
            }
        }

        return $totals;
    }

    private function goesOutAsSold(Transaction $transaction, float $quantityPicked): bool
    {
        return $transaction->submitted_net_amount !== null
            && (float)$transaction->submitted_discount_factor === (float)$transaction->current_discount_factor
            && (float)$transaction->submitted_quantity_ordered === (float)$transaction->quantity_ordered
            && $quantityPicked == (float)$transaction->quantity_ordered + (float)$transaction->quantity_bonus;
    }

    public function recalculateTransactionTotals(Transaction $transaction, ?DeliveryNote $deliveryNote): array
    {
        if (isset($this->lineTotals[$transaction->id])) {
            return $this->lineTotals[$transaction->id];
        }

        $historicAsset = $transaction->historicAsset;


        $quantityOrdered = $transaction->quantity_ordered + $transaction->quantity_bonus;

        $loadedLine = $this->loadedLines[$transaction->id] ?? null;

        $parts = $loadedLine ? $loadedLine['parts'] : ($deliveryNote
            ? DB::table('delivery_note_items')
                ->leftJoin('org_stocks', 'org_stocks.id', 'delivery_note_items.org_stock_id')
                ->where('delivery_note_items.transaction_id', $transaction->id)
                ->where('delivery_note_items.delivery_note_id', $deliveryNote->id)
                ->get(['delivery_note_items.quantity_required', 'delivery_note_items.quantity_picked', 'org_stocks.sku_commercial_value'])
            : collect());

        if ($parts->isEmpty()) {
            $quantityPicked = $quantityOrdered;
        } else {
            $isIndivisible  = $loadedLine ? $loadedLine['isIndivisible'] : $this->isIndivisible($transaction);
            $quantityPicked = $quantityOrdered * $this->getPickedFraction($parts, $isIndivisible);
        }

        $agreedUnitPrice = $transaction->agreed_unit_price;

        $gross = ($agreedUnitPrice ?? $historicAsset->price) * $quantityPicked;

        /**
         * A submitted line is not priced again, it is read back. Submission records the whole
         * sale - quantity, gross, net and factor - so the net of what was picked is the unit net
         * that was sold, times the units taken. No factor, no complement, no rounding shape, so
         * no later change to pricing code can move the price of something already sold. Every
         * penny incident on this path came from re-deriving a number that was already stored.
         *
         * A line re-priced on purpose after submission - a discretionary discount, a correction -
         * has a factor that no longer matches the submitted one, and is calculated instead.
         *
         * So is a line whose quantity staff changed after submission (HELP-4666). UpdateTransaction
         * quoted it on its new gross, and that is what the customer paid; the submitted unit net
         * times the new quantity carries the submitted line's rounding onto every added unit
         * (£8.06 x 6 = £48.36 where the customer was quoted and paid £48.34).
         */
        $sale = $loadedLine ? $loadedLine['sale'] : DB::table('transactions')->where('id', $transaction->id)->first([
            'current_discount_factor',
            'submitted_discount_factor',
            'submitted_net_amount',
            'submitted_quantity_ordered',
        ]);

        /**
         * The submitted quantity is read the same way the picked quantity is built, ordered plus
         * bonus. A bonus line submits with an ordered quantity of zero, so reading only the ordered
         * quantity dropped it out of the read-back and priced the giveaway at list price.
         */
        $submittedQuantity = (float)($sale?->submitted_quantity_ordered ?? 0) + (float)$transaction->quantity_bonus;

        if ($agreedUnitPrice !== null) {
            $net = $gross;
        } elseif ($sale?->submitted_net_amount !== null && $submittedQuantity > 0
            && (float)$sale->current_discount_factor === (float)$sale->submitted_discount_factor
            && (float)$sale->submitted_quantity_ordered === (float)$transaction->quantity_ordered) {
            $net = round((float)$sale->submitted_net_amount / $submittedQuantity * $quantityPicked, 2);
        } else {
            $net = $gross - discountAmountOffGross($gross, (float)($sale->current_discount_factor ?? 1));
        }

        if ($transaction->is_gift) {
            $gross = 0;
            $net   = 0;
        }

        return [
            'tax_category_id' => $transaction->tax_category_id,
            'quantity'        => $quantityPicked,
            'gross_amount'    => $gross,
            'net_amount'      => $net,
            'org_net_amount'  => $net * $transaction->org_exchange,
            'grp_net_amount'  => $net * $transaction->grp_exchange,
            'is_gift'         => $transaction->is_gift ?? false,
        ];
    }

    public function isIndivisible(Transaction $transaction): bool
    {
        return $transaction->model_type == 'Product'
            && (bool)DB::table('products')->where('id', $transaction->model_id)->value('is_indivisible');
    }

    /**
     * How much of the product was taken, from what was picked of each of its parts. A set that can
     * not be split counts only complete sets. Otherwise each part weighs what it sells for, so a
     * missing lamp refunds the lamp and not a third of the lamp, bulb and cable; a part with no value
     * known falls back to every part weighing the same.
     *
     * @param  Collection<int, object{quantity_required: string, quantity_picked: string, sku_commercial_value: string|null}>  $parts
     */
    public function getPickedFraction(Collection $parts, bool $isIndivisible): float
    {
        $pickedFractions = $parts->map(
            fn ($part) => $part->quantity_required == 0 ? 1 : $part->quantity_picked / $part->quantity_required
        );

        if ($isIndivisible) {
            return (float)$pickedFractions->min();
        }

        $requiredValue = $parts->sum(fn ($part) => $part->quantity_required * $part->sku_commercial_value);

        if ($requiredValue > 0 && $parts->every(fn ($part) => $part->sku_commercial_value > 0)) {
            return $parts->sum(fn ($part) => $part->quantity_picked * $part->sku_commercial_value) / $requiredValue;
        }

        return (float)$pickedFractions->avg();
    }

    public function htmlResponse(Invoice $invoice): RedirectResponse
    {
        return Redirect::route('grp.org.accounting.invoices.show', [
            'organisation' => $invoice->shop->organisation->slug,
            'invoice'      => $invoice->slug
        ]);
    }

    /**
     * @throws \Throwable
     */
    public function action(Order $order): Invoice
    {
        $this->asAction = true;
        $this->initialisationFromShop($order->shop, []);

        return $this->handle($order);
    }

    /**
     * @throws \Throwable
     */
    public function asController(Order $order, ActionRequest $request): Invoice
    {
        $this->initialisationFromShop($order->shop, $request);

        if ($billingInvoice = $order->billingInvoice()) {
            throw ValidationException::withMessages([
                'invoice' => __('This order is already invoiced on :invoice.', ['invoice' => $billingInvoice->reference]),
            ]);
        }

        return $this->handle($order);
    }
}
