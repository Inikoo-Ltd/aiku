<?php

/*
 * Author: Raul Perusquia
 * Created: Wed, 30 Dec 2026 13:20:00 Malaysia Time
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\PrintStation;

use App\Enums\Dispatching\PrintStationJob\PrintStationJobStateEnum;
use App\Http\Middleware\AuthenticatePrintStation;
use App\Models\Dispatching\PrintStation;
use App\Models\Dispatching\PrintStationJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\Concerns\AsAction;

class ClaimPrintStationJobs
{
    use AsAction;

    private const int JOBS_PER_CALL = 10;

    private const int IGNORE_QUEUED_AFTER_MINUTES = 2;

    /**
     * Gives the station the jobs waiting for its printers, each of them once: a job is handed over
     * only if it is still queued at that moment, so the fall back to PrintNode cannot send it too.
     *
     * A job the station took long ago and never reported on is closed as failed and is not given out
     * again: the station may have printed it before it stopped, and a second label is worse than
     * pressing print again. A job left queued for minutes is not given out either, because a label
     * that comes out long after it was asked for is a surprise; its fall back still sends it.
     *
     * The station asks every PrintStation::POLL_SECONDS. With many stations that becomes a steady
     * stream of small calls; a push over the websocket, with this call kept as the way to fetch, is
     * the upgrade when the pilot grows.
     *
     * @return Collection<int, PrintStationJob>
     */
    public function handle(PrintStation $station): Collection
    {
        $printerIds = $station->printers()->pluck('id');

        PrintStationJob::whereIn('print_station_printer_id', $printerIds)
            ->where('state', PrintStationJobStateEnum::CLAIMED)
            ->where('claimed_at', '<', now()->subMinutes(PrintStation::FORGET_CLAIMED_AFTER_MINUTES))
            ->update([
                'state'       => PrintStationJobStateEnum::FAILED,
                'finished_at' => now(),
                'pdf_base64'  => null,
                'error'       => PrintStationJob::NO_ANSWER,
            ]);

        return PrintStationJob::whereIn('print_station_printer_id', $printerIds)
            ->where('state', PrintStationJobStateEnum::QUEUED)
            ->where('created_at', '>=', now()->subMinutes(self::IGNORE_QUEUED_AFTER_MINUTES))
            ->orderBy('id')
            ->limit(self::JOBS_PER_CALL)
            ->get()
            ->filter(fn (PrintStationJob $job) => $job->moveFrom(PrintStationJobStateEnum::QUEUED, PrintStationJobStateEnum::CLAIMED, ['claimed_at' => now()]))
            ->values();
    }

    public function asController(Request $request): JsonResponse
    {
        $jobs = $this->handle($request->attributes->get(AuthenticatePrintStation::REQUEST_ATTRIBUTE));
        $jobs->load('printer');

        return response()->json([
            'jobs' => $jobs->map(fn (PrintStationJob $job) => [
                'id'         => $job->id,
                'printer'    => $job->printer->name,
                'title'      => $job->title,
                'options'    => $job->options + array_filter(['paper' => $job->printer->paper]) + ['fit_to_page' => $job->printer->shrink_to_fit],
                'pdf_base64' => $job->pdf_base64,
            ])->all(),
        ]);
    }
}
