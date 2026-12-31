<?php

/*
 * Author Louis Perez
 * Created on 31-12-2026-13h-10m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Dispatching\PrintStation;

use App\Actions\Traits\WithPrintNode;
use App\Enums\Dispatching\PrintStationJob\PrintStationJobKindEnum;
use App\Models\Dispatching\PrintStationPrinter;
use App\Models\SysAdmin\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use Mccarlosen\LaravelMpdf\Facades\LaravelMpdf as PDF;
use Throwable;

class PrintTestLabel
{
    use AsAction;
    use WithPrintNode;
    use WithPrintStationAuthorisation;

    private const array LABEL_SIZE = [100, 150];

    /**
     * Goes the way the printer prints now. On its way through the station it has no fall back: a test label that came
     * out of PrintNode would say the station works when it does not.
     */
    public function handle(PrintStationPrinter $printer, User $user): void
    {
        $title = __('Test label');

        if (!$printer->is_enabled && $printer->printnode_printer_id !== null) {
            $this->sendThroughPrintNode($title, $printer->printnode_printer_id, base64_encode($this->pdf($printer, $user->timezone_name)));

            return;
        }

        if (!$printer->is_connected || !$printer->station->isOnline()) {
            throw ValidationException::withMessages(['test' => __(':computer is not answering. Check that it is switched on.', [
                'computer' => $printer->station->computer_name ?? $printer->station->name,
            ])]);
        }

        $this->sendThroughStation($printer, $user->timezone_name, $user->id);
    }

    public function sendThroughStation(PrintStationPrinter $printer, string $timezone, ?int $userId = null): void
    {
        QueuePrintStationJob::run($printer, __('Test label'), base64_encode($this->pdf($printer, $timezone)), [], PrintStationJobKindEnum::TEST_LABEL, $userId);
    }

    private function sendThroughPrintNode(string $title, int $printNodePrinterId, string $pdf): void
    {
        try {
            $this->sendToPrintNode($title, $printNodePrinterId, $pdf);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);

            throw ValidationException::withMessages(['test' => __('PrintNode did not take the test label. Try again in a minute.')]);
        }
    }

    private function pdf(PrintStationPrinter $printer, string $timezone): string
    {
        $size = $printer->papers[$printer->paper ?? ''] ?? null;
        $page = $size && $size[0] && $size[1] ? [$size[0] / 10, $size[1] / 10] : self::LABEL_SIZE;

        $html = '<div style="font-family: sans-serif; border: 0.4mm solid #000; padding: 4mm;">'
            .'<div style="font-size: 20pt; font-weight: bold;">'.e(__('Test label')).'</div>'
            .'<div style="font-size: 12pt; padding-top: 3mm;">'.e($printer->name).'<br>'.e($printer->station->name).'<br>'
            .e(now()->setTimezone($timezone)->format('Y-m-d H:i')).'</div></div>';

        return PDF::loadHTML($html, [
            'format'        => $page,
            'margin_left'   => 4,
            'margin_right'  => 4,
            'margin_top'    => 4,
            'margin_bottom' => 4,
            'margin_header' => 0,
            'margin_footer' => 0,
        ])->output();
    }

    public function asController(PrintStationPrinter $printStationPrinter, ActionRequest $request): JsonResponse
    {
        $this->handle($printStationPrinter, $request->user());

        return response()->json(['sent' => true]);
    }
}
