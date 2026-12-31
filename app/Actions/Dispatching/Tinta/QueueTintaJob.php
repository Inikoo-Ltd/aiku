<?php

/*
 * Author: Raul Perusquia
 * Created: Wed, 30 Dec 2026 13:20:00 Malaysia Time
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\Tinta;

use App\Enums\Dispatching\TintaJob\TintaJobKindEnum;
use App\Enums\Dispatching\TintaJob\TintaJobStateEnum;
use App\Models\Dispatching\TintaComputer;
use App\Models\Dispatching\TintaJob;
use App\Models\Dispatching\TintaPrinter;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

class QueueTintaJob
{
    use AsAction;

    /**
     * Leaves a PDF for the station to take and books its fall back: if the station has not taken the
     * job a few seconds from now, PrintNode prints it. The two happen together or not at all, so a
     * job never waits for a station with no fall back behind it. A test label is the exception: it is
     * closed as not printed instead.
     *
     * @param  array<string, mixed>  $options  PrintNode's own option names (paper, fit_to_page, ...)
     */
    public function handle(TintaPrinter $printer, string $title, string $pdfBase64, array $options = [], ?TintaJobKindEnum $kind = null, ?int $userId = null): TintaJob
    {
        return DB::transaction(function () use ($printer, $title, $pdfBase64, $options, $kind, $userId) {
            $job = $printer->jobs()->create([
                'group_id'             => $printer->group_id,
                'printnode_printer_id' => $kind === TintaJobKindEnum::TEST_LABEL ? null : $printer->printnode_printer_id,
                'kind'                 => $kind,
                'user_id'              => $userId,
                'title'                => $title,
                'state'                => TintaJobStateEnum::QUEUED,
                'pdf_base64'           => $pdfBase64,
                'options'              => $options,
            ]);

            FallBackTintaJob::dispatch($job->id)->delay(TintaComputer::FALL_BACK_AFTER_SECONDS);

            return $job;
        });
    }
}
