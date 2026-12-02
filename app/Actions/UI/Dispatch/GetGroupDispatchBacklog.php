<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 02 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\UI\Dispatch;

use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\Inventory\Warehouse\WarehouseStateEnum;
use App\Http\Resources\Dispatching\DashboardDispatchHubDashboardResource;
use App\Models\Inventory\Warehouse;
use App\Models\SysAdmin\Group;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * The delivery notes of every open warehouse of the group, a table per channel (dropshipping first,
 * then wholesale with partners and marketplaces, as in the backlog of one warehouse) with a row per
 * warehouse. A warehouse is in a table when it has open notes there or had any in the last four
 * weeks. Days are counted in the first warehouse's timezone, so every warehouse has the same days.
 * A group forecast adds the warehouse forecasts up, so each keeps its own record day and closures,
 * and there is none when a warehouse has none. Its band adds theirs up too, as if all missed the
 * same way, so it is wider than each one's 80%. As in one warehouse, the forecast of all channels is
 * made on its own and is not the sum of the channels.
 */
class GetGroupDispatchBacklog
{
    use AsObject;

    private const int RECENT_DAYS = 28;

    /**
     * @return array<string, array{forecast: array<string, list<array{date: string, backlog: int, low: int, high: int, created: int, dispatched: int}>>, interval: string, timezone: string, options: array<string, string>, channels: list<array{value: string, label: string}>, daily: list<array{date: string, channels: array<string, array{backlog: int, created: int, dispatched: int, cancelled: int}>}>}> "all" and each channel => its history, with the warehouses in place of the channels
     */
    public function handle(Group $group, string $interval): array
    {
        $warehouses = $this->warehouses($group);
        $timezone   = $this->timezone($warehouses);
        $histories  = $warehouses->mapWithKeys(fn (Warehouse $warehouse) => [$warehouse->slug => GetDispatchBacklogHistory::run($warehouse, $interval, $timezone)]);
        $channels   = $histories->flatMap(fn (array $history) => array_column($history['channels'], 'value'))->unique();

        return collect(['all'])->merge($channels)
            ->mapWithKeys(fn (string $channel) => [$channel => $this->channelHistory($warehouses, $histories, $channel, $timezone)])
            ->all();
    }

    private function channelHistory(Collection $warehouses, SupportCollection $histories, string $channel, string $timezone): array
    {
        $warehouses = $warehouses->filter(fn (Warehouse $warehouse) => $channel === 'all' || in_array($channel, array_column($histories[$warehouse->slug]['channels'], 'value')));

        $daily    = [];
        $forecast = [];
        foreach ($warehouses as $warehouse) {
            $history = $histories[$warehouse->slug];
            foreach ($history['daily'] as $index => $day) {
                $days                  = $channel === 'all' ? $day['channels'] : [$day['channels'][$channel]];
                $daily[$index]['date'] = $day['date'];
                foreach (['backlog', 'created', 'dispatched', 'cancelled'] as $figure) {
                    $daily[$index]['channels'][$warehouse->slug][$figure] = array_sum(array_column($days, $figure));
                }
            }
            if ($history['forecast'][$channel] ?? []) {
                $forecast[$warehouse->slug] = $history['forecast'][$channel];
            }
        }

        if ($forecast && count($forecast) === $warehouses->count()) {
            $forecasts = $forecast;
            foreach (reset($forecasts) as $index => $day) {
                $forecast['all'][$index]['date'] = $day['date'];
                foreach (['backlog', 'low', 'high', 'created', 'dispatched'] as $figure) {
                    $forecast['all'][$index][$figure] = array_sum(array_map(fn (array $days) => $days[$index][$figure], $forecasts));
                }
            }
        }

        return [
            'forecast' => $forecast,
            'interval' => $histories->first()['interval'],
            'timezone' => $timezone,
            'options'  => GetDispatchBacklogHistory::intervalOptions(),
            'channels' => $warehouses->map(fn (Warehouse $warehouse) => ['value' => $warehouse->slug, 'label' => $this->label($warehouse)])->values()->all(),
            'daily'    => $daily,
        ];
    }

