<?php

/*
 * Author Louis Perez
 * Created on 31-12-2026-13h-10m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Dispatching\PrintStation;

use App\Actions\Dispatching\Printer\ListPrintNodePrinters;
use App\Enums\Dispatching\PrintStationJob\PrintStationJobKindEnum;
use App\Enums\Dispatching\PrintStationJob\PrintStationJobStateEnum;
use App\Models\Dispatching\PackingBench;
use App\Models\Dispatching\PrintStation;
use App\Models\Dispatching\PrintStationJob;
use App\Models\Dispatching\PrintStationPrinter;
use App\Models\Inventory\Warehouse;
use App\Models\SysAdmin\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The computers of a warehouse, or the ones a person added for themselves, each with its printers and how they do.
 */
class GetPrintStationsOverview
{
    use AsAction;

    private const int LOOK_BACK_PRINTS = 10;

    private const int TOO_MANY_FALL_BACKS = 3;

    private Collection $lastDay;

    private Collection $latest;

    private Collection $recent;

    private array $people = [];

    private Collection $benches;

    /**
     * @return array{stations: list<array<string, mixed>>, attention: list<array{printer_id: int, text: string}>, switched: int, total: int}
     */
    public function handle(Warehouse|User $owner): array
    {
        $stations = PrintStation::with('printers')
            ->where($owner instanceof Warehouse ? 'warehouse_id' : 'user_id', $owner->id)
            ->orderBy('name')
            ->get()
            ->sortBy(fn (PrintStation $station) => $station->isPaired() ? 0 : 1)
            ->values();

        $printers = $stations->flatMap(fn (PrintStation $station) => $this->shownPrinters($station));
        $this->countPrints($printers->pluck('id'));
        $this->countUsers($owner->group_id, $printers->pluck('printnode_printer_id')->filter());

        $rows    = $stations->map(fn (PrintStation $station) => $this->station($station));
        $visible = $rows->where('state', '!==', 'waiting')->flatMap(fn (array $station) => $station['printers']);

        return [
            'stations'  => $rows->all(),
            'attention' => $rows->flatMap(fn (array $station) => $this->attention($station))->values()->all(),
            'switched'  => $visible->where('through', 'station')->count(),
            'total'     => $visible->count(),
        ];
    }

    /**
     * @return Collection<int, PrintStationPrinter>
     */
    private function shownPrinters(PrintStation $station): Collection
    {
        return $station->printers
            ->filter(fn (PrintStationPrinter $printer) => $printer->is_enabled || ($printer->is_connected && !PrintStationPrinter::isVirtual($printer->name)))
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->each(fn (PrintStationPrinter $printer) => $printer->setRelation('station', $station))
            ->values();
    }

    private function countPrints(Collection $printerIds): void
    {
        $this->lastDay = PrintStationJob::whereIn('print_station_printer_id', $printerIds)
            ->where('created_at', '>=', now()->subDay())
            ->selectRaw('print_station_printer_id, state, printnode_failed, count(*) as number')
            ->groupBy('print_station_printer_id', 'state', 'printnode_failed')
            ->toBase()
            ->get()
            ->groupBy('print_station_printer_id');

        $this->latest = PrintStationJob::whereIn('print_station_printer_id', $printerIds)
            ->selectRaw('print_station_printer_id, max(created_at) as at')
            ->groupBy('print_station_printer_id')
            ->withCasts(['at' => 'datetime'])
            ->get()
            ->pluck('at', 'print_station_printer_id');

        $numbered = PrintStationJob::whereIn('print_station_jobs.print_station_printer_id', $printerIds)
            ->join('print_station_printers', 'print_station_printers.id', 'print_station_jobs.print_station_printer_id')
            ->whereRaw('print_station_jobs.created_at >= coalesce(print_station_printers.switched_at, print_station_jobs.created_at)')
            ->where(fn ($query) => $query->whereNull('print_station_jobs.kind')->orWhere('print_station_jobs.kind', '!=', PrintStationJobKindEnum::TEST_LABEL))
            ->selectRaw('print_station_jobs.id, print_station_jobs.print_station_printer_id, print_station_jobs.state, print_station_jobs.printnode_failed, print_station_jobs.error, print_station_jobs.claimed_at, print_station_jobs.finished_at, row_number() over (partition by print_station_jobs.print_station_printer_id order by print_station_jobs.id desc) as place');

        $this->recent = PrintStationJob::fromSub($numbered, 'print_station_jobs')
            ->where('place', '<=', self::LOOK_BACK_PRINTS)
            ->orderBy('place')
            ->get()
            ->groupBy('print_station_printer_id');
    }

