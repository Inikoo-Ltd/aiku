<?php

/*
 * Author: Raul Perusquia
 * Created: Wed, 30 Dec 2026 13:20:00 Malaysia Time
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\Tinta;

use App\Models\Dispatching\TintaComputer;
use App\Models\Dispatching\TintaJob;
use App\Models\Dispatching\TintaPrinter;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Lorisleiva\Actions\Concerns\AsAction;

class ListTintaComputers
{
    use AsAction;

    public string $commandSignature = 'tinta:list';

    public string $commandDescription = 'Show the computers with Tinta, their printers and what became of the prints of the last 24 hours';

    /**
     * @return Collection<int, TintaComputer>
     */
    public function handle(): Collection
    {
        return TintaComputer::with('printers')->orderBy('name')->get();
    }

    public function asCommand(Command $command): int
    {
        $stations = $this->handle();

        $jobs = TintaJob::where('created_at', '>=', now()->subDay())
            ->selectRaw('print_station_printer_id, state, count(*) as number')
            ->groupBy('print_station_printer_id', 'state')
            ->get()
            ->groupBy('print_station_printer_id');

        $command->table(
            ['Station', 'Computer', 'Online', 'Last seen', 'Printer id', 'Printer', 'Connected', 'PrintNode printer', 'On', 'Prints in 24 h'],
            $stations->flatMap(fn (TintaComputer $station) => ($station->printers->isEmpty() ? collect([null]) : $station->printers)->map(fn (?TintaPrinter $printer) => [
                $station->name,
                $station->computer_name ?? ($station->token_hash === null ? 'not paired' : ''),
                $station->isOnline() ? 'yes' : 'no',
                $station->last_seen_at?->diffForHumans() ?? 'never',
                $printer?->id,
                $printer?->name,
                $printer === null ? '' : ($printer->is_connected ? 'yes' : 'no'),
                $printer?->printnode_printer_id,
                $printer === null ? '' : ($printer->is_enabled ? 'yes' : 'no'),
                $printer === null ? '' : collect($jobs->get($printer->id))->map(fn (TintaJob $count) => $count->state->value.' '.$count->getAttribute('number'))->implode(', '),
            ]))->all()
        );

        return 0;
    }
}
