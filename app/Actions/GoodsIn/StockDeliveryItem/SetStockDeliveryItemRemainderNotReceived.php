<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-16 09:25
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Actions\GoodsIn\StockDeliveryItem;

use App\Actions\GoodsIn\StockDelivery\Hydrators\StockDeliveriesHydrateItems;
use App\Actions\GoodsIn\StockDelivery\UpdatePurchaseOrdersDeliveryStateFromStockDelivery;
use App\Actions\GoodsIn\StockDelivery\UpdateStockDeliveryStateFromGoodsIn;
use App\Actions\OrgAction;
use App\Actions\Procurement\PurchaseOrderTransaction\UpdatePurchaseOrderTransactionDeliveryStateFromStockDeliveryItem;
use App\Actions\Traits\Authorisations\WithGoodsInBookInAuthorisation;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\GoodsIn\StockDeliveryItem\StockDeliveryItemStateEnum;
use App\Http\Resources\Procurement\StockDeliveryItemResource;
use App\Models\GoodsIn\StockDeliveryItem;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;

/**
 * Goods in closes a line that arrived short: the units still missing will not come with this delivery,
 * so the line leaves Pending items and is placed once what was counted is on a shelf. The shortfall stays an
 * under delivery for procurement to follow up.
 */
class SetStockDeliveryItemRemainderNotReceived extends OrgAction
{
    use WithGoodsInBookInAuthorisation;
    use WithActionUpdate;

    private StockDeliveryItem $stockDeliveryItem;

    public static function canBeMarked(StockDeliveryItem $stockDeliveryItem): bool
    {
        $checked = (float) $stockDeliveryItem->unit_quantity_checked;

        return in_array($stockDeliveryItem->state, [StockDeliveryItemStateEnum::CHECKED, StockDeliveryItemStateEnum::PLACED], true)
            && $checked > 0
            && $checked < (float) $stockDeliveryItem->unit_quantity
            && !self::isMarked($stockDeliveryItem)
            && (bool) $stockDeliveryItem->stockDelivery?->isInGoodsIn();
    }

    public static function isMarked(StockDeliveryItem $stockDeliveryItem): bool
    {
        return Arr::has($stockDeliveryItem->data ?? [], 'remainder_not_received');
    }

    public function afterValidator(Validator $validator): void
    {
        if (!self::canBeMarked($this->stockDeliveryItem)) {
            $validator->errors()->add('remainder_not_received', __('Only a line checked short of its delivered quantity can be closed while the delivery is being booked in'));
        }
    }

    public function handle(StockDeliveryItem $stockDeliveryItem, ?User $user): StockDeliveryItem
    {
        $data = $stockDeliveryItem->data ?? [];

        $data['remainder_not_received'] = [
            'unit_quantity' => round((float) $stockDeliveryItem->unit_quantity - (float) $stockDeliveryItem->unit_quantity_checked, 4),
            'user_id'       => $user?->id,
            'user_name'     => $user?->contact_name,
            'at'            => now()->toIso8601String(),
        ];

        $stockDeliveryItem = CalculateStockDeliveryItemTotalPlaced::run($this->update($stockDeliveryItem, ['data' => $data]));

        $stockDelivery = $stockDeliveryItem->stockDelivery;

        StockDeliveriesHydrateItems::run($stockDelivery);
        UpdatePurchaseOrderTransactionDeliveryStateFromStockDeliveryItem::run($stockDeliveryItem);
        UpdateStockDeliveryStateFromGoodsIn::run($stockDelivery);
        UpdatePurchaseOrdersDeliveryStateFromStockDelivery::run($stockDelivery->refresh());

        return $stockDeliveryItem->refresh();
    }

    public function asController(StockDeliveryItem $stockDeliveryItem, ActionRequest $request): StockDeliveryItem
    {
        $this->stockDeliveryItem = $stockDeliveryItem;
        $this->initialisation($stockDeliveryItem->organisation, $request);

        return $this->handle($stockDeliveryItem, $request->user());
    }

    public function action(StockDeliveryItem $stockDeliveryItem, ?User $user = null): StockDeliveryItem
    {
        $this->asAction          = true;
        $this->stockDeliveryItem = $stockDeliveryItem;
        $this->initialisation($stockDeliveryItem->organisation, []);

        return $this->handle($stockDeliveryItem, $user);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }

    public function jsonResponse(StockDeliveryItem $stockDeliveryItem): StockDeliveryItemResource
    {
        return new StockDeliveryItemResource($stockDeliveryItem);
    }
}
