<?php

/*
 * author Arya Permana - Kirin
 * created on 17-03-2025-17h-01m
 * github: https://github.com/KirinZero0
 * copyright 2025
*/

namespace App\Actions\Accounting\Invoice\UI;

use App\Actions\CRM\CustomerClaim\RecordStaffClaim;
use App\Actions\Accounting\EInvoice\SendEInvoice;
use App\Actions\Comms\Email\SendInvoiceToFulfilmentCustomerEmail;
use App\Actions\Accounting\Invoice\RunInvoiceHydrators;
use App\Actions\Helpers\CurrencyExchange\GetCurrencyExchange;
use App\Actions\Ordering\Order\UpdateOrderPaymentsStatus;
use App\Actions\OrgAction;
use App\Actions\Traits\WithActionUpdate;
use App\Models\Accounting\Invoice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use App\Actions\Traits\Authorisations\WithRefundEditAuthorisation;

class FinaliseRefund extends OrgAction
{
    use WithActionUpdate;
    use WithRefundEditAuthorisation;

    public function handle(Invoice $refund): Invoice
    {
        $orgExchange = GetCurrencyExchange::run($refund->shop->currency, $refund->organisation->currency);
        $grpExchange = GetCurrencyExchange::run($refund->shop->currency, $refund->group->currency);

        foreach ($refund->invoiceTransactions as $invoiceTransaction) {
            $invoiceTransaction->update(
                [
                    'in_process'     => false,
                    'org_exchange'   => $orgExchange,
                    'grp_exchange'   => $grpExchange,
                    'date'           => now(),
                    'org_net_amount' => $invoiceTransaction->net_amount * $orgExchange,
                    'grp_net_amount' => $invoiceTransaction->net_amount * $grpExchange,
                ]
            );
        }


        $refund->update(
            [
                'in_process'     => false,
                'org_exchange'   => $orgExchange,
                'grp_exchange'   => $grpExchange,
                'date'           => now(),
                'org_net_amount' => $refund->net_amount * $orgExchange,
                'grp_net_amount' => $refund->net_amount * $grpExchange,
            ]
        );

        RunInvoiceHydrators::run($refund, $this->hydratorsDelay);
        $order = $refund->order;
        if ($order) {
            UpdateOrderPaymentsStatus::run($order);
        }
        SendEInvoice::dispatchIfEnabled($refund);
        SendInvoiceToFulfilmentCustomerEmail::dispatchWhenFinished($refund);

        return $refund;
    }

    public function htmlResponse(): RedirectResponse
    {
        $previousUrl   = url()->previous();
        $previousRoute = app('router')->getRoutes()->match(app('request')->create($previousUrl));

        $previousRouteName              = $previousRoute->getName();
        $previousRouteParameters        = $previousRoute->parameters();
        $previousRouteParameters['tab'] = 'items';

        return Redirect::route($previousRouteName, $previousRouteParameters);
    }

    /**
     * @throws \Illuminate\Validation\ValidationException
     */
    public function asController(Invoice $refund, ActionRequest $request): Invoice
    {
        if (!$refund->invoiceTransactions()->exists()) {
            throw ValidationException::withMessages([
                'message' => __('This refund has no lines to refund, add at least one before finalising it.'),
            ]);
        }

        $this->initialisationFromShop($refund->shop, $request);

        $refund = $this->handle($refund);
        RecordStaffClaim::make()->fromRefund($refund, $request->user());

        return $refund;
    }

    public function action(Invoice $refund, array $modelData): Invoice
    {
        $this->asAction = true;
        $this->initialisationFromShop($refund->shop, $modelData);

        return $this->handle($refund);
    }
}
