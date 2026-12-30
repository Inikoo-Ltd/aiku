<?php

/*
 * Author: Raul Perusquia
 * Created: Wed, 30 Dec 2026 13:20:00 Malaysia Time
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\PrintStation;

use App\Models\Dispatching\PrintStation;
use App\Models\Dispatching\PrintStationJob;
use App\Models\Dispatching\PrintStationPrinter;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Lorisleiva\Actions\Concerns\AsAction;

class ListPrintStations
{
    use AsAction;

    public string $commandSignature = 'print-station:list';

    public string $commandDescription = 'Show the print stations, their printers and what became of the prints of the last 24 hours';

    /**
     * @return Collection<int, PrintStation>
     */
    public function handle(): Collection
    {
        return PrintStation::with('printers')->orderBy('name')->get();
    }

    public function asCommand(Command $command): int
    {
        $stations = $this->handle();

        $jobs = PrintStationJob::where('created_at', '>=', now()->subDay())
            ->selectRaw('print_station_printer_id, state, count(*) as number')
            ->groupBy('print_station_printer_id', 'state')
            ->get()
            ->groupBy('print_station_printer_id');

        $command->table(
            ['Station', 'Computer', 'Online', 'Last seen', 'Printer id', 'Printer', 'Connected', 'PrintNode printer', 'On', 'Prints in 24 h'],
            $stations->flatMap(fn (PrintStation $station) => ($station->printers->isEmpty() ? collect([null]) : $station->printers)->map(fn (?PrintStationPrinter $printer) => [
                $station->name,
                $station->computer_name ?? ($station->token_hash === null ? 'not paired' : ''),
                $station->isOnline() ? 'yes' : 'no',
                $station->last_seen_at?->diffForHumans() ?? 'never',
                $printer?->id,
                $printer?->name,
                $printer === null ? '' : ($printer->is_connected ? 'yes' : 'no'),
                $printer?->printnode_printer_id,
                $printer === null ? '' : ($printer->is_enabled ? 'yes' : 'no'),
                $printer === null ? '' : collect($jobs->get($printer->id))->map(fn (PrintStationJob $count) => $count->state->value.' '.$count->getAttribute('number'))->implode(', '),
            ]))->all()
        );

        return 0;
    }
}
