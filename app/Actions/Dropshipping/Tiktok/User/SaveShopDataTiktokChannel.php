<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 19 Jul 2025 09:01:58 British Summer Time, Trnava, Slovakia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\Tiktok\User;

use App\Actions\Traits\WithActionUpdate;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Dropshipping\TiktokUser;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Lorisleiva\Actions\Concerns\AsAction;

class SaveShopDataTiktokChannel
{
    use asAction;
    use WithActionUpdate;

    public function handle(TiktokUser $tiktokUser): array
    {
        $shopData = ['data' => $tiktokUser->data ?? []];
        $tiktokShop = $tiktokUser->getAuthorizedShop();
        data_set($shopData, 'data.authorized_shop', Arr::get($tiktokShop, 'data.shops'));

        $tiktokUser = $this->update($tiktokUser, $shopData);

        $tiktokWarehouses = $tiktokUser->getWarehouses();
        $tiktokUser->updateWebhook('ORDER_STATUS_CHANGE', route('webhooks.tiktok.orders.create'));

        $tiktokRefused = (bool) Arr::get($tiktokWarehouses, 'error');

        $defaultWarehouse = null;
        foreach (Arr::get($tiktokWarehouses, 'data.warehouses', []) as $warehouse) {
            if ($warehouse['is_default'] === true) {
                $defaultWarehouse = $warehouse;
            }
        }

        $warehouses = $tiktokRefused ? Arr::get($tiktokUser->data, 'warehouse') : Arr::get($tiktokWarehouses, 'data.warehouses');
        data_set($shopData, 'data.warehouse', $warehouses);

        $warehousesAnswer = [
            'code'       => Arr::get($tiktokWarehouses, 'code'),
            'message'    => $tiktokRefused ? Arr::get($tiktokWarehouses, 'data') : Arr::get($tiktokWarehouses, 'message'),
            'request_id' => Arr::get($tiktokWarehouses, 'request_id'),
            'warehouses' => $tiktokRefused ? null : count(Arr::get($tiktokWarehouses, 'data.warehouses', [])),
            'read_at'    => now()->toIso8601String(),
        ];
        data_set($shopData, 'data.warehouses_answer', $warehousesAnswer);

        if (!$defaultWarehouse) {
            Log::warning('TikTok listed no default warehouse for the shop', [
                'tiktok_user_id' => $tiktokUser->id,
                'tiktok_shop_id' => $tiktokUser->tiktok_shop_id,
                'answer'         => $warehousesAnswer,
                'listed'         => Arr::map(Arr::get($tiktokWarehouses, 'data.warehouses', []), fn ($warehouse) => Arr::only($warehouse, ['id', 'type', 'sub_type', 'effect_status', 'is_default'])),
            ]);
        }

        $storedWarehouseIsInShop = $tiktokUser->tiktok_warehouse_id && in_array($tiktokUser->tiktok_warehouse_id, Arr::pluck($warehouses ?? [], 'id'), true);
        if ($defaultWarehouse && !$storedWarehouseIsInShop) {
            data_set($shopData, 'tiktok_warehouse_id', Arr::get($defaultWarehouse, 'id'));
        }

        $this->update($tiktokUser, $shopData);

        return $tiktokWarehouses;
    }

    public function getCommandSignature(): string
    {
        return 'tiktok:data_update {customerSalesChannel}';
    }

    public function asCommand(Command $command): void
    {
        $customerSalesChannel = CustomerSalesChannel::where('slug', $command->argument('customerSalesChannel'))->firstOrFail();
        $tiktokWarehouses = $this->handle($customerSalesChannel->user);

        $command->line("\nTikTok warehouses answer:");
        $command->line(json_encode($tiktokWarehouses, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $command->line('Warehouse id: '.($customerSalesChannel->user->refresh()->tiktok_warehouse_id ?? '-'));

        $command->info("\nShop data updated successfully.");
    }
}
