<?php

/*
 * Author: Raul Perusquia
 * Created: Wed, 30 Dec 2026 13:20:00 Malaysia Time
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\PrintStation;

use App\Enums\Dispatching\PrintStationJob\PrintStationJobStateEnum;
use App\Http\Middleware\AuthenticatePrintStation;
use App\Models\Dispatching\PrintStationJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Lorisleiva\Actions\Concerns\AsAction;

class FinishPrintStationJob
{
    use AsAction;

    /**
     * The station says what became of a job it took. Printed: the job is done and its PDF is
     * forgotten. Not printed, which the station may only say when nothing reached the printer: the
     * job goes to PrintNode at once, so the packer still gets the label.
     */
    public function handle(PrintStationJob $job, bool $printed, ?string $error = null): PrintStationJob
    {
        if ($printed) {
            $job->moveFrom(PrintStationJobStateEnum::CLAIMED, PrintStationJobStateEnum::DONE, ['finished_at' => now(), 'pdf_base64' => null]);

            return $job;
        }

        if ($job->moveFrom(PrintStationJobStateEnum::CLAIMED, PrintStationJobStateEnum::FAILED, ['error' => $error])) {
            FallBackPrintStationJob::dispatch($job->id, PrintStationJobStateEnum::FAILED->value);
        }

        return $job;
    }

    public function asController(PrintStationJob $printStationJob, Request $request): JsonResponse
    {
        $station = $request->attributes->get(AuthenticatePrintStation::REQUEST_ATTRIBUTE);
        abort_unless($printStationJob->printer->print_station_id === $station->id, 404);

        $validated = $request->validate([
            'printed' => ['required', 'boolean'],
            'error'   => ['nullable', 'string', 'max:1000'],
        ]);

        $job = $this->handle($printStationJob, (bool) $validated['printed'], $validated['error'] ?? null);

        return response()->json(['id' => $job->id, 'state' => $job->state->value]);
    }
}
