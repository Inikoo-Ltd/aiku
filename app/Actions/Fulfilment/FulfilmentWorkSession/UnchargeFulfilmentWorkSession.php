<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 14 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Fulfilment\FulfilmentWorkSession;

use App\Actions\Fulfilment\RecurringBillTransaction\DeleteRecurringBillTransaction;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithFulfilmentShopEditAuthorisation;
use App\Enums\Fulfilment\RecurringBill\RecurringBillStatusEnum;
use App\Models\Fulfilment\FulfilmentWorkSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

/**
 * Takes the charge of a job off the customer's bill, while that bill is still open.
 */
class UnchargeFulfilmentWorkSession extends OrgAction
{
    use WithFulfilmentShopEditAuthorisation;

    /**
     * @throws ValidationException
     */
    public function handle(FulfilmentWorkSession $session): FulfilmentWorkSession
    {
        return DB::transaction(function () use ($session) {
            $session                  = FulfilmentWorkSession::lockForUpdate()->find($session->id);
            $recurringBillTransaction = $session->recurringBillTransaction;

            if ($recurringBillTransaction && $recurringBillTransaction->recurringBill->status !== RecurringBillStatusEnum::CURRENT) {
                throw ValidationException::withMessages(['quantity' => __('This charge is on a bill already invoiced.')]);
            }

            if ($recurringBillTransaction) {
                DeleteRecurringBillTransaction::make()->action($recurringBillTransaction);
            }

            $session->update([
                'recurring_bill_transaction_id' => null,
                'charged_asset_id'              => null,
                'charged_quantity'              => null,
                'charged_at'                    => null,
                'charged_by_user_id'            => null,
            ]);

            return $session;
        });
    }

    /**
     * @throws ValidationException
     */
    public function asController(FulfilmentWorkSession $fulfilmentWorkSession, ActionRequest $request): FulfilmentWorkSession
    {
        $this->initialisationFromFulfilment($fulfilmentWorkSession->fulfilment, $request);

        return $this->handle($fulfilmentWorkSession);
    }

    /**
     * @throws ValidationException
     */
    public function action(FulfilmentWorkSession $fulfilmentWorkSession): FulfilmentWorkSession
    {
        $this->asAction = true;
        $this->initialisationFromFulfilment($fulfilmentWorkSession->fulfilment, []);

        return $this->handle($fulfilmentWorkSession);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }

    /**
     * @return array{id: int, charged: bool}
     */
    public function jsonResponse(FulfilmentWorkSession $session): array
    {
        return ['id' => $session->id, 'charged' => false];
    }
}
