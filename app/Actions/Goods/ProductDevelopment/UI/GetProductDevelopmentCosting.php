<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 22 Dec 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Goods\ProductDevelopment\UI;

use App\Actions\Goods\ProductDevelopment\Costing\ApproveProductDevelopmentCosting;
use App\Actions\Goods\ProductDevelopment\Costing\CalculateProductDevelopmentCosting;
use App\Actions\Goods\ProductDevelopment\Costing\SyncProductDevelopmentCosting;
use App\Actions\Goods\ProductDevelopment\ProductDevelopmentAccess;
use App\Actions\Goods\ProductDevelopment\RecordProductDevelopmentActivity;
use App\Models\Goods\ProductDevelopment;
use App\Models\SysAdmin\User;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The Costing tab of an in-house development (HELP-5382): the figures as they were approved while the approval holds,
 * otherwise as they are now, with what still stops the approval and the history of the cost.
 */
class GetProductDevelopmentCosting
{
    use AsAction;

    private const int HISTORY_LIMIT = 50;

    /**
     * @return array<string, mixed>
     */
    public function handle(ProductDevelopment $productDevelopment, User $viewer): array
    {
        $approval   = $productDevelopment->costing['approval'] ?? null;
        $isApproved = ApproveProductDevelopmentCosting::isApproved($productDevelopment);
        $figures    = $isApproved ? $approval['figures'] : CalculateProductDevelopmentCosting::run($productDevelopment);
        $approved   = $approval && !$isApproved ? collect($approval['figures']['skus'])->keyBy('id') : collect();
        $canManage  = (new ProductDevelopmentAccess())->canManageCosting($viewer, $productDevelopment);

        return [
            'currency'        => $figures['currency'],
            'second_currency' => $figures['second_currency'],
            'rrp_multiplier'  => $figures['rrp_multiplier'],
            'skus'            => collect($figures['skus'])->map(fn (array $sku) => [...$sku, 'approved_total' => $approved->get($sku['id'])['total']['cost'] ?? null])->all(),
            'can_manage'      => $canManage,
            'can_enter'       => $canManage && !$isApproved,
            'responsible'     => collect(SyncProductDevelopmentCosting::costingPeople($productDevelopment))->filter()->map(fn (User $user) => $user->contact_name ?: $user->username)->unique()->implode(', '),
            'is_cancelled'    => !SyncProductDevelopmentCosting::isFor($productDevelopment),
            'blockers'        => $isApproved ? [] : CalculateProductDevelopmentCosting::blockers($figures),
            'approval'        => $approval ? [
                'is_out_of_date' => !$isApproved,
                'name'           => $approval['name'],
                'at'             => $approval['at'],
                'out_of_date_at' => $approval['out_of_date_at'] ?? null,
                'changes'        => SyncProductDevelopmentCosting::describe($approval['changes'] ?? [], $figures['currency']),
            ] : null,
            'history'         => GetProductDevelopmentActivity::run($productDevelopment, self::HISTORY_LIMIT, $viewer, RecordProductDevelopmentActivity::COSTING_EVENTS),
            'routes'          => [
                'update'   => ['name' => 'grp.models.product_development.costing.update', 'parameters' => ['productDevelopment' => $productDevelopment->id]],
                'approval' => ['name' => 'grp.models.product_development.costing.approval', 'parameters' => ['productDevelopment' => $productDevelopment->id]],
            ],
        ];
    }
}
