<?php

namespace App\Actions\Api\Group\GoodsIn;

use App\Actions\GoodsIn\StockDelivery\CloseStockDeliveryBookingIn;
use App\Models\GoodsIn\StockDelivery;
use App\Models\Inventory\Warehouse;
use App\Models\SysAdmin\User;
use Illuminate\Http\JsonResponse;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsController;

class CloseMobileStockDelivery
{
    use AsController;
    use WithMobileStockDeliveries;

    public function asController(Warehouse $warehouse, StockDelivery $stockDelivery, ActionRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->ensureCanBookIn($user, $warehouse, $stockDelivery);

        $stockDelivery = CloseStockDeliveryBookingIn::make()->action($stockDelivery, [
            'acknowledge_exceptions' => $request->boolean('acknowledge_exceptions'),
        ]);

        return $this->respondWithStockDelivery($warehouse, $stockDelivery->refresh(), $user, 'done', __('Delivery note closed. It is booked in and its costing has started.'));
    }
}
