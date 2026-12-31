<?php

/*
 * Author Louis Perez
 * Created on 31-12-2026-15h-40m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Dispatching\Tinta;

use App\Enums\Dispatching\TintaJob\TintaJobStateEnum;
use App\Http\Middleware\AuthenticateTinta;
use App\Models\Dispatching\TintaJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Lorisleiva\Actions\Concerns\AsAction;

class CancelTintaJob
{
    use AsAction;

    /**
     * Somebody at the computer does not want this print any more. It does not go to PrintNode either.
     *
     * @return bool false when the print is already over
     */
    public function handle(TintaJob $job): bool
    {
        $changes = ['finished_at' => now(), 'pdf_base64' => null, 'error' => TintaJob::CANCELLED];

        return $job->moveFrom(TintaJobStateEnum::QUEUED, TintaJobStateEnum::FAILED, $changes)
            || $job->moveFrom(TintaJobStateEnum::CLAIMED, TintaJobStateEnum::FAILED, $changes);
    }

    public function asController(TintaJob $tintaJob, Request $request): JsonResponse
    {
        $station = $request->attributes->get(AuthenticateTinta::REQUEST_ATTRIBUTE);
        abort_unless($tintaJob->printer->print_station_id === $station->id, 404);

        return response()->json(['cancelled' => $this->handle($tintaJob)]);
    }
}
