<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 03 Oct 2024 00:23:21 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Helpers\History\UI;

use App\Enums\Helpers\Audit\AuditEventEnum;
use Carbon\Carbon;
use App\InertiaTable\InertiaTable;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Concerns\WithAttributes;
use App\Models\Helpers\Audit;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedSort;
use Spatie\QueryBuilder\Enums\SortDirection;
use Throwable;

class IndexHistory
{
    use AsAction;
    use WithAttributes;

    public string $model;

    /**
     * @param array<int, array{type: string, labels: array<int, string>, shops: array<int, int>|null}> $auditScope
     * @param list<string> $exceptAttachmentTypes
     * @param list<string> $hiddenKeys values left out of every row and of the search; a row that held nothing else is left out too
     */
    public function handle($model, $prefix = null, mixed $eventScopeFilter = null, mixed $excludeEventScopeFilter = null, mixed $userScopeFilter = null, array $auditScope = [], ?int $perPage = null, array $exceptAttachmentTypes = [], array $hiddenKeys = []): LengthAwarePaginator|array|bool
    {
        $this->model = class_basename($model);

        $hiddenKeysArray = '{'.implode(',', $hiddenKeys).'}';
        $visibleValues   = fn (string $column) => "(case when jsonb_typeof($column::jsonb) = 'object' then $column::jsonb - ?::text[] else $column::jsonb end)";

        $globalSearch = AllowedFilter::callback('global', function ($query, $value) use ($hiddenKeysArray, $visibleValues) {
            $query->where(function ($query) use ($value, $hiddenKeysArray, $visibleValues) {
                $query->where('event', 'ILIKE', "%{$value}%")
                    ->orWhereRaw($visibleValues('old_values').'::text ILIKE ?', [$hiddenKeysArray, "%{$value}%"])
                    ->orWhereRaw($visibleValues('new_values').'::text ILIKE ?', [$hiddenKeysArray, "%{$value}%"])
                    ->orWhere(function ($query) use ($value) {
                        $query->where('user_type', 'User')
                            ->whereIn('user_id', DB::table('users')->select('id')->where('contact_name', 'ILIKE', "%{$value}%"));
                    });
            });
        });

        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        $queryBuilder = QueryBuilder::for(Audit::on($this->auditReadConnection($model)));

        $queryBuilder->where('event', '!=', AuditEventEnum::CUSTOMER_NOTE->value);

        foreach ($exceptAttachmentTypes as $attachmentType) {
            $queryBuilder->whereRaw("old_values->>'type' is distinct from ? and new_values->>'type' is distinct from ?", [$attachmentType, $attachmentType]);
        }

        if ($hiddenKeys) {
            $queryBuilder->whereRaw(
                "not ((coalesce(jsonb_exists_any(old_values::jsonb, ?::text[]), false) or coalesce(jsonb_exists_any(new_values::jsonb, ?::text[]), false)) and coalesce({$visibleValues('old_values')}, '{}'::jsonb) in ('{}'::jsonb, '[]'::jsonb) and coalesce({$visibleValues('new_values')}, '{}'::jsonb) in ('{}'::jsonb, '[]'::jsonb))",
                array_fill(0, 4, $hiddenKeysArray)
            );
        }

        if ($auditScope) {
            $queryBuilder->where(function ($query) use ($auditScope) {
                foreach ($auditScope as $scope) {
                    $ids = array_map('intval', array_keys($scope['labels']));
                    if (!$ids) {
                        continue;
                    }
                    $query->orWhere(function ($query) use ($scope, $ids) {
                        $query->where('auditable_type', $scope['type'])
                            ->whereRaw('auditable_id = any(?::int[])', ['{'.implode(',', $ids).'}']);
                    });
                }
            });
        } else {
            $queryBuilder->where('auditable_type', $this->model);
        }

        if ($eventScopeFilter !== null) {
            $queryBuilder->when(
                is_array($eventScopeFilter),
                fn ($query) => $query->whereIn('event', $eventScopeFilter),
                fn ($query) => $query->where('event', $eventScopeFilter)
            );
        }

        if ($excludeEventScopeFilter !== null) {
            $queryBuilder
                ->when(
                    is_array($excludeEventScopeFilter),
                    fn ($query) => $query->whereNotIn('event', $excludeEventScopeFilter),
                    fn ($query) => $query->where('event', '!=', $excludeEventScopeFilter)
                );
        }

        if ($userScopeFilter) {
            $queryBuilder
                ->when(
                    is_array($userScopeFilter),
                    fn ($query) => $query->whereIn('user_type', $userScopeFilter),
                    fn ($query) => $query->where('user_type', $userScopeFilter)
                );
        }

        if (!$auditScope && isset($model->id)) {
            $queryBuilder->where('auditable_id', $model->id);
        }

        $recordLabels = $auditScope ? $this->recordLabels($auditScope) : [];
        $dateSort     = AllowedSort::callback('datetime', fn ($query, bool $descending) => $query
            ->orderBy('created_at', $descending ? 'desc' : 'asc')
            ->orderBy('id', $descending ? 'desc' : 'asc'))->defaultDirection(SortDirection::Descending);

        $paginator = $queryBuilder
            ->defaultSort($dateSort)
            ->allowedSorts([
                $dateSort,
                AllowedSort::callback('user_name', fn ($query, bool $descending) => $this->sortByUserName($query, $descending)),
                AllowedSort::callback('record', fn ($query, bool $descending) => $query->orderByRaw(
                    "lower(?::jsonb ->> (auditable_type || ':' || auditable_id)) ".($descending ? 'desc' : 'asc'),
                    [json_encode((object) $recordLabels)]
                )),
            ])
            ->orderByDesc('id')
            ->allowedFilters([$globalSearch])
            ->withPaginator($prefix, $perPage, tableName: request()->route()->getName())
            ->withQueryString();

        if ($auditScope) {
            $paginator->getCollection()->each(function (Audit $audit) use ($recordLabels) {
                $audit->record = $recordLabels[$audit->auditable_type.':'.$audit->auditable_id] ?? $audit->auditable_type;
            });
        }

        if ($hiddenKeys) {
            $paginator->getCollection()->each(function (Audit $audit) use ($hiddenKeys) {
                $audit->old_values = Arr::except($audit->old_values ?? [], $hiddenKeys);
                $audit->new_values = Arr::except($audit->new_values ?? [], $hiddenKeys);
            });
        }

        return $paginator;
    }

