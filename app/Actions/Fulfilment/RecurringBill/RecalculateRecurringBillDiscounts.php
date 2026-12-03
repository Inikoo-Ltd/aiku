<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 03 Dec 2026 16:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Fulfilment\RecurringBill;

use App\Actions\Fulfilment\RecurringBillTransaction\CalculateRecurringBillTransactionAmounts;
use App\Actions\Fulfilment\RecurringBillTransaction\CalculateRecurringBillTransactionCurrencyExchangeRates;
use App\Actions\Fulfilment\RecurringBillTransaction\CalculateRecurringBillTransactionDiscountPercentage;
use App\Models\Fulfilment\RecurringBill;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Bill lines keep the discount they were created with, so a line made before its rental agreement
 * clause changed is billed at the old discount. Only lines whose discount actually moves get their
 * amounts recalculated, so a line whose amount staff set by hand is left alone.
 */
class RecalculateRecurringBillDiscounts
{
    use AsAction;

    public function handle(RecurringBill $recurringBill): RecurringBill
    {
        $changed = false;

        foreach ($recurringBill->transactions()->get() as $transaction) {
            $discountBefore = (float) $transaction->discount_percentage;
            $transaction    = CalculateRecurringBillTransactionDiscountPercentage::make()->action($transaction);

            if (abs((float) $transaction->discount_percentage - $discountBefore) > 0.0000001) {
                $transaction = CalculateRecurringBillTransactionAmounts::run($transaction);
                CalculateRecurringBillTransactionCurrencyExchangeRates::run($transaction);
                $changed = true;
            }
        }

        if ($changed) {
            CalculateRecurringBillTotals::make()->action($recurringBill);
        }

        return $recurringBill->refresh();
    }
}
