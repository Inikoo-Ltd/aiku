<?php

/*
 * Author Louis Perez
 * Created on 31-12-2026-13h-10m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Dispatching\PackingBench\Json;

use App\Actions\Dispatching\Printer\ListPrintNodePrinters;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithDispatchingEquipmentAuthorisation;
use App\Models\Dispatching\PackingBench;
use App\Models\Dispatching\PrintStationPrinter;
use App\Models\Inventory\Warehouse;
use Illuminate\Http\JsonResponse;
use Lorisleiva\Actions\ActionRequest;

/**
 * Whether the label printer of each bench answers. Asked for when the list of benches opens, because it may have to
 * ask PrintNode.
 */
class GetPackingBenchPrinterStates extends OrgAction
{
    use WithDispatchingEquipmentAuthorisation;

    /**
     * @return array<int, 'online'|'offline'|'no_printer'|'unknown'> packing bench id => state
     */
    public function handle(Warehouse $warehouse): array
    {
        $benches  = $warehouse->packingBenches()->where('status', true)->get(['id', 'label_printer_id']);
        $printers = PrintStationPrinter::whereIn('printnode_printer_id', $benches->pluck('label_printer_id')->filter())
            ->where('is_enabled', true)
            ->with('station')
            ->get()
            ->keyBy('printnode_printer_id');

        $needsPrintNode = $benches->contains(fn (PackingBench $bench) => $bench->label_printer_id !== null && !$this->isStationReady($printers->get($bench->label_printer_id)));
        $printNode      = $needsPrintNode ? ListPrintNodePrinters::make()->orNull() : [];
        $isOnline       = collect($printNode ?? [])->pluck('is_online', 'id');

        return $benches->mapWithKeys(fn (PackingBench $bench) => [$bench->id => match (true) {
            $bench->label_printer_id === null                              => 'no_printer',
            $this->isStationReady($printers->get($bench->label_printer_id)) => 'online',
            $printNode === null                                            => 'unknown',
            default                                                        => $isOnline->get($bench->label_printer_id) ? 'online' : 'offline',
        }])->all();
    }

    private function isStationReady(?PrintStationPrinter $printer): bool
    {
        return $printer !== null && $printer->is_connected && $printer->station->isOnline();
    }

    public function asController(Warehouse $warehouse, ActionRequest $request): JsonResponse
    {
        $this->initialisationFromWarehouse($warehouse, $request);

        return response()->json((object) $this->handle($warehouse));
    }
}
