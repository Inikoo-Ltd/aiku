<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 09 Aug 2026 13:00:00 Central European Summer Time, Mijas, Spain
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\JobOrder;

use App\Actions\Dispatching\BatchCode\StoreBatchCode;
use App\Actions\Inventory\LocationOrgStock\StoreLocationOrgStock;
use App\Actions\Inventory\OrgStockMovement\StoreOrgStockMovement;
use App\Actions\OrgAction;
use App\Actions\Production\PartnerShippingList\FulfilToProduceItemsFromSurplus;
use App\Actions\Production\PartnerShippingList\GetProductionSurplusInPipeline;
use App\Enums\Inventory\OrgStockMovement\OrgStockMovementTypeEnum;
use App\Enums\Procurement\ShoppingListItem\ShoppingListItemStateEnum;
use App\Enums\Production\JobOrder\JobOrderStateEnum;
use App\Models\Procurement\PartnerShoppingListItem;
use App\Models\Inventory\Location;
use App\Models\Inventory\LocationOrgStock;
use App\Models\Inventory\Warehouse;
use App\Models\Production\ArtefactManufactureTask;
use App\Models\Production\JobOrder;
use App\Models\Production\JobOrderItem;
use App\Models\Production\JobOrderItemTask;
use App\Actions\Production\RawMaterial\DeductProductionRawMaterials;
use App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionStateEnum;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use App\Models\Dispatching\BatchCode;
use App\Models\Inventory\OrgStock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use App\Actions\SysAdmin\User\GetUserCurrentEmployee;
use Lorisleiva\Actions\ActionRequest;

class ReceiveJobOrderIntoStock extends OrgAction
{
    public const string DEVELOPMENT_OFFICE = 'development_office';

    private JobOrder $jobOrder;

    private ?ActionRequest $request = null;