    private function countUsers(int $groupId, Collection $printNodePrinterIds): void
    {
        $this->people = [];

        User::where('group_id', $groupId)
            ->where('status', true)
            ->whereRaw("coalesce(settings->>'preferred_printer_id', settings->>'preferred_leaflet_printer_id', settings->>'preferred_document_printer_id') is not null")
            ->get(['id', 'settings'])
            ->each(function (User $user) {
                $chosen = Arr::only($user->settings, ['preferred_printer_id', 'preferred_leaflet_printer_id', 'preferred_document_printer_id']);
                foreach (array_unique(array_filter($chosen)) as $printerId) {
                    $this->people[$printerId] = ($this->people[$printerId] ?? 0) + 1;
                }
            });

        $this->benches = PackingBench::where('group_id', $groupId)
            ->where('status', true)
            ->where(fn ($query) => $query->whereIn('label_printer_id', $printNodePrinterIds)->orWhereIn('leaflet_printer_id', $printNodePrinterIds))
            ->orderBy('code')
            ->get(['id', 'code', 'label_printer_id', 'leaflet_printer_id']);
    }

    /**
     * @return array<string, mixed>
     */
    private function station(PrintStation $station): array
    {
        $isOnline = $station->isPaired() && $station->isOnline();
        $platform = match ($station->platform) {
            'windows' => 'Windows',
            'macos'   => 'macOS',
            'linux'   => 'Linux',
            default   => null,
        };

        return [
            'id'           => $station->id,
            'name'         => $station->name,
            'computer'     => implode(', ', array_filter([$station->computer_name, $platform])),
            'computer_name' => $station->computerLabel(),
            'state'        => $station->isPaired() ? ($isOnline ? 'online' : 'offline') : 'waiting',
            'state_text'   => match (true) {
                !$station->isPaired() => $this->waitingText($station),
                $isOnline             => __('Online'),
                default               => __('Offline, last seen :time', ['time' => $station->last_seen_at?->diffForHumans() ?? __('never')]),
            },
            'offline_for'  => $station->isPaired() && !$isOnline ? $station->last_seen_at?->diffForHumans(syntax: CarbonInterface::DIFF_ABSOLUTE) : null,
            'is_shared'    => $station->is_shared,
            'can_be_shared' => $station->user_id !== null && $station->organisation_id !== null,
            'printers'     => $this->shownPrinters($station)->map(fn (PrintStationPrinter $printer) => $this->printer($printer, $isOnline))->all(),
        ];
    }

    private function waitingText(PrintStation $station): string
    {
        $minutes = (int) ceil(now()->diffInSeconds($station->pairing_code_expires_at, false) / 60);

        return $minutes > 0
            ? __('Waiting for its code to be typed in, :minutes min left', ['minutes' => $minutes])
            : __('Its code has run out before it was typed in');
    }

    /**
     * @return array<string, mixed>
     */
    private function printer(PrintStationPrinter $printer, bool $isOnline): array
    {
        $counts = collect($this->lastDay->get($printer->id));
        $sum    = fn (PrintStationJobStateEnum $state, bool $hasFailed = false) => (int) $counts->where('state', $state->value)->where('printnode_failed', $hasFailed)->sum('number');
        $isSetUp = $printer->printnode_printer_id !== null || ($printer->station->user_id !== null && ListPrintNodePrinters::make()->sameAs($printer) !== null);

        return [
            'id'                   => $printer->id,
            'name'                 => $printer->name,
            'station_name'         => $printer->station->name,
            'through'              => $printer->is_enabled ? 'station' : 'printnode',
            'is_set_up'            => $isSetUp,
            ...$this->health($printer, $isOnline, $isSetUp),
            'last_print'           => $this->latest->get($printer->id)?->diffForHumans() ?? __('Never'),
            'printnode_printer_id' => $printer->printnode_printer_id,
            'used_by'              => $this->usedBy($printer->printnode_printer_id),
            'papers'               => array_map('strval', array_keys($printer->papers)),
            'paper'                => $printer->paper,
            'shrink_to_fit'        => $printer->shrink_to_fit,
            'counts'               => [
                'sent'      => $sum(PrintStationJobStateEnum::DONE),
                'printnode' => $sum(PrintStationJobStateEnum::FELL_BACK),
                'no_answer' => $sum(PrintStationJobStateEnum::FAILED) + $sum(PrintStationJobStateEnum::FELL_BACK, true),
            ],
        ];
    }

