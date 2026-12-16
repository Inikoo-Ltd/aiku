<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 15 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\GoodsIn\StockDelivery;

use App\Actions\SupplyChain\AgentInvoice\ApplyAgentInvoiceCosting;
use App\Enums\GoodsIn\StockDelivery\StockDeliveryCostTypeEnum;
use App\Enums\GoodsIn\StockDelivery\StockDeliveryServiceInvoiceTypeEnum;
use App\Models\GoodsIn\StockDelivery;
use App\Models\GoodsIn\StockDeliveryCost;
use App\Models\Procurement\OrgAgent;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * An agent's containers carry its local costs (warehouse, production, packing, commission) on top of the goods: a
 * percentage the buying organisation sets on the agent, only ever a cost, never charged or payable (INI-751). The row
 * follows the goods, less the agent's own charges already in the costing, until a person changes, removes or marks it
 * N/A. A delivery costed before never gets one by itself, so reopening an old costing does not move its stock value.
 */
class SyncStockDeliveryAgentLocalCosts
{
    use AsAction;

    public const string AUTOMATIC_AMOUNT = 'agent_local_costs_amount';

    public function handle(StockDelivery $stockDelivery): void
    {
        if (!$this->takesLocalCosts($stockDelivery)) {
            return;
        }

        /** @var StockDeliveryCost|null $row */
        $row             = $stockDelivery->costs()->withTrashed()->where('category', StockDeliveryServiceInvoiceTypeEnum::AGENT_LOCAL_COSTS)->orderBy('id')->first();
        $automaticAmount = Arr::get($stockDelivery->data ?? [], self::AUTOMATIC_AMOUNT);

        if ($row && ($row->trashed() || $row->is_na || $row->currency_id || $automaticAmount === null || EvaluateStockDeliveryCosting::cents((float) $row->amount) !== EvaluateStockDeliveryCosting::cents((float) $automaticAmount))) {
            return;
        }

        $percentage = self::percentage($stockDelivery);
        if (!$row && $percentage <= 0) {
            return;
        }

        $goods   = (float) DistributeStockDeliveryExtraCost::sharingItems($stockDelivery)->sum('cost_items');
        $charged = ApplyAgentInvoiceCosting::localChargesInCosting($stockDelivery);
        $amount  = max(0, round($goods * $percentage / 100 - $charged, 2));

        $values = [
            'amount' => $amount,
            'label'  => $charged > 0
                ? __(':percentage% of the goods, less what the agent already charged', ['percentage' => $percentage])
                : __(':percentage% of the goods', ['percentage' => $percentage]),
        ];

        if ($row) {
            $row->update($values);
        } else {
            $stockDelivery->costs()->create([
                ...$values,
                'type'            => StockDeliveryCostTypeEnum::EXTRA,
                'category'        => StockDeliveryServiceInvoiceTypeEnum::AGENT_LOCAL_COSTS,
                'received_at'     => now(),
                'group_id'        => $stockDelivery->group_id,
                'organisation_id' => $stockDelivery->organisation_id,
            ]);
        }

        $stockDelivery->update(['data' => array_merge($stockDelivery->data ?? [], [self::AUTOMATIC_AMOUNT => $amount])]);
    }

    public static function percentage(StockDelivery $stockDelivery): float
    {
        return (float) OrgAgent::where('agent_id', $stockDelivery->agent_id)->where('organisation_id', $stockDelivery->organisation_id)->value('local_costs_percentage');
    }

    private function takesLocalCosts(StockDelivery $stockDelivery): bool
    {
        return $stockDelivery->agent_id
            && $stockDelivery->parent_type !== 'OrgPartner'
            && !$stockDelivery->is_costed
            && !in_array($stockDelivery->state, StockDelivery::STATES_WITHOUT_COSTS, true)
            && !Arr::hasAny($stockDelivery->data ?? [], ['costed', 'costing_reopened']);
    }
}