    /**
     * The names are passed in rather than joined, because an archived history is read from a database that has no users.
     */
    private function sortByUserName($query, bool $descending): void
    {
        $query->orderByRaw(
            "lower(case user_type when 'WebUser' then ? when 'User' then coalesce(?::jsonb ->> user_id::text, ?) else ? end) ".($descending ? 'desc' : 'asc'),
            [__('Customer'), json_encode((object) DB::table('users')->pluck('contact_name', 'id')->all()), __('System'), __('System')]
        );
    }

    /**
     * @param array<int, array{type: string, labels: array<int, string>, shops: array<int, int>|null}> $auditScope
     * @return array<string, string>
     */
    private function recordLabels(array $auditScope): array
    {
        $shopIds = [];
        foreach ($auditScope as $scope) {
            if ($scope['shops']) {
                $shopIds = array_merge($shopIds, array_values($scope['shops']));
            }
        }
        $shopCodes = $shopIds ? DB::table('shops')->whereIn('id', array_unique($shopIds))->pluck('code', 'id') : collect();

        $labels = [];
        foreach ($auditScope as $scope) {
            foreach ($scope['labels'] as $id => $code) {
                $shopId = $scope['shops'][$id] ?? null;
                $labels[$scope['type'].':'.$id] = ($shopId && $shopCodes->has($shopId))
                    ? $code.' · '.$shopCodes->get($shopId)
                    : $code;
            }
        }

        return $labels;
    }

    /**
     * Audits of closed shops and discontinued products/org stocks live in the archive database
     * (see ArchiveAudits). When the operational database has no rows for this record but the
     * archive does, the whole listing is served from the archive — a dead record's trail moves
     * wholesale, so there is no mixed page. A record that came back to life (reopened shop,
     * relaunched product) starts a clean live trail; its archived history stays reachable, and
     * passing the model to tableStructure adds a footer note naming it, so the clean restart
     * never reads as vanished history.
     *
     * The archive lives on another server, so it is never allowed to break a page: any failure
     * reaching it degrades to the operational database.
     */
    private function archivedAudits($model): ?object
    {
        if (!isset($model->id) || !config('database.connections.archive.database')) {
            return null;
        }

        try {
            $archived = DB::connection('archive')->table('audits')
                ->where(['auditable_type' => class_basename($model), 'auditable_id' => $model->id])
                ->selectRaw('count(*) as total, max(created_at) as latest')
                ->first();

            return ($archived && $archived->total) ? $archived : null;
        } catch (Throwable $exception) {
            if (app()->runningUnitTests()) {
                throw $exception;
            }
            Log::warning('Archive database unreachable, serving live history only: '.$exception->getMessage());

            return null;
        }
    }

    private function auditReadConnection($model): ?string
    {
        if (!$this->archivedAudits($model)) {
            return null;
        }

        $hasLiveAudits = DB::table('audits')
            ->where(['auditable_type' => class_basename($model), 'auditable_id' => $model->id])
            ->exists();

        return $hasLiveAudits ? null : 'archive';
    }

    public function tableStructure($prefix = null, ?array $exportLinks = null, $model = null, bool $withRecordColumn = false): Closure
    {
        return function (InertiaTable $table) use ($exportLinks, $prefix, $model, $withRecordColumn) {

            if ($prefix) {
                $table
                    ->name($prefix)
                    ->pageName($prefix.'Page');
            }

            if ($model && $archived = $this->archivedAudits($model)) {
                $table->withFooterNote(
                    $this->auditReadConnection($model) === 'archive'
                        ? __('Showing archived history.')
                        : __(':count older entries up to :date are archived.', [
                            'count' => number_format($archived->total),
                            'date'  => Carbon::parse($archived->latest)->format('j M Y'),
                        ])
                );
            }

            $table
                ->withGlobalSearch()
                ->withExportLinks($exportLinks)
                ->column(key: 'datetime', label: __('Date'), canBeHidden: false, sortable: true)
                ->column(key: 'user_name', label: __('User'), canBeHidden: false, sortable: true);

            if ($withRecordColumn) {
                $table->column(key: 'record', label: __('Record'), canBeHidden: false, sortable: true);
            }

            $table
                ->column(key: 'values', label: '', canBeHidden: false)
                ->defaultSort('-datetime');
        };
    }
}
