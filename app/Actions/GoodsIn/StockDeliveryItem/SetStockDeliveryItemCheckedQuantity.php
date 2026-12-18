<?php

namespace App\Actions\GoodsIn\StockDeliveryItem;

use App\Actions\Traits\Authorisations\WithGoodsInBookInAuthorisation;
use App\Actions\GoodsIn\StockDelivery\Hydrators\StockDeliveriesHydrateItems;
use App\Actions\GoodsIn\StockDelivery\UpdatePurchaseOrdersDeliveryStateFromStockDelivery;
use App\Actions\GoodsIn\StockDelivery\UpdateStockDeliveryStateFromGoodsIn;
use App\Actions\OrgAction;
use App\Actions\Procurement\PurchaseOrderTransaction\UpdatePurchaseOrderTransactionDeliveryStateFromStockDeliveryItem;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\GoodsIn\StockDelivery\StockDeliveryStateEnum;
use App\Enums\GoodsIn\StockDeliveryItem\StockDeliveryItemDiscrepancyOutcomeEnum;
use App\Enums\GoodsIn\StockDeliveryItem\StockDeliveryItemStateEnum;
use App\Http\Resources\Procurement\StockDeliveryItemResource;
use App\Models\GoodsIn\StockDeliveryItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;

/**
 * unit_quantity_checked and sko_quantity_checked are the whole count of the line. sko_quantity_to_place is the
 * count waiting to be put away, on top of what is already on a shelf, so a line counted and put away lot by lot
 * adds up (HELP-5298).
 */
class SetStockDeliveryItemCheckedQuantity extends OrgAction
{
    use WithGoodsInBookInAuthorisation;
    use WithActionUpdate;

    private StockDeliveryItem $stockDeliveryItem;

    public function rules(): array
    {
        return [
            'unit_quantity_checked' => ['required_without_all:sko_quantity_checked,sko_quantity_to_place', 'numeric', 'gte:0'],
            'sko_quantity_checked'  => ['sometimes', 'numeric', 'gte:0'],
            'sko_quantity_to_place' => ['sometimes', 'numeric', 'gte:0'],
            'confirm_surplus'       => ['sometimes', 'boolean'],
        ];
    }

    public function afterValidator(Validator $validator): void
    {
        $stockDelivery = $this->stockDeliveryItem->stockDelivery;

        if (!$this->stockDeliveryItem->canBeReceivedAfterAll()
            && ($this->stockDeliveryItem->state === StockDeliveryItemStateEnum::CANCELLED
                || !($stockDelivery->isInGoodsIn() || $stockDelivery->state === StockDeliveryStateEnum::BOOKED_IN))) {
            $validator->errors()->add('unit_quantity_checked', __('Items can only be checked while the delivery is being booked in'));

            return;
        }

        if (!$this->asAction && $validator->errors()->isEmpty()) {
            $this->ensureSurplusConfirmed($validator);
        }
    }

    /**
     * A web count that takes a line above what the delivery sent must be confirmed as extra stock: putting the same
     * goods away again on another location doubled AR26887 (HELP-5298). The mobile apps are not asked yet.
     */
    private function ensureSurplusConfirmed(Validator $validator): void
    {
        $data     = $validator->getData();
        $expected = (float) $this->stockDeliveryItem->unit_quantity;
        $current  = (float) $this->stockDeliveryItem->unit_quantity_checked;
        $checked  = $this->checkedUnits($this->stockDeliveryItem, Arr::only($data, ['unit_quantity_checked', 'sko_quantity_checked', 'sko_quantity_to_place']));

        if ($checked - $expected < 0.00005 || $checked <= $current || filter_var($data['confirm_surplus'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return;
        }

        $unitsPerSko = $this->stockDeliveryItem->unitsPerSko();

        $validator->errors()->add('confirm_surplus', __(':code: that makes :total, :extra more than the delivery sent. Is it extra stock that arrived? To move stock to another location use Move stock, not put away again.', [
            'code'  => $this->stockDeliveryItem->orgStock?->code,
            'total' => round($checked / $unitsPerSko, 4),
            'extra' => round(($checked - $expected) / $unitsPerSko, 4),
        ]));
    }

    private function checkedUnits(StockDeliveryItem $stockDeliveryItem, array $modelData): float
    {
        $placed      = (float) $stockDeliveryItem->unit_quantity_placed;
        $unitsPerSko = $stockDeliveryItem->unitsPerSko();

        return max($placed, match (true) {
            isset($modelData['sko_quantity_to_place']) => round($placed + $modelData['sko_quantity_to_place'] * $unitsPerSko, 4),
            isset($modelData['sko_quantity_checked'])  => round($modelData['sko_quantity_checked'] * $unitsPerSko, 4),
            default                                    => (float) $modelData['unit_quantity_checked'],
        });
    }

    public function handle(StockDeliveryItem $stockDeliveryItem, array $modelData): StockDeliveryItem
    {
        $checked = $this->checkedUnits($stockDeliveryItem, $modelData);

        if ($checked > 0 && $stockDeliveryItem->canBeReceivedAfterAll()) {
            $stockDeliveryItem->stockDelivery->update([
                'state'     => StockDeliveryStateEnum::BOOKED_IN,
                'placed_at' => null,
                'is_costed' => false,
            ]);
        }

        $recountAnswered = $stockDeliveryItem->discrepancy_outcome === StockDeliveryItemDiscrepancyOutcomeEnum::RECOUNT_REQUESTED
            && $checked === (float) $stockDeliveryItem->unit_quantity;

        $reopensRemainder = $checked !== (float) $stockDeliveryItem->unit_quantity_checked
            && SetStockDeliveryItemRemainderNotReceived::isMarked($stockDeliveryItem);

        $stockDeliveryItem = $this->update($stockDeliveryItem, [
            'unit_quantity_checked' => $checked,
            'checked_at'            => $stockDeliveryItem->checked_at ?? now(),
            ...($recountAnswered ? ['discrepancy_outcome' => null] : []),
            ...($reopensRemainder ? ['data' => Arr::except($stockDeliveryItem->data ?? [], 'remainder_not_received')] : []),
        ]);
        $stockDeliveryItem = CalculateStockDeliveryItemTotalPlaced::run($stockDeliveryItem);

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

        return $this->handle($stockDeliveryItem, $this->validatedData);
    }

    public function action(StockDeliveryItem $stockDeliveryItem, array $modelData): StockDeliveryItem
    {
        $this->asAction          = true;
        $this->stockDeliveryItem = $stockDeliveryItem;
        $this->initialisation($stockDeliveryItem->organisation, $modelData);

        return $this->handle($stockDeliveryItem, $this->validatedData);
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
