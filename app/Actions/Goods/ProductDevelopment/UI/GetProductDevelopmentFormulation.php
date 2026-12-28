<?php

/*
 * Author Louis Perez
 * Created on 26-10-2026-15h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Goods\ProductDevelopment\UI;

use App\Actions\Goods\ProductDevelopment\Recipe\FormulationPercentages;
use App\Actions\Goods\ProductDevelopment\Recipe\ProductDevelopmentRecipes;
use App\Actions\Goods\ProductDevelopment\Recipe\SendProductDevelopmentPackagingToRecipe;
use App\Actions\Goods\ProductDevelopment\Recipe\SetProductDevelopmentSampleUnits;
use App\Actions\Goods\ProductDevelopment\UpdateProductDevelopmentItemSize;
use App\Actions\Goods\ProductDevelopment\UploadProductDevelopmentFiles;
use App\Actions\Traits\Authorisations\WithProductDevelopmentAuthorisation;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentComponentStatusEnum;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentSampleStatusEnum;
use App\Enums\Production\Artefact\ArtefactStateEnum;
use App\Enums\Production\JobOrder\JobOrderStateEnum;
use App\Models\Goods\ProductDevelopment;
use App\Models\Goods\ProductDevelopmentComponent;
use App\Models\Goods\ProductDevelopmentFile;
use App\Models\Goods\ProductDevelopmentFormulation;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentFormulationTypeEnum;
use App\Models\Production\Artefact;
use App\Models\Production\RawMaterial;
use App\Models\Production\RecipeStepRawMaterial;
use App\Actions\Goods\ProductDevelopment\Recipe\WithProductDevelopmentFormulationRules;
use App\Models\Production\JobOrder;
use App\Models\Goods\ProductDevelopmentItem;
use App\Models\Goods\ProductDevelopmentSample;
use App\Models\SysAdmin\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The Formulation & samples tab of an in-house development: each SKU with its brief, its recipe as it is in
 * Production now, and its samples, newest first, each with the recipe it was made from.
 */
class GetProductDevelopmentFormulation
{
    use AsAction;
    use WithProductDevelopmentAuthorisation;

    /**
     * @var array<int, int> comment count by sample id
     */
    private array $commentCounts = [];

    private bool $canOpenJobOrders = false;

    private bool $isOwner = false;

    private ?User $viewer = null;

