<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 27 Nov 2026 15:20:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\Tiktok\Fulfilment;

use App\Actions\Fulfilment\FulfilmentTransaction\StoreFulfilmentTransaction;
use App\Actions\Fulfilment\PalletReturn\CancelPalletReturn;
use App\Actions\Fulfilment\PalletReturn\DispatchPalletReturn;
use App\Actions\Fulfilment\PalletReturn\SetPalletReturnAsPicked;
use App\Actions\Fulfilment\PalletReturn\UpdatePalletReturn;
use App\Enums\Fulfilment\PalletReturn\PalletReturnStateEnum;
use App\Enums\Fulfilment\RecurringBill\RecurringBillStatusEnum;
use App\Enums\Ordering\Platform\PlatformTypeEnum;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Dropshipping\TiktokUser;
use App\Models\Fulfilment\PalletReturn;
use Illuminate\Console\Command;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Nightwatch\Facades\Nightwatch;
use Lorisleiva\Actions\Concerns\AsAction;
use RuntimeException;
use Sentry;
use Throwable;

/**
 * A fulfilment customer's TikTok orders packed outside aiku follow TikTok: an order TikTok shows as
 * sent is dispatched without moving stock and charged, one TikTok cancelled is cancelled.
 * Only for channels with settings.sync_fulfilment_orders_from_platform on.
 */
class SyncTiktokFulfilmentOrderStatus
{
    use AsAction;

    public const string SETTING = 'sync_fulfilment_orders_from_platform';

    public const string CHARGES = 'platform_order_charges';

    public const array SENT_STATUSES = ['IN_TRANSIT', 'DELIVERED', 'COMPLETED'];

    public const array OPEN_STATES = [
        PalletReturnStateEnum::SUBMITTED,
        PalletReturnStateEnum::CONFIRMED,
        PalletReturnStateEnum::PICKING,
        PalletReturnStateEnum::PICKED,
    ];

    private const int TIKTOK_IDS_PER_CALL = 20;

    public string $commandSignature = 'tiktok:sync-fulfilment-orders';

    public static function isOn(?CustomerSalesChannel $customerSalesChannel): bool
    {
        return (bool) Arr::get($customerSalesChannel?->settings ?? [], self::SETTING, false);
    }

    public function handle(TiktokUser $tiktokUser, array $order): void
    {
        $status          = Arr::get($order, 'status');
        $platformOrderId = Arr::get($order, 'id');

        if (blank($platformOrderId) || !in_array($status, [...self::SENT_STATUSES, 'CANCELLED'], true) || !self::isOn($tiktokUser->customerSalesChannel)) {
            return;
        }

        $lock = Cache::lock('tiktok_order_'.$tiktokUser->id.'_'.$platformOrderId, 120);

        try {
            $lock->block(15, function () use ($tiktokUser, $platformOrderId, $status, $order) {
                $palletReturn = PalletReturn::where('customer_sales_channel_id', $tiktokUser->customer_sales_channel_id)
                    ->where('platform_order_id', $platformOrderId)
                    ->whereIn('state', self::OPEN_STATES)
                    ->first();

                if (!$palletReturn) {
                    return;
                }

                if ($status === 'CANCELLED') {
                    DB::transaction(fn () => $this->cancel($palletReturn, $order));
                } elseif ($palletReturn->is_shipping_by_external) {
                    DB::transaction(fn () => $this->dispatchSent($palletReturn, $order));
                }
            });
        } catch (LockTimeoutException) {
            return;
        } catch (Throwable $exception) {
            Sentry::captureException($exception);
        }
    }

    /**
     * The parcel was packed from stock already taken out of storage by the replenishment returns, so nothing more is
     * picked here: the return goes straight to picked, which frees what it held on the pallets, and is dispatched.
     * Picks already made in aiku stay as they are.
     */
    private function dispatchSent(PalletReturn $palletReturn, array $order): void
    {
        $this->charge($palletReturn, $order);

        if ($palletReturn->state !== PalletReturnStateEnum::PICKED) {
            SetPalletReturnAsPicked::run($palletReturn);
        }

        UpdatePalletReturn::run($palletReturn, [
            'internal_notes' => trim($palletReturn->internal_notes."\n".__('Sent on TikTok, dispatched by itself. Packed from stock already taken out of storage, so aiku stock is left as it is')),
        ]);

        DispatchPalletReturn::make()->action($palletReturn->refresh());
    }

