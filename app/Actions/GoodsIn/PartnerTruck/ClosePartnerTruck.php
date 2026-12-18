<?php

namespace App\Actions\GoodsIn\PartnerTruck;

use App\Actions\GoodsIn\StockDelivery\CloseStockDeliveryBookingIn;
use App\Actions\GoodsIn\StockDelivery\UI\ShowPartnerTruck;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithGoodsInBookInAuthorisation;
use App\Models\GoodsIn\StockDelivery;
use App\Models\Procurement\OrgPartner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;

/**
 * Closes every delivery note of a partner truck whose lines are all done, after goods in checked the lines that
 * differ across all of them (HELP-5298).
 */
class ClosePartnerTruck extends OrgAction
{
    use WithGoodsInBookInAuthorisation;

    public function rules(): array
    {
        return [
            'acknowledge_exceptions' => ['sometimes', 'boolean'],
            'stock_delivery_ids'     => ['required', 'array'],
            'stock_delivery_ids.*'   => ['integer'],
        ];
    }

    private OrgPartner $orgPartner;

    private string $date;

    public function afterValidator(Validator $validator): void
    {
        $closable = $this->closable($this->orgPartner, $this->date, (array) $this->get('stock_delivery_ids', []));

        if ($closable->isEmpty()) {
            $validator->errors()->add('state', __('A delivery is closed once every line is put away, not received or closed short'));
        } elseif (!$this->get('acknowledge_exceptions') && $closable->contains(fn (StockDelivery $stockDelivery) => CloseStockDeliveryBookingIn::exceptions($stockDelivery))) {
            $validator->errors()->add('acknowledge_exceptions', __('Confirm the lines not received, short or over before closing'));
        }
    }

    /**
     * Only the delivery notes listed in the dialog goods in confirmed, never one that became closable meanwhile.
     *
     * @param  array<int, int>  $stockDeliveryIds
     * @return Collection<int, StockDelivery>
     */
    private function closable(OrgPartner $orgPartner, string $date, array $stockDeliveryIds): Collection
    {
        return ShowPartnerTruck::deliveries($orgPartner, $date)
            ->filter(fn (StockDelivery $stockDelivery) => in_array($stockDelivery->id, $stockDeliveryIds) && CloseStockDeliveryBookingIn::canBeClosed($stockDelivery));
    }

    public function handle(OrgPartner $orgPartner, string $date, array $modelData = []): int
    {
        return $this->closable($orgPartner, $date, Arr::get($modelData, 'stock_delivery_ids', []))
            ->filter(fn (StockDelivery $stockDelivery) => rescue(
                fn () => CloseStockDeliveryBookingIn::make()->action($stockDelivery, Arr::only($modelData, ['acknowledge_exceptions'])),
                null,
                fn (\Throwable $exception) => !$exception instanceof ValidationException
            ))
            ->count();
    }

    public function asController(OrgPartner $orgPartner, string $date, ActionRequest $request): int
    {
        abort_unless(preg_match('/^\d{4}-\d{2}-\d{2}$/', $date), 404);
        $this->orgPartner = $orgPartner;
        $this->date       = $date;
        $this->initialisation($orgPartner->organisation, $request);

        return $this->handle($orgPartner, $date, $this->validatedData);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
