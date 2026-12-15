<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 14 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Fulfilment\FulfilmentWorkSession\UI;

use App\Enums\Fulfilment\FulfilmentWorkSession\FulfilmentWorkSessionActivityEnum;
use App\InertiaTable\InertiaTable;
use App\Models\Fulfilment\Fulfilment;
use App\Models\Fulfilment\FulfilmentWorkSession;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Lorisleiva\Actions\Concerns\AsObject;
use Spatie\QueryBuilder\AllowedFilter;

class IndexFulfilmentWorkSessions
{
    use AsObject;

    /**
     * @return array<string, array{label: string, elements: array<string, array{0: string, 1: int}>, engine: Closure}>
     */
    protected function getElementGroups(Fulfilment $fulfilment): array
    {
        $counts = FulfilmentWorkSession::where('fulfilment_id', $fulfilment->id)
            ->groupBy('activity')
            ->selectRaw('activity, count(*) as number')
            ->pluck('number', 'activity');

        return [
            'activity' => [
                'label'    => __('Activity'),
                'elements' => collect(FulfilmentWorkSessionActivityEnum::labels())
                    ->map(fn (string $label, string $activity) => [$label, (int) ($counts[$activity] ?? 0)])
                    ->all(),
                'engine'   => fn ($query, $elements) => $query->whereIn('fulfilment_work_sessions.activity', $elements),
            ],
        ];
    }

    public function handle(Fulfilment $fulfilment, ?string $prefix = null): LengthAwarePaginator
    {
        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(function ($query) use ($value) {
                $query->whereAnyWordStartWith('employees.contact_name', $value)
                    ->orWhereAnyWordStartWith('customers.name', $value);
            });
        });

        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        $queryBuilder = QueryBuilder::for(FulfilmentWorkSession::class)
            ->join('employees', 'employees.id', '=', 'fulfilment_work_sessions.employee_id')
            ->leftJoin('fulfilment_customers', 'fulfilment_customers.id', '=', 'fulfilment_work_sessions.fulfilment_customer_id')
            ->leftJoin('customers', 'customers.id', '=', 'fulfilment_customers.customer_id')
            ->leftJoin('users', 'users.id', '=', 'fulfilment_work_sessions.recorded_by_user_id')
            ->leftJoin('assets as charged_assets', 'charged_assets.id', '=', 'fulfilment_work_sessions.charged_asset_id')
            ->where('fulfilment_work_sessions.fulfilment_id', $fulfilment->id);

        foreach ($this->getElementGroups($fulfilment) as $key => $elementGroup) {
            $queryBuilder->whereElementGroup(
                key: $key,
                allowedElements: array_keys($elementGroup['elements']),
                engine: $elementGroup['engine'],
                prefix: $prefix
            );
        }

        return $queryBuilder
            ->defaultSort('-fulfilment_work_sessions.started_at')
            ->select([
                'fulfilment_work_sessions.id',
                'fulfilment_work_sessions.employee_id',
                'fulfilment_work_sessions.activity',
                'fulfilment_work_sessions.fulfilment_customer_id',
                'fulfilment_work_sessions.started_at',
                'fulfilment_work_sessions.ended_at',
                'fulfilment_work_sessions.note',
                'fulfilment_work_sessions.left_running_at',
                'employees.contact_name as employee_name',
                'customers.name as customer_name',
                'fulfilment_customers.slug as fulfilment_customer_slug',
                'users.contact_name as recorded_by',
                'fulfilment_work_sessions.recurring_bill_transaction_id',
                'fulfilment_work_sessions.charged_quantity',
                'charged_assets.name as charged_service',
            ])
            ->selectRaw(FulfilmentWorkSession::SECONDS_SQL.' as seconds')
            ->allowedSorts(['employee_name', 'activity', 'customer_name', 'started_at', 'seconds'])
            ->allowedFilters([$globalSearch])
            ->withPaginator($prefix, tableName: request()->route()->getName())
            ->withQueryString();
    }

    public function tableStructure(Fulfilment $fulfilment, ?string $prefix = null): Closure
    {
        return function (InertiaTable $table) use ($fulfilment, $prefix) {
            if ($prefix) {
                $table->name($prefix)->pageName($prefix.'Page');
            }

            foreach ($this->getElementGroups($fulfilment) as $key => $elementGroup) {
                $table->elementGroup(key: $key, label: $elementGroup['label'], elements: $elementGroup['elements']);
            }

            $table
                ->withGlobalSearch()
                ->withEmptyState([
                    'title'       => __('No fulfilment work recorded yet'),
                    'description' => __('Put somebody on a fulfilment job with Assign staff and it shows here.'),
                ])
                ->column(key: 'employee_name', label: __('Person'), canBeHidden: false, sortable: true, searchable: true)
                ->column(key: 'activity', label: __('Activity'), canBeHidden: false, sortable: true)
                ->column(key: 'customer_name', label: __('Customer'), canBeHidden: false, sortable: true, searchable: true)
                ->column(key: 'started_at', label: __('From'), canBeHidden: false, sortable: true)
                ->column(key: 'ended_at', label: __('To'), canBeHidden: false)
                ->column(key: 'seconds', label: __('Hours'), canBeHidden: false, sortable: true)
                ->column(key: 'charged', label: __('Charged'), canBeHidden: false)
                ->column(key: 'note', label: __('Note'))
                ->column(key: 'recorded_by', label: __('Recorded by'))
                ->column(key: 'actions', label: '', canBeHidden: false)
                ->defaultSort('-started_at');
        };
    }
}
