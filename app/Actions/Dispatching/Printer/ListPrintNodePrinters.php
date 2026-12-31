<?php

/*
 * Author Louis Perez
 * Created on 31-12-2026-13h-10m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Dispatching\Printer;

use App\Actions\Dispatching\Printer\Json\GetPrintNodePrinters;
use App\Models\Dispatching\PrintStationPrinter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

/**
 * The printers PrintNode has for the group, remembered for a minute because PrintNode answers in about 350 ms.
 */
class ListPrintNodePrinters
{
    use AsAction;

    /**
     * @return list<array{id: int, name: string, computer: string, is_online: bool}>
     */
    public function handle(): array
    {
        return Cache::remember(self::cacheKey(), now()->addMinute(), fn () => GetPrintNodePrinters::make()->action([])->map(fn ($printer) => [
            'id'        => (int) $printer->id,
            'name'      => (string) $printer->name,
            'computer'  => (string) ($printer->computer?->name ?? ''),
            'is_online' => $printer->state === 'online',
        ])->values()->all());
    }

    public static function cacheKey(): string
    {
        return 'printnode_printers:'.group()->id;
    }

    /**
     * @return list<array{id: int, name: string, computer: string, is_online: bool}>|null null when PrintNode does not answer
     */
    public function orNull(): ?array
    {
        try {
            return $this->handle();
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }

    /**
     * The names of the chosen printers, kept next to their ids so a page can show them without asking PrintNode.
     *
     * @param  array<string, mixed>  $modelData
     * @return array<string, mixed>
     */
    public function withNames(array $modelData): array
    {
        foreach (['label_printer', 'leaflet_printer'] as $field) {
            if (!array_key_exists($field.'_id', $modelData)) {
                continue;
            }

            $printerId = $modelData[$field.'_id'];
            $known     = $printerId === null ? null : collect($this->orNull() ?? [])->firstWhere('id', (int) $printerId);

            if ($printerId !== null && $known === null) {
                throw ValidationException::withMessages([$field.'_id' => __('PrintNode does not answer or no longer has this printer. Try again in a minute.')]);
            }

            $modelData[$field.'_name'] = $known === null ? null : $known['name'].', '.$known['computer'];
        }

        return $modelData;
    }

    /**
     * The printer PrintNode knows by the same name on the same computer.
     */
    public function sameAs(PrintStationPrinter $printer): ?int
    {
        $computer = Str::lower((string) $printer->station->computer_name);
        if ($computer === '') {
            return null;
        }

        return collect($this->orNull() ?? [])->first(fn (array $known) => Str::lower($known['computer']) === $computer
            && Str::lower($known['name']) === Str::lower($printer->name))['id'] ?? null;
    }
}
