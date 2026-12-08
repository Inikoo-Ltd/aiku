<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 06 Oct 2026 12:00:00 Central European Summer Time, Mijas, Spain
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\JobOrder;

use App\Actions\OrgAction;
use App\Models\Production\JobOrder;
use App\Models\Production\JobOrderItem;
use App\Models\Production\JobOrderItemTask;
use App\Models\Production\Production;
use App\Models\SysAdmin\Organisation;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\ActionRequest;
use Mccarlosen\LaravelMpdf\Facades\LaravelMpdf as PDF;
use Symfony\Component\HttpFoundation\Response;

class PdfJobOrder extends OrgAction
{
    public function authorize(ActionRequest $request): bool
    {
        return $request->user()->authTo([
            'org-supervisor.'.$this->organisation->id,
            'productions-view.'.$this->organisation->id,
            "productions_operations.{$this->production->id}.view",
        ]);
    }

    /**
     * @throws \Mpdf\MpdfException
     */
    public function handle(JobOrder $jobOrder): Response
    {
        $allItems = $jobOrder->jobOrderItems()
            ->with(['artefact.orgStock', 'artefact.artefactFamily', 'tasks' => fn ($tasks) => $tasks->chaperone('jobOrderItem')->with(['manufactureTask', 'recipeStep'])])
            ->orderBy('id')->get();
        $itemsByLine = $allItems->groupBy(fn (JobOrderItem $item) => $item->split_from_id ?? $item->id);
        $unitsByLine = $itemsByLine->map(fn ($lineItems) => (int)$lineItems->sum('quantity'));

        $items = $allItems->whereNull('split_from_id')
            ->map(fn (JobOrderItem $item) => [
                'code'        => $item->artefact->code,
                'description' => $item->artefact->name,
                'carry_over'  => JobOrderItem::carryOverLabel(JobOrderItem::carryOver($itemsByLine[$item->id])),
                'steps'       => $this->lineSteps($itemsByLine[$item->id]),
                'units'       => $unitsByLine[$item->id],
                'skos'        => round($unitsByLine[$item->id] / $item->artefact->packedIn(), 2),
                'packed_in'   => $item->artefact->packedIn(),
            ]);

        $pdf = PDF::loadView('production.job-order', [
            'title'      => trim(__('Job order').' '.$jobOrder->reference.' '.$jobOrder->public_notes),
            'jobOrder'   => $jobOrder,
            'sentAt'     => $jobOrder->confirmed_at,
            'items'      => $items,
            'printedAt'  => now()->format('j M Y H:i'),
        ], [], [
            'format'        => 'A4-L',
            'margin_top'    => 30,
            'margin_header' => 10,
        ]);

        return response($pdf->output(), 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="job-order-'.$jobOrder->slug.'.pdf"');
    }

    /**
     * What each recipe step of a line has to make, in what the step counts (HELP-5120): 40 boxes of 8 melts are Pouring 320.
     *
     * @param  Collection<int, JobOrderItem>  $lineItems
     * @return array<int, array{name: string, quantity: string}>
     */
    public function lineSteps(Collection $lineItems): array
    {
        return $lineItems->flatMap(fn (JobOrderItem $item) => $item->tasks)
            ->groupBy(fn (JobOrderItemTask $task) => $task->stepKey())
            ->map(fn (Collection $tasks) => [
                'name'     => $tasks->first()->stepName(),
                'quantity' => $this->stepQuantityLabel($tasks->first(), (float) $tasks->sum('quantity_required')),
            ])
            ->values()->all();
    }

    private function stepQuantityLabel(JobOrderItemTask $task, float $quantity): string
    {
        if ($task->isRecordedInKg()) {
            return round($quantity, 3).' kg';
        }

        $pieces = $task->pieceName() ?: __('pieces');
        if ($packSize = $task->packSize()) {
            $total = (int) round($quantity * $packSize);
            $loose = $total % $packSize;

            return ($loose ? __(':packs + :loose loose', ['packs' => intdiv($total, $packSize), 'loose' => $loose]) : intdiv($total, $packSize))
                .' '.__(':name of :size', ['name' => $task->unitName() ?: __('packs'), 'size' => $packSize])
                .' ('.$total.' '.$pieces.')';
        }

        $perUnit = $task->unitsPerArtefact();

        return round($quantity, 3).' '.($task->unitName() ?: $pieces)
            .($perUnit > 1 ? ' ('.__(':amount per unit', ['amount' => round($perUnit, 3)]).')' : '');
    }

    /**
     * @throws \Mpdf\MpdfException
     */
    public function asController(Organisation $organisation, Production $production, JobOrder $jobOrder, ActionRequest $request): Response
    {
        $this->initialisationFromProduction($production, $request);

        return $this->handle($jobOrder);
    }
}
