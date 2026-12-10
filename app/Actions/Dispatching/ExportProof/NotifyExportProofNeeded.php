<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\ExportProof;

use App\Actions\Dispatching\ExportProof\UI\IndexExportsWithoutOurShipment;
use App\Actions\SysAdmin\User\NotifyUserOnChosenChannels;
use App\Enums\SysAdmin\User\UserNotificationEnum;
use App\Models\Ordering\Order;
use App\Models\SysAdmin\User;
use App\Notifications\ExportProofNeededNotification;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Tells the people named in the organisation settings (export_proof.notify_user_ids) that an order left with the customer's own courier.
 * An order dispatched again (several delivery notes) is announced once
 */
class NotifyExportProofNeeded
{
    use AsAction;

    public function handle(Order $order): int
    {
        if ($order->hasExportProof() || !Order::whereKey($order->id)->exportedWithoutOurShipment()->exists()) {
            return 0;
        }

        $warehouse = $order->deliveryNotes()->orderByDesc('delivery_notes.id')->first()?->warehouse;
        if (!$warehouse) {
            return 0;
        }

        $slug  = 'export-proof-'.$order->id;
        $users = User::whereIn('id', Arr::get($order->organisation->settings, 'export_proof.notify_user_ids') ?: [])
            ->where('status', true)
            ->get()
            ->filter(fn (User $user) => IndexExportsWithoutOurShipment::canView($user, $warehouse))
            ->reject(fn (User $user) => $user->notifications()->where('type', ExportProofNeededNotification::class)->where('data', 'like', '%"slug":"'.$slug.'"%')->exists());

        foreach ($users as $user) {
            $notification = new ExportProofNeededNotification($order, $warehouse);
            NotifyUserOnChosenChannels::run(
                $user,
                UserNotificationEnum::EXPORT_PROOF_NEEDED,
                $notification,
                $notification->title(),
                $notification->body(),
                $notification->url()
            );
        }

        return $users->count();
    }
}
