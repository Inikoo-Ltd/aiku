<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Wed, 24 Jan 2024 16:14:16 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Fulfilment\PalletReturn;

use App\Actions\Dropshipping\Shopify\Fulfilment\FulfillOrderToShopify;
use App\Enums\Inventory\PalletMovement\PalletMovementTypeEnum;
use App\Actions\Inventory\PalletMovement\StorePalletsDispatched;
use App\Actions\Dropshipping\Tiktok\Order\FulfillOrderToTiktok;
use App\Actions\Fulfilment\Fulfilment\Hydrators\FulfilmentHydratePalletReturns;
use App\Actions\Dropshipping\CustomerSalesChannel\Hydrators\CustomerSalesChannelsHydrateFulfilmentOrders;
use App\Actions\Fulfilment\FulfilmentCustomer\Hydrators\FulfilmentCustomerHydratePalletReturns;
use App\Actions\Fulfilment\PickingSession\AutoFinishPackingFulfilmentPickingSession;
use App\Actions\Fulfilment\PickingSession\CalculateFulfilmentPickingSessionPicks;
use App\Actions\Fulfilment\Pallet\ReturnPallet;
use App\Actions\Fulfilment\PalletReturn\Hydrators\PalletReturnHydratePallets;
use App\Actions\Fulfilment\PalletReturn\Notifications\SendPalletReturnNotification;
use App\Actions\Fulfilment\RecurringBill\CalculateRecurringBillTotals;
use App\Actions\Inventory\Warehouse\Hydrators\WarehouseHydratePalletReturns;
use App\Actions\OrgAction;
use App\Actions\SysAdmin\Group\Hydrators\GroupHydratePalletReturns;
use App\Actions\SysAdmin\Organisation\Hydrators\OrganisationHydratePalletReturns;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\Fulfilment\Pallet\PalletStatusEnum;
use App\Enums\Fulfilment\PalletReturn\PalletReturnItemStateEnum;
use App\Enums\Fulfilment\PalletReturn\PalletReturnStateEnum;
use App\Enums\Fulfilment\PalletReturn\PalletReturnTypeEnum;
use App\Enums\Ordering\Platform\PlatformTypeEnum;
use App\Http\Resources\Fulfilment\PalletReturnResource;
use App\Models\Fulfilment\Pallet;
use App\Models\Fulfilment\PalletReturn;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

class DispatchPalletReturn extends OrgAction
{
    use WithActionUpdate;

    private PalletReturn $palletReturn;


    /**
     * @throws \Throwable
     */
    public function handle(PalletReturn $palletReturn, array $modelData): PalletReturn
    {
        if ($palletReturn->hasUnprintedLeaflets()) {
            throw ValidationException::withMessages([
                'messages' => __('Print the customer inserts of this return before dispatching it.'),
            ]);
        }

        $modelData['dispatched_at'] = now();
        $modelData['state'] = PalletReturnStateEnum::DISPATCHED;

        /** @var Pallet $pallet */
        $pallets = $palletReturn->pallets()
            ->where('pallets.pallet_return_id', $palletReturn->id)
            ->whereNot('pallets.status', PalletStatusEnum::INCIDENT->value)
            ->wherePivot('state', '!=', PalletReturnItemStateEnum::CANCEL->value)
            ->get();

        if ($palletReturn->type == PalletReturnTypeEnum::PALLET) {
            $palletReturn = DB::transaction(function () use ($palletReturn, $pallets) {
                /** @var Pallet $pallet */
                foreach ($pallets as $pallet) {
                    $pallet = ReturnPallet::make()->action(
                        pallet: $pallet,
                        calculateParentTotals: false
                    );

                    $palletReturn->pallets()->syncWithoutDetaching([
                        $pallet->id => [
                            'state' => PalletReturnStateEnum::DISPATCHED
                        ]
                    ]);
                }

                return $palletReturn;
            });
        }

        $palletReturn->items()
            ->where('state', '!=', PalletReturnItemStateEnum::CANCEL)
            ->update([
                'quantity_dispatched' => DB::raw('quantity_picked'),
            ]);

        StorePalletsDispatched::run(
            $palletReturn,
            $palletReturn->type == PalletReturnTypeEnum::PALLET ? PalletMovementTypeEnum::RETURNED : PalletMovementTypeEnum::DISPATCHED,
            request()->user()?->id
        );

        $this->update($palletReturn, $modelData);

        if ($recurringBill = $palletReturn->recurringBill) {
            CalculateRecurringBillTotals::run($recurringBill);
        }


        if ($palletReturn->customerSalesChannel) {
            match ($palletReturn->customerSalesChannel?->platform?->type) {
                PlatformTypeEnum::SHOPIFY => FulfillOrderToShopify::run($palletReturn),
                PlatformTypeEnum::TIKTOK => FulfillOrderToTiktok::run($palletReturn),
                default => null,
            };
        }

        PalletReturnHydratePallets::dispatch($palletReturn);
        GroupHydratePalletReturns::dispatch($palletReturn->group);
        OrganisationHydratePalletReturns::dispatch($palletReturn->organisation);
        WarehouseHydratePalletReturns::dispatch($palletReturn->warehouse);
        FulfilmentCustomerHydratePalletReturns::dispatch($palletReturn->fulfilmentCustomer);
        FulfilmentHydratePalletReturns::dispatch($palletReturn->fulfilment);
        if ($palletReturn->customerSalesChannel) {
            CustomerSalesChannelsHydrateFulfilmentOrders::dispatch($palletReturn->customerSalesChannel);
        }
        SendPalletReturnNotification::run($palletReturn);

        $pickingSessions = $palletReturn->pickingSessions()->get();
        foreach ($pickingSessions as $pickingSession) {
            (new CalculateFulfilmentPickingSessionPicks())->action($pickingSession);
            (new AutoFinishPackingFulfilmentPickingSession())->action($pickingSession);
        }

        return $palletReturn;
    }

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        $warehouseId = $this->palletReturn->warehouse_id;

        return $request->user()->authTo([
            "fulfilment-shop.{$this->fulfilment->id}.edit",
            "fulfilment.$warehouseId.edit",
            "supervisor-incoming.$warehouseId",
            "supervisor-fulfilment.$warehouseId",
        ]);
    }

    public function jsonResponse(PalletReturn $palletReturn): JsonResource
    {
        return new PalletReturnResource($palletReturn);
    }

    /**
     * @throws \Throwable
     */
    public function asController(PalletReturn $palletReturn, ActionRequest $request): PalletReturn
    {
        $this->palletReturn = $palletReturn;
        $this->initialisationFromFulfilment($palletReturn->fulfilment, $request);

        return $this->handle($palletReturn, $this->validatedData);
    }

    /**
     * @throws \Throwable
     */
    public function action(PalletReturn $palletReturn): PalletReturn
    {
        $this->asAction = true;
        $this->initialisationFromFulfilment($palletReturn->fulfilment, []);

        return $this->handle($palletReturn, $this->validatedData);
    }
}
