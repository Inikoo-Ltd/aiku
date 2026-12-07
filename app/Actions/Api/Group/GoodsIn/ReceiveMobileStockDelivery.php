<?php

/*
 * Author Louis Perez
 * Created on 16-11-2026-11h-33m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Api\Group\GoodsIn;

use App\Actions\GoodsIn\StockDelivery\ReceiveStockDelivery;
use App\Actions\Inventory\PalletMovement\GetPalletTypes;
use App\Models\GoodsIn\StockDelivery;
use App\Models\Inventory\Warehouse;
use App\Models\SysAdmin\User;
use Illuminate\Http\JsonResponse;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsController;

class ReceiveMobileStockDelivery
{
    use AsController;
    use WithMobileStockDeliveries;

    public function asController(Warehouse $warehouse, StockDelivery $stockDelivery, ActionRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->ensureCanBookIn($user, $warehouse, $stockDelivery);

        if ($this->isWaitingForPartner($stockDelivery)) {
            $this->refuseState(__('This delivery is managed by the partner until they dispatch it'));
        }

        if (ReceiveStockDelivery::waitsForDispatch($stockDelivery)) {
            $this->refuseState(__('This container has not been marked as dispatched yet. Ask the agent to dispatch it first'));
        }

        if (!$request->has('pallets') && GetPalletTypes::goodsInRequired($stockDelivery->organisation, 'stock_deliveries')) {
            $this->refuseState(__('Pallets used must be entered when receiving this delivery: receive it on the computer.'));
        }

        ReceiveStockDelivery::make()->action($stockDelivery, $request->only('pallets'));

        return $this->respondWithStockDelivery($warehouse, $stockDelivery, $user, 'done', __('Marked as received.'));
    }
}
