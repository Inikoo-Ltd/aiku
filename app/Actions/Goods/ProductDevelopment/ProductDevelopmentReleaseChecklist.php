<?php

/*
 * Author Raul Perusquia
 * Created on 18-12-2026
 * Copyright 2026
*/

namespace App\Actions\Goods\ProductDevelopment;

use App\Enums\Goods\ProductDevelopment\ProductDevelopmentStageEnum;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentStageStateEnum;
use App\Enums\Production\Artefact\ArtefactStateEnum;
use App\Models\Goods\ProductDevelopment;
use App\Models\Goods\ProductDevelopmentItem;
use App\Models\Production\JobOrder;
use Illuminate\Support\Facades\DB;

/**
 * What production checks before an in-house development is released (HELP-5355). Artefact, first job order and SKO
 * are read from aiku for every SKU; the recipe lock and the raw materials have no record in aiku, so production
 * ticks them (data.release_checks). Completing Release to production, which closes the development, needs them all.
 */
class ProductDevelopmentReleaseChecklist
{
    public const string RECIPE_LOCKED = 'recipe_locked';
    public const string RAW_MATERIALS = 'raw_materials';

    public const array MANUAL = [self::RECIPE_LOCKED, self::RAW_MATERIALS];

    /**
     * @return array<int, array{key: string, label: string, done: bool, manual: bool, missing: array<int, string>, by: string|null}>
     */
    public static function rows(ProductDevelopment $productDevelopment): array
    {
        $items = $productDevelopment->items()->with(['tradeUnit', 'artefact.orgStock'])->get();
        $code  = fn (ProductDevelopmentItem $item) => $item->tradeUnit->code;

        $withJob = DB::table('job_order_items')
            ->join('job_orders', 'job_orders.id', 'job_order_items.job_order_id')
            ->whereIn('job_order_items.artefact_id', $items->pluck('artefact_id')->filter())
            ->whereNull('job_orders.deleted_at')
            ->whereRaw(JobOrder::NOT_TRIAL_RUN_SQL)
            ->whereRaw('not '.JobOrder::REQUESTED_BY_DEVELOPMENT_SQL)
            ->distinct()
            ->pluck('job_order_items.artefact_id');

        $automatic = [
            'artefact_active' => [__('Artefact made active'), $items->reject(fn (ProductDevelopmentItem $item) => $item->artefact?->state === ArtefactStateEnum::ACTIVE)],
            'first_job_order' => [__('First job order raised'), $items->reject(fn (ProductDevelopmentItem $item) => $item->artefact_id && $withJob->contains($item->artefact_id))],
            'sko_ready'       => [__('SKO set to on demand or ready to make'), $items->reject(fn (ProductDevelopmentItem $item) => $item->artefact?->orgStock?->is_on_demand || $item->artefact?->orgStock?->is_made_in_house)],
        ];

        $ticks  = $productDevelopment->data['release_checks'] ?? [];
        $manual = [
            self::RECIPE_LOCKED => __('Recipe locked'),
            self::RAW_MATERIALS => __('Raw materials in stock or on order'),
        ];

        return [
            ...collect($automatic)->map(fn (array $check, string $key) => [
                'key'     => $key,
                'label'   => $check[0],
                'done'    => $check[1]->isEmpty(),
                'manual'  => false,
                'missing' => $check[1]->map($code)->values()->all(),
                'by'      => null,
            ])->values()->all(),
            ...collect($manual)->map(fn (string $label, string $key) => [
                'key'     => $key,
                'label'   => $label,
                'done'    => isset($ticks[$key]),
                'manual'  => true,
                'missing' => [],
                'by'      => $ticks[$key]['name'] ?? null,
            ])->values()->all(),
        ];
    }

    public static function isComplete(ProductDevelopment $productDevelopment): bool
    {
        return collect(self::rows($productDevelopment))->every(fn (array $row) => $row['done']);
    }

    public static function isStarted(ProductDevelopment $productDevelopment): bool
    {
        return $productDevelopment->stages()
            ->where('stage', ProductDevelopmentStageEnum::RELEASE_TO_PRODUCTION->value)
            ->where('state', '!=', ProductDevelopmentStageStateEnum::PENDING->value)
            ->exists();
    }
}