    public function handle(JobOrder $jobOrder, array $modelData): JobOrder
    {
        if ($jobOrder->state != JobOrderStateEnum::CONFIRMED) {
            throw ValidationException::withMessages([
                'state' => __('Only a confirmed job order can be received into stock'),
            ]);
        }

        $userId = $modelData['user_id'] ?? $this->request?->user()?->id;

        if ($jobOrder->isTrialRun()) {
            DB::transaction(fn () => $this->receiveTrialRun($jobOrder, $userId));

            return $jobOrder;
        }

        /** @var Location $location */
        $location = Location::findOrFail($modelData['location_id']);

        $allocations = $modelData['allocations'] ?? null;
        $note        = $modelData['note'] ?? null;

        DB::transaction(function () use ($jobOrder, $location, $allocations, $userId, $note) {
            $lockedJobOrder = JobOrder::lockForUpdate()->find($jobOrder->id);
            if ($lockedJobOrder->state != JobOrderStateEnum::CONFIRMED) {
                throw ValidationException::withMessages([
                    'state' => __('Only a confirmed job order can be received into stock'),
                ]);
            }

            if ($hold = Arr::get($lockedJobOrder->data, 'hold')) {
                throw ValidationException::withMessages([
                    'location_id' => __('On hold: :reason. Clear the hold before receiving.', ['reason' => $hold['reason']]),
                ]);
            }

            $items = $jobOrder->jobOrderItems()->lockForUpdate()->with([
                'artefact.manufactureTasks',
                'artefact.orgStock.organisation.currency',
                'artefact.orgStock.group.currency',
                'tasks.recipeStep',
            ])->get();

            $toReceive = [];
            foreach ($items as $item) {
                if (Arr::has($item->data, 'fill')) {
                    continue;
                }

                if (!$item->artefact->org_stock_id) {
                    throw ValidationException::withMessages([
                        'location_id' => __('Artefact :code is not linked to a stock', ['code' => $item->artefact->code]),
                    ]);
                }

                $this->refuseFinalTaskOutOfRecipe($item);
                $outstanding   = $item->receivableQuantity();
                $producedUnits = $allocations === null
                    ? $outstanding
                    : min($outstanding, round((float) ($allocations[$item->id] ?? 0), 3));

                if ($producedUnits > 0) {
                    $toReceive[$item->id] = $producedUnits;
                }
            }

            if (!$toReceive) {
                throw ValidationException::withMessages([
                    'location_id' => $allocations === null
                        ? __('Nothing has been made yet')
                        : __('Nothing from this job order goes to :code', ['code' => $location->code]),
                ]);
            }

            $booksRecipeCost = $jobOrder->production->booksReceiptsAtRecipeCost();

            $isPartnerBay = $jobOrder->organisation->orgPartners()->withBay($location->id)->exists();
            $destination  = $isPartnerBay ? $location->id : 'stock';

            foreach ($items as $item) {
                $producedUnits = $toReceive[$item->id] ?? 0;
                if ($producedUnits <= 0) {
                    continue;
                }

                $orgStock = $item->artefact->orgStock;
                $producedSkos = $producedUnits / $orgStock->packedIn();

                if (!LocationOrgStock::where('location_id', $location->id)->where('org_stock_id', $orgStock->id)->exists()) {
                    StoreLocationOrgStock::make()->action($orgStock, $location, []);
                }

                $batchCode = $this->batchCode($jobOrder, $item, $orgStock, $location);

                StoreOrgStockMovement::make()->action($orgStock, $location, [
                    'quantity'                => $producedSkos,
                    'type'                    => OrgStockMovementTypeEnum::PRODUCTION,
                    'user_id'                 => $userId,
                    'parent_type'             => class_basename(JobOrder::class),
                    'parent_id'               => $jobOrder->id,
                    'note'                    => $note,
                    'production_cost_per_sku' => $booksRecipeCost ? GetJobOrderItemRecipeCost::run($item) : null,
                    'batches'                 => [['batch_code_id' => $batchCode->id, 'quantity' => $producedSkos]],
                ]);

                $this->deductRawMaterials($item, $producedUnits, $userId);

                $surplusBefore = GetProductionSurplusInPipeline::make()->surplusReceived($item, (float) $item->quantity_received);
                $putAway               = Arr::get($item->data, 'put_away', []);
                $putAway[$destination] = round((float) ($putAway[$destination] ?? 0) + $producedUnits, 3);
                $item->update([
                    'quantity_received' => round((float) $item->quantity_received + $producedUnits, 3),
                    'data'              => array_merge($item->data, ['put_away' => $putAway]),
                ]);
                $surplusBooked = GetProductionSurplusInPipeline::make()->surplusReceived($item, (float) $item->quantity_received) - $surplusBefore;

                if ($surplusBooked > 0 && !$isPartnerBay) {
                    FulfilToProduceItemsFromSurplus::run($orgStock, $surplusBooked);
                }
            }

            self::closeIfAllReceived($jobOrder);
        });

        return $jobOrder;
    }

    /**
     * A job closes as received once every line is done and in stock, whatever brought it there: a receipt, or
     * the last step left on lines already in stock taken off (HELP-5151).
     */
    public static function closeIfAllReceived(JobOrder $jobOrder): bool
    {
        $items = $jobOrder->jobOrderItems()->with('tasks')->get();
        if (!in_array($jobOrder->state, JobOrderStateEnum::open())
            || Arr::get($jobOrder->data, 'hold')
            || $items->sum(fn (JobOrderItem $item) => (float) $item->quantity_received) <= 0
            || $items->contains(fn (JobOrderItem $item) => !$item->isFinished() || $item->receivableQuantity() > 0)) {
            return false;
        }

        $jobOrder->update([
            'state'       => JobOrderStateEnum::RECEIVED,
            'received_at' => now(),
        ]);

        // Our own restock and hand-made lines have no order to dispatch and no partner to
        // pick for, so nothing else closes them: left open they vanish from the board yet
        // keep counting and block the product from being queued again.
        PartnerShoppingListItem::where('job_order_id', $jobOrder->id)
            ->whereNull('partner_organisation_id')
            ->whereNull('transaction_id')
            ->where('state', ShoppingListItemStateEnum::OPEN)
            ->update(['state' => ShoppingListItemStateEnum::DISMISSED]);

        return true;
    }

