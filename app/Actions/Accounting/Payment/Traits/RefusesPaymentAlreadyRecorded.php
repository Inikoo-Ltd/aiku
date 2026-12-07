<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 04 Dec 2026 19:22:25 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Accounting\Payment\Traits;

use App\Enums\Accounting\Payment\PaymentStateEnum;
use App\Enums\Accounting\Payment\PaymentStatusEnum;
use App\Models\Accounting\Invoice;
use App\Models\Accounting\PaymentAccount;
use App\Models\Ordering\Order;
use Illuminate\Validation\ValidationException;

trait RefusesPaymentAlreadyRecorded
{
    /**
     * Two people typing the same payment into the same order seconds apart (INI-658, FREU28921), or a payment already
     * on an invoice typed again days later (GB583655): the same account, reference and amount is the same money again.
     * Instalments share a reference with different amounts and go through, a real second payment of the same amount
     * needs its own reference, and a payment with no reference cannot be told apart so it is never refused. Only the
     * forms people type into call this: payments recorded automatically are never refused.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    protected function refusePaymentAlreadyRecorded(Order|Invoice $paid, PaymentAccount $paymentAccount, array $modelData): void
    {
        $reference = trim((string)($modelData['reference'] ?? ''));
        if ($reference === '') {
            return;
        }

        $alreadyRecorded = $paid->payments()
            ->where('payments.payment_account_id', $paymentAccount->id)
            ->where('payments.reference', $reference)
            ->where('payments.amount', $modelData['amount'])
            ->where('payments.status', PaymentStatusEnum::SUCCESS)
            ->whereNot('payments.state', PaymentStateEnum::CANCELLED)
            ->exists();
        if (!$alreadyRecorded) {
            return;
        }

        throw ValidationException::withMessages([
            'amount' => __('A payment of :amount with reference :reference is already recorded here. If this is another payment, give it a different reference.', [
                'amount'    => number_format((float)$modelData['amount'], 2),
                'reference' => $reference,
            ]),
        ]);
    }
}
