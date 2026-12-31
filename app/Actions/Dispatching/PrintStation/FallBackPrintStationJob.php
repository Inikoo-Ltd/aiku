<?php

/*
 * Author: Raul Perusquia
 * Created: Wed, 30 Dec 2026 13:20:00 Malaysia Time
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\PrintStation;

use App\Actions\Traits\WithPrintNode;
use App\Enums\Dispatching\PrintStationJob\PrintStationJobStateEnum;
use App\Models\Dispatching\PrintStationJob;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

class FallBackPrintStationJob
{
    use AsAction;
    use WithPrintNode;

    public string $jobQueue = 'urgent';

    /**
     * Sends a job to PrintNode because the station did not print it: it never took the job (still
     * queued when the wait is over) or it took it and said it could not print. Does nothing when the
     * job has moved on, so a job the station took in time is never printed a second time.
     *
     * A test label names no PrintNode printer and is closed as not printed.
     *
     * @return bool whether the job went to PrintNode
     */
    public function handle(int $printStationJobId, string $from = PrintStationJobStateEnum::QUEUED->value): bool
    {
        $job = PrintStationJob::find($printStationJobId);

        if ($job !== null && $job->printnode_printer_id === null) {
            $job->moveFrom(PrintStationJobStateEnum::from($from), PrintStationJobStateEnum::FAILED, ['finished_at' => now(), 'pdf_base64' => null]);

            return false;
        }

        if ($job === null || !$job->moveFrom(PrintStationJobStateEnum::from($from), PrintStationJobStateEnum::FELL_BACK, ['finished_at' => now()])) {
            return false;
        }

        try {
            $this->sendToPrintNode($job->title, $job->printnode_printer_id, (string) $job->pdf_base64, $job->options);
        } catch (Throwable $exception) {
            report($exception);
            $job->update(['printnode_failed' => true, 'error' => trim($job->error.' PrintNode: '.$exception->getMessage())]);
        } finally {
            $job->update(['pdf_base64' => null]);
        }

        return true;
    }
}