    /**
     * What a trial run made goes to the development team's office: nothing enters stock and no batch is
     * made, but the raw materials it took leave stock as they would for any job order.
     */
    private function receiveTrialRun(JobOrder $jobOrder, ?int $userId): void
    {
        $lockedJobOrder = JobOrder::lockForUpdate()->find($jobOrder->id);
        if ($lockedJobOrder->state != JobOrderStateEnum::CONFIRMED) {
            throw ValidationException::withMessages([
                'state' => __('Only a confirmed job order can be received'),
            ]);
        }

        if ($hold = Arr::get($lockedJobOrder->data, 'hold')) {
            throw ValidationException::withMessages([
                'location_id' => __('On hold: :reason. Clear the hold before receiving.', ['reason' => $hold['reason']]),
            ]);
        }

        $items = $jobOrder->jobOrderItems()->lockForUpdate()->with(['artefact', 'tasks'])->get();

        $received = false;
        foreach ($items as $item) {
            $this->refuseFinalTaskOutOfRecipe($item);
            $madeUnits = round($item->producedQuantity() - (float) $item->quantity_received, 3);
            if ($madeUnits <= 0) {
                continue;
            }

            $this->deductRawMaterials($item, $madeUnits, $userId);

            $putAway                           = Arr::get($item->data, 'put_away', []);
            $putAway[self::DEVELOPMENT_OFFICE] = round((float) ($putAway[self::DEVELOPMENT_OFFICE] ?? 0) + $madeUnits, 3);
            $item->update([
                'quantity_received' => round((float) $item->quantity_received + $madeUnits, 3),
                'data'              => array_merge($item->data, ['put_away' => $putAway]),
            ]);
            $received = true;
        }

        if (!$received) {
            throw ValidationException::withMessages([
                'location_id' => __('Nothing has been made yet'),
            ]);
        }

        if ($items->every(fn (JobOrderItem $item) => $item->refresh()->isFinished())) {
            $jobOrder->update([
                'state'       => JobOrderStateEnum::RECEIVED,
                'received_at' => now(),
            ]);
        }
    }

    /**
     * Whole artefacts the last task produced, never more than the item asked for: the artisan
     * works in artefact units, the stock is kept in SKOs, packed_in is the only bridge.
     */
    /**
     * One batch per job order line, however many times it is received. Its best-before is the
     * one typed for the run, else the date it was first received plus the artefact's shelf life,
     * else left blank: a best-before is never guessed. A run dated by its period after opening has none.
     */
    private function batchCode(JobOrder $jobOrder, JobOrderItem $item, OrgStock $orgStock, Location $location): BatchCode
    {
        $code       = Arr::get($item->data, 'batch_code') ?: $jobOrder->reference.'-'.$item->artefact->code;
        $bestBefore = Arr::get($item->data, 'expiry_date');

        if (!$bestBefore) {
            $received = BatchCode::where('org_stock_id', $orgStock->id)->where('code', $code)->orderBy('id')->first();
            if ($received) {
                return $received;
            }

            $shelfLifeDays = Arr::get($item->data, 'period_after_opening') ? null : $item->artefact->shelf_life_days;
            $bestBefore    = $shelfLifeDays ? now()->addDays($shelfLifeDays)->toDateString() : null;
        }

        return StoreBatchCode::make()->action($location->warehouse, [
            'code'         => $code,
            'expiry_date'  => $bestBefore,
            'org_stock_id' => $orgStock->id,
        ]);
    }

    private function refuseFinalTaskOutOfRecipe(JobOrderItem $item): void
    {
        $lastTask = $item->finalTask();

        if ($lastTask && !$lastTask->isInRecipe()) {
            throw ValidationException::withMessages([
                'location_id' => __('Artefact :code no longer has task :task in its recipe', ['code' => $item->artefact->code, 'task' => $lastTask->manufactureTask?->name]),
            ]);
        }
    }

