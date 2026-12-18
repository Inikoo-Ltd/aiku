<?php

namespace App\Actions\GoodsIn\StockDelivery;

use App\Actions\Procurement\ProcurementNote\StoreProcurementNote;
use App\Enums\GoodsIn\StockDelivery\StockDeliveryStateEnum;
use App\Models\GoodsIn\StockDelivery;
use Illuminate\Console\Command;
use Laravel\Nightwatch\Facades\Nightwatch;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * A partner delivery left waiting for Close delivery note more than 2 days after its last put-away is closed for
 * goods in, so its costing and purchase orders never stall (HELP-5298). The lines that differ stay on Under/Over
 * delivered items, and a note says it was closed automatically.
 */
class AutoCloseStockDeliveriesBookingIn
{
    use AsAction;

    public const int WAITING_DAYS = 2;

    public string $commandSignature = 'stock-deliveries:auto-close-booking-in';

    public string $commandDescription = 'Close partner stock deliveries left waiting for Close delivery note';

    public function handle(): int
    {
        $closed = 0;

        $this->waiting()->each(function (StockDelivery $stockDelivery) use (&$closed) {
            if (!CloseStockDeliveryBookingIn::canBeClosed($stockDelivery)) {
                return;
            }

            $differences = count(CloseStockDeliveryBookingIn::exceptions($stockDelivery));

            if (!rescue(fn () => CloseStockDeliveryBookingIn::make()->action($stockDelivery, ['acknowledge_exceptions' => true]))) {
                return;
            }
            $closed++;

            rescue(fn () => StoreProcurementNote::make()->action($stockDelivery, [
                'body' => trans_choice(
                    'Closed automatically: nobody pressed Close delivery note within :days days of the last put-away. :count line differs from what was sent; see Under/Over delivered items.|Closed automatically: nobody pressed Close delivery note within :days days of the last put-away. :count lines differ from what was sent; see Under/Over delivered items.',
                    $differences,
                    ['days' => self::WAITING_DAYS, 'count' => $differences]
                ),
            ], strict: false));
        });

        return $closed;
    }

    /**
     * @return \Illuminate\Support\Collection<int, StockDelivery>
     */
    public function waiting(): \Illuminate\Support\Collection
    {
        $lastPutAway = '(select max(sowings.sowed_at) from sowings where sowings.stock_delivery_id = stock_deliveries.id)';

        return StockDelivery::query()
            ->where('parent_type', 'OrgPartner')
            ->where('state', StockDeliveryStateEnum::BOOKING_IN)
            ->whereRaw("coalesce($lastPutAway, stock_deliveries.updated_at) < ?", [now()->subDays(self::WAITING_DAYS)])
            ->get();
    }

    public function asCommand(Command $command): int
    {
        Nightwatch::dontSample();

        $command->info(__('Closed :count stock deliveries', ['count' => $this->handle()]));

        return 0;
    }
}
