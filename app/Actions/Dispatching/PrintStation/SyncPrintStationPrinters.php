<?php

/*
 * Author: Raul Perusquia
 * Created: Wed, 30 Dec 2026 13:20:00 Malaysia Time
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\PrintStation;

use App\Http\Middleware\AuthenticatePrintStation;
use App\Models\Dispatching\PrintStation;
use App\Models\Dispatching\PrintStationPrinter;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Lorisleiva\Actions\Concerns\AsAction;

class SyncPrintStationPrinters
{
    use AsAction;

    /**
     * Records the printers the station's computer has now. A printer that is no longer listed stays,
     * with its link to PrintNode, but is marked as not connected so nothing is sent to it.
     *
     * @param  list<array{name: string, is_default?: bool, papers?: list<array{name: string, width?: int|null, height?: int|null}>}>  $printers  paper sizes in tenths of a millimetre
     * @return Collection<int, PrintStationPrinter>
     */
    public function handle(PrintStation $station, array $printers): Collection
    {
        $names = [];
        foreach ($printers as $printer) {
            $papers = [];
            foreach ($printer['papers'] ?? [] as $paper) {
                $papers[$paper['name']] = [$paper['width'] ?? null, $paper['height'] ?? null];
            }

            $station->printers()->updateOrCreate(
                ['name' => $printer['name']],
                [
                    'group_id'     => $station->group_id,
                    'is_default'   => (bool) ($printer['is_default'] ?? false),
                    'is_connected' => true,
                    'papers'       => $papers,
                ]
            );
            $names[] = $printer['name'];
        }

        $station->printers()->whereNotIn('name', $names)->update(['is_connected' => false]);

        return $station->printers()->orderBy('name')->get();
    }

    public function asController(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'printers'                   => ['present', 'array', 'max:100'],
            'printers.*.name'            => ['required', 'string', 'max:255', 'distinct'],
            'printers.*.is_default'      => ['sometimes', 'boolean'],
            'printers.*.papers'          => ['sometimes', 'array', 'max:500'],
            'printers.*.papers.*.name'   => ['required', 'string', 'max:255'],
            'printers.*.papers.*.width'  => ['nullable', 'integer', 'min:0'],
            'printers.*.papers.*.height' => ['nullable', 'integer', 'min:0'],
        ]);

        $printers = $this->handle($request->attributes->get(AuthenticatePrintStation::REQUEST_ATTRIBUTE), $validated['printers']);

        return response()->json([
            'printers' => $printers->map(fn (PrintStationPrinter $printer) => [
                'name'         => $printer->name,
                'is_enabled'   => $printer->is_enabled,
                'is_connected' => $printer->is_connected,
            ])->all(),
            'poll_seconds' => PrintStation::POLL_SECONDS,
        ]);
    }
}
