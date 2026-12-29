<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 25 Feb 2026 19:58:28 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\SysAdmin\Organisation\Hydrators;

use App\Enums\Ordering\Order\OrderStateEnum;
use App\Models\SysAdmin\Organisation;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Lorisleiva\Actions\Concerns\AsAction;

class OrganisationHydrateOrderStatePicked implements ShouldBeUnique
{
    use AsAction;

    public function getJobUniqueId(int $organisationID): string
    {
        return (string) $organisationID;
    }

    public function handle(int $organisationID): void
    {
        $organisation = Organisation::find($organisationID);
        if (!$organisation) {
            return;
        }

        $pickedOrders = $organisation->orders()
            ->where('state', OrderStateEnum::PICKED)
            ->selectRaw('count(*) as total, sum(org_net_amount) as org_amount, sum(grp_net_amount) as grp_amount')
            ->toBase()
            ->first();

        $ordersPickedToday = $organisation->orders()
            ->whereDate('picked_at', Carbon::today())
            ->selectRaw('count(*) as total, sum(org_net_amount) as org_amount, sum(grp_net_amount) as grp_amount')
            ->toBase()
            ->first();

        $stats = [
            'number_orders_state_picked'              => $pickedOrders->total,
            'orders_state_picked_amount_org_currency' => $pickedOrders->org_amount ?: 0,
            'orders_state_picked_amount_grp_currency' => $pickedOrders->grp_amount ?: 0,

            'number_orders_picked_today'              => $ordersPickedToday->total,
            'orders_picked_today_amount_org_currency' => $ordersPickedToday->org_amount ?: 0,
            'orders_picked_today_amount_grp_currency' => $ordersPickedToday->grp_amount ?: 0,
        ];

        $organisation->orderHandlingStats()->update($stats);
    }

    public function getCommandSignature(): string
    {
        return 'organisation:hydrate-order-state-picked {organisation?}';
    }

    public function asCommand(Command $command): int
    {
        if ($command->argument('organisation')) {
            $organisation = Organisation::where('slug', $command->argument('organisation'))->first();
            $this->handle($organisation->id);
            return 0;
        }

        foreach (Organisation::all() as $organisation) {
            $this->handle($organisation->id);
        }
        return 0;

    }




}
