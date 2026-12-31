<?php

/*
 * Author Louis Perez
 * Created on 31-12-2026-15h-40m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Dispatching\PrintStation;

use App\Http\Middleware\AuthenticatePrintStation;
use App\Models\Dispatching\PrintStation;
use App\Models\Dispatching\PrintStationJob;
use App\Models\Dispatching\PrintStationPrinter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * What Tinta shows on the computer: its name in Aiku, how each printer prints, and its latest prints. The PDF is never
 * part of it.
 */
class ShowPrintStation
{
    use AsAction;

    private const int MOST_PRINTS = 500;

    private const int MOST_DAYS = 30;

    /**
     * @return array{name: string, printers: list<array<string, mixed>>, prints: list<array<string, mixed>>}
     */
    public function handle(PrintStation $station, int $days): array
    {
        $printers = $station->printers()->orderBy('name')->get();

        return [
            'name'     => $station->name,
            'printers' => $printers
                ->filter(fn (PrintStationPrinter $printer) => $printer->is_connected && ($printer->is_enabled || !PrintStationPrinter::isVirtual($printer->name)))
                ->map(fn (PrintStationPrinter $printer) => [
                    'id'      => $printer->id,
                    'name'    => $printer->name,
                    'paper'   => $printer->paper,
                    'through' => match (true) {
                        $printer->is_enabled                     => 'station',
                        $printer->printnode_printer_id !== null => 'printnode',
                        default                                  => null,
                    },
                ])
                ->values()
                ->all(),
            'prints'   => $this->prints($printers->keyBy('id'), $days),
        ];
    }

    /**
     * @param  Collection<int, PrintStationPrinter>  $printers
     * @return list<array<string, mixed>>
     */
    private function prints(Collection $printers, int $days): array
    {
        return PrintStationJob::whereIn('print_station_printer_id', $printers->keys())
            ->where('created_at', '>=', now()->subDays($days))
            ->select(['id', 'print_station_printer_id', 'user_id', 'kind', 'title', 'state', 'options', 'error', 'printnode_failed', 'claimed_at', 'finished_at', 'created_at'])
            ->with('user')
            ->latest('id')
            ->limit(self::MOST_PRINTS)
            ->get()
            ->map(fn (PrintStationJob $job) => [
                'id'               => $job->id,
                'kind'             => $job->kind?->value,
                'title'            => $job->title,
                'printer'          => $printers[$job->print_station_printer_id]->name,
                'paper'            => Arr::get($job->options, 'paper') ?? $printers[$job->print_station_printer_id]->paper,
                'asked_by'         => $job->user?->chatName(),
                'asked_at'         => $job->created_at->toIso8601ZuluString(),
                'taken_at'         => $job->claimed_at?->toIso8601ZuluString(),
                'finished_at'      => $job->finished_at?->toIso8601ZuluString(),
                'state'            => $job->state->value,
                'printnode_failed' => $job->printnode_failed,
                'has_no_answer'    => $job->hasNoAnswer(),
                'is_cancelled'     => $job->isCancelled(),
                'problem'          => $this->problem($job),
            ])
            ->all();
    }

    /**
     * The short code Tinta gave for not printing. Anything else in the error column is for engineers and stays here.
     */
    private function problem(PrintStationJob $job): ?string
    {
        $problem = trim(Str::before((string) $job->error, 'PrintNode:'));

        return preg_match('/^[a-z_]{1,40}$/', $problem) === 1 ? $problem : null;
    }

    public function asController(Request $request): JsonResponse
    {
        $validated = $request->validate(['days' => ['sometimes', 'integer', 'between:1,'.self::MOST_DAYS]]);

        return response()->json($this->handle(
            $request->attributes->get(AuthenticatePrintStation::REQUEST_ATTRIBUTE),
            (int) ($validated['days'] ?? 2)
        ));
    }
}
