<?php

namespace App\Actions\GoodsIn\StockDelivery\UI;

use App\Actions\GoodsIn\StockDelivery\CloseStockDeliveryBookingIn;
use App\Actions\GoodsIn\StockDeliveryItem\UI\IndexStockDeliveryItems;
use App\Actions\Inventory\PalletMovement\GetPalletTypes;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithGoodsInBookInAuthorisation;
use App\Actions\UI\Incoming\ShowIncomingHub;
use App\Enums\GoodsIn\StockDelivery\StockDeliveryStateEnum;
use App\Enums\UI\Procurement\StockDeliveryTabsEnum;
use App\Http\Resources\Procurement\StockDeliveryItemResource;
use App\Models\GoodsIn\StockDelivery;
use App\Models\Inventory\Warehouse;
use App\Models\Procurement\OrgPartner;
use App\Models\SysAdmin\Organisation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

/**
 * One truck from a partner arrives as one delivery per delivery note. Goods in works it on one page: every line still
 * to deal with, from all the partner's deliveries dispatched that day, each counted and put away on its own delivery
 * (HELP-5298). Nothing is stored: partner and dispatch date are the truck.
 */
class ShowPartnerTruck extends OrgAction
{
    use WithGoodsInBookInAuthorisation;

    private OrgPartner $orgPartner;

    private string $date;

    private bool $canBookIn = false;

    /**
     * @return Collection<int, StockDelivery>
     */
    public static function deliveries(OrgPartner $orgPartner, string $date): Collection
    {
        return StockDelivery::query()
            ->where('organisation_id', $orgPartner->organisation_id)
            ->where('parent_type', 'OrgPartner')
            ->where('parent_id', $orgPartner->id)
            ->whereNotNull('dispatched_at')
            ->whereDate('dispatched_at', $date)
            ->where('state', '!=', StockDeliveryStateEnum::CANCELLED)
            ->orderBy('reference')
            ->get();
    }

    /**
     * The truck a partner delivery came on, when other deliveries came with it.
     *
     * @return array{org_partner_id: int, date: string, number_deliveries: int}|null
     */
    public static function truckOf(StockDelivery $stockDelivery): ?array
    {
        if ($stockDelivery->parent_type !== 'OrgPartner' || !$stockDelivery->dispatched_at) {
            return null;
        }

        $orgPartner = OrgPartner::find($stockDelivery->parent_id);
        if (!$orgPartner) {
            return null;
        }

        $date  = Carbon::parse($stockDelivery->dispatched_at)->toDateString();
        $count = self::deliveries($orgPartner, $date)->count();

        return $count > 1 ? ['org_partner_id' => $stockDelivery->parent_id, 'date' => $date, 'number_deliveries' => $count] : null;
    }

    public function authorize(ActionRequest $request): bool
    {
        $this->canBookIn = $this->authToBookIn($request, 'incoming.%d.edit');

        return ShowIncomingHub::canViewGoodsIn($request->user(), $this->warehouse);
    }

    public function inWarehouse(Organisation $organisation, Warehouse $warehouse, OrgPartner $orgPartner, string $date, ActionRequest $request): Collection
    {
        abort_unless($orgPartner->organisation_id === $warehouse->organisation_id && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date), 404);

        $this->orgPartner = $orgPartner;
        $this->date       = $date;
        $this->initialisationFromWarehouse($warehouse, $request);

        $deliveries = self::deliveries($orgPartner, $date);
        abort_if($deliveries->isEmpty(), 404);

        return $deliveries;
    }

    public function htmlResponse(Collection $deliveries, ActionRequest $request): Response
    {
        $prefix         = StockDeliveryTabsEnum::PENDING_ITEMS->value;
        $routeParams    = ['organisation' => $this->organisation->slug, 'warehouse' => $this->warehouse->slug];
        $truckParams    = ['orgPartner' => $this->orgPartner->id, 'date' => $this->date];
        $title          = $this->orgPartner->partner?->name.', '.Carbon::parse($this->date)->isoFormat('D MMM YYYY');
        $closable       = $deliveries->filter(fn (StockDelivery $stockDelivery) => CloseStockDeliveryBookingIn::canBeClosed($stockDelivery));
        $receivable     = $deliveries->filter(fn (StockDelivery $stockDelivery) => $stockDelivery->state === StockDeliveryStateEnum::DISPATCHED);
        $tableReference = (clone $deliveries->first())->setAttribute('state', StockDeliveryStateEnum::RECEIVED);

        $actions = [];
        if ($this->canBookIn && $receivable->isNotEmpty()) {
            $actions[] = [
                'type'  => 'button',
                'style' => 'save',
                'label' => trans_choice('Receive :count delivery|Receive :count deliveries', $receivable->count(), ['count' => $receivable->count()]),
                'icon'  => 'fal fa-check',
                'key'   => 'receive_partner_truck',
                'route' => ['method' => 'patch', 'name' => 'grp.models.partner-truck.receive', 'parameters' => $truckParams],
            ];
        }
        if ($this->canBookIn && $closable->isNotEmpty()) {
            $actions[] = [
                'type'       => 'button',
                'style'      => 'save',
                'label'      => trans_choice('Close :count delivery note|Close :count delivery notes', $closable->count(), ['count' => $closable->count()]),
                'icon'       => 'fal fa-check',
                'key'        => 'close_stock_delivery_booking_in',
                'exceptions' => $closable->flatMap(fn (StockDelivery $stockDelivery) => collect(CloseStockDeliveryBookingIn::exceptions($stockDelivery))
                    ->map(fn (array $line) => [...$line, 'reference' => $stockDelivery->reference]))->values()->all(),
                'data'       => ['stock_delivery_ids' => $closable->pluck('id')->values()->all()],
                'route'      => ['method' => 'patch', 'name' => 'grp.models.partner-truck.close', 'parameters' => $truckParams],
            ];
        }

        return Inertia::render('Procurement/PartnerTruck', [
            'title'       => $title,
            'breadcrumbs' => array_merge(ShowIncomingHub::make()->getBreadcrumbs($routeParams), [[
                'type'   => 'simple',
                'simple' => [
                    'label' => $title,
                    'route' => ['name' => 'grp.org.warehouses.show.incoming.partner_trucks.show', 'parameters' => [...$routeParams, ...$truckParams]],
                ],
            ]]),
            'pageHead'    => [
                'title'   => $title,
                'model'   => __('Truck'),
                'icon'    => ['icon' => ['fal', 'truck'], 'title' => __('Truck')],
                'actions' => $actions,
            ],
            'deliveries'  => $deliveries->map(fn (StockDelivery $stockDelivery) => [
                'reference'   => $stockDelivery->reference,
                'state'       => $stockDelivery->state->value,
                'state_label' => StockDeliveryStateEnum::labels()[$stockDelivery->state->value],
                'route'       => ['name' => 'grp.org.warehouses.show.incoming.stock_deliveries.show', 'parameters' => [...$routeParams, 'stockDelivery' => $stockDelivery->slug]],
            ])->values()->all(),
            'pallet_types'     => GetPalletTypes::options($this->organisation),
            'pallets_required' => GetPalletTypes::goodsInRequired($this->organisation, 'stock_deliveries'),
            $prefix       => StockDeliveryItemResource::collection(IndexStockDeliveryItems::make()->handleForDeliveries($deliveries->pluck('id')->all(), $prefix)),
        ])->table(IndexStockDeliveryItems::make()->tableStructure($tableReference, prefix: $prefix, withCosting: false, withFeedback: false, withElementGroups: false));
    }
}
