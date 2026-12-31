<?php

/*
 * Author Louis Perez
 * Created on 31-12-2026-13h-10m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Dispatching\Tinta\Json;

use App\Actions\Dispatching\Printer\ListPrintNodePrinters;
use App\Actions\Dispatching\Tinta\GetTintaOverview;
use App\Actions\Dispatching\Tinta\WithTintaAuthorisation;
use App\Models\Dispatching\TintaComputer;
use App\Models\Dispatching\TintaPrinter;
use Illuminate\Http\JsonResponse;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Asked for every few seconds by the dialog that shows a pairing code, until the computer has connected.
 */
class GetTintaConnection
{
    use AsAction;
    use WithTintaAuthorisation;

    /**
     * @return array<string, mixed>
     */
    public function handle(TintaComputer $tintaComputer): array
    {
        if (!$tintaComputer->isPaired()) {
            return [
                'is_connected' => false,
                'seconds_left' => max(0, (int) now()->diffInSeconds($tintaComputer->pairing_code_expires_at, false)),
            ];
        }

        $station = collect(GetTintaOverview::run($tintaComputer->warehouse ?? $tintaComputer->user)['stations'])->firstWhere('id', $tintaComputer->id);
        $names   = $tintaComputer->printers()->get()->keyBy('id');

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

    private function suggestion(TintaPrinter $printer): ?int
    {
        $sameId = ListPrintNodePrinters::make()->sameAs($printer);

        return $sameId !== null && TintaPrinter::where('printnode_printer_id', $sameId)->exists() ? null : $sameId;
    }

    public function asController(TintaComputer $tintaComputer): JsonResponse
    {
        return response()->json($this->handle($tintaComputer));
    }
}
