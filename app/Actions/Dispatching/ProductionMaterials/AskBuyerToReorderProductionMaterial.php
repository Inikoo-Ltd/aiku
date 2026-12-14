<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 11 Dec 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\ProductionMaterials;

use App\Actions\Chat\Staff\SendStaffMessage;
use App\Actions\Tasks\GetAikuAssistant;
use App\Actions\Tasks\StoreStaffTask;
use App\Models\Inventory\OrgStock;
use App\Models\Inventory\Warehouse;
use App\Models\SysAdmin\User;
use App\Models\Tasks\StaffTask;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * HELP-5243: a material sent to production left the warehouse low, so the warehouse's production materials
 * buyer (or else the buyer of the SKO's supplier) gets one
 * open task to reorder it. While that task is open, further drops are posted in its thread instead of a new task.
 * Returns null when there is nobody to ask.
 */
class AskBuyerToReorderProductionMaterial
{
    use AsAction;

    public const string TASK_KIND = 'production_material_reorder';

    public function handle(Warehouse $warehouse, OrgStock $orgStock, float $left, ?User $sentBy): ?StaffTask
    {
        $assistant = GetAikuAssistant::run($orgStock->group_id);
        $situation = $left <= 0
            ? __('None of :code left in the warehouse after sending it to production', ['code' => $orgStock->code])
            : __('Only :left of :code left in the warehouse after sending it to production', ['left' => self::number($left), 'code' => $orgStock->code]);

        $openTask = StaffTask::open()
            ->where('data->kind', self::TASK_KIND)
            ->where('model_type', 'OrgStock')
            ->where('model_id', $orgStock->id)
            ->first();

        if ($openTask) {
            SendStaffMessage::run($openTask->conversation, $assistant, ['body' => $situation]);

            return $openTask;
        }

        $buyer = self::buyer($warehouse, $orgStock);
        if (!$buyer) {
            return null;
        }

        return StoreStaffTask::make()->action($sentBy ?? $assistant, [
            'subject'     => __('Reorder :code, running low for production', ['code' => $orgStock->code]),
            'description' => $situation.' ('.$orgStock->name.').',
            'assignee_id' => $buyer->id,
            'priority'    => 'high',
            'model_type'  => 'OrgStock',
            'model_id'    => $orgStock->id,
            'data'        => ['kind' => self::TASK_KIND],
        ]);
    }

    public static function buyer(Warehouse $warehouse, OrgStock $orgStock): ?User
    {
        $buyerId = $warehouse->getProductionMaterialBuyerId() ?? DB::table('org_stock_has_org_supplier_products')
            ->join('org_supplier_products', 'org_supplier_products.id', 'org_stock_has_org_supplier_products.org_supplier_product_id')
            ->join('org_suppliers', 'org_suppliers.id', 'org_supplier_products.org_supplier_id')
            ->join('users', 'users.id', 'org_suppliers.buyer_user_id')
            ->where('org_stock_has_org_supplier_products.org_stock_id', $orgStock->id)
            ->where('users.status', true)
            ->orderBy('org_stock_has_org_supplier_products.id')
            ->value('users.id');

        $buyer = $buyerId ? User::where('status', true)->find($buyerId) : null;

        return $buyer && StaffTask::canBeAssigned($buyer) ? $buyer : null;
    }

    private static function number(float $quantity): string
    {
        return rtrim(rtrim(number_format($quantity, 3, '.', ''), '0'), '.');
    }
}
