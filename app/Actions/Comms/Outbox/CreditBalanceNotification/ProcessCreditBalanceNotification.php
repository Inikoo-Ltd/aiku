<?php

/*
 * Author: Eka Yudinata <ekayudinatha@gmail.com>
 * Created: 31-12-2025
 * Copyright (c) 2025, Eka Yudinata
 */

namespace App\Actions\Comms\Outbox\CreditBalanceNotification;

use App\Models\Accounting\CreditTransaction;
use App\Actions\OrgAction;
use App\Actions\Comms\Email\SendCreditBalanceEmailToCustomer;
use App\Actions\Comms\Email\SendCreditBalanceEmailToUser;
use App\Actions\Comms\WhatsappOutbox\SendCustomerNotificationWhatsapp;
use App\Enums\Accounting\CreditTransaction\CreditTransactionTypeEnum;
use App\Enums\Comms\Outbox\OutboxCodeEnum;
use App\Models\CRM\Customer;

class ProcessCreditBalanceNotification extends OrgAction
{
    public function handle(Customer $customer, bool $notifyCustomer = true, bool $notifyUser = true, ?CreditTransaction $creditTransaction = null): void
    {
        // get last 2 credit transactions, or the given one and the one before it
        $creditBalances = $customer->creditTransactions()
            ->when($creditTransaction, fn ($query) => $query->where('id', '<=', $creditTransaction->id))
            ->orderBy('id', 'desc')->limit(2)->get();
        $previousCreditBalance = null;
        $currentCreditBalance = null;
        if ($creditBalances->count() === 1) {
            $previousCreditBalance = null;
            $currentCreditBalance = $creditBalances->first();
        } else {
            $previousCreditBalance = $creditBalances->last();
            $currentCreditBalance = $creditBalances->first();
        }

        // Don't send if current credit balance type is Top up
        if ($currentCreditBalance?->type === CreditTransactionTypeEnum::TOP_UP) {
            return;
        }

        // Don't send if current credit balance is go down and not positive
        if (!($currentCreditBalance?->amount > 0)) {
            return;
        }

        // Extract currency information
        $currency = $currentCreditBalance?->currency;
        $currencySymbol = $currency?->symbol ?? '$';
        $fractionDigit = $currency?->fraction_digit ?? 2;

        // Extract and calculate amounts
        $currentAmount = $currentCreditBalance?->amount ?? 0;
        $previousAmount = $previousCreditBalance?->running_amount ?? 0;
        $runningAmount = $currentCreditBalance->running_amount;

        // Determine styling based on amount
        $amountColor = $currentAmount < 0 ? '#E74C3C' : '#27AE60';
        $amountSign = $currentAmount < 0 ? '-' : '';
        $previousAmountSign = $previousAmount < 0 ? '- ' : '';
        $changeSymbol = $currentAmount > 0 ? '+' : '-';

        // Format amounts
        $formattedCurrentAmount = number_format(abs($currentAmount), $fractionDigit);
        $formattedPreviousAmount = number_format(abs($previousAmount), $fractionDigit);
        $formattedRunningAmount = number_format(abs($runningAmount), $fractionDigit);

        // Build HTML components
        $previewAmountHtml = '<span style="color: ' . $amountColor . '; font-weight: 600;">'
            . $amountSign . $currencySymbol . $formattedCurrentAmount
            . '</span>';

        $previewBalanceAmountHtml = '<span style="color: ' . $amountColor . '; font-weight: 600;">'
            . $currencySymbol . $formattedCurrentAmount
            . '</span>';

        $paymentBalancePreview = '<span style="color: #333;">'
            . $previousAmountSign . $currencySymbol . $formattedPreviousAmount
            . '</span> '
            . $changeSymbol . ' '
            . $previewBalanceAmountHtml
            . ' <span style="margin: 0 8px;">→</span> '
            . '<span style="color: #333; font-weight: bold;">'
            . $currencySymbol . $formattedRunningAmount
            . '</span>';

        // Generate customer link
        $customerLink = $customer->shop->fulfilment
            ? route('grp.org.fulfilments.show.crm.customers.show', [
                $customer->organisation->slug,
                $customer->shop->fulfilment->slug,
                $customer->fulfilmentCustomer->slug
            ])
            : route('grp.org.shops.show.crm.customers.show', [
                $customer->organisation->slug,
                $customer->shop->slug,
                $customer->slug
            ]);

        $paymentReason = $currentCreditBalance?->reason?->label() ?? $currentCreditBalance?->notes ?? 'N/A';

        $additionalDataForUser = [
            'balance' => $currentCreditBalance->running_amount,
            'customer_name' => $customer->name,
            'customer_link' => $customerLink,
            'payment_type' => $currentCreditBalance?->type?->label() ?? 'N/A',
            'payment_note' => $currentCreditBalance?->notes ?? 'N/A',
            'payment_reason' => $paymentReason,
            'payment_balance_preview' => $paymentBalancePreview ?? 'N/A',
            'preview_amount' => $previewAmountHtml ?? 'N/A',
        ];

        $additionalDataForCustomer = [
            'payment_type' => $currentCreditBalance?->type?->label() ?? 'N/A',
            'payment_reason' => $paymentReason,
            'payment_note' => $currentCreditBalance?->notes ?? 'N/A',
            'payment_balance_preview' => $paymentBalancePreview ?? 'N/A',
            'preview_amount' => $previewAmountHtml ?? 'N/A',
        ];

        if ($notifyCustomer && ($currentCreditBalance->reason || $currentCreditBalance->notes)) {
            SendCreditBalanceEmailToCustomer::dispatch($customer, $additionalDataForCustomer);
            SendCustomerNotificationWhatsapp::dispatch(
                $customer,
                OutboxCodeEnum::CREDIT_BALANCE_NOTIFICATION_FOR_CUSTOMER,
                null,
                ['credit_transaction_id' => $currentCreditBalance->id]
            );
        }
        if ($notifyUser) {
            SendCreditBalanceEmailToUser::dispatch($customer, $additionalDataForUser);
        }
    }
}
