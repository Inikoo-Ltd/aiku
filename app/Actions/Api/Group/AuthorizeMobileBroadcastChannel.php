<?php

/*
 * Author Louis Perez
 * Created on 26-11-2026-10h-46m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Api\Group;

use App\Models\Inventory\Warehouse;
use App\Models\SysAdmin\User;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Validator;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsController;

/**
 * Signs a private channel subscription for the staff app's token, through the same channel rules as the web.
 * Only the channels the app listens to: the user's own, an open record's, the goods out backlog, the stock changes of
 * an organisation, the employee's own clocking, and Verba's Slack V·Desks and Slack direct messages.
 */
class AuthorizeMobileBroadcastChannel
{
    use AsController;
    use WithMobileModuleAccess;

    public const string CHANNELS = '/^private-grp\.(personal\.\d+|mobile\.[a-z_]+\.\d+|org\.\d+\.dispatching-backlog|[A-Za-z0-9_-]+\.stock_movement|employee\.\d+\.clocking|slack-direct\.\d+|slack\.\d+(\.team\.[A-Za-z0-9]+)?)$/';

    private const string STOCK_CHANNEL = '/^private-grp\.([A-Za-z0-9_-]+)\.stock_movement$/';

    public function asController(ActionRequest $request): mixed
    {
        Validator::make($request->all(), [
            'socket_id'    => ['required', 'string', 'max:64', 'regex:/^\d+\.\d+$/'],
            'channel_name' => ['required', 'string', 'max:128', 'regex:'.self::CHANNELS],
        ])->validate();

        if (preg_match(self::STOCK_CHANNEL, $request->input('channel_name'), $matches)) {
            abort_unless($this->worksWithStockOf($request->user(), $matches[1]), 403);
        }

        return Broadcast::auth($request);
    }

    private function worksWithStockOf(User $user, string $organisationSlug): bool
    {
        return $user->authorisedWarehouses()
            ->whereHas('organisation', fn ($query) => $query->where('slug', $organisationSlug))
            ->get()
            ->contains(fn (Warehouse $warehouse) => self::canViewGoodsOut($user, $warehouse) || self::canViewInventory($user, $warehouse) || self::canViewReturns($user, $warehouse));
    }
}
