<?php

namespace App\Actions\GoodsIn\PartnerTruck;

use App\Actions\GoodsIn\StockDelivery\ReceiveStockDelivery;
use App\Actions\GoodsIn\StockDelivery\UI\ShowPartnerTruck;
use App\Actions\Inventory\PalletMovement\GetPalletTypes;
use App\Actions\Inventory\PalletMovement\StorePalletsUsed;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithGoodsInBookInAuthorisation;
use App\Enums\GoodsIn\StockDelivery\StockDeliveryStateEnum;
use App\Models\GoodsIn\StockDelivery;
use App\Models\Procurement\OrgPartner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\ActionRequest;

/**
 * Receives every dispatched delivery of a partner truck at once. The pallets the truck came on are recorded once, on
 * the first delivery (HELP-5298).
 */
class ReceivePartnerTruck extends OrgAction
{
    use WithGoodsInBookInAuthorisation;

    public function rules(): array
    {
        return StorePalletsUsed::rules($this->organisation, !$this->asAction && GetPalletTypes::goodsInRequired($this->organisation, 'stock_deliveries'));
    }

    public function handle(OrgPartner $orgPartner, string $date, array $modelData = []): int
    {
        $pallets = Arr::get($modelData, 'pallets', []);

        return ShowPartnerTruck::deliveries($orgPartner, $date)
            ->filter(fn (StockDelivery $stockDelivery) => $stockDelivery->state === StockDeliveryStateEnum::DISPATCHED && !$stockDelivery->hasNoProducts())
            ->values()
            ->each(function (StockDelivery $stockDelivery, int $index) use ($pallets) {
                ReceiveStockDelivery::make()->action($stockDelivery, $index === 0 && $pallets ? ['pallets' => $pallets] : []);
            })
            ->count();
    }

    public function asController(OrgPartner $orgPartner, string $date, ActionRequest $request): int
    {
        abort_unless(preg_match('/^\d{4}-\d{2}-\d{2}$/', $date), 404);
        $this->initialisation($orgPartner->organisation, $request);

        return $this->handle($orgPartner, $date, $this->validatedData);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
