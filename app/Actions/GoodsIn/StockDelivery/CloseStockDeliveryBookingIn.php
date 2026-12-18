<?php

namespace App\Actions\GoodsIn\StockDelivery;

use App\Actions\GoodsIn\StockDeliveryItem\SetStockDeliveryItemRemainderNotReceived;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithGoodsInBookInAuthorisation;
use App\Enums\GoodsIn\StockDelivery\StockDeliveryStateEnum;
use App\Enums\GoodsIn\StockDeliveryItem\StockDeliveryItemStateEnum;
use App\Models\GoodsIn\StockDelivery;
use App\Models\GoodsIn\StockDeliveryItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;

/**
 * Goods in closes a partner delivery once every line is done: it is booked in and its costing starts. Lines that
 * were not received, or counted short or over, are listed first and must be acknowledged (HELP-5298).
 */
class CloseStockDeliveryBookingIn extends OrgAction
{
    use WithGoodsInBookInAuthorisation;

    private StockDelivery $stockDelivery;

    public static function canBeClosed(StockDelivery $stockDelivery): bool
    {
        return $stockDelivery->parent_type === 'OrgPartner'
            && $stockDelivery->state === StockDeliveryStateEnum::BOOKING_IN
            && $stockDelivery->bookingInLinesLeft()['unplaced'] === 0;
    }

    /**
     * @return array<int, array{code: ?string, expected: float, received: float, issue: string}>
     */
    public static function exceptions(StockDelivery $stockDelivery): array
    {
        return $stockDelivery->items()
            ->with('orgStock')
            ->whereIn('state', [StockDeliveryItemStateEnum::PLACED, StockDeliveryItemStateEnum::NOT_RECEIVED])
            ->whereColumn('unit_quantity_checked', '<>', 'unit_quantity')
            ->orderBy('id')
            ->get()
            ->map(function (StockDeliveryItem $item) {
                $unitsPerSko = $item->unitsPerSko();
                $expected    = round((float) $item->unit_quantity / $unitsPerSko, 4);
                $received    = round((float) $item->unit_quantity_checked / $unitsPerSko, 4);

                return [
                    'code'     => $item->orgStock?->code,
                    'expected' => $expected,
                    'received' => $received,
                    'issue'    => match (true) {
                        $item->state === StockDeliveryItemStateEnum::NOT_RECEIVED => __('Not received'),
                        $received > $expected                                       => __('Over delivered'),
                        SetStockDeliveryItemRemainderNotReceived::isMarked($item)   => __('Rest not received'),
                        default                                                     => __('Under delivered'),
                    },
                ];
            })
            ->all();
    }

    public function rules(): array
    {
        return [
            'acknowledge_exceptions' => ['sometimes', 'boolean'],
        ];
    }

    public function afterValidator(Validator $validator): void
    {
        if (!self::canBeClosed($this->stockDelivery)) {
            $validator->errors()->add('state', __('A delivery is closed once every line is put away, not received or closed short'));

            return;
        }

        if (self::exceptions($this->stockDelivery) && !$this->get('acknowledge_exceptions')) {
            $validator->errors()->add('acknowledge_exceptions', __('Confirm the lines not received, short or over before closing'));
        }
    }

    public function handle(StockDelivery $stockDelivery): StockDelivery
    {
        return DB::transaction(function () use ($stockDelivery) {
            if (StockDelivery::lockForUpdate()->find($stockDelivery->id)->state !== StockDeliveryStateEnum::BOOKING_IN) {
                throw ValidationException::withMessages(['state' => __('This delivery note is already closed')]);
            }

            return UpdateStockDeliveryStateFromGoodsIn::make()->action($stockDelivery->refresh(), closing: true);
        });
    }

    public function asController(StockDelivery $stockDelivery, ActionRequest $request): StockDelivery
    {
        $this->stockDelivery = $stockDelivery;
        $this->initialisation($stockDelivery->organisation, $request);

        return $this->handle($stockDelivery);
    }

    public function action(StockDelivery $stockDelivery, array $modelData = []): StockDelivery
    {
        $this->asAction      = true;
        $this->stockDelivery = $stockDelivery;
        $this->initialisation($stockDelivery->organisation, $modelData);

        return $this->handle($stockDelivery);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
