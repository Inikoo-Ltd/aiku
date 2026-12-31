<?php

/*
 * Author: Raul Perusquia
 * Created: Wed, 30 Dec 2026 13:20:00 Malaysia Time
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\Tinta;

use App\Enums\Dispatching\TintaJob\TintaJobStateEnum;
use App\Http\Middleware\AuthenticateTinta;
use App\Models\Dispatching\TintaJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Lorisleiva\Actions\Concerns\AsAction;

class FinishTintaJob
{
    use AsAction;

    /**
     * The station says what became of a job it took. Printed: the job is done and its PDF is
     * forgotten. Not printed, which the station may only say when nothing reached the printer: the
     * job goes to PrintNode at once, so the packer still gets the label.
     */
    public function handle(TintaJob $job, bool $printed, ?string $error = null): TintaJob
    {
        if ($printed) {
            $job->moveFrom(TintaJobStateEnum::CLAIMED, TintaJobStateEnum::DONE, ['finished_at' => now(), 'pdf_base64' => null]);

            return $job;
        }

        if ($job->moveFrom(TintaJobStateEnum::CLAIMED, TintaJobStateEnum::FAILED, ['error' => $error])) {
            FallBackTintaJob::dispatch($job->id, TintaJobStateEnum::FAILED->value);
        }

        return $job;
    }

    public function asController(TintaJob $tintaJob, Request $request): JsonResponse
    {
        $station = $request->attributes->get(AuthenticateTinta::REQUEST_ATTRIBUTE);
        abort_unless($tintaJob->printer->print_station_id === $station->id, 404);

        $validated = $request->validate([
            'printed' => ['required', 'boolean'],
            'error'   => ['nullable', 'string', 'max:1000'],
        ]);

        $job = $this->handle($tintaJob, (bool) $validated['printed'], $validated['error'] ?? null);

        return response()->json(['id' => $job->id, 'state' => $job->state->value]);
    }
}
