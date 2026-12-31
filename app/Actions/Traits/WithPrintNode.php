<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Jul 2025 22:55:37 British Summer Time, Sheffield, UK
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Traits;

use App\Actions\Dispatching\PrintStation\QueuePrintStationJob;
use App\Enums\Dispatching\PrintStationJob\PrintStationJobKindEnum;
use App\Models\Dispatching\PrintStationPrinter;
use App\Models\SysAdmin\User;
use Closure;
use Exception;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Rawilk\Printing\Api\PrintNode\Enums\ContentType;
use Rawilk\Printing\Api\PrintNode\PendingPrintJob;
use Rawilk\Printing\Api\PrintNode\PrintNode;
use Rawilk\Printing\Api\PrintNode\Resources\Printer;
use Rawilk\Printing\Api\PrintNode\Resources\PrintJob;
use Illuminate\Validation\ValidationException;
use Spatie\Browsershot\Browsershot;
use Throwable;

trait WithPrintNode
{
    protected bool $clientInitialized = false;

    /**
     * @throws \Illuminate\Validation\ValidationException
     */
    public function ensureClientInitialized(): void
    {
        $isProduction = true;
        if (!$this->clientInitialized) {
            if (!$isProduction) {
                $driver = config('printing.driver');
                $apiKey = config('printing.drivers.'.$driver.'.key');
            } else {
                $group  = group();
                $apiKey = Arr::get($group->settings, 'printnode.apikey');
            }
            if (empty($apiKey)) {
                throw ValidationException::withMessages([
                    'messages' => __('Printnode API key is not set for your group!'),
                ]);
            }
            PrintNode::setApiKey($apiKey);
            $this->clientInitialized = true;
        }
    }

    /**
     * @throws \Illuminate\Validation\ValidationException
     */
    public function isExistPrinter(int|null $printerId): bool
    {
        $this->ensureClientInitialized();

        if (!$printerId) {
            return false;
        }

        try {
            Printer::retrieve($printerId);

            return true;
        } catch (Exception $e) {
            Log::error('Error checking printer existence: '.$e->getMessage());

            return false;
        }
    }

    /**
     * @throws \Illuminate\Validation\ValidationException
     */
    public function printPdf(string $title, int $printId, string $pdfBase64, array $options = [], ?PrintStationJobKindEnum $kind = null): PrintJob
    {
        $this->ensureClientInitialized();

        return $this->printThroughStation($title, $printId, fn () => $pdfBase64, $options, $kind)
            ?? $this->sendToPrintNode($title, $printId, $pdfBase64, $options);
    }

    /**
     * @throws \Illuminate\Validation\ValidationException
     */
    protected function sendToPrintNode(string $title, int $printId, string $pdfBase64, array $options = []): PrintJob
    {
        $this->ensureClientInitialized();
        $content    = Str::fromBase64($pdfBase64);
        $pendingJob = PendingPrintJob::make()
            ->setContent($content)
            ->setContentType(ContentType::PdfBase64)
            ->setPrinter($printId)
            ->setTitle($title)
            ->setSource(config('app.name'))
            ->setOptions($options);

        return PrintJob::create($pendingJob);
    }

    /**
     * Hands the print to our own print station when this PrintNode printer has been switched over
     * to one and that station is online. Null means PrintNode prints it, as it always did: the
     * printer is not switched over, its station is not answering, or anything at all went wrong on
     * our side, so a fault in the print stations never stops a print.
     *
     * The station's job is answered in the shape of a PrintNode job, so nothing that prints has to
     * know which of the two took it.
     *
     * @param  Closure(): string  $pdfBase64  only called when a station takes the print
     * @param  array<string, mixed>  $options
     */
    protected function printThroughStation(string $title, int $printId, Closure $pdfBase64, array $options = [], ?PrintStationJobKindEnum $kind = null): ?PrintJob
    {
        try {
            $printer = PrintStationPrinter::takingOverFrom($printId);
            if ($printer === null) {
                return null;
            }

            $user = request()->user();
            $job  = QueuePrintStationJob::run($printer, $title, $pdfBase64(), $options, $kind, $user instanceof User ? $user->id : null);
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }

        return PrintJob::make(['id' => $job->id, 'title' => $job->title, 'state' => $job->state->value, 'source' => 'print-station']);
    }

    /**
     * @throws \Illuminate\Validation\ValidationException
     */
    public function printRawBase64(string $title, int $printId, string $rawBase64, string $type = 'html', ?PrintStationJobKindEnum $kind = null): PrintJob
    {
        $content = Str::fromBase64($rawBase64);

        if ($type === 'html') {
            $pdfContent = Browsershot::html($content)
                ->setOption('no-stop-slow-scripts', true)
                ->setOption('timeout', 5000)
                ->margins(10, 10, 10, 10)
                ->pdf();

            $stationJob = $this->printThroughStation($title, $printId, fn () => base64_encode($pdfContent), kind: $kind);
            if ($stationJob !== null) {
                return $stationJob;
            }
        } else {
            $pdfContent = 'data:application/pdf;base64,'.$rawBase64;
        }

        $this->ensureClientInitialized();
        $pendingJob = PendingPrintJob::make()
            ->setContent($pdfContent)
            ->setContentType(ContentType::PdfBase64)
            ->setPrinter($printId)
            ->setTitle($title)
            ->setSource(config('app.name'));

        return PrintJob::create($pendingJob);
    }

    /**
     * @throws \Illuminate\Validation\ValidationException
     */
    public function printPdfFromPdfUriDpdSk(string $title, int $printId, string $pdfUri, ?PrintStationJobKindEnum $kind = null): PrintJob
    {
        $this->ensureClientInitialized();

        $pdfData = file_get_contents($pdfUri);

        if ($pdfData === false) {
            throw ValidationException::withMessages([
                'messages' => 'Error: Could not retrieve file from the URL.',
            ]);
        }

        $stationJob = $this->printThroughStation($title, $printId, fn () => base64_encode($pdfData), kind: $kind);
        if ($stationJob !== null) {
            return $stationJob;
        }

        $content    = Str::fromBase64(base64_encode($pdfData));
        $pendingJob = PendingPrintJob::make()
            ->setContent($content)
            ->setContentType(ContentType::PdfBase64)
            ->setPrinter($printId)
            ->setTitle($title)
            ->setSource(config('app.name'));

        return PrintJob::create($pendingJob);
    }

    /**
     * @throws \Illuminate\Validation\ValidationException
     */
    public function printPdfFromPdfUri(string $title, int $printId, string $pdfUri, ?PrintStationJobKindEnum $kind = null): PrintJob
    {
        $this->ensureClientInitialized();

        $stationJob = $this->printThroughStation($title, $printId, fn () => base64_encode(Http::timeout(15)->get($pdfUri)->throw()->body()), kind: $kind);
        if ($stationJob !== null) {
            return $stationJob;
        }

        $pendingJob = PendingPrintJob::make()
            ->setUrl($pdfUri)
            ->setContentType(ContentType::PdfUri)
            ->setPrinter($printId)
            ->setTitle($title)
            ->setSource(config('app.name'));

        return PrintJob::create($pendingJob);
    }
}
