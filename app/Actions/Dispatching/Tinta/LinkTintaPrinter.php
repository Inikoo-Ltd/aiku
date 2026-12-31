<?php

/*
 * Author: Raul Perusquia
 * Created: Wed, 30 Dec 2026 13:20:00 Malaysia Time
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\Tinta;

use App\Actions\Traits\WithPrintNode;
use App\Models\Dispatching\TintaComputer;
use App\Models\Dispatching\TintaPrinter;
use Illuminate\Console\Command;
use Lorisleiva\Actions\Concerns\AsAction;
use Rawilk\Printing\Api\PrintNode\Resources\Printer;

class LinkTintaPrinter
{
    use AsAction;
    use WithPrintNode;

    public string $commandSignature = 'tinta:link {printer : id of the station printer, from tinta:list} {printnodePrinter? : id of the PrintNode printer it takes over from} {--off : send its prints through PrintNode again} {--force : do not ask}';

    public string $commandDescription = 'Switch a PrintNode printer over to a Tinta printer, or back with --off';

    /**
     * Switched on, every print Aiku sends to that PrintNode printer goes to the station printer
     * first. Switched off, the link is kept and PrintNode prints as before.
     */
    public function handle(TintaPrinter $printer, ?int $printNodePrinterId, bool $enabled): TintaPrinter
    {
        $isSwitchedNow = $enabled && !$printer->is_enabled;

        $printer->update(array_filter(['printnode_printer_id' => $printNodePrinterId])
            + ['is_enabled' => $enabled]
            + ($isSwitchedNow ? ['switched_at' => now(), 'test_worked' => null] : []));

        return $printer;
    }

    public function asCommand(Command $command): int
    {
        if (!TintaComputer::areAvailable()) {
            $command->error('Tinta is work in progress and only works on a local aiku');

            return 1;
        }

        $printer            = TintaPrinter::with('station')->findOrFail((int) $command->argument('printer'));
        $printNodePrinterId = $command->argument('printnodePrinter') === null ? null : (int) $command->argument('printnodePrinter');
        $enabled            = !$command->option('off');

        if ($enabled && $printNodePrinterId === null && $printer->printnode_printer_id === null) {
            $command->error('Say which PrintNode printer it takes over from');

            return 1;
        }

        if ($enabled && !$command->option('force')) {
            $this->ensureClientInitialized();
            $printNodePrinter = Printer::retrieve($printNodePrinterId ?? $printer->printnode_printer_id);
            $question         = "Prints for PrintNode printer [$printNodePrinter->id] $printNodePrinter->name ({$printNodePrinter->computer->name}) will come out of \"$printer->name\" on station \"{$printer->station->name}\". Continue?";
            if (!$command->confirm($question)) {
                return 1;
            }
        }

        $printer = $this->handle($printer, $printNodePrinterId, $enabled);
        $command->info("\"$printer->name\" on station \"{$printer->station->name}\" is ".($printer->is_enabled ? "on, in place of PrintNode printer $printer->printnode_printer_id" : 'off'));

        return 0;
    }
}
