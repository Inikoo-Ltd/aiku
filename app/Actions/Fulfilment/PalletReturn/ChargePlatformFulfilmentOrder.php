<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 04 Dec 2026 16:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Fulfilment\PalletReturn;

use App\Actions\Fulfilment\FulfilmentTransaction\DeleteFulfilmentTransaction;
use App\Actions\Fulfilment\FulfilmentTransaction\StoreFulfilmentTransaction;
use App\Enums\Fulfilment\RecurringBill\RecurringBillStatusEnum;
use App\Models\Fulfilment\PalletReturn;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Lorisleiva\Actions\Concerns\AsAction;
use RuntimeException;

/**
 * Charges an order a fulfilment customer's platform sent outside aiku (TikTok, Shopify). The channel's
 * settings.platform_order_charges holds the date orders are charged from and the codes of the fulfilment
 * services for the parcel, each item picked and each free gift; the price and the customer's discount
 * come from the service and the rental agreement. A charge that cannot be billed throws, so the order
 * stays open and the next sweep tries again. The pick charge replaces the automatic per-item charges the
 * shop set when the order's items were attached (AWSF-08 pick per item, HELP-5057): those are removed, so an item is
 * never charged as picked twice. Automatic whole-pallet charges stay.
 */
class ChargePlatformFulfilmentOrder
{
    use AsAction;

    public const string CHARGES = 'platform_order_charges';

    /**
     * @param array{consignment?: int, pick?: int, gift?: int} $quantities
     */
    public function handle(PalletReturn $palletReturn, array $quantities): void
    {
        $charges = Arr::get($palletReturn->customerSalesChannel?->settings ?? [], self::CHARGES, []);
        $from    = Arr::get($charges, 'from');

        if (!$from || $palletReturn->created_at->lt(Carbon::parse($from))) {
            return;
        }

        $currentRecurringBill = $palletReturn->fulfilmentCustomer->currentRecurringBill;
        if (!$currentRecurringBill) {
            throw new RuntimeException("Fulfilment order $palletReturn->reference not closed: its customer has no current bill to charge");
        }

        if ($palletReturn->recurringBill?->status !== RecurringBillStatusEnum::CURRENT) {
            $palletReturn->update(['recurring_bill_id' => $currentRecurringBill->id]);
            $palletReturn->refresh();
        }

        $automaticItemCharges = $palletReturn->transactions()
            ->where('is_auto_assign', true)
            ->whereHas('asset.service', fn ($query) => $query->where('auto_assign_subject', 'StoredItem'))
            ->get();

        foreach ($automaticItemCharges as $automaticCharge) {
            $bill = $automaticCharge->recurringBillTransaction?->recurringBill;
            if (!$bill || $bill->status === RecurringBillStatusEnum::CURRENT) {
                DeleteFulfilmentTransaction::make()->action($automaticCharge);
            }
        }

        foreach ($quantities as $charge => $quantity) {
            $code = Arr::get($charges, $charge);
            if (!$code) {
                throw new RuntimeException("Fulfilment order $palletReturn->reference not closed: no service set for the $charge charge");
            }

            if ($quantity <= 0) {
                continue;
            }

            $service = $palletReturn->fulfilment->shop->services()->where('code', $code)->first();
            if (!$service) {
                throw new RuntimeException("Fulfilment order $palletReturn->reference not closed: no service $code for the $charge charge in shop {$palletReturn->fulfilment->shop->slug}");
            }

            StoreFulfilmentTransaction::make()->action($palletReturn, [
                'historic_asset_id' => $service->asset->current_historic_asset_id,
                'quantity'          => $quantity,
            ]);
        }
    }
}
