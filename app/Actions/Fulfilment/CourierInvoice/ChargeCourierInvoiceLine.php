<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Fulfilment\CourierInvoice;

use App\Actions\Fulfilment\FulfilmentTransaction\DeleteFulfilmentTransaction;
use App\Actions\Fulfilment\FulfilmentTransaction\StoreFulfilmentTransaction;
use App\Enums\Fulfilment\CourierInvoiceLine\CourierInvoiceLineStateEnum;
use App\Enums\Fulfilment\RecurringBill\RecurringBillStatusEnum;
use App\Models\Catalogue\Asset;
use App\Models\Fulfilment\CourierInvoiceLine;
use App\Models\Fulfilment\FulfilmentTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Puts a courier line that is to be charged on its order as the shop's "Delivery charges" service (a £1 unit, so
 * the quantity is the amount), which takes it to the customer's current bill. Only the recharge goes there: the
 * courier's cost and fuel never leave the courier line. undo takes the charge back while its bill is not invoiced.
 */
class ChargeCourierInvoiceLine
{
    use AsAction;

    public const string DELIVERY_SERVICE_CODE = 'AWF-DEL';

    public function handle(CourierInvoiceLine $line): CourierInvoiceLine
    {
        $line->unsetRelation('palletReturn');

        if ($line->state !== CourierInvoiceLineStateEnum::TO_CHARGE || $line->fulfilment_transaction_id || !$line->palletReturn || (float) $line->recharge_amount <= 0) {
            return $line;
        }

        /** @var Asset|null $deliveryCharge */
        $deliveryCharge = Asset::where('shop_id', $line->palletReturn->fulfilment->shop_id)
            ->where('code', self::DELIVERY_SERVICE_CODE)
            ->where('model_type', 'Service')
            ->first();

        if (!$deliveryCharge) {
            $line->update(['review_reason' => __('The shop has no :code service to charge it with', ['code' => self::DELIVERY_SERVICE_CODE])]);

            return $line;
        }

        DB::transaction(function () use ($line, $deliveryCharge) {
            $fulfilmentTransaction = StoreFulfilmentTransaction::make()->action($line->palletReturn, [
                'historic_asset_id' => $deliveryCharge->current_historic_asset_id,
                'quantity'          => (float) $line->recharge_amount,
            ]);

            $line->update([
                'state'                     => CourierInvoiceLineStateEnum::CHARGED,
                'review_reason'             => null,
                'fulfilment_transaction_id' => $fulfilmentTransaction->id,
            ]);
        });

        return $line;
    }

    /**
     * @throws ValidationException
     */
    public static function undo(CourierInvoiceLine $line): CourierInvoiceLine
    {
        /** @var FulfilmentTransaction|null $fulfilmentTransaction */
        $fulfilmentTransaction = FulfilmentTransaction::find($line->fulfilment_transaction_id);

        if ($fulfilmentTransaction?->recurringBillTransaction && $fulfilmentTransaction->recurringBillTransaction->recurringBill->status !== RecurringBillStatusEnum::CURRENT) {
            throw ValidationException::withMessages(['state' => __('This charge is on a bill already invoiced.')]);
        }

        DB::transaction(function () use ($line, $fulfilmentTransaction) {
            if ($fulfilmentTransaction) {
                DeleteFulfilmentTransaction::make()->action($fulfilmentTransaction);
            }

            $line->update([
                'state'                     => CourierInvoiceLineStateEnum::REVIEW,
                'review_reason'             => __('Charge removed'),
                'fulfilment_transaction_id' => null,
            ]);
        });

        return $line;
    }
}
