<?php

/*
 * Author Louis Perez
 * Created on 31-12-2026-13h-10m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Dispatching\Printer;

use App\Models\Dispatching\PackingBench;
use App\Models\Dispatching\PrintStation;
use App\Models\Dispatching\PrintStationPrinter;
use App\Models\SysAdmin\User;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/**
 * Which printer a print comes out of: the one of the packing bench, when that bench has one, and otherwise the
 * person's own from their personal settings.
 */
trait WithChosenPrinter
{
    protected function labelPrinterId(User $user, ?PackingBench $packingBench = null): ?int
    {
        if ($packingBench?->printsLabels()) {
            return $packingBench->label_printer_id;
        }

        return $this->ownPrinterId($user, 'preferred_printer_id');
    }

    protected function leafletPrinterId(User $user, ?PackingBench $packingBench = null): ?int
    {
        if ($packingBench?->printsLabels()) {
            return $packingBench->leaflet_printer_id ?? $packingBench->label_printer_id;
        }

        return $this->ownPrinterId($user, 'preferred_leaflet_printer_id');
    }

    protected function documentPrinterId(User $user): ?int
    {
        return $this->ownPrinterId($user, PrintStation::areAvailable() ? 'preferred_document_printer_id' : 'preferred_printer_id');
    }

    /**
     * @throws ValidationException
     */
    protected function ensurePrinterIsOpenTo(User $user, int $printerId): void
    {
        if (PrintStationPrinter::isClosedTo($user, $printerId)) {
            throw ValidationException::withMessages([
                'messages' => __('This printer is only for the people of its computer. Choose another printer in your personal settings.'),
            ]);
        }
    }

    private function ownPrinterId(User $user, string $setting): ?int
    {
        $printerId = Arr::get($user->settings, $setting) ?: Arr::get($user->settings, 'preferred_printer_id');

        return $printerId ? (int) $printerId : null;
    }
}
