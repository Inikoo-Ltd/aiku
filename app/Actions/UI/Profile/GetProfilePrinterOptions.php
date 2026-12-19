<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 19 Dec 2026 08:40:00 Central Standard Time, Mexico City, Mexico
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\UI\Profile;

use App\Actions\Dispatching\Printer\Json\GetPrintNodePrinters;
use Illuminate\Support\Facades\Log;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The PrintNode printers for the printer fields of the personal settings. Asked for by the page once it is open,
 * because PrintNode answers in about 350 ms and the page used to wait for it.
 */
class GetProfilePrinterOptions
{
    use AsAction;

    /**
     * @return list<array{value: int, label: string}>
     */
    public function handle(): array
    {
        try {
            return cache()->remember('profile_printer_options:'.group()->id, now()->addMinute(), fn () => GetPrintNodePrinters::make()->action([])->map(fn ($printer) => [
                'value' => $printer->id,
                'label' => '['.$printer->id.'] '.$printer->name.' ('.$printer->computer->name.') '.match ($printer->state) {
                    'offline' => '🚫',
                    'online'  => '✅',
                    default   => $printer->state,
                },
            ])->values()->all());
        } catch (\Throwable $e) {
            Log::error('Failed to fetch printers: '.$e->getMessage());

            abort(503, __('The printers could not be loaded, open the list to try again'));
        }
    }

    /**
     * @return list<array{value: int, label: string}>
     */
    public function asController(ActionRequest $request): array
    {
        return $this->handle();
    }
}
