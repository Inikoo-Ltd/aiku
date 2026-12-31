<?php

/*
 * Author Louis Perez
 * Created on 31-12-2026-15h-40m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Dispatching\PrintStation;

use App\Enums\Dispatching\PrintStationJob\PrintStationJobStateEnum;
use App\Http\Middleware\AuthenticatePrintStation;
use App\Models\Dispatching\PrintStationJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Lorisleiva\Actions\Concerns\AsAction;

class CancelPrintStationJob
{
    use AsAction;

    /**
     * Somebody at the computer does not want this print any more. It does not go to PrintNode either.
     *
     * @return bool false when the print is already over
     */
    public function handle(PrintStationJob $job): bool
    {
        $changes = ['finished_at' => now(), 'pdf_base64' => null, 'error' => PrintStationJob::CANCELLED];

        return $job->moveFrom(PrintStationJobStateEnum::QUEUED, PrintStationJobStateEnum::FAILED, $changes)
            || $job->moveFrom(PrintStationJobStateEnum::CLAIMED, PrintStationJobStateEnum::FAILED, $changes);
    }

    public function asController(PrintStationJob $printStationJob, Request $request): JsonResponse
    {
        $station = $request->attributes->get(AuthenticatePrintStation::REQUEST_ATTRIBUTE);
        abort_unless($printStationJob->printer->print_station_id === $station->id, 404);

        return response()->json(['cancelled' => $this->handle($printStationJob)]);
    }
}
