<?php

namespace App\Actions\GoodsIn\StockDelivery;

use App\Actions\GoodsIn\StockDeliveryPackingCheck\CreateStockDeliveryPackingChecks;
use Illuminate\Support\Facades\DB;
use App\Actions\Traits\Authorisations\WithGoodsInBookInAuthorisation;
use App\Actions\GoodsIn\StockDelivery\Traits\HasStockDeliveryHydrators;
use App\Actions\GoodsIn\StockDeliveryItem\Traits\WithStockDeliveryItemStatePropagation;
use App\Actions\Inventory\PalletMovement\GetPalletTypes;
use App\Actions\Inventory\PalletMovement\StorePalletsUsed;
use App\Actions\OrgAction;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\GoodsIn\StockDelivery\StockDeliveryStateEnum;
use App\Enums\GoodsIn\StockDeliveryItem\StockDeliveryItemStateEnum;
use App\Models\GoodsIn\StockDelivery;
use App\Models\GoodsIn\StockDeliveryItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class ReceiveStockDelivery extends OrgAction
{
    use WithGoodsInBookInAuthorisation;
    use AsAction;
    use HasStockDeliveryHydrators;
    use WithActionUpdate;
    use WithStockDeliveryItemStatePropagation;

    public int $hydratorsDelay = 0;

    private StockDelivery $stockDelivery;

    public const array RECEIVABLE_STATES = [
        StockDeliveryStateEnum::IN_PROCESS,
        StockDeliveryStateEnum::CONFIRMED,
        StockDeliveryStateEnum::READY_TO_SHIP,
        StockDeliveryStateEnum::DISPATCHED,
    ];

    /**
     * An agent container is received only after it was marked as dispatched.
     */
    public static function waitsForDispatch(StockDelivery $stockDelivery): bool
    {
        return DeleteStockDelivery::isAgentDelivery($stockDelivery)
            && $stockDelivery->delivery_note_id === null
            && in_array($stockDelivery->state, StockDeliveryStateEnum::beforeDispatch(), true);
    }

    public function afterValidator(Validator $validator): void
    {
        if (!$this->asAction && self::waitsForDispatch($this->stockDelivery)) {
            $validator->errors()->add('state', __('This container has not been marked as dispatched yet. Ask the agent to dispatch it first'));
        }
        if (!$this->asAction && $this->stockDelivery->isManagedByPartner() && $this->stockDelivery->state !== StockDeliveryStateEnum::DISPATCHED) {
            $validator->errors()->add('state', __('This delivery is managed by the partner until they dispatch it'));
        }
        if (!in_array($this->stockDelivery->state, self::RECEIVABLE_STATES, true)) {
            $validator->errors()->add('state', __('You can not receive this stock delivery with state :state', ['state' => $this->stockDelivery->state->value]));
        }
        if ($this->stockDelivery->hasNoProducts()) {
            $validator->errors()->add('state', __('This delivery has no products to receive, cancel it instead'));
        }
    }

    public function rules(): array
    {
        return StorePalletsUsed::rules($this->organisation, !$this->asAction && GetPalletTypes::goodsInRequired($this->organisation, 'stock_deliveries'));
    }

    public function handle(StockDelivery $stockDelivery, array $modelData = []): StockDelivery
    {
        $received = DB::transaction(function () use ($stockDelivery, $modelData) {
            $state = StockDelivery::whereKey($stockDelivery->id)->lockForUpdate()->first()->state;
            if (!in_array($state, self::RECEIVABLE_STATES, true)) {
                return false;
            }

            StorePalletsUsed::run($stockDelivery, Arr::get($modelData, 'pallets', []), request()->user()?->id);

            $stockDelivery->update([
                'state'       => StockDeliveryStateEnum::RECEIVED,
                'received_at' => now(),
            ]);

            $stockDelivery->items()
                ->where('state', '!=', StockDeliveryItemStateEnum::CANCELLED)
                ->get()
                ->each(fn (StockDeliveryItem $stockDeliveryItem) => $this->receiveItem($stockDeliveryItem));

            return true;
        });

        if (!$received) {
            return $stockDelivery->refresh();
        }

        UpdatePurchaseOrdersDeliveryStateFromStockDelivery::run($stockDelivery);

        rescue(fn () => ReportLateStockDeliveryPurchaseOrders::run($stockDelivery));
        rescue(fn () => CreateStockDeliveryPackingChecks::run($stockDelivery));

        $this->runStockDeliveryHydrators($stockDelivery);

        return $stockDelivery;
    }

    private function receiveItem(StockDeliveryItem $stockDeliveryItem): void
    {
        if ($stockDeliveryItem->state === StockDeliveryItemStateEnum::RECEIVED) {
            return;
        }

        $stockDeliveryItem = $this->update($stockDeliveryItem, [
            'state'       => StockDeliveryItemStateEnum::RECEIVED,
            'received_at' => now(),
        ]);

        $this->propagateStockDeliveryItemStateChange($stockDeliveryItem);
    }

    public function asController(StockDelivery $stockDelivery, ActionRequest $request): StockDelivery
    {
        $this->stockDelivery = $stockDelivery;
        $this->initialisation($stockDelivery->organisation, $request);

        return $this->handle($stockDelivery, $this->validatedData);
    }

    public function action(StockDelivery $stockDelivery, array $modelData = []): StockDelivery
    {
        $this->asAction      = true;
        $this->stockDelivery = $stockDelivery;
        $this->initialisation($stockDelivery->organisation, $modelData);

        return $this->handle($stockDelivery, $this->validatedData);
    }

    public function htmlResponse(StockDelivery $stockDelivery): RedirectResponse
    {
        return redirect()->back();
    }
}
