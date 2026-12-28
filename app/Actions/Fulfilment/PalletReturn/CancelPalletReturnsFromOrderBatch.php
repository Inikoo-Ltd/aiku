<?php

/*
 * Author: Raul Perusquia
 * Created: Wed, 23 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Fulfilment\PalletReturn;

use App\Actions\Comms\Mailbox\ImportPendingGmailAttachments;
use App\Enums\Fulfilment\PalletReturn\PalletReturnStateEnum;
use App\Models\Fulfilment\FulfilmentCustomer;
use App\Models\Fulfilment\PalletReturn;
use App\Services\Gmail\GmailClient;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Throwable;

/**
 * HELP-5373. The spreadsheet a fulfilment customer emails to stop orders of its batches
 * (ImportPalletReturnsFromOrderBatch). Orders nobody has started to pick are cancelled, and one not entered
 * yet is remembered, so a batch that comes in after its cancellation does not enter it. The email always
 * reaches customer service with what was done, as the customer waits for a confirmation.
 */
class CancelPalletReturnsFromOrderBatch
{
    use AsAction;

    private const array NOT_STARTED = [
        PalletReturnStateEnum::IN_PROCESS,
        PalletReturnStateEnum::SUBMITTED,
        PalletReturnStateEnum::CONFIRMED,
    ];

    /**
     * What customer service has to know, or null when the email has no list of orders to cancel.
     *
     * @param array<string, mixed> $raw the Gmail message
     */
    public function handle(GmailClient $client, FulfilmentCustomer $fulfilmentCustomer, array $raw): ?string
    {
        $hasSpreadsheet = collect(ImportPalletReturnFromAiOrderEmail::attachmentsOf($raw))->contains(fn (array $file) => self::isSpreadsheet($file['filename']));
        if (! $hasSpreadsheet) {
            return null;
        }

        if (! ImportPalletReturnsFromOrderBatch::isSignedBySender($raw)) {
            return 'The spreadsheet was not read: Google could not confirm who sent it.';
        }

        $files = ImportPendingGmailAttachments::make()->download($client, (string) $raw['id'], $raw);

        try {
            $lists = collect($files)
                ->filter(fn (UploadedFile $file) => self::isSpreadsheet($file->getClientOriginalName()))
                ->map(fn (UploadedFile $file) => self::numbersIn($file->getPathname()))
                ->filter(fn (array|string|null $numbers) => $numbers !== null);
        } finally {
            foreach ($files as $file) {
                @unlink($file->getPathname());
            }
        }

        if ($lists->isEmpty()) {
            return null;
        }

        if ($problem = $lists->first(fn (array|string $numbers) => is_string($numbers))) {
            return "Nothing was cancelled: $problem.";
        }

        $numbers = $lists->flatten()->unique()->values()->all();

        return Cache::lock("order-batch:$fulfilmentCustomer->id", 900)->block(300, fn () => $this->cancel($fulfilmentCustomer, $numbers));
    }

    /**
     * @param array<int, string> $numbers
     */
    private function cancel(FulfilmentCustomer $fulfilmentCustomer, array $numbers): string
    {
        $returns = $fulfilmentCustomer->palletReturns()->whereIn('data->order_email->order', $numbers)->get()
            ->groupBy(fn (PalletReturn $palletReturn) => $palletReturn->data['order_email']['order']);

        $stopped    = 0;
        $problems   = [];
        $notEntered = [];
        foreach ($numbers as $number) {
            if (! $returns->has($number)) {
                $notEntered[] = $number;
                $problems[]   = "$number: not among the orders entered from their emails; if it comes in a batch later it will not be entered";
                continue;
            }

            $notCancelled = $returns[$number]->map(fn (PalletReturn $palletReturn) => $this->cancelReturn($fulfilmentCustomer, $palletReturn))->filter();

            if ($notCancelled->isEmpty()) {
                $stopped++;
            } else {
                $problems[] = "$number: ".$notCancelled->implode(', ');
            }
        }

        if ($notEntered !== []) {
            $data = $fulfilmentCustomer->refresh()->data;
            Arr::set($data, 'order_batch.cancelled_before_entry', array_values(array_unique([...Arr::get($data, 'order_batch.cancelled_before_entry', []), ...$notEntered])));
            $fulfilmentCustomer->update(['data' => $data]);
        }

        return trim("$stopped of the ".count($numbers).' orders on the list are cancelled in Aiku. The customer waits for a confirmation.'
            .($problems === [] ? '' : "\nNot cancelled, for a person:\n".implode("\n", $problems)));
    }

    /**
     * Null once the return is cancelled, otherwise why it is not.
     */
    private function cancelReturn(FulfilmentCustomer $fulfilmentCustomer, PalletReturn $palletReturn): ?string
    {
        try {
            return DB::transaction(function () use ($fulfilmentCustomer, $palletReturn) {
                $palletReturn = PalletReturn::lockForUpdate()->findOrFail($palletReturn->id);

                if ($palletReturn->state === PalletReturnStateEnum::CANCEL) {
                    return null;
                }

                if (! in_array($palletReturn->state, self::NOT_STARTED, true)) {
                    return "$palletReturn->reference is already {$palletReturn->state->value}";
                }

                // Its state only changes when the session starts, and its goods may be on a printed list by then.
                if ($palletReturn->pickingSessions()->exists()) {
                    return "$palletReturn->reference is in a picking session";
                }

                CancelPalletReturn::make()->action($fulfilmentCustomer, $palletReturn);

                return null;
            });
        } catch (Throwable $exception) {
            report($exception);

            return "$palletReturn->reference could not be cancelled";
        }
    }

    private static function isSpreadsheet(string $name): bool
    {
        return strtolower(pathinfo($name, PATHINFO_EXTENSION)) === 'xlsx';
    }

    /**
     * The order numbers of a cancellation list, null when the spreadsheet is something else, a text when
     * it is one that does not read in full: the count it gives must be the orders it lists.
     *
     * @return array<int, string>|string|null
     */
    public static function numbersIn(string $path): array|string|null
    {
        try {
            $reader = IOFactory::createReader('Xlsx');
            $reader->setReadDataOnly(true);
            $rows = $reader->load($path)->getActiveSheet()->toArray(null, true, false);
        } catch (Throwable) {
            return null;
        }

        $rows = array_map(fn (array $row) => array_map(fn (mixed $cell) => trim((string) $cell), $row), $rows);

        if (! collect($rows)->flatten()->contains(fn (string $cell) => mb_stripos($cell, 'objednávky na storno') !== false)) {
            return null;
        }

        $announced = null;
        $column    = null;
        $numbers   = [];
        foreach ($rows as $row) {
            if ($column !== null) {
                $numbers[] = $row[$column];
                continue;
            }

            $count = array_search('Počet objednávok', $row, true);
            if ($count !== false) {
                $announced = (int) ($row[$count + 1] ?? 0);
            }

            $found = array_search('Číslo objednávky', $row, true);
            if ($found !== false) {
                $column = $found;
            }
        }

        $numbers = array_values(array_unique(array_filter($numbers, fn (string $number) => $number !== '')));

        return $announced && $announced === count($numbers)
            ? $numbers
            : 'the list says '.($announced ?? 'no').' orders and '.count($numbers).' could be read';
    }
}
