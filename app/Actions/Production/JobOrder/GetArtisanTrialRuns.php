<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 03 Dec 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\JobOrder;

use App\Actions\Goods\ProductDevelopment\Recipe\RecordTrialRunFormulation;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentSampleStatusEnum;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentStatusEnum;
use App\Enums\Production\Artefact\ArtefactStateEnum;
use App\Enums\Production\JobOrderItemTask\JobOrderItemTaskStateEnum;
use App\Models\Goods\ProductDevelopmentSample;
use App\Models\HumanResources\Employee;
use App\Models\Production\JobOrderItemTask;
use App\Models\Production\Production;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * The trial runs a product development asked for that this artisan assigned or worked on, once every step is done, for the floor's
 * Trial runs tab (HELP-5100). Pink until approved and open to amend, green and locked once approved. A run leaves
 * the list once a newer run of its stage replaces it, its development is completed or cancelled, or, approved,
 * its artefact is done: launched, or an in-house ingredient for a blend.
 */
class GetArtisanTrialRuns
{
    use AsObject;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function handle(Production $production, ?Employee $employee): array
    {
        if (!$employee) {
            return [];
        }

        $tasksOfRun = JobOrderItemTask::query()
            ->join('job_order_items', 'job_order_items.id', '=', 'job_order_item_tasks.job_order_item_id')
            ->join('job_orders', 'job_orders.id', '=', 'job_order_item_tasks.job_order_id')
            ->whereNull('job_order_items.deleted_at')
            ->whereColumn('job_order_item_tasks.job_order_id', 'product_development_samples.job_order_id');

        return ProductDevelopmentSample::query()
            ->select('product_development_samples.*')
            ->join('job_orders as run', 'run.id', '=', 'product_development_samples.job_order_id')
            ->join('product_developments', 'product_developments.id', '=', 'product_development_samples.product_development_id')
            ->join('product_development_items', 'product_development_items.id', '=', 'product_development_samples.product_development_item_id')
            ->leftJoin('artefacts', 'artefacts.id', '=', DB::raw('coalesce(product_development_samples.artefact_id, product_development_items.artefact_id)'))
            ->where('run.production_id', $production->id)
            ->whereNull('run.deleted_at')
            ->whereNull('product_developments.deleted_at')
            ->whereIn('product_developments.status', [ProductDevelopmentStatusEnum::ACTIVE->value, ProductDevelopmentStatusEnum::ON_HOLD->value])
            ->whereExists(RecordTrialRunFormulation::whereArtisanOfRun(clone $tasksOfRun, $employee->id))
            ->whereNotExists((clone $tasksOfRun)->where('job_order_item_tasks.state', '!=', JobOrderItemTaskStateEnum::DONE->value))
            ->whereRaw('not exists (select 1 from product_development_samples newer where newer.product_development_item_id = product_development_samples.product_development_item_id and newer.product_development_formulation_id is not distinct from product_development_samples.product_development_formulation_id and newer.id > product_development_samples.id)')
            ->whereRaw(
                'not (product_development_samples.status = ? and (artefacts.state <> ? or exists (select 1 from raw_materials where raw_materials.artefact_id = artefacts.id and raw_materials.deleted_at is null)))',
                [ProductDevelopmentSampleStatusEnum::APPROVED->value, ArtefactStateEnum::IN_PROCESS->value]
            )
            ->with(['item.tradeUnit', 'formulation', 'jobOrder'])
            ->orderByRaw('product_development_samples.status = ?', [ProductDevelopmentSampleStatusEnum::APPROVED->value])
            ->orderByDesc('product_development_samples.id')
            ->get()
            ->map(fn (ProductDevelopmentSample $sample) => [
                'id'           => $sample->id,
                'job_order_id' => $sample->job_order_id,
                'reference'    => $sample->jobOrder->reference,
                'sku'          => $sample->item->tradeUnit->code,
                'step'         => $sample->formulation ? __('Step :number', ['number' => $sample->formulation->position]) : null,
                'step_name'    => $sample->formulation?->name,
                'status'       => $sample->status->value,
                'status_label' => match ($sample->status) {
                    ProductDevelopmentSampleStatusEnum::APPROVED         => __('Approved'),
                    ProductDevelopmentSampleStatusEnum::CHANGES_REQUIRED => __('Changes required'),
                    default                                              => __('Waiting for approval'),
                },
                'is_approved'  => $sample->status === ProductDevelopmentSampleStatusEnum::APPROVED,
                'can_amend'    => RecordTrialRunFormulation::isChangeable($sample),
                'brief_route'  => ['name' => 'grp.json.production.job_order.trial_run_brief', 'parameters' => ['jobOrder' => $sample->job_order_id]],
            ])
            ->values()
            ->all();
    }
}
