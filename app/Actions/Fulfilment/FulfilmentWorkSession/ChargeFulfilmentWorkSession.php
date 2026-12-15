<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 14 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Fulfilment\FulfilmentWorkSession;

use App\Actions\Fulfilment\RecurringBillTransaction\StoreRecurringBillTransaction;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithFulfilmentShopEditAuthorisation;
use App\Enums\Catalogue\Asset\AssetStateEnum;
use App\Enums\Fulfilment\RecurringBill\RecurringBillStatusEnum;
use App\Models\Catalogue\Asset;
use App\Models\Catalogue\HistoricAsset;
use App\Models\Fulfilment\FulfilmentWorkSession;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

/**
 * Charges a finished job to the customer it was for: a line of the chosen service goes on the customer's open bill,
 * for the quantity the person charging confirms. Nothing is worked out for them: which service and how many units
 * (half hours, a destuffing, waiting time) is their call. The quantity is kept on the job, so a clocking corrected
 * later changes the hours shown but never the charge.
 */
class ChargeFulfilmentWorkSession extends OrgAction
{
    use WithFulfilmentShopEditAuthorisation;

    /**
     * @param  array{asset_id: int, quantity: float|int|string}  $modelData
     *
     * @throws ValidationException
     */
    public function handle(FulfilmentWorkSession $session, array $modelData, ?User $chargedBy = null): FulfilmentWorkSession
    {
        return DB::transaction(function () use ($session, $modelData, $chargedBy) {
            $session = FulfilmentWorkSession::lockForUpdate()->find($session->id);

            if ($session->recurring_bill_transaction_id) {
                throw ValidationException::withMessages(['quantity' => __('This work is already charged')]);
            }
            if (!$session->ended_at) {
                throw ValidationException::withMessages(['quantity' => __('Stop the job before charging it')]);
            }
            if ($session->left_running_at) {
                throw ValidationException::withMessages(['quantity' => __('Set when the work really ended before charging it')]);
            }
            if (!$session->fulfilmentCustomer) {
                throw ValidationException::withMessages(['quantity' => __('Set the customer the work was for before charging it')]);
            }

            $recurringBill = $session->fulfilmentCustomer->currentRecurringBill;
            if (!$recurringBill || $recurringBill->status !== RecurringBillStatusEnum::CURRENT) {
                throw ValidationException::withMessages(['quantity' => __('This customer has no open bill to put the charge on')]);
            }

            /** @var Asset $service */
            $service = Asset::find($modelData['asset_id']);

            $recurringBillTransaction = StoreRecurringBillTransaction::run($recurringBill, HistoricAsset::find($service->current_historic_asset_id), [
                'quantity'   => (float) $modelData['quantity'],
                'start_date' => now(),
                'end_date'   => now(),
            ]);

            $session->update([
                'recurring_bill_transaction_id' => $recurringBillTransaction->id,
                'charged_asset_id'              => $service->id,
                'charged_quantity'              => (float) $modelData['quantity'],
                'charged_at'                    => now(),
                'charged_by_user_id'            => $chargedBy?->id,
            ]);

            return $session;
        });
    }

    public function rules(): array
    {
        return [
            'asset_id' => ['required', 'integer', Rule::exists('assets', 'id')->where('shop_id', $this->fulfilment->shop_id)->where('model_type', 'Service')->where('state', AssetStateEnum::ACTIVE->value)->whereNotNull('current_historic_asset_id')],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:9999'],
        ];
    }

    /**
     * @throws ValidationException
     */
    public function asController(FulfilmentWorkSession $fulfilmentWorkSession, ActionRequest $request): FulfilmentWorkSession
    {
        $this->initialisationFromFulfilment($fulfilmentWorkSession->fulfilment, $request);

        return $this->handle($fulfilmentWorkSession, $this->validatedData, $request->user());
    }

    /**
     * @throws ValidationException
     */
    public function action(FulfilmentWorkSession $fulfilmentWorkSession, array $modelData, ?User $chargedBy = null): FulfilmentWorkSession
    {
        $this->asAction = true;
        $this->initialisationFromFulfilment($fulfilmentWorkSession->fulfilment, $modelData);

        return $this->handle($fulfilmentWorkSession, $this->validatedData, $chargedBy);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }

    /**
     * @return array{id: int, recurring_bill_transaction_id: int|null, charged_quantity: float}
     */
    public function jsonResponse(FulfilmentWorkSession $session): array
    {
        return [
            'id'                            => $session->id,
            'recurring_bill_transaction_id' => $session->recurring_bill_transaction_id,
            'charged_quantity'              => (float) $session->charged_quantity,
        ];
    }
}