    /**
     * @return array<string, mixed>
     */
    public function handle(ProductDevelopment $productDevelopment, User $viewer): array
    {
        $access    = $this->productDevelopmentAccess();
        $canManage = $access->canManageSamples($viewer, $productDevelopment);
        $canReview = $access->canReviewSamples($viewer, $productDevelopment);
        $this->isOwner = $productDevelopment->owner_id === $viewer->id;
        $this->viewer  = $viewer;
        $items     = $productDevelopment->items()
            ->with(['tradeUnit', 'artefact.production.organisation', 'artefact.branchedFrom', 'samples.madeBy', 'samples.reviewedBy', 'samples.photos.media', 'samples.jobOrder.employee', 'samples.jobOrder.jobOrderItems.tasks', 'formulations.artisan', 'formulations.artefact.production.organisation', 'samples.artefact', 'samples.formulation', 'components.tradeUnit', 'components.approvedBy'])
            ->orderBy('position')->orderBy('id')
            ->get();

        $this->commentCounts = $productDevelopment->comments()
            ->where('model_type', 'ProductDevelopmentSample')
            ->selectRaw('model_id, count(*) as total')
            ->groupBy('model_id')
            ->pluck('total', 'model_id')
            ->all();

        $canApproveComponents = $access->canApproveComponents($viewer, $productDevelopment);
        $production           = $productDevelopment->production;
        $this->canOpenJobOrders = $production && $viewer->authTo([
            'org-supervisor.'.$production->organisation_id,
            'productions-view.'.$production->organisation_id,
            "productions_operations.{$production->id}.view",
            "productions_rd.{$production->id}.edit",
        ]);
        $canEdit  = $access->canEdit($viewer, $productDevelopment);
        $skus     = $items->map(fn (ProductDevelopmentItem $item) => $this->sku($productDevelopment, $item, $canManage, $canReview, $canApproveComponents, $canEdit))->values();
        $approved = $skus->filter(fn (array $sku) => $sku['final'] !== null)->count();

        return [
            'production' => $productDevelopment->production ? [
                'name'         => $productDevelopment->production->name,
                'organisation' => $productDevelopment->production->organisation?->name,
            ] : null,
            'skus'       => $skus->all(),
            'progress'   => ['done' => $approved, 'total' => $skus->count()],
            'can_manage' => $canManage,
            'can_review' => $canReview,
            'can_create_job' => $canEdit,
            'artisan_options' => $canEdit ? WithProductDevelopmentFormulationRules::artisanOptions($productDevelopment) : [],
            'can_approve_components' => $canApproveComponents,
            'component_search' => ['name' => 'grp.product_developments.json.search', 'parameters' => ['scope' => 'trade_units', 'product_development' => $productDevelopment->id]],
            'routes'     => [
                'sample_job' => ['name' => 'grp.models.product_development.sample_job.store', 'parameters' => ['productDevelopment' => $productDevelopment->id]],
                'comments'   => ['name' => 'grp.models.product_development.comments.store', 'parameters' => ['productDevelopment' => $productDevelopment->id]],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function sku(ProductDevelopment $productDevelopment, ProductDevelopmentItem $item, bool $canManage, bool $canReview, bool $canApproveComponents, bool $canEdit): array
    {
        $tradeUnit    = $item->tradeUnit;
        $artefact     = $item->artefact;
        $recipe       = $artefact ? ProductDevelopmentRecipes::recipe($artefact) : null;
        $samples      = $item->samples->sortByDesc('number')->values();
        $formulations = $item->formulations;
        $approvedOf   = fn (ProductDevelopmentFormulation $formulation) => $samples->first(fn (ProductDevelopmentSample $sample) => $sample->product_development_formulation_id === $formulation->id && $sample->status === ProductDevelopmentSampleStatusEnum::APPROVED);
        $final        = ProductDevelopmentRecipes::finalOf($formulations, $samples);
        $finished     = ProductDevelopmentRecipes::finishedFormulation($formulations);
        $canChangeStages = $canEdit && ProductDevelopmentRecipes::canChangeFormulations($productDevelopment);
        $open      = $samples->first(fn (ProductDevelopmentSample $sample) => $sample->status->isOpen());
        $latest    = $samples->first();
        $current   = $formulations->first(fn (ProductDevelopmentFormulation $formulation) => !$approvedOf($formulation)) ?? $formulations->last();
        $blendQuantities  = $artefact ? $this->blendQuantities($artefact) : [];
        $recipeQuantities = $artefact ? $this->packagingQuantities($item, $artefact) : [];

        return [
            'id'       => $item->id,
            'code'     => $tradeUnit->code,
            'name'     => $tradeUnit->name,
            'image'    => $tradeUnit->image_id ? $tradeUnit->imageSources(96, 96) : null,
            'brief'    => $item->brief,
            'size'     => [
                'volume'    => $tradeUnit->net_volume,
                'weight'    => $tradeUnit->net_weight,
                'can_edit'  => $canManage,
                'ingredients' => $canManage ? UpdateProductDevelopmentItemSize::scalableIngredients($item) : [],
                'route'     => ['name' => 'grp.models.product_development.item.size', 'parameters' => ['productDevelopmentItem' => $item->id]],
            ],
            'artefact' => $artefact ? [
                'code'  => $artefact->code,
                'name'  => $artefact->name,
                'state' => ArtefactStateEnum::labels()[$artefact->state->value] ?? $artefact->state->value,
                'branched_from' => $artefact->branchedFrom?->code,
                'route' => ['name' => 'grp.org.productions.show.crafts.artefacts.show', 'parameters' => [$artefact->production->organisation->slug, $artefact->production->slug, $artefact->slug]],
            ] : null,
            'recipe'   => $recipe,
            'status'   => $latest ? $this->status($latest->status) : null,
            'final'    => $final?->reference(),
            'recipe_changed' => $final && $recipe && !self::sameIngredients($final->recipe['ingredients'] ?? [], $recipe['ingredients']),
            'can_start_sample' => $canManage && $artefact && !$open,
            'no_artefact_reason' => !$artefact ? $this->noArtefactReason($productDevelopment, $item) : null,
            'formulations' => $formulations->map(fn (ProductDevelopmentFormulation $formulation) => $this->formulation($item, $formulation, $samples, $approvedOf($formulation), $canEdit, $canChangeStages, $canChangeStages && $formulations->count() > 1, $current?->id === $formulation->id, $blendQuantities))->values()->all(),
            'has_finished_stage' => (bool) $finished,
            'progress' => $this->skuProgress($formulations, $samples, $current, $final, $artefact, (bool) $finished, $approvedOf),
            'can_add_formulation' => $canChangeStages,
            'samples'  => $samples->map(fn (ProductDevelopmentSample $sample) => $this->sample($productDevelopment, $sample, $canManage, $canReview))->all(),
            'components' => $item->components->map(fn (ProductDevelopmentComponent $component) => [
                'id'            => $component->id,
                'trade_unit_id' => $component->trade_unit_id,
                'code'          => $component->tradeUnit->code,
                'name'          => $component->tradeUnit->name,
                'route'         => ['name' => 'grp.trade_units.units.show', 'parameters' => ['tradeUnit' => $component->tradeUnit->slug]],
                'quantity'      => (float) $component->quantity,
                'quantity_per_unit' => $recipeQuantities[$component->trade_unit_id] ?? (float) $component->quantity_per_unit,
                'is_in_recipe'  => isset($recipeQuantities[$component->trade_unit_id]),
                'note'          => $component->note,
                'status'        => [
                    'value' => $component->status->value,
                    'label' => ProductDevelopmentComponentStatusEnum::labels()[$component->status->value],
                    'color' => $component->status->color(),
                    'icon'  => $component->status->icon(),
                ],
                'approved_by'   => $component->approvedBy?->contact_name ?: $component->approvedBy?->username,
                'approved_at'   => $component->approved_at?->toIso8601String(),
                'can_edit'      => $canManage,
                'can_approve'   => $canApproveComponents,
                'routes'        => [
                    'update'   => ['name' => 'grp.models.product_development.component.update', 'parameters' => ['productDevelopmentComponent' => $component->id]],
                    'delete'   => ['name' => 'grp.models.product_development.component.delete', 'parameters' => ['productDevelopmentComponent' => $component->id]],
                    'approval' => ['name' => 'grp.models.product_development.component.approval', 'parameters' => ['productDevelopmentComponent' => $component->id]],
                ],
            ])->values()->all(),
            'can_add_component' => $canManage,
            'packaging' => $this->packaging($item, $artefact, (bool) $final, $canEdit),
            'routes'   => [
                'sample_store'    => ['name' => 'grp.models.product_development.item.sample.store', 'parameters' => ['productDevelopmentItem' => $item->id]],
                'component_store' => ['name' => 'grp.models.product_development.item.component.store', 'parameters' => ['productDevelopmentItem' => $item->id]],
                'formulation_store' => ['name' => 'grp.models.product_development.item.formulation.store', 'parameters' => ['productDevelopmentItem' => $item->id]],
            ],
        ];
    }

    /**
     * How much of each component one piece takes, for those already in the recipe: from then on Production sets it.
     *
     * @return array<int, float> by trade unit id
     */
    private function packagingQuantities(ProductDevelopmentItem $item, Artefact $artefact): array
    {
        $quantities = collect(ProductDevelopmentRecipes::packaging($artefact))->groupBy('raw_material_id')->map(fn (Collection $lines) => (float) $lines->sum('quantity'));

        return SendProductDevelopmentPackagingToRecipe::rawMaterialsOf($item, $artefact)
            ->map(fn (RawMaterial $rawMaterial) => $quantities->get($rawMaterial->id))
            ->filter()
            ->all();
    }

    /**
     * The packaging in the SKU's recipe, on its Packing step or on the step Production uses it (HELP-5253), and
     * whether it still has to be sent there from Packaging & Components: the last step once the trial runs are
     * approved (HELP-5248).
     *
     * @return array<string, mixed>|null
     */
    private function packaging(ProductDevelopmentItem $item, ?Artefact $artefact, bool $isApproved, bool $canEdit): ?array
    {
        if (!SendProductDevelopmentPackagingToRecipe::isFor($artefact)) {
            return null;
        }

        $lines = ProductDevelopmentRecipes::packaging($artefact);
        if (!$isApproved && $lines === []) {
            return null;
        }

        $components = SendProductDevelopmentPackagingToRecipe::rawMaterialsOf($item, $artefact);
        $onStep     = collect($lines)->pluck('raw_material_id')->unique();
        $isUpToDate = $components->count() === $item->components->count()
            && $components->pluck('id')->diff($onStep)->isEmpty()
            && $onStep->diff($components->pluck('id'))->isEmpty();

        return [
            'lines'       => $lines,
            'is_sent'     => $lines !== [],
            'is_up_to_date' => $isUpToDate,
            'can_send'    => $canEdit && $isApproved && $artefact->state === ArtefactStateEnum::IN_PROCESS && !$isUpToDate,
            'route'       => ['name' => 'grp.models.product_development.item.packaging_to_recipe', 'parameters' => ['productDevelopmentItem' => $item->id]],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function sample(ProductDevelopment $productDevelopment, ProductDevelopmentSample $sample, bool $canManage, bool $canReview): array
    {
        $jobOrder = $sample->jobOrder;

        return [
            'id'             => $sample->id,
            'formulation_id' => $sample->product_development_formulation_id,
            'number'         => $sample->reference(),
            'status'         => $this->status($sample->status),
            'recipe'         => $sample->recipe,
            'batch_size'     => $sample->batch_size !== null ? (float) $sample->batch_size : null,
            'batch_unit'     => $sample->batch_unit,
            'notes'          => $sample->notes,
            'artefact'       => $sample->artefact?->code,
            'waiting_days'   => self::waitingDays($sample),
            'made_by'        => self::madeBy($sample),
            'created_at'     => $sample->created_at?->toIso8601String(),
            'ready_at'       => $sample->ready_at?->toIso8601String(),
            'review_comment' => $sample->review_comment,
            'reviewed_by'    => $sample->reviewedBy?->contact_name ?: $sample->reviewedBy?->username,
            'reviewed_at'    => $sample->reviewed_at?->toIso8601String(),
            'comments'       => (int) ($this->commentCounts[$sample->id] ?? 0),
            'job'            => $jobOrder ? [
                'reference' => $jobOrder->reference,
                'status'    => $jobOrder->isAwaitingRelease() ? __('Waiting for the production manager') : (JobOrderStateEnum::labels()[$jobOrder->state->value] ?? $jobOrder->state->value),
                'waiting'   => $jobOrder->isAwaitingRelease(),
                'assignee'  => $jobOrder->employee?->contact_name,
                'quantity'  => (float) $jobOrder->jobOrderItems->sum('quantity'),
                'received'  => (float) $jobOrder->jobOrderItems->sum('quantity_received'),
                'route'     => $this->canOpenJobOrders ? [
                    'name'       => 'grp.org.productions.show.operations.job-orders.show',
                    'parameters' => [$productDevelopment->production->organisation->slug, $productDevelopment->production->slug, $jobOrder->slug],
                ] : null,
            ] : null,
            'photos'         => $sample->photos->map(fn (ProductDevelopmentFile $photo) => UploadProductDevelopmentFiles::photoRow($photo, $canManage && $sample->status === ProductDevelopmentSampleStatusEnum::IN_PROGRESS))->all(),
            'can_edit'       => $canManage && $sample->status === ProductDevelopmentSampleStatusEnum::IN_PROGRESS,
            'can_review'     => $canReview && $sample->status === ProductDevelopmentSampleStatusEnum::READY_FOR_REVIEW,
            'can_cancel'     => $this->isOwner && $sample->status->isOpen() && $sample->job_order_id !== null,
            'routes'         => [
                'update'   => ['name' => 'grp.models.product_development.sample.update', 'parameters' => ['productDevelopmentSample' => $sample->id]],
                'submit'   => ['name' => 'grp.models.product_development.sample.submit', 'parameters' => ['productDevelopmentSample' => $sample->id]],
                'review'   => ['name' => 'grp.models.product_development.sample.review', 'parameters' => ['productDevelopmentSample' => $sample->id]],
                'cancel'   => ['name' => 'grp.models.product_development.sample.cancel', 'parameters' => ['productDevelopmentSample' => $sample->id]],
                'photos'   => ['name' => 'grp.models.product_development.sample.photos', 'parameters' => ['productDevelopmentSample' => $sample->id]],
                'comments' => ['name' => 'grp.product_developments.json.sample_comments', 'parameters' => ['productDevelopment' => $productDevelopment->slug, 'sample' => $sample->id]],
            ],
        ];
    }

    /**
     * @param \Illuminate\Support\Collection<int, ProductDevelopmentSample> $samples the SKU's samples, newest first
     *
     * @return array<string, mixed>
     */
    private function formulation(ProductDevelopmentItem $item, ProductDevelopmentFormulation $formulation, $samples, ?ProductDevelopmentSample $approved, bool $canEdit, bool $canChangeType, bool $canRemove, bool $isCurrent, array $blendQuantities): array
    {
        $own      = $samples->filter(fn (ProductDevelopmentSample $sample) => $sample->product_development_formulation_id === $formulation->id);
        $latest   = $own->first();
        $artefact = $formulation->type->hasOwnArtefact() ? $formulation->artefact : $item->artefact;

        return [
            'id'          => $formulation->id,
            'position'    => $formulation->position,
            'name'        => $formulation->name,
            'type'        => ['value' => $formulation->type->value, 'label' => ProductDevelopmentFormulationTypeEnum::labels()[$formulation->type->value]],
            'brief'       => $formulation->brief,
            'artisan_id'  => $formulation->artisan_id,
            'artisan'     => $formulation->artisan?->contact_name,
            'approved'    => $approved?->reference(),
            'approved_at' => $approved?->reviewed_at?->toIso8601String(),
            'approved_by' => $approved ? ($approved->reviewedBy?->contact_name ?: $approved->reviewedBy?->username) : null,
            'approved_recipe' => $approved?->recipe,
            'blends_made_on_sku' => $formulation->type->hasOwnArtefact() || !$item->artefact_id ? [] : $samples
                ->filter(fn (ProductDevelopmentSample $sample) => $sample->status === ProductDevelopmentSampleStatusEnum::APPROVED && $sample->artefact_id === $item->artefact_id && $sample->product_development_formulation_id !== $formulation->id && $sample->formulation?->type->hasOwnArtefact())
                ->map(fn (ProductDevelopmentSample $sample) => ['stage' => $sample->formulation->name, 'number' => $sample->reference()])
                ->values()->all(),
            'is_current'  => $isCurrent,
            'status'      => $latest ? $this->status($latest->status) : null,
            'assignment'  => $latest?->jobOrder ? self::assignment($latest->jobOrder) : null,
            'artefact'    => $artefact ? $this->artefactRow($artefact) : null,
            'recipe'      => $artefact ? ProductDevelopmentRecipes::recipe($artefact) : null,
            'recipe_changed' => self::hasBlendChanged($formulation, $samples),
            'in_finished_recipe' => $formulation->type->hasOwnArtefact() && $artefact ? isset($blendQuantities[$artefact->id]) : null,
            'kg_per_piece' => $formulation->type->hasOwnArtefact() && $artefact ? ($blendQuantities[$artefact->id] ?? null) : null,
            'percentages' => $this->percentages($formulation, $own, $approved),
            'trial_runs'  => ['total' => $own->count(), 'reviewed' => $own->filter(fn (ProductDevelopmentSample $sample) => in_array($sample->status, [ProductDevelopmentSampleStatusEnum::APPROVED, ProductDevelopmentSampleStatusEnum::CHANGES_REQUIRED], true))->count()],
            'can_edit'    => $canEdit,
            'can_change_type' => $canChangeType && !$approved,
            'can_create_artefact' => $canEdit && $formulation->type->hasOwnArtefact() && (!$formulation->artefact_id || $formulation->artefact?->state === ArtefactStateEnum::CANCELLED) && (bool) $item->artefact_id && !$own->contains(fn (ProductDevelopmentSample $sample) => in_array($sample->status, [ProductDevelopmentSampleStatusEnum::IN_PROGRESS, ProductDevelopmentSampleStatusEnum::READY_FOR_REVIEW], true)),
            'can_delete'  => $canRemove && !$latest,
            'routes'      => [
                'update' => ['name' => 'grp.models.product_development.formulation.update', 'parameters' => ['productDevelopmentFormulation' => $formulation->id]],
                'delete'   => ['name' => 'grp.models.product_development.formulation.delete', 'parameters' => ['productDevelopmentFormulation' => $formulation->id]],
                'artefact' => ['name' => 'grp.models.product_development.formulation.artefact', 'parameters' => ['productDevelopmentFormulation' => $formulation->id]],
            ],
        ];
    }

    private static function madeBy(ProductDevelopmentSample $sample): ?string
    {
        return $sample->madeBy?->contact_name ?: $sample->madeBy?->username ?: $sample->jobOrder?->employee?->contact_name;
    }

    /**
     * A blend's formulation as shares of the sample (HELP-4852): that of its approved trial run, else of the latest
     * one recorded that way, with who made and approved it and the units per kg of blend the recipe in Production
     * asks for. Shares that do not convert on their own wait for their units, entered on the stage's latest run.
     *
     * @param \Illuminate\Support\Collection<int, ProductDevelopmentSample> $own the stage's samples, newest first
     *
     * @return array<string, mixed>|null
     */
    private function percentages(ProductDevelopmentFormulation $formulation, $own, ?ProductDevelopmentSample $approved): ?array
    {
        if (!FormulationPercentages::isFor($formulation)) {
            return null;
        }

        $sample = $approved && isset($approved->recipe['formulation']) ? $approved : $own->first(fn (ProductDevelopmentSample $sample) => isset($sample->recipe['formulation']));
        if (!$sample) {
            return null;
        }
        $isApproved = $sample->status === ProductDevelopmentSampleStatusEnum::APPROVED;

        return [
            ...Arr::only($sample->recipe['formulation'], ['sample_size', 'sample_unit', 'lines']),
            'trial_run'     => $sample->reference(),
            'status'        => $this->status($sample->status),
            'made_by'       => self::madeBy($sample),
            'approved_by'   => $isApproved ? ($sample->reviewedBy?->contact_name ?: $sample->reviewedBy?->username) : null,
            'approved_at'   => $isApproved ? $sample->reviewed_at?->toIso8601String() : null,
            'pending'       => count(FormulationPercentages::pendingLines($sample->recipe)),
            'can_set_units' => (int) $sample->number === (int) $own->max('number') && SetProductDevelopmentSampleUnits::canSet($this->viewer, $sample),
            'units_route'   => ['name' => 'grp.models.product_development.sample.units', 'parameters' => ['productDevelopmentSample' => $sample->id]],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function artefactRow(Artefact $artefact): array
    {
        return [
            'code'  => $artefact->code,
            'name'  => $artefact->name,
            'state' => ArtefactStateEnum::labels()[$artefact->state->value] ?? $artefact->state->value,
            'is_cancelled' => $artefact->state === ArtefactStateEnum::CANCELLED,
            'route' => ['name' => 'grp.org.productions.show.crafts.artefacts.show', 'parameters' => [$artefact->production->organisation->slug, $artefact->production->slug, $artefact->slug]],
        ];
    }

    /**
     * How much of each in-house ingredient one piece of the SKU takes, its approved blends among them.
     *
     * @return array<int, float> quantity by artefact id
     */
    private function blendQuantities(Artefact $artefact): array
    {
        return RecipeStepRawMaterial::query()
            ->join('artefacts_manufacture_tasks', 'artefacts_manufacture_tasks.id', 'recipe_step_raw_materials.artefact_manufacture_task_id')
            ->join('raw_materials', 'raw_materials.id', 'recipe_step_raw_materials.raw_material_id')
            ->where('artefacts_manufacture_tasks.artefact_id', $artefact->id)
            ->whereNotNull('raw_materials.artefact_id')
            ->groupBy('raw_materials.artefact_id')
            ->selectRaw('raw_materials.artefact_id, sum(recipe_step_raw_materials.quantity_per_unit) as quantity')
            ->pluck('quantity', 'raw_materials.artefact_id')
            ->map(fn ($quantity) => (float) $quantity)
            ->all();
    }

    /**
     * How far the SKU's development has got: stages, trial runs, samples still being made and for how long, the
     * artefacts its stages are made on, and whether the final formulation is approved.
     *
     * @return array<string, mixed>
     */
    private function skuProgress($formulations, $samples, ?ProductDevelopmentFormulation $current, ?ProductDevelopmentSample $final, ?Artefact $artefact, bool $hasFinished, \Closure $approvedOf): array
    {
        $awaiting = $samples->filter(fn (ProductDevelopmentSample $sample) => $sample->status === ProductDevelopmentSampleStatusEnum::IN_PROGRESS);

        return [
            'stages'       => $formulations->count(),
            'current'      => $final ? null : $current?->name,
            'approved'     => $formulations->filter(fn (ProductDevelopmentFormulation $formulation) => (bool) $approvedOf($formulation))->count(),
            'trial_runs'   => $samples->filter(fn (ProductDevelopmentSample $sample) => in_array($sample->status, [ProductDevelopmentSampleStatusEnum::APPROVED, ProductDevelopmentSampleStatusEnum::CHANGES_REQUIRED], true))->count(),
            'awaiting'     => $awaiting->count(),
            'longest_wait' => $awaiting->map(fn (ProductDevelopmentSample $sample) => self::waitingDays($sample))->max(),
            'artefacts'    => ($artefact ? 1 : 0) + $formulations->filter(fn (ProductDevelopmentFormulation $formulation) => $formulation->type->hasOwnArtefact() && $formulation->artefact_id)->count(),
            'final'        => $final?->reference(),
            'final_status' => match (true) {
                (bool) $final => ['label' => __('Approved for production'), 'color' => 'green'],
                !$hasFinished => ['label' => __('No finished product stage'), 'color' => 'amber'],
                default       => ['label' => __('In development'), 'color' => 'gray'],
            },
        ];
    }

    /**
     * Days from asking for the sample to it being made, or until today while it is still being made.
     */
    public static function waitingDays(ProductDevelopmentSample $sample): ?int
    {
        if (!$sample->created_at) {
            return null;
        }

        return (int) $sample->created_at->copy()->startOfDay()->diffInDays(($sample->ready_at ?? now())->copy()->startOfDay());
    }

    /**
     * Where the trial run of a stage is with the factory: waiting for the production manager to approve and
     * release it, released and waiting for the artisan, being made, or made.
     *
     * @return array{value: string, label: string, color: string}
     */
    public static function assignment(JobOrder $jobOrder): array
    {
        $made = $jobOrder->jobOrderItems->sum(fn ($item) => $item->tasks->sum('quantity_made')) > 0;

        [$value, $label, $color] = match (true) {
            isset($jobOrder->data['cancellation'])             => ['cancelled', __('Cancelled'), 'gray'],
            $jobOrder->state === JobOrderStateEnum::IN_PROCESS => ['pending_approval', __('Pending approval'), 'amber'],
            $jobOrder->state === JobOrderStateEnum::CONFIRMED  => $made ? ['in_progress', __('In progress'), 'blue'] : ['scheduled', __('Approved & scheduled'), 'sky'],
            default                                           => ['completed', __('Completed'), 'green'],
        };

        return ['value' => $value, 'label' => $label, 'color' => $color];
    }

    /**
     * Why an SKU of an in-house development has no experiment to make trial runs of.
     */
    private function noArtefactReason(ProductDevelopment $productDevelopment, ProductDevelopmentItem $item): ?string
    {
        if (!$productDevelopment->production) {
            return __('Choose the production unit that makes it');
        }

        $blocking = ProductDevelopmentRecipes::blockingArtefact($productDevelopment, $item);
        if (!$blocking) {
            return null;
        }

        return $blocking->trade_unit_id === $item->trade_unit_id
            ? __(':code is already a product of the factory (:state): make a new SKU for the experiment', ['code' => $blocking->code, 'state' => mb_strtolower(ArtefactStateEnum::labels()[$blocking->state->value])])
            : __('The code :code is already used by another product of the factory: give the SKU another code', ['code' => $blocking->code]);
    }

    /**
     * @return array{value: string, label: string, color: string, icon: string}
     */
    private function status(ProductDevelopmentSampleStatusEnum $status): array
    {
        return [
            'value' => $status->value,
            'label' => ProductDevelopmentSampleStatusEnum::labels()[$status->value],
            'color' => $status->color(),
            'icon'  => $status->icon(),
        ];
    }

    /**
     * Whether the recipe of a blend or intermediate is no longer the one of its approved trial run. A run made on another
     * artefact, e.g. on the SKU's before the stage was a blend, is recorded per piece and cannot be compared.
     *
     * @param \Illuminate\Support\Collection<int, ProductDevelopmentSample> $samples
     */
    public static function hasBlendChanged(ProductDevelopmentFormulation $formulation, $samples): bool
    {
        $artefact = $formulation->type->hasOwnArtefact() ? $formulation->artefact : null;
        $approved = $samples
            ->filter(fn (ProductDevelopmentSample $sample) => $sample->product_development_formulation_id === $formulation->id && $sample->status === ProductDevelopmentSampleStatusEnum::APPROVED)
            ->sortByDesc('number')
            ->first();

        return $artefact && $artefact->state !== ArtefactStateEnum::CANCELLED && $approved?->artefact_id === $artefact->id
            && !self::sameIngredients($approved->recipe['ingredients'] ?? [], ProductDevelopmentRecipes::recipe($artefact)['ingredients']);
    }

    /**
     * @param array<int, array<string, mixed>> $approved
     * @param array<int, array<string, mixed>> $current
     */
    public static function sameIngredients(array $approved, array $current): bool
    {
        $key = fn (array $lines) => collect($lines)->map(fn (array $line) => $line['code'].'|'.$line['unit'].'|'.round((float) $line['quantity'], 6))->sort()->values()->all();

        return $key($approved) === $key($current);
    }
}
