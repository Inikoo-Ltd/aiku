<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 04 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Events;

use App\Enums\Ordering\Order\OrderStateEnum;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

/**
 * A basket's total changed, by the customer in another tab, the stock sync, offers or staff.
 * A checkout page open on that basket reloads, so its card payment session is created again
 * for the new amount instead of charging the one priced when the page opened (PRE-64, PRE-126).
 * Sent from CalculateOrderTotalAmounts once the edit commits, so the reloaded page reads the new lines;
 * a failed broadcast is swallowed so it never stops the recalculation.
 */
class RetinaBasketChangedEvent implements ShouldBroadcastNow, ShouldRescue, ShouldDispatchAfterCommit
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(public int $customerId, public int $orderId)
    {
    }

    /**
     * Asked when the event is sent, once the change has committed. A total that moves while the
     * order is being placed (the cash on delivery fee) commits with the order already submitted:
     * reloading the checkout then cancels the customer's move to the order page, leaves them on an
     * empty basket and loses the purchase event (HELP-5118).
     */
    public function broadcastWhen(): bool
    {
        return DB::table('orders')->where('id', $this->orderId)->where('state', OrderStateEnum::CREATING->value)->exists();
    }

    public function broadcastWith(): array
    {
        return [
            'order_id' => $this->orderId,
        ];
    }

    public function broadcastAs(): string
    {
        return 'basket-changed';
    }

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('retina.'.$this->customerId.'.customer'),
        ];
    }
}
