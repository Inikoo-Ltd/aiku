<?php

/*
 * Author Louis Perez
 * Created on 31-12-2026-13h-10m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Dispatching\PrintStation\Json;

use App\Actions\Dispatching\Printer\ListPrintNodePrinters;
use App\Actions\Dispatching\PrintStation\GetPrintStationsOverview;
use App\Actions\Dispatching\PrintStation\WithPrintStationAuthorisation;
use App\Models\Dispatching\PrintStation;
use App\Models\Dispatching\PrintStationPrinter;
use Illuminate\Http\JsonResponse;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Asked for every few seconds by the dialog that shows a pairing code, until the computer has connected.
 */
class GetPrintStationConnection
{
    use AsAction;
    use WithPrintStationAuthorisation;

    /**
     * @return array<string, mixed>
     */
    public function handle(PrintStation $printStation): array
    {
        if (!$printStation->isPaired()) {
            return [
                'is_connected' => false,
                'seconds_left' => max(0, (int) now()->diffInSeconds($printStation->pairing_code_expires_at, false)),
            ];
        }

        $station = collect(GetPrintStationsOverview::run($printStation->warehouse ?? $printStation->user)['stations'])->firstWhere('id', $printStation->id);
        $names   = $printStation->printers()->get()->keyBy('id');

        return [
            'is_connected' => true,
            'computer'     => $station['computer'] ?: $station['name'],
            'printers'     => array_map(fn (array $printer) => [
                'id'                   => $printer['id'],
                'name'                 => $printer['name'],
                'is_enabled'           => $printer['through'] === 'station',
                'printnode_printer_id' => $printer['printnode_printer_id'] ?? $this->suggestion($names->get($printer['id'])),
            ], $station['printers']),
        ];
    }

    private function suggestion(PrintStationPrinter $printer): ?int
    {
        $sameId = ListPrintNodePrinters::make()->sameAs($printer);

        return $sameId !== null && PrintStationPrinter::where('printnode_printer_id', $sameId)->exists() ? null : $sameId;
    }

    public function asController(PrintStation $printStation): JsonResponse
    {
        return response()->json($this->handle($printStation));
    }
}