    /**
     * @return array{tone: 'none'|'ok'|'warn'|'off', state_text: string, advice: string, problem: string|null}
     */
    private function health(PrintStationPrinter $printer, bool $isOnline, bool $isSetUp): array
    {
        $computer = ['computer' => $printer->station->computerLabel()];
        $answer   = fn (string $tone, string $text, string $advice, ?string $problem = null) => ['tone' => $tone, 'state_text' => $text, 'advice' => $advice, 'problem' => $problem];

        if (!$isSetUp) {
            return $answer('none', __('Not set up'), $printer->station->user_id === null
                ? __('Choose which PrintNode printer it replaces. Then you can switch it.')
                : __('PrintNode does not have this printer on this computer, so it cannot be switched yet.'));
        }

        if (!$printer->is_enabled) {
            return $answer('none', __('PrintNode prints it'), '');
        }

        if (!$isOnline) {
            return $answer('off', __('Unknown, the computer is offline'), __('Check that :computer is switched on. Until then every label goes through PrintNode.', $computer));
        }

        if (!$printer->is_connected) {
            return $answer(
                'off',
                __('Not on the computer any more'),
                __('Check that it is plugged into :computer and switched on. Until then every label goes through PrintNode.', $computer),
                __('the :printer is no longer on the computer', ['printer' => $printer->name])
            );
        }

        if ($printer->test_worked === false) {
            return $answer(
                'off',
                __('The test label did not come out'),
                __('Check its paper, its cable and that it is switched on, then print another test label.'),
                __('the test label of the :printer did not come out', ['printer' => $printer->name])
            );
        }

        $recent = collect($this->recent->get($printer->id));

        if ($recent->first()?->hasNoAnswer()) {
            return $answer(
                'off',
                __('No answer to the last label'),
                __('Check whether the label came out before you print it again.'),
                __('the :printer did not say whether the last label came out', ['printer' => $printer->name])
            );
        }

        $fallBacks = $recent->where('state', PrintStationJobStateEnum::FELL_BACK);

        if ($fallBacks->count() >= self::TOO_MANY_FALL_BACKS) {
            $isTooLate = $fallBacks->whereNull('claimed_at')->count() * 2 >= $fallBacks->count();

            return $answer(
                'warn',
                __(':number of the last :total went through PrintNode', ['number' => $fallBacks->count(), 'total' => $recent->count()]),
                $isTooLate
                    ? __('The station takes labels too late. Check the internet on :computer, or switch back to PrintNode.', $computer)
                    : __('The station could not print them. Check the printer on :computer, or switch back to PrintNode.', $computer),
                __('the :printer keeps going through PrintNode', ['printer' => $printer->name])
            );
        }

        if ($printer->test_worked === null && $recent->where('state', PrintStationJobStateEnum::DONE)->isEmpty()) {
            return $answer('none', __('Just switched, not tested yet'), __('Print a test label to check it.'));
        }

        return $answer('ok', __('Working'), __('Nothing to do.'));
    }

    /**
     * @param  array<string, mixed>  $station
     * @return list<array{printer_id: int, text: string}>
     */
    private function attention(array $station): array
    {
        $switched = collect($station['printers'])->where('through', 'station');

        if ($station['state'] === 'offline' && $switched->isNotEmpty()) {
            return [[
                'printer_id' => $switched->first()['id'],
                'text'       => $station['offline_for'] === null
                    ? __(':station: the computer is offline', ['station' => $station['name']])
                    : __(':station: the computer has been offline for :time', ['station' => $station['name'], 'time' => $station['offline_for']]),
            ]];
        }

        return $station['state'] === 'waiting' ? [] : $switched->whereNotNull('problem')
            ->map(fn (array $printer) => ['printer_id' => $printer['id'], 'text' => $station['name'].': '.$printer['problem']])
            ->values()
            ->all();
    }

    private function usedBy(?int $printNodePrinterId): string
    {
        $people  = $printNodePrinterId === null ? 0 : ($this->people[$printNodePrinterId] ?? 0);
        $benches = $printNodePrinterId === null ? collect() : $this->benches
            ->filter(fn (PackingBench $bench) => in_array($printNodePrinterId, [$bench->label_printer_id, $bench->leaflet_printer_id], true))
            ->pluck('code');

        $peopleText  = trans_choice('{1} :count person|[2,*] :count people', $people, ['count' => $people]);
        $benchesText = trans_choice('{1} Bench :codes|[2,*] Benches :codes', $benches->count(), ['codes' => $benches->implode(', ')]);

        return match (true) {
            $benches->isEmpty() && $people === 0 => __('Nobody uses it yet'),
            $benches->isEmpty()                  => $peopleText,
            $people === 0                        => $benchesText,
            default                              => __(':benches, and :people', ['benches' => $benchesText, 'people' => $peopleText]),
        };
    }
}
