<?php

/*
 * Author Louis Perez
 * Created on 30-12-2026-12h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Api\Group\GoodsIn;

use App\Actions\GoodsIn\Sowing\DeleteSowing;
use App\Enums\GoodsIn\Sowing\SowingTypeEnum;
use App\Models\GoodsIn\Sowing;
use App\Models\GoodsIn\StockDelivery;
use App\Models\GoodsIn\StockDeliveryItem;
use App\Models\Inventory\Warehouse;
use App\Models\SysAdmin\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsController;

class DeleteMobileStockDeliveryPlacement
{
    use AsController;
    use WithMobileStockDeliveries;

    /**
     * @throws \Throwable
     */
    public function asController(Warehouse $warehouse, StockDelivery $stockDelivery, Sowing $sowing, ActionRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->ensureCanViewStockDelivery($user, $warehouse, $stockDelivery);
        abort_unless(self::canUndoPlacements($user, $stockDelivery), 403, __('You can not book in stock deliveries.'));
        abort_unless($sowing->type === SowingTypeEnum::SOW && $sowing->stockDeliveryItem?->stock_delivery_id === $stockDelivery->id, 404);

        DB::transaction(function () use ($sowing, $user) {
            StockDeliveryItem::lockForUpdate()->findOrFail($sowing->stock_delivery_item_id);

            $sowing = Sowing::lockForUpdate()->find($sowing->id);
            abort_unless($sowing, 404);

            DeleteSowing::make()->action($sowing, $user);
        });

        return $this->respondWithStockDelivery($warehouse, $stockDelivery, $user, 'done', __('Undone: :type.', ['type' => __('Placed')]));
    }
}