    /**
     * An order cancelled after its TikTok label was arranged (rts_time set) had already been picked and packed
     * outside aiku, so the customer pays the pick fee for its items (James, TASK-7531), never the parcel or gifts.
     */
    private function cancel(PalletReturn $palletReturn, array $order): void
    {
        if ($palletReturn->is_shipping_by_external && (int) Arr::get($order, 'rts_time') > 0) {
            $this->charge($palletReturn, $order, cancelled: true);
        }

        CancelPalletReturn::make()->action($palletReturn->fulfilmentCustomer, $palletReturn);
    }

    /**
     * settings.platform_order_charges holds the date orders are charged from and the codes of the fulfilment services
     * for the parcel, each item picked and each free gift; the price and the customer's discount come from the service
     * and the rental agreement. Each TikTok line is one unit, and free gifts have no line in aiku. A charge that cannot be
     * billed stops the dispatch or cancel, so the order stays open and the next sweep tries again.
     */
    private function charge(PalletReturn $palletReturn, array $order, bool $cancelled = false): void
    {
        $charges = Arr::get($palletReturn->customerSalesChannel?->settings ?? [], self::CHARGES, []);
        $from    = Arr::get($charges, 'from');

        if (!$from || $palletReturn->created_at->lt(Carbon::parse($from))) {
            return;
        }

        $lines = collect(Arr::get($order, 'line_items', []))->reject(fn (array $line) => !$cancelled && Arr::get($line, 'display_status') === 'CANCELLED');
        $gifts = $lines->filter(fn (array $line) => (bool) Arr::get($line, 'is_gift'))->count();

        if ($lines->isEmpty()) {
            throw new RuntimeException("TikTok fulfilment order $palletReturn->reference not closed: TikTok sent no lines to charge");
        }

        $currentRecurringBill = $palletReturn->fulfilmentCustomer->currentRecurringBill;
        if (!$currentRecurringBill) {
            throw new RuntimeException("TikTok fulfilment order $palletReturn->reference not closed: its customer has no current bill to charge");
        }

        if ($palletReturn->recurringBill?->status !== RecurringBillStatusEnum::CURRENT) {
            $palletReturn->update(['recurring_bill_id' => $currentRecurringBill->id]);
            $palletReturn->refresh();
        }

        $quantities = $cancelled ? ['pick' => $lines->count() - $gifts] : ['consignment' => 1, 'pick' => $lines->count() - $gifts, 'gift' => $gifts];

        foreach ($quantities as $charge => $quantity) {
            $code = Arr::get($charges, $charge);
            if (!$code) {
                throw new RuntimeException("TikTok fulfilment order $palletReturn->reference not closed: no service set for the $charge charge");
            }

            if ($quantity <= 0) {
                continue;
            }

            $service = $palletReturn->fulfilment->shop->services()->where('code', $code)->first();
            if (!$service) {
                throw new RuntimeException("TikTok fulfilment order $palletReturn->reference not closed: no service $code for the $charge charge in shop {$palletReturn->fulfilment->shop->slug}");
            }

            StoreFulfilmentTransaction::make()->action($palletReturn, [
                'historic_asset_id' => $service->asset->current_historic_asset_id,
                'quantity'          => $quantity,
            ]);
        }
    }

    public function asCommand(Command $command): int
    {
        Nightwatch::dontSample();

        $channels = CustomerSalesChannel::whereHas('platform', fn ($query) => $query->where('type', PlatformTypeEnum::TIKTOK))
            ->where('settings->'.self::SETTING, true)
            ->get();

        foreach ($channels as $customerSalesChannel) {
            /** @var TiktokUser|null $tiktokUser */
            $tiktokUser = $customerSalesChannel->user;
            if (!$tiktokUser) {
                continue;
            }

            PalletReturn::where('customer_sales_channel_id', $customerSalesChannel->id)
                ->whereIn('state', self::OPEN_STATES)
                ->whereNotNull('platform_order_id')
                ->pluck('platform_order_id')
                ->chunk(self::TIKTOK_IDS_PER_CALL)
                ->each(function ($platformOrderIds) use ($tiktokUser) {
                    $response = $tiktokUser->getOrder($platformOrderIds->implode(','));

                    if (Arr::get($response, 'error')) {
                        Sentry::captureMessage('TikTok fulfilment order sync refused: '.json_encode(Arr::get($response, 'data')));

                        return;
                    }

                    foreach (Arr::get($response, 'data.orders', []) as $order) {
                        $this->handle($tiktokUser, $order);
                    }
                });
        }

        return 0;
    }
}
