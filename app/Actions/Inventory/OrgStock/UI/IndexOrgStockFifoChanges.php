<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Inventory\OrgStock\UI;

use App\Actions\OrgAction;
use App\Enums\Inventory\OrgStockMovement\OrgStockMovementReasonEnum;
use App\Enums\Inventory\OrgStockMovement\OrgStockMovementTypeEnum;
use App\InertiaTable\InertiaTable;
use App\Models\Inventory\OrgStock;
use App\Models\Inventory\OrgStockHistory;
use App\Models\Inventory\OrgStockMovement;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class IndexOrgStockFifoChanges extends OrgAction
{
    public const MINIMUM_CHANGE = 0.0001;

    public function changesQuery(OrgStock $orgStock): Builder
    {
        $withPrevious = DB::table('org_stock_histories')
            ->where('org_stock_id', $orgStock->id)
            ->whereNotNull('fifo_per_sku')
            ->selectRaw('date, fifo_per_sku, org_stock_fifo_value, quantity_in_locations')
            ->selectRaw('lag(fifo_per_sku) over (order by date) as previous_fifo_per_sku')
            ->selectRaw('lag(quantity_in_locations) over (order by date) as previous_quantity')
            ->selectRaw('lag(quantity_in_locations, 2) over (order by date) as quantity_two_days_before');

        return OrgStockHistory::query()
            ->fromSub($withPrevious, 'changes')
            ->where(function ($query) {
                $query->whereNull('previous_fifo_per_sku')
                    ->orWhereRaw('abs(fifo_per_sku - previous_fifo_per_sku) >= ?', [self::MINIMUM_CHANGE]);
            });
    }

    public function handle(OrgStock $orgStock, string $prefix): LengthAwarePaginator
    {
        InertiaTable::updateQueryBuilderParameters($prefix);

        $paginator = QueryBuilder::for($this->changesQuery($orgStock))
            ->defaultSort('-date')
            ->allowedSorts(['date', 'fifo_per_sku', 'quantity_in_locations', 'org_stock_fifo_value'])
            ->allowedFilters([])
            ->withPaginator($prefix, tableName: request()->route()->getName())
            ->withQueryString();

        $this->addReasons($paginator->getCollection(), $orgStock);

        return $paginator;
    }

    /**
     * @param  Collection<int, mixed>  $rows
     */
    public function addReasons(Collection $rows, OrgStock $orgStock): void
    {
        $reasonsByDate = $this->getReasonsByDate($orgStock, $rows->map(fn ($row) => substr((string)$row->date, 0, 10))->all());

        $rows->transform(function ($row) use ($reasonsByDate, $orgStock) {
            $row->date_key      = substr((string)$row->date, 0, 10);
            $row->currency_code = $orgStock->organisation->currency->code;
            $row->reasons       = $reasonsByDate[$row->date_key] ?? [];
            $stockDropped       = $row->quantity_in_locations < $row->previous_quantity || $row->previous_quantity < $row->quantity_two_days_before;
            if (empty($row->reasons) && $row->previous_fifo_per_sku === null) {
                $row->reasons = [['key' => 'first_value']];
            } elseif ($stockDropped && in_array($row->reasons, [[], [['key' => 'locations']]])) {
                $row->reasons = [['key' => 'older_purchase_ran_out']];
            } elseif (empty($row->reasons)) {
                $row->reasons = [['key' => 'no_movement']];
            }

            return $row;
        });
    }

    /**
     * @param  array{key: string, reference?: string|null}  $reason
     */
    public static function reasonLabel(array $reason): string
    {
        return match ($reason['key']) {
            'purchase'               => trim(__('Purchase').' '.($reason['reference'] ?? '')),
            'costing'                => __('Costing corrected'),
            'packing'                => __('Packing changed'),
            'locations'              => __('Stock moved between locations, layers re-costed'),
            'older_purchase_ran_out' => __('Stock from an older purchase ran out'),
            'first_value'            => __('First FIFO value'),
            default                  => __('No stock movement that day'),
        };
    }

    /**
     * @param  string[]  $dates
     * @return array<string, array<int, array{key: string, movement_id?: int, reference?: string|null}>>
     */
    private function getReasonsByDate(OrgStock $orgStock, array $dates): array
    {
        if (empty($dates)) {
            return [];
        }

        $movements = OrgStockMovement::query()
            ->where('org_stock_movements.org_stock_id', $orgStock->id)
            ->whereRaw('org_stock_movements.date::date in ('.implode(',', array_fill(0, count($dates), '?')).')', $dates)
            ->where(function ($query) {
                $query->whereIn('org_stock_movements.type', [OrgStockMovementTypeEnum::PURCHASE->value, OrgStockMovementTypeEnum::LOCATION_TRANSFER->value, OrgStockMovementTypeEnum::ASSOCIATE->value, OrgStockMovementTypeEnum::DISASSOCIATE->value])
                    ->orWhereIn('org_stock_movements.reason', [OrgStockMovementReasonEnum::REVALUATION->value, OrgStockMovementReasonEnum::UOM->value]);
            })
            ->leftJoin('stock_deliveries as sd', function ($join) {
                $join->on('sd.id', 'org_stock_movements.parent_id')
                    ->where('org_stock_movements.parent_type', 'StockDelivery');
            })
            ->selectRaw('org_stock_movements.id, org_stock_movements.date::date as day, org_stock_movements.type, org_stock_movements.reason, sd.reference')
            ->orderBy('org_stock_movements.date')
            ->get();

        $reasons = [];
        foreach ($movements as $movement) {
            $type   = $movement->type instanceof OrgStockMovementTypeEnum ? $movement->type->value : $movement->type;
            $reason = $movement->reason instanceof OrgStockMovementReasonEnum ? $movement->reason->value : $movement->reason;

            $entry = match (true) {
                $type == OrgStockMovementTypeEnum::PURCHASE->value             => ['key' => 'purchase', 'movement_id' => $movement->id, 'reference' => $movement->reference],
                $reason == OrgStockMovementReasonEnum::REVALUATION->value      => ['key' => 'costing'],
                $reason == OrgStockMovementReasonEnum::UOM->value              => ['key' => 'packing'],
                default                                                         => ['key' => 'locations'],
            };
            if (!in_array($entry, $reasons[$movement->day] ?? [])) {
                $reasons[$movement->day][] = $entry;
            }
        }

        foreach ($reasons as $day => $entries) {
            $explained = array_values(array_filter($entries, fn ($entry) => $entry['key'] != 'locations'));
            $reasons[$day] = $explained ?: $entries;
        }

        return $reasons;
    }

    /**
     * @return array<int, array{date: string, fifo_per_sku: float}>
     */
    public function getChart(OrgStock $orgStock): array
    {
        $history = DB::table('org_stock_histories')
            ->where('org_stock_id', $orgStock->id)
            ->whereNotNull('fifo_per_sku')
            ->orderBy('date')
            ->get(['date', 'fifo_per_sku']);

        $points   = [];
        $previous = null;
        $last     = $history->count() - 1;
        foreach ($history as $index => $row) {
            $isChange = $previous === null || abs($row->fifo_per_sku - $previous) >= self::MINIMUM_CHANGE;
            if ($isChange || $index === $last) {
                $points[] = ['date' => substr((string)$row->date, 0, 10), 'fifo_per_sku' => round((float)$row->fifo_per_sku, 4)];
            }
            if ($isChange) {
                $previous = $row->fifo_per_sku;
            }
        }

        return $points;
    }

    public function tableStructure(string $prefix): Closure
    {
        return function (InertiaTable $table) use ($prefix) {
            $table
                ->name($prefix)
                ->pageName($prefix.'Page')
                ->column(key: 'date', label: __('Date'), sortable: true)
                ->column(key: 'previous_fifo_per_sku', label: __('Previous'), align: 'right')
                ->column(key: 'fifo_per_sku', label: __('FIFO per SKO'), align: 'right', sortable: true)
                ->column(key: 'change_percentage', label: __('Difference'), align: 'right')
                ->column(key: 'quantity_in_locations', label: __('Stock'), align: 'right', sortable: true)
                ->column(key: 'org_stock_fifo_value', label: __('FIFO value'), align: 'right', sortable: true)
                ->column(key: 'reasons', label: __('Reason'));
        };
    }
}