    /**
     * @return list<array{channel: string, label: string, stages: array<string, mixed>}> a table per channel, its stages being what DispatchDashboard.vue shows, without links
     */
    public function stages(Group $group): array
    {
        $warehouses = $this->warehouses($group);
        $today      = now($this->timezone($warehouses))->startOfDay()->utc();
        $closed     = [DeliveryNoteStateEnum::DISPATCHED->value, DeliveryNoteStateEnum::CANCELLED->value];

        return DB::table('delivery_notes')
            ->join('shops', 'delivery_notes.shop_id', '=', 'shops.id')
            ->whereIn('delivery_notes.warehouse_id', $warehouses->pluck('id'))
            ->whereNull('delivery_notes.deleted_at')
            ->where(
                fn ($query) => $query->whereNotIn('delivery_notes.state', $closed)
                    ->orWhere('delivery_notes.created_at', '>=', $today->copy()->subDays(self::RECENT_DAYS))
                    ->orWhere('delivery_notes.dispatched_at', '>=', $today)
            )
            ->selectRaw(GetDispatchBacklogHistory::channelSql().' as channel, delivery_notes.warehouse_id, delivery_notes.state, count(*) as total')
            ->selectRaw('count(*) filter (where delivery_notes.created_at >= ?) as created_today', [$today])
            ->selectRaw('count(*) filter (where delivery_notes.dispatched_at >= ?) as dispatched_today', [$today])
            ->groupBy('channel', 'delivery_notes.warehouse_id', 'delivery_notes.state')
            ->get()
            ->groupBy('channel')
            ->sortKeysUsing(fn (string $a, string $b) => [$a !== ShopTypeEnum::DROPSHIPPING->value, $a] <=> [$b !== ShopTypeEnum::DROPSHIPPING->value, $b])
            ->map(fn (SupportCollection $rows, string $channel) => [
                'channel' => $channel,
                'label'   => GetDispatchBacklogHistory::channelLabel($channel),
                'stages'  => $this->channelStages($warehouses->whereIn('id', $rows->pluck('warehouse_id')), $rows->groupBy('warehouse_id')),
            ])
            ->values()
            ->all();
    }

    private function channelStages(Collection $warehouses, SupportCollection $counts): array
    {
        $noWaitingItems = ['count' => 0, 'route' => null];
        $createdToday   = [];
        $rows           = [];
        foreach ($warehouses as $warehouse) {
            $states = $counts[$warehouse->id]->keyBy('state');
            $count  = fn (DeliveryNoteStateEnum $state): int => (int) ($states->get($state->value)?->total ?? 0);

            $createdToday[$warehouse->slug] = (int) $states->sum('created_today');

            $rows[] = [
                'slug'                        => $warehouse->slug,
                'label'                       => $this->label($warehouse),
                'waiting_items_still_picking' => $noWaitingItems,
                'waiting_items'               => $noWaitingItems,
                'todo'                        => $count(DeliveryNoteStateEnum::UNASSIGNED),
                'queued'                      => $count(DeliveryNoteStateEnum::QUEUED),
                'handling'                    => $count(DeliveryNoteStateEnum::HANDLING),
                'handling_blocked'            => $count(DeliveryNoteStateEnum::HANDLING_BLOCKED),
                'picked'                      => $count(DeliveryNoteStateEnum::PICKED),
                'packing'                     => $count(DeliveryNoteStateEnum::PACKING),
                'packed'                      => $count(DeliveryNoteStateEnum::PACKED),
                'finalised'                   => $count(DeliveryNoteStateEnum::FINALISED),
                'dispatched_today'            => (int) ($states->get(DeliveryNoteStateEnum::DISPATCHED->value)?->dispatched_today ?? 0),
                'total'                       => (int) $states->except([DeliveryNoteStateEnum::DISPATCHED->value, DeliveryNoteStateEnum::CANCELLED->value])->sum('total'),
            ];
        }

        $stages              = DashboardDispatchHubDashboardResource::make($rows)->resolve();
        $stages['dimension'] = ['key' => 'warehouse', 'label' => __('Warehouse')] + $stages['dimension'];
        unset($stages['grand_total']['route_target']);

        array_unshift($stages['metrics'], [
            'key'           => 'created_today',
            'label'         => __('New'),
            'sublabel'      => __('today'),
            'type'          => 'stat',
            'icon'          => ['fal', 'fa-inbox-in'],
            'tooltip'       => __('New today'),
            'outside_total' => true,
        ]);
        foreach ($createdToday as $slug => $total) {
            $stages['data'][$slug]['created_today'] = ['value' => $total];
        }
        $stages['totals']['created_today'] = ['value' => array_sum($createdToday)];
        if ($queued = array_sum(array_column($rows, 'queued'))) {
            $stages['totals']['handling']['queued_prefix'] = ['value' => $queued];
        }

        return $stages;
    }

    /**
     * @return Collection<int, Warehouse>
     */
    private function warehouses(Group $group): Collection
    {
        return $group->warehouses()
            ->whereIn('state', [WarehouseStateEnum::OPEN, WarehouseStateEnum::CLOSING_DOWN])
            ->with('organisation.timezone')
            ->orderBy('id')
            ->get();
    }

    private function timezone(Collection $warehouses): string
    {
        return $warehouses->first()?->organisation->timezone?->name ?? 'UTC';
    }

    private function label(Warehouse $warehouse): string
    {
        return $warehouse->organisation->code.' '.$warehouse->code;
    }
}
