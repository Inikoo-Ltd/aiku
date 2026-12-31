<?php

/*
 * Author Louis Perez
 * Created on 31-12-2026-13h-10m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Dispatching\PrintStation\UI;

use App\Actions\Chat\Staff\SetStaffNickname;
use App\Actions\Dispatching\PrintStation\GetPrintStationsOverview;
use App\Actions\Dispatching\PrintStation\TintaInstallers;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithDispatchingEquipmentAuthorisation;
use App\Actions\UI\Dispatch\ShowDispatchHub;
use App\Enums\UI\Dispatch\PrintStationsTabsEnum;
use App\Models\Dispatching\PrintStation;
use App\Models\Dispatching\PrintStationJob;
use App\Models\Dispatching\PrintStationPrinter;
use App\Models\Inventory\Warehouse;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class IndexPrintStations extends OrgAction
{
    use WithDispatchingEquipmentAuthorisation;

    private const int PRINTS_PER_PAGE = 50;

    private const array PERIODS = ['today', 'yesterday', 'week'];

    /**
     * @param  array{station?: int|null, printer?: int|null, period?: string, problems?: bool}  $filters
     * @return array<string, mixed>
     */
    public function prints(Warehouse $warehouse, User $viewer, array $filters): array
    {
        $stations = PrintStation::where('warehouse_id', $warehouse->id)->with('printers')->orderBy('name')->get();
        $period   = in_array($filters['period'] ?? null, self::PERIODS, true) ? $filters['period'] : 'today';
        $timezone = $viewer->timezone_name;
        $today    = now()->setTimezone($timezone)->startOfDay();

        [$from, $to] = match ($period) {
            'yesterday' => [$today->copy()->subDay(), $today],
            'week'      => [$today->copy()->subDays(6), null],
            default     => [$today, null],
        };

        $printers   = $stations->flatMap(fn (PrintStation $station) => $station->printers);
        $nicknames  = SetStaffNickname::of($viewer);

        $jobs = PrintStationJob::whereIn('print_station_printer_id', $printers->pluck('id'))
            ->when($filters['station'] ?? null, fn ($query, $stationId) => $query->whereIn('print_station_printer_id', $printers->where('print_station_id', $stationId)->pluck('id')))
            ->when($filters['printer'] ?? null, fn ($query, $printerId) => $query->where('print_station_printer_id', $printerId))
            ->where('created_at', '>=', $from->copy()->utc())
            ->when($to, fn ($query) => $query->where('created_at', '<', $to->copy()->utc()))
            ->when($filters['problems'] ?? false, fn ($query) => $query->problems())
            ->select(['id', 'print_station_printer_id', 'user_id', 'kind', 'state', 'error', 'printnode_failed', 'claimed_at', 'finished_at', 'created_at'])
            ->with(['printer.station', 'user'])
            ->orderByDesc('id')
            ->simplePaginate(self::PRINTS_PER_PAGE, pageName: 'page')
            ->withQueryString();

        return [
            'rows'     => collect($jobs->items())->map(fn (PrintStationJob $job) => [
                'id'       => $job->id,
                'time'     => $job->created_at->copy()->setTimezone($timezone)->format($period === 'week' ? 'Y-m-d H:i:s' : 'H:i:s'),
                'printer'  => $job->printer->name,
                'computer' => $job->printer->station->name,
                'what'     => $job->kind?->label() ?? __('Print'),
                'outcome'  => Arr::only($job->outcome(), ['tone', 'text']),
                'asked_by' => $job->user === null ? '' : ($nicknames[$job->user_id] ?? $job->user->chatName()),
            ])->all(),
            'previous' => $jobs->previousPageUrl(),
            'next'     => $jobs->nextPageUrl(),
            'filters'  => [
                'station'  => $filters['station'] ?? null,
                'printer'  => $filters['printer'] ?? null,
                'period'   => $period,
                'problems' => $filters['problems'] ?? false,
            ],
            'stations' => $stations->map(fn (PrintStation $station) => ['id' => $station->id, 'name' => $station->name])->all(),
            'printers' => $printers
                ->filter(fn (PrintStationPrinter $printer) => $printer->is_enabled || !PrintStationPrinter::isVirtual($printer->name))
                ->map(fn (PrintStationPrinter $printer) => [
                    'id'         => $printer->id,
                    'station_id' => $printer->print_station_id,
                    'name'       => $printer->name.', '.$stations->firstWhere('id', $printer->print_station_id)->name,
                ])->values()->all(),
        ];
    }

    public function asController(Organisation $organisation, Warehouse $warehouse, ActionRequest $request): Response
    {
        $this->initialisationFromWarehouse($warehouse, $request)->withTab(PrintStationsTabsEnum::values());

        $navigation = PrintStationsTabsEnum::navigation();
        $navigation[PrintStationsTabsEnum::COMPUTERS->value]['number'] = PrintStation::where('warehouse_id', $warehouse->id)->count();

        $computers = fn () => GetPrintStationsOverview::run($warehouse);
        $prints    = fn () => $this->prints($warehouse, $request->user(), [
            'station'  => $request->integer('station') ?: null,
            'printer'  => $request->integer('printer') ?: null,
            'period'   => (string) $request->query('period'),
            'problems' => $request->boolean('problems'),
        ]);

        return Inertia::render('Org/Dispatching/PrintStations', [
            'breadcrumbs'  => $this->getBreadcrumbs($request->route()->originalParameters()),
            'title'        => __('Print stations'),
            'pageHead'     => [
                'title' => __('Print stations'),
                'icon'  => ['fal', 'fa-print'],
            ],
            'tabs'         => [
                'current'    => $this->tab,
                'navigation' => $navigation,
            ],
            'canEdit'      => $this->canEdit,
            'storeRoute'   => ['name' => 'grp.models.warehouse.print_stations.store', 'parameters' => ['warehouse' => $warehouse->id]],
            'downloads'    => TintaInstallers::downloads(),
            'computers'    => $this->tab === PrintStationsTabsEnum::COMPUTERS->value ? $computers : Inertia::optional($computers),
            'prints'       => $this->tab === PrintStationsTabsEnum::PRINTS->value ? $prints : Inertia::optional($prints),
        ]);
    }

    public function getBreadcrumbs(array $routeParameters): array
    {
        return array_merge(
            ShowDispatchHub::make()->getBreadcrumbs($routeParameters),
            [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'route' => [
                            'name'       => 'grp.org.warehouses.show.dispatching.print_stations.index',
                            'parameters' => [$routeParameters['organisation'], $routeParameters['warehouse']],
                        ],
                        'label' => __('Print stations'),
                        'icon'  => 'fal fa-bars'
                    ],
                ],
            ]
        );
    }
}
