<?php

/*
 * Author: Raul Perusquia
 * Created: Wed, 30 Dec 2026 13:20:00 Malaysia Time
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\Tinta;

use App\Models\Dispatching\TintaComputer;
use App\Models\SysAdmin\Group;
use Illuminate\Console\Command;
use Lorisleiva\Actions\Concerns\AsAction;

class IssueTintaPairingCode
{
    use AsAction;

    private const string CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    private const int CODE_LENGTH = 8;

    public string $commandSignature = 'tinta:code {name : Name of the computer, for example the bench it serves} {--force : do not ask before unpairing a station that is already paired}';

    public string $commandDescription = 'Add a computer to Tinta, or pair an existing one again, and show the code to type into it';

    /**
     * A station of no warehouse and no person, which anybody in the group may print on.
     *
     * @return array{0: TintaComputer, 1: string} the station and its pairing code
     */
    public function handle(Group $group, string $name): array
    {
        $station = $this->stationOfTheGroup($group, $name) ?? new TintaComputer(['group_id' => $group->id, 'name' => $name]);

        return [$station, $this->issueFor($station)];
    }

    /**
     * Gives the station a new pairing code, which is shown once and kept only as a hash. A station
     * that was already paired loses its token at once, so the old computer stops printing.
     */
    public function issueFor(TintaComputer $station): string
    {
        $code = '';
        for ($position = 0; $position < self::CODE_LENGTH; $position++) {
            $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
        }

        $station->fill([
            'pairing_code_hash'       => TintaComputer::hashSecret($code),
            'pairing_code_expires_at' => now()->addMinutes(TintaComputer::PAIRING_CODE_MINUTES),
            'token_hash'              => null,
            'paired_at'               => null,
            'last_seen_at'            => null,
        ])->save();

        return $code;
    }

    private function stationOfTheGroup(Group $group, string $name): ?TintaComputer
    {
        return TintaComputer::where('group_id', $group->id)->whereNull('warehouse_id')->whereNull('user_id')->where('name', $name)->first();
    }

    public function asCommand(Command $command): int
    {
        if (!TintaComputer::areAvailable()) {
            $command->error('Tinta is work in progress and only works on a local aiku');

            return 1;
        }

        $group = group();
        $name  = trim((string) $command->argument('name'));

        if ($this->stationOfTheGroup($group, $name)?->isPaired() && !$command->option('force') && !$command->confirm("Computer \"$name\" is paired. A new code unpairs it and it stops printing until the code is typed in. Continue?")) {
            return 1;
        }

        [$station, $code] = $this->handle($group, $name);

        $command->info("Computer \"$station->name\" (id $station->id)");
        $command->line("Pairing code: $code");
        $command->line('Type it into Tinta within '.TintaComputer::PAIRING_CODE_MINUTES.' minutes. It works once.');

        return 0;
    }
}
