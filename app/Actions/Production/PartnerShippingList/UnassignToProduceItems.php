<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 04 Sep 2026 Malaga, Spain
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\PartnerShippingList;

use App\Enums\Production\Artefact\ArtefactStateEnum;
use App\Actions\OrgAction;
use App\Enums\Procurement\ShoppingListItem\ShoppingListItemStateEnum;
use App\Enums\Production\JobOrder\JobOrderStateEnum;
use App\Models\Procurement\PartnerShoppingListItem;
use App\Models\Production\Artefact;
use App\Models\Production\JobOrder;
use App\Models\Production\JobOrderItemTask;
use App\Models\Production\ManufactureTaskSession;
use App\Models\Production\ManufactureTaskSessionShare;
use App\Models\Production\Production;
use App\Models\SysAdmin\Organisation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Lorisleiva\Actions\ActionRequest;

class UnassignToProduceItems extends OrgAction
{
    /**
     * @param  array<int, int>  $ids
     * @return array<int, PartnerShoppingListItem>
     */
    public function handle(Production $production, array $ids): array
    {
        $items = PartnerShoppingListItem::query()
            ->whereIn('id', $ids)
            ->whereNotNull('job_order_id')
            ->where('state', ShoppingListItemStateEnum::OPEN)
            ->get();

        $unassigned = [];
        foreach ($items as $item) {
            if (DB::transaction(fn () => $this->unassign($production, $item))) {
                $unassigned[] = $item;
            }
        }

        return $unassigned;
    }

    private function unassign(Production $production, PartnerShoppingListItem $item): bool
    {
        $jobOrder = JobOrder::lockForUpdate()->find($item->job_order_id);
        if (!$jobOrder || !in_array($jobOrder->state, [JobOrderStateEnum::IN_PROCESS, JobOrderStateEnum::SUBMITTED])) {
            return false;
        }

        $artefactId    = $jobOrder->jobOrderItems()->whereIn('artefact_id', $this->artefactIds($production, $item))->value('artefact_id');
        $jobOrderItems = $artefactId ? $jobOrder->jobOrderItems()->where('artefact_id', $artefactId)->get() : collect();

        $taskIds = JobOrderItemTask::whereIn('job_order_item_id', $jobOrderItems->pluck('id'))->select('id');
        if (ManufactureTaskSession::whereIn('job_order_item_task_id', $taskIds)->exists() || ManufactureTaskSessionShare::whereIn('job_order_item_task_id', $taskIds)->exists()) {
            return false;
        }

        foreach ($jobOrderItems->sortByDesc('id') as $jobOrderItem) {
            $jobOrderItem->tasks()->delete();
            $jobOrderItem->delete();
        }

        $item->update(['job_order_id' => null]);

        if ($jobOrderItems->isNotEmpty()) {
            PartnerShoppingListItem::where('job_order_id', $jobOrder->id)
                ->where('stock_id', $item->stock_id)
                ->where('state', ShoppingListItemStateEnum::OPEN)
                ->get()
                ->each(fn (PartnerShoppingListItem $sameProduct) => $sameProduct->update(['job_order_id' => null]));
        }

        if (!$jobOrder->jobOrderItems()->exists()) {
            $jobOrder->delete();
        }

        return true;
    }

    /**
     * The SKO may have been discontinued after the job was raised, so every SKO of the stock counts here.
     *
     * @return Collection<int, int>
     */
    private function artefactIds(Production $production, PartnerShoppingListItem $item): Collection
    {
        return Artefact::where('production_id', $production->id)
            ->whereHas('orgStock', fn ($query) => $query
                ->where('organisation_id', $production->organisation_id)
                ->where('stock_id', $item->stock_id))
            ->whereIn('state', ArtefactStateEnum::launched())
            ->pluck('id');
    }

    public function rules(): array
    {
        return [
            'ids'   => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ];
    }

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return $request->user()->authTo([
            'org-supervisor.'.$this->organisation->id,
            "productions_operations.{$this->production->id}.orchestrate",
        ]);
    }

    /** @return array<int, PartnerShoppingListItem> */
    public function action(Production $production, array $ids): array
    {
        $this->asAction = true;
        $this->initialisation($production->organisation, ['ids' => $ids]);

        return $this->handle($production, $ids);
    }

    /** @return array<int, PartnerShoppingListItem> */
    public function asController(Organisation $organisation, Production $production, ActionRequest $request): array
    {
        $this->initialisationFromProduction($production, $request);

        return $this->handle($production, $this->validatedData['ids']);
    }

    public function htmlResponse(array $items): RedirectResponse
    {
        return Redirect::back()->with('notification', [
            'status' => 'success',
            'title'  => trans_choice(':count item back to preparing|:count items back to preparing', count($items), ['count' => count($items)]),
        ]);
    }
}
