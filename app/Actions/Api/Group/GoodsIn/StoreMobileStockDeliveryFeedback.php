<?php

/*
 * Author Louis Perez
 * Created on 31-12-2026-14h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Api\Group\GoodsIn;

use App\Actions\GoodsIn\StockDeliveryFollowUp\StoreStockDeliveryFeedback;
use App\Models\GoodsIn\StockDelivery;
use App\Models\Inventory\Warehouse;
use App\Models\SysAdmin\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsController;

class StoreMobileStockDeliveryFeedback
{
    use AsController;
    use WithMobileStockDeliveries;

    public function asController(Warehouse $warehouse, StockDelivery $stockDelivery, ActionRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->ensureCanBookIn($user, $warehouse, $stockDelivery);

        if ($stockDelivery->feedback?->isSent()) {
            return $this->respondWithStockDelivery($warehouse, $stockDelivery, $user, 'nothing_changed', __('The feedback of this delivery was already sent.'));
        }

        StoreStockDeliveryFeedback::make()->action($stockDelivery, $user, Arr::only($request->all(), ['rating', 'topics', 'comment', 'photos']));

        return $this->respondWithStockDelivery($warehouse, $stockDelivery, $user, 'done', __('Feedback sent.'));
    }
}