    /**
     * A step whose mix came from a shared mix already took its raw materials when the mix was recorded (HELP-4562).
     * A recipe listing the artefact's own stock as a raw material (bulk oils, HELP-4770) never takes it back out.
     * A repack line takes only the materials of the steps it runs, and from each of its source SKOs (HELP-4991, HELP-5079) their pieces per piece made (HELP-5021).
     */
    private function deductRawMaterials(JobOrderItem $item, float $producedArtefactUnits, ?int $userId): void
    {
        $recipeSteps = ArtefactManufactureTask::where('artefact_id', $item->artefact_id)
            ->whereNotIn('id', $this->stepsTakenWithTheirMix($item))
            ->with(['rawMaterials.rawMaterial.orgStock.organisation.currency', 'rawMaterials.rawMaterial.orgStock.group.currency'])
            ->get()
            ->filter(fn (ArtefactManufactureTask $recipeStep) => $item->runsStep($recipeStep));

        $consumptionByOrgStock = [];

        $sources = JobOrderItem::repackSources($item->data);
        foreach (OrgStock::whereIn('id', array_keys($sources))->get() as $source) {
            $consumptionByOrgStock[$source->id] = ['orgStock' => $source, 'quantity' => $producedArtefactUnits * $sources[$source->id]];
        }

        foreach ($recipeSteps as $recipeStep) {
            foreach ($recipeStep->rawMaterials as $recipeStepRawMaterial) {
                $rawMaterial = $recipeStepRawMaterial->rawMaterial;

                if (!$rawMaterial || !$rawMaterial->org_stock_id || !$rawMaterial->orgStock || $rawMaterial->org_stock_id == $item->artefact->org_stock_id) {
                    continue;
                }

                $consumptionByOrgStock[$rawMaterial->org_stock_id] ??= [
                    'orgStock' => $rawMaterial->orgStock,
                    'quantity' => 0.0,
                ];

                $consumptionByOrgStock[$rawMaterial->org_stock_id]['quantity'] += $producedArtefactUnits * (float) $recipeStepRawMaterial->quantity_per_unit;
            }
        }

        DeductProductionRawMaterials::run($item->jobOrder->production, $consumptionByOrgStock, $userId, $item->jobOrder);
    }

    /**
     * Recipe steps whose mix came from a shared mix, on this line or anywhere in its order: a carried part
     * is credited the mix its order already made (HELP-4509), so its raw materials left with that mix too.
     *
     * @return array<int, int> recipe step ids
     */
    private function stepsTakenWithTheirMix(JobOrderItem $item): array
    {
        $pooledStepKeys = JobOrderItemTask::whereIn('job_order_item_id', $item->orderItems()->pluck('id'))
            ->whereHas('sessionShares.session', fn ($query) => $query->whereNotNull('mix_pool_key')->where('state', ManufactureTaskSessionStateEnum::CLOSED))
            ->get()
            ->map(fn (JobOrderItemTask $task) => $task->stepKey())
            ->unique();

        return ArtefactManufactureTask::where('artefact_id', $item->artefact_id)
            ->get()
            ->filter(fn (ArtefactManufactureTask $step) => $pooledStepKeys->contains($step->stepKey()))
            ->pluck('id')
            ->all();
    }

    public function rules(): array
    {
        return [
            'allocations' => ['sometimes', 'array'],
            'user_id'     => ['sometimes', 'nullable', 'integer'],
            'note'        => ['sometimes', 'nullable', 'string', 'max:255'],
            'location_id' => [
                $this->jobOrder->isTrialRun() ? 'prohibited' : 'required',
                Rule::exists('locations', 'id')->where(
                    fn ($query) => $query->whereIn('warehouse_id', Warehouse::where('organisation_id', $this->organisation->id)->pluck('id'))
                ),
            ],
        ];
    }

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        $isOwnJobOrder = $this->jobOrder->employee_id
            && $this->jobOrder->employee_id == GetUserCurrentEmployee::run($request->user(), $this->organisation->id)?->id;

        return $request->user()->authTo([
            'org-supervisor.'.$this->organisation->id,
            'productions-view.'.$this->organisation->id,
            "productions_operations.{$this->production->id}.orchestrate",
        ]) || ($this->jobOrder->isTrialRun() && $request->user()->authTo("productions_rd.{$this->production->id}.edit"))
            || ($isOwnJobOrder && $request->user()->authTo("productions_operations.{$this->production->id}.prepare"));
    }

    public function action(JobOrder $jobOrder, array $modelData): JobOrder
    {
        $this->asAction = true;
        $this->jobOrder = $jobOrder;
        $this->initialisationFromProduction($jobOrder->production, $modelData);

        return $this->handle($jobOrder, $this->validatedData);
    }

    public function asController(JobOrder $jobOrder, ActionRequest $request): JobOrder
    {
        $this->jobOrder = $jobOrder;
        $this->request = $request;
        $this->initialisationFromProduction($jobOrder->production, $request);

        return $this->handle($jobOrder, $this->validatedData);
    }

    public function htmlResponse(): RedirectResponse
    {
        return Redirect::back();
    }
}
