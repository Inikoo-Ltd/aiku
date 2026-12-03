<?php

namespace App\Actions\GoodsIn\StockDelivery;

use App\Actions\Traits\Authorisations\WithProcurementEditAuthorisation;
use App\Actions\Inventory\PalletMovement\ReversePalletMovements;
use App\Actions\GoodsIn\StockDelivery\Hydrators\StockDeliveriesHydrateItems;
use App\Actions\GoodsIn\StockDelivery\Traits\HasStockDeliveryHydrators;
use App\Actions\GoodsIn\StockDeliveryItem\Traits\WithStockDeliveryItemStatePropagation;
use App\Actions\Inventory\OrgStockMovement\DeleteOrgStockMovement;
use App\Actions\OrgAction;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\GoodsIn\StockDelivery\StockDeliveryStateEnum;
use App\Enums\GoodsIn\StockDeliveryItem\StockDeliveryItemStateEnum;
use App\Models\GoodsIn\StockDelivery;
use App\Models\GoodsIn\StockDeliveryItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use App\Models\SysAdmin\User;

class CancelStockDelivery extends OrgAction
{
    use WithProcurementEditAuthorisation;
    use AsAction;
    use HasStockDeliveryHydrators;
    use WithActionUpdate;
    use WithStockDeliveryItemStatePropagation;

    public int $hydratorsDelay = 0;

    private StockDelivery $stockDelivery;

    private ?User $cancelledBy = null;

    private const CANCELLABLE_STATES = [
        StockDeliveryStateEnum::RECEIVED,
        StockDeliveryStateEnum::CHECKED,
    ];

    private const CANCELLABLE_WHEN_EMPTY_STATES = [
        StockDeliveryStateEnum::IN_PROCESS,
        StockDeliveryStateEnum::CONFIRMED,
        StockDeliveryStateEnum::READY_TO_SHIP,
        StockDeliveryStateEnum::DISPATCHED,
        StockDeliveryStateEnum::BOOKING_IN,
        StockDeliveryStateEnum::BOOKED_IN,
    ];

    public function afterValidator(Validator $validator): void
    {
        if (!$this->asAction && $this->stockDelivery->isManagedByPartner()) {
            $validator->errors()->add('state', __('This delivery is managed by the partner until you receive it'));
        }
        if (!self::canBeCancelled($this->stockDelivery)) {
            $validator->errors()->add('state', __('You can not cancel this stock delivery with state :state', ['state' => $this->stockDelivery->state->value]));
        }
        if ($this->stockDelivery->items()->where('unit_quantity_placed', '>', 0)->exists()) {
            $validator->errors()->add('state', __('Some stock of this delivery is already in locations, undo those put-aways before cancelling'));
        }
    }

    public static function canBeCancelled(StockDelivery $stockDelivery): bool
    {
        if (in_array($stockDelivery->state, self::CANCELLABLE_STATES, true)) {
            return true;
        }

        return in_array($stockDelivery->state, self::CANCELLABLE_WHEN_EMPTY_STATES, true) && $stockDelivery->hasNoProducts();
    }

    public function handle(StockDelivery $stockDelivery): StockDelivery
    {
        return DB::transaction(fn () => $this->cancel($stockDelivery));
    }

    private function cancel(StockDelivery $stockDelivery): StockDelivery
    {
        ReversePalletMovements::run($stockDelivery, $this->cancelledBy?->id);
        $stockDelivery->items()
            ->where('state', '!=', StockDeliveryItemStateEnum::CANCELLED)
            ->get()
            ->each(fn (StockDeliveryItem $stockDeliveryItem) => $this->cancelItem($stockDeliveryItem));

        $stockDelivery->update([
            'state'                => StockDeliveryStateEnum::CANCELLED,
            'cancelled_at'         => now(),
            'cancelled_by_user_id' => $this->cancelledBy?->id,
        ]);

        UpdatePurchaseOrdersDeliveryStateFromStockDelivery::run($stockDelivery);

        StockDeliveriesHydrateItems::run($stockDelivery);
        $this->runStockDeliveryHydrators($stockDelivery);

        return $stockDelivery;
    }

    private function cancelItem(StockDeliveryItem $stockDeliveryItem): void
    {
        foreach ($stockDeliveryItem->sowings as $sowing) {
            if ($sowing->orgStockMovement) {
                DeleteOrgStockMovement::run($sowing->orgStockMovement);
            }

            $sowing->delete();
        }

        $stockDeliveryItem = $this->update($stockDeliveryItem, [
            'state'                => StockDeliveryItemStateEnum::CANCELLED,
            'cancelled_at'         => now(),
            'unit_quantity'        => 0,
            'unit_quantity_placed' => 0,
            'net_amount'           => 0,
            'grp_net_amount'       => 0,
            'org_net_amount'       => 0,
            'gross_amount'         => 0,
            'grp_gross_amount'     => 0,
            'org_gross_amount'     => 0,
        ]);

        $this->propagateStockDeliveryItemStateChange($stockDeliveryItem);
    }

    public function asController(StockDelivery $stockDelivery, ActionRequest $request): StockDelivery
    {
        $this->stockDelivery = $stockDelivery;
        $this->cancelledBy   = $request->user();
        $this->initialisation($stockDelivery->organisation, $request);

        return $this->handle($stockDelivery);
    }

    public function action(StockDelivery $stockDelivery, ?User $cancelledBy = null): StockDelivery
    {
        $this->asAction      = true;
        $this->stockDelivery = $stockDelivery;
        $this->cancelledBy   = $cancelledBy;
        $this->initialisation($stockDelivery->organisation, []);

        return $this->handle($stockDelivery);
    }

    public function htmlResponse(StockDelivery $stockDelivery): RedirectResponse
    {
        return redirect()->back();
    }
}
