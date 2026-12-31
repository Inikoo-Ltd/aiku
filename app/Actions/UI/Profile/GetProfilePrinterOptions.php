<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 19 Dec 2026 08:40:00 Central Standard Time, Mexico City, Mexico
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\UI\Profile;

use App\Actions\Chat\Staff\SetStaffNickname;
use App\Actions\Dispatching\Printer\ListPrintNodePrinters;
use App\Models\Dispatching\PrintStation;
use App\Models\Dispatching\PrintStationPrinter;
use App\Models\SysAdmin\User;
use Illuminate\Support\Facades\Log;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The printers a person may print on, for the printer fields of the personal settings and of the packing benches.
 * Asked for by the page once it is open, because PrintNode answers in about 350 ms and the page used to wait for it.
 */
class GetProfilePrinterOptions
{
    use AsAction;

    private const int MINE = 0;

    private const int SHARED = 1;

    private const int OF_THE_WAREHOUSE = 2;

    private const int ONLY_IN_PRINTNODE = 3;

    /**
     * @return list<array{value: int, label: string, name: string, computer: string, group: string, through: 'station'|'printnode', is_online: bool, is_virtual: bool}>
     */
    public function handle(User $user): array
    {
        try {
            $known = ListPrintNodePrinters::run();
        } catch (\Throwable $e) {
            Log::error('Failed to fetch printers: '.$e->getMessage());

            abort(503, __('The printers could not be loaded, open the list to try again'));
        }

        $areAvailable = PrintStation::areAvailable();

        $switched  = !$areAvailable ? collect() : PrintStationPrinter::whereIn('printnode_printer_id', array_column($known, 'id'))->with('station.user')->get()->keyBy('printnode_printer_id');
        $computers = !$areAvailable ? collect() : PrintStation::where('group_id', $user->group_id)
            ->whereIn('computer_name', array_column($known, 'computer'))
            ->with('user')
            ->orderByRaw('user_id nulls last')
            ->get()
            ->filter(fn (PrintStation $station) => $station->isPaired() && $station->isOpenTo($user))
            ->keyBy('computer_name');
        $nicknames = SetStaffNickname::of($user);

        return collect($known)
            ->map(function (array $printer) use ($switched, $computers, $user, $nicknames) {
                $stationPrinter = $switched->get($printer['id']);
                $station        = $stationPrinter?->station;
                $isOpen         = $station === null || $station->isOpenTo($user);

                if (!$isOpen && $stationPrinter->is_enabled) {
                    return null;
                }

                $computer = $isOpen && $station !== null ? $station : $computers->get($printer['computer']);

                [$order, $group] = $computer === null
                    ? [self::ONLY_IN_PRINTNODE, $printer['computer']]
                    : $this->group($computer, $user, $nicknames);

                return [
                    'order'      => $order,
                    'value'      => $printer['id'],
                    'label'      => $printer['name'].', '.$printer['computer'],
                    'name'       => $printer['name'],
                    'computer'   => $printer['computer'],
                    'group'      => $group,
                    'through'    => $stationPrinter?->is_enabled ? 'station' : 'printnode',
                    'is_online'  => ($stationPrinter?->is_enabled && $stationPrinter->is_connected && $station->isOnline()) || $printer['is_online'],
                    'is_virtual' => PrintStationPrinter::isVirtual($printer['name']),
                ];
            })
            ->filter()
            ->sortBy([['order', 'asc'], ['group', 'asc'], ['name', 'asc']])
            ->map(fn (array $option) => array_diff_key($option, ['order' => true]))
            ->values()
            ->all();
    }

    /**
     * @param  array<int, string>  $nicknames
     * @return array{0: int, 1: string}
     */
    private function group(PrintStation $station, User $user, array $nicknames): array
    {
        $computer = $station->computerLabel();

        return match (true) {
            $station->user_id === $user->id => [self::MINE, __('My computer, :computer', ['computer' => $computer])],
            $station->user_id !== null      => [self::SHARED, __('Shared by :person, :computer', ['person' => $nicknames[$station->user_id] ?? $station->user->chatName(), 'computer' => $computer])],
            default                         => [self::OF_THE_WAREHOUSE, $computer === $station->name ? $computer : $station->name.', '.$computer],
        };
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function asController(ActionRequest $request): array
    {
        return $this->handle($request->user());
    }
}
