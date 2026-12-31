<?php

/*
 * Author Louis Perez
 * Created on 31-12-2026-13h-10m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Dispatching\PrintStation;

use App\Actions\Dispatching\Printer\ListPrintNodePrinters;
use App\Models\Dispatching\PrintStationPrinter;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class UpdatePrintStationPrinter
{
    use AsAction;
    use WithPrintStationAuthorisation;

    /**
     * @param  array{is_enabled?: bool, printnode_printer_id?: int, paper?: string|null, shrink_to_fit?: bool, test_worked?: bool}  $modelData
     */
    public function handle(PrintStationPrinter $printer, array $modelData): PrintStationPrinter
    {
        return DB::transaction(function () use ($printer, $modelData) {
            $isEnabled          = Arr::get($modelData, 'is_enabled', $printer->is_enabled);
            $printNodePrinterId = $this->replacedPrinterId($printer, $modelData, $isEnabled);

            if ($isEnabled && $printNodePrinterId === null) {
                throw ValidationException::withMessages(['is_enabled' => $printer->station->user_id === null
                    ? __('Choose which PrintNode printer it replaces first')
                    : __('PrintNode does not have this printer on this computer, so it cannot be switched yet')]);
            }

            if ($printNodePrinterId !== null) {
                $this->takeOver($printer, $printNodePrinterId);
            }

            if ($printNodePrinterId !== $printer->printnode_printer_id || $isEnabled !== $printer->is_enabled) {
                LinkPrintStationPrinter::run($printer, $printNodePrinterId, $isEnabled);
            }

            $printer->update(Arr::only($modelData, ['paper', 'shrink_to_fit', 'test_worked']));

            return $printer;
        });
    }

    /**
     * Somebody's own computer can only take the place of the printers PrintNode has on that same computer, so nobody
     * can move a printer of the warehouse to their desk.
     *
     * @param  array{is_enabled?: bool, printnode_printer_id?: int}  $modelData
     */
    private function replacedPrinterId(PrintStationPrinter $printer, array $modelData, bool $isEnabled): ?int
    {
        if ($printer->station->user_id === null) {
            return Arr::get($modelData, 'printnode_printer_id', $printer->printnode_printer_id);
        }

        return $isEnabled && $printer->printnode_printer_id === null
            ? ListPrintNodePrinters::make()->sameAs($printer)
            : $printer->printnode_printer_id;
    }

    private function takeOver(PrintStationPrinter $printer, int $printNodePrinterId): void
    {
        $holder = PrintStationPrinter::where('printnode_printer_id', $printNodePrinterId)->whereKeyNot($printer->id)->with('station')->first();
        if ($holder === null) {
            return;
        }

        if ($holder->print_station_id !== $printer->print_station_id || $holder->is_connected) {
            throw ValidationException::withMessages(['printnode_printer_id' => __(':printer on :station already replaces this one', [
                'printer' => $holder->name,
                'station' => $holder->station->name,
            ])]);
        }

        $holder->update(['printnode_printer_id' => null, 'is_enabled' => false]);
    }

    public function rules(ActionRequest $request): array
    {
        $papers = array_map('strval', array_keys($request->route('printStationPrinter')->papers));

        return [
            'is_enabled'           => ['sometimes', 'boolean'],
            'printnode_printer_id' => ['sometimes', 'integer', 'min:1'],
            'paper'                => ['sometimes', 'nullable', 'string', Rule::in($papers)],
            'shrink_to_fit'        => ['sometimes', 'boolean'],
            'test_worked'          => ['sometimes', 'boolean'],
        ];
    }

    public function asController(PrintStationPrinter $printStationPrinter, ActionRequest $request): JsonResponse
    {
        $modelData = $request->validated();
        foreach (['is_enabled', 'shrink_to_fit', 'test_worked'] as $flag) {
            if (array_key_exists($flag, $modelData)) {
                $modelData[$flag] = (bool) $modelData[$flag];
            }
        }
        if (array_key_exists('printnode_printer_id', $modelData)) {
            $modelData['printnode_printer_id'] = (int) $modelData['printnode_printer_id'];
        }

        return response()->json(['id' => $this->handle($printStationPrinter, $modelData)->id]);
    }
}
