<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Created: Tue, 28 Jul 2026, Bali, Indonesia
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\GoodsIn\StockDelivery;

use App\Actions\Traits\Authorisations\WithStockDeliveryCostingEditAuthorisation;
use App\Actions\GoodsIn\StockDelivery\Hydrators\StockDeliveriesHydrateCosts;
use App\Actions\GoodsIn\StockDelivery\Traits\HasStockDeliveryHydrators;
use App\Actions\OrgAction;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\GoodsIn\StockDelivery\StockDeliveryStateEnum;
use App\Models\GoodsIn\StockDelivery;
use Illuminate\Http\RedirectResponse;
use App\Actions\SupplyChain\AgentInvoice\ApplyAgentInvoiceCosting;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;

class StartStockDeliveryCosting extends OrgAction
{
    use WithStockDeliveryCostingEditAuthorisation;
    use HasStockDeliveryHydrators;
    use WithActionUpdate;

    public int $hydratorsDelay = 0;

    private StockDelivery $stockDelivery;

    public function afterValidator(Validator $validator): void
    {
        if ($this->stockDelivery->state !== StockDeliveryStateEnum::BOOKED_IN) {
            $validator->errors()->add('state', __('You can only start the costing of a booked in stock delivery'));
        }
    }

    /**
     * Placing and the agent invoice costing commit together: a costing that fails half way leaves the delivery
     * booked in to be started again, never placed without its invoice (AWChina-142, 6 Nov 2026).
     */
    public function handle(StockDelivery $stockDelivery): StockDelivery
    {
        $stockDelivery = DB::transaction(function () use ($stockDelivery) {
            if (StockDelivery::lockForUpdate()->find($stockDelivery->id)->state !== StockDeliveryStateEnum::BOOKED_IN) {
                throw ValidationException::withMessages(['state' => __('You can only start the costing of a booked in stock delivery')]);
            }

            $stockDelivery->items()
                ->whereNull('cost_items')
                ->update([
                    'cost_items' => DB::raw('net_amount'),
                    'cost_total' => DB::raw('net_amount + coalesce(cost_extra, 0) + coalesce(cost_shipping, 0) + coalesce(cost_duties, 0) + coalesce(cost_tax, 0)'),
                ]);

            $stockDelivery = $this->update($stockDelivery, [
                'state'     => StockDeliveryStateEnum::PLACED,
                'placed_at' => now(),
            ]);

            UpdatePurchaseOrdersDeliveryStateFromStockDelivery::run($stockDelivery);

            if ($stockDelivery->agent_id) {
                ApplyAgentInvoiceCosting::run($stockDelivery);
                $stockDelivery->refresh();
            }

            if ($stockDelivery->parent_type === 'OrgPartner') {
                EvaluateStockDeliveryCosting::run($stockDelivery);
            } else {
                SyncStockDeliveryAgentLocalCosts::run($stockDelivery);
                if ($stockDelivery->costs()->exists()) {
                    EvaluateStockDeliveryCosting::redistribute($stockDelivery);
                }
                StockDeliveriesHydrateCosts::run($stockDelivery);
            }

            return $stockDelivery;
        });

        $this->runStockDeliveryHydrators($stockDelivery);

        return $stockDelivery->refresh();
    }

    public function asController(StockDelivery $stockDelivery, ActionRequest $request): StockDelivery
    {
        $this->stockDelivery = $stockDelivery;
        $this->initialisation($stockDelivery->organisation, $request);

        return $this->handle($stockDelivery);
    }

    public function action(StockDelivery $stockDelivery): StockDelivery
    {
        $this->asAction      = true;
        $this->stockDelivery = $stockDelivery;
        $this->initialisation($stockDelivery->organisation, []);

        return $this->handle($stockDelivery);
    }

    public function htmlResponse(): RedirectResponse
    {
        return redirect()->back();
    }
}
