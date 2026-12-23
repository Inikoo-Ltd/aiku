<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 27 Jan 2024 19:26:03 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Services;

use App\Enums\Helpers\TimeSeries\TimeSeriesFrequencyEnum;
use App\Models\CRM\Customer;
use App\Models\Fulfilment\FulfilmentCustomer;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedSort;

/**
 * @method self whereAnyWordStartWith(string $column, string|array $value)
 * @method self whereStartWith(string $column, string|array $value)
 * @method self whereEndWith(string $column, string|array $value)
 * @method self whereWith(string $column, string|array $value)
 * @method self orWhereAnyWordStartWith(string $column, string|array $value)
 * @method self orWhereStartWith(string $column, string|array $value)
 * @method self orWhereEndWith(string $column, string|array $value)
 * @method self orWhereWith(string $column, string|array $value)
 */
class QueryBuilder extends \Spatie\QueryBuilder\QueryBuilder
{
    public function allowedFilters(...$filters): static
    {
        return parent::allowedFilters(...Arr::flatten($filters));
    }

    public function allowedSorts(...$sorts): static
    {
        return parent::allowedSorts(...Arr::flatten($sorts));
    }

    public function defaultSort(AllowedSort|string|array ...$sorts): static
    {
        return $this->defaultSorts(...$sorts);
    }

    public function defaultSorts(AllowedSort|string|array ...$sorts): static
    {
        return parent::defaultSorts(...Arr::flatten($sorts));
    }

    /**
     * Spatie splits a filter value on commas and turns "true"/"false" into booleans, so a table
     * search for "Doe, Jane" would reach the global search callbacks as ['Doe', ' Jane'];
     * they are given back what was typed.
     */
    protected function addFiltersToQuery(): void
    {
        $this->allowedFilters->each(function (AllowedFilter $filter) {
            if ($this->isFilterRequested($filter)) {
                $value = $this->request->filters()->get($filter->getName());
                if ($filter->getName() === 'global') {
                    $filter->delimiter('');
                    $value = match (true) {
                        is_array($value) => implode(',', Arr::flatten($value)),
                        is_bool($value)  => $value ? 'true' : 'false',
                        default          => $value,
                    };
                }
                $filter->filter($this, $value);

                return;
            }

            if ($filter->hasDefault()) {
                $filter->filter($this, $filter->getDefault());
            }
        });
    }

    public function whereElementGroup(
        string $key,
        array $allowedElements,
        callable $engine,
        ?string $prefix = null,
        ?string $default = null,
        bool $optional = false
    ): self {
        $elementsData = null;

        $argumentName = ($prefix ? $prefix . '_' : '') . 'elements';

        if (request()->has("$argumentName.$key")) {
            $elements               = explode(',', request()->input("$argumentName.$key"));
            $validatedElements      = array_intersect($allowedElements, $elements);
            $countValidatedElements = count($validatedElements);
            if ($countValidatedElements > 0 && ($optional || $countValidatedElements < count($allowedElements))) {
                $elementsData = $validatedElements;
            }
        } elseif ($default !== null) {
            $defaultElements        = explode(',', $default);
            $validatedElements      = array_intersect($allowedElements, $defaultElements);
            $countValidatedElements = count($validatedElements);
            if ($countValidatedElements > 0 && ($optional || $countValidatedElements < count($allowedElements))) {
                $elementsData = $validatedElements;
            }
        }

        if ($elementsData) {
            $engine($this, $elementsData);
        }

        return $this;
    }

    public function whereAdditionalElementGroup(
        string $key,
        array $allowedElements,
        callable $engine,
        ?string $prefix = null,
        ?string $default = null
    ): self {
        $elementsData = null;

        $argumentName = ($prefix ? $prefix . '_' : '') . 'additionalElements';

        if (request()->has("$argumentName.$key")) {
            $elements               = explode(',', request()->input("$argumentName.$key"));
            $validatedElements      = array_intersect($allowedElements, $elements);
            $countValidatedElements = count($validatedElements);
            if ($countValidatedElements > 0 && $countValidatedElements < count($allowedElements)) {
                $elementsData = $validatedElements;
            }
        } elseif ($default !== null) {
            $defaultElements        = explode(',', $default);
            $validatedElements      = array_intersect($allowedElements, $defaultElements);
            $countValidatedElements = count($validatedElements);
            if ($countValidatedElements > 0 && $countValidatedElements < count($allowedElements)) {
                $elementsData = $validatedElements;
            }
        }

        if ($elementsData) {
            $engine($this, $elementsData);
        }

        return $this;
    }

    public function whereRadioFilter(
        array $allowedElements,
        string $defaultValue,
        callable $engine,
        ?string $prefix = null
    ): self {
        $elementsData = null;

        $argumentName = ($prefix ? $prefix . '_' : '') . 'radioFilter';
        if (request()->has($argumentName) || $defaultValue) {
            $elements = request()->input("$argumentName") ?? $defaultValue;
            if (is_array($elements)) {
                $elements = Arr::get($elements, 'radio.value');
            }


            $validatedElements      = array_intersect($allowedElements, [$elements]);
            $countValidatedElements = count($validatedElements);
            if ($countValidatedElements > 0 && $countValidatedElements < count($allowedElements)) {
                $elementsData = $elements;
            }
        }

        if ($elementsData) {
            $engine($this, $elementsData);
        }

        return $this;
    }

    public function withFilterPeriod($column, ?string $prefix = null): static
    {
        $table      = $this->getModel()->getTable();
        $periodType = array_key_first(request()->input(($prefix ? $prefix . '_' : '') . 'period') ?? []);

        if ($periodType) {
            $periodData = $this->validatePeriod($periodType, $prefix);

            if ($periodData) {
                $this->whereBetween($table . '.' . $column, [$periodData['start'], $periodData['end']]);
            }
        }

        return $this;
    }


    protected function validatePeriod(string $periodType, ?string $prefix = null): ?array
    {
        $period = request()->input(($prefix ? $prefix . '_' : '') . 'period.' . $periodType);

        return ValidateQueryBuilderPeriods::run($periodType, $period);
    }

    public function withBetweenDates(array $allowedColumns, ?string $prefix = null): static
    {
        $table          = $this->getModel()->getTable();
        $allowedColumns = array_merge($allowedColumns, ['created_at', 'updated_at']);
        $argumentName   = ($prefix ? $prefix . '_' : '') . 'between';

        $filters  = request()->input($argumentName, []);
        $timezone = resolveTimezoneHeader();

        foreach ($allowedColumns as $alias => $column) {
            $filterKey = is_string($alias) ? $alias : Str::afterLast($column, '.');

            if (array_key_exists($filterKey, $filters)) {
                $range = $filters[$filterKey];
                $parts = explode('-', $range);

                if (count($parts) === 2) {
                    [$start, $end] = $parts;

                    $start = trim($start);
                    $end = trim($end);

                    $start = Carbon::createFromFormat('Ymd', $start, $timezone)
                        ->setTimezone('UTC')
                        ->startOfDay()
                        ->toDateTimeString();

                    $end = Carbon::createFromFormat('Ymd', $end, $timezone)
                        ->setTimezone('UTC')
                        ->endOfDay()
                        ->toDateTimeString();

                    if ($this->getModel() instanceof FulfilmentCustomer) {
                        $this->whereBetween('customers.' . $filterKey, [$start, $end]);
                    } elseif ($this->getModel() instanceof Customer && $filterKey == 'last_invoiced_at') {
                        $this->whereBetween('customer_stats.' . $filterKey, [$start, $end]);
                    } else {
                        $this->whereBetween(str_contains($column, '.') ? $column : "$table.$column", [$start, $end]);
                    }
                }
            }
        }

        return $this;
    }

    public function whereOfferFilter(callable $engine, ?string $prefix = null): static
    {
        $argumentName = ($prefix ? $prefix . '_' : '') . 'offer';
        $filters      = request()->input($argumentName, []);

        if (empty($filters) && $prefix) {
            $filters = request()->input('offer', []);
        }

        $presence = Arr::get($filters, 'has');

        if (!in_array($presence, ['with', 'without'], true)) {
            return $this;
        }

        $range = Arr::get($filters, 'between');
        $start = null;
        $end   = null;

        if (is_string($range) && preg_match('/^\d{8}-\d{8}$/', trim($range))) {
            [$from, $to] = explode('-', trim($range));

            $timezone = resolveTimezoneHeader();

            $start = Carbon::createFromFormat('Ymd', $from, $timezone)
                ->setTimezone('UTC')
                ->startOfDay()
                ->toDateTimeString();

            $end = Carbon::createFromFormat('Ymd', $to, $timezone)
                ->setTimezone('UTC')
                ->endOfDay()
                ->toDateTimeString();
        }

        $engine($this, $presence, $start, $end);

        return $this;
    }

    public function withIrisPaginator(?int $numberOfRecords = null): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        if ($numberOfRecords === null && request()->has('perPage')) {
            $numberOfRecords = (int)request()->input('perPage');
        }

        $perPage = 20;
        if ($numberOfRecords) {
            if ($numberOfRecords > 200) {
                $numberOfRecords = 200;
            } elseif ($numberOfRecords < 10) {
                $numberOfRecords = 10;
            }
            $perPage = $numberOfRecords;
        }

        return $this->paginate(perPage: $perPage);
    }

    public function withRetinaPaginator(?string $prefix, ?int $numberOfRecords = null, $tableName = null, $queryName = 'perPage'): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        return $this->processPagination($prefix, $numberOfRecords, $tableName, $queryName, 'web-user');
    }


    public function withPaginator(?string $prefix, ?int $numberOfRecords = null, $tableName = null, $queryName = 'perPage'): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        return $this->processPagination($prefix, $numberOfRecords, $tableName, $queryName);
    }


    private function processPagination(?string $prefix, ?int $numberOfRecords = null, $tableName = null, $queryName = 'perPage', $userType = 'user'): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        if ($prefix === null) {
            $prefix = '';
        }

        return $this->paginate(
            perPage: static::recordsPerPage($prefix, $numberOfRecords, $tableName, $queryName, $userType),
            pageName: $prefix ? $prefix . 'Page' : 'page'
        );
    }

    /**
     * How many rows a table shows: what the request asks for, else what this user last chose for
     * that table, else the default, kept within the allowed range and remembered for next time.
     */
    public static function recordsPerPage(?string $prefix, ?int $numberOfRecords = null, $tableName = null, $queryName = 'perPage', $userType = 'user'): int
    {
        if ($prefix === null) {
            $prefix = '';
        }

        $argumentName = ($prefix ? $prefix . '_' : '') . $queryName;
        if ($numberOfRecords === null && request()->has($argumentName)) {
            $numberOfRecords = (int)request()->input($argumentName);
        }

        $userId      = auth()->user()->id ?? null;
        $keyRppCache = $tableName ? "ui_state-$userType:$userId;rrp-table:" . $prefix . "$tableName" : null;

        if ($numberOfRecords) {
            $perPage = $numberOfRecords;
        } elseif ($tableName) {
            $perPage = Cache::get($keyRppCache) ?? config('ui.table.records_per_page');
        } else {
            $perPage = config('ui.table.records_per_page');
        }


        if ($perPage > config('ui.table.max_records_per_page')) {
            $perPage = config('ui.table.max_records_per_page');
        }

        if ($perPage < config('ui.table.min_records_per_page')) {
            $perPage = config('ui.table.min_records_per_page');
        }


        if ($tableName && $userId) {
            Cache::put($keyRppCache, $perPage, 60 * 60 * 24 * 180); // 6 months in seconds
        }

        return (int) $perPage;
    }

    public function withTimeSeriesAggregation(
        string $timeSeriesTable,
        string $timeSeriesRecordsTable,
        string $foreignKey,
        array $aggregateColumns,
        string $frequency,
        ?string $prefix = null,
        bool $includeLY = true,
        ?string $localKey = null,
        array $timeSeriesFilters = [],
        array $recordsFilters = []
    ): array {
        $argumentName = ($prefix ? $prefix . '_' : '') . 'between';
        $filters = request()->input($argumentName, []);

        if (empty($filters) && $prefix) {
            $filters = request()->input('between', []);
        }

        $hasDateFilter = false;
        $startDate = null;
        $endDate = null;
        $startDateLY = null;
        $endDateLY = null;

        $dateRange = $filters['from'] ?? $filters['date'] ?? null;

        if ($dateRange) {
            $parts = explode('-', $dateRange);

            if (count($parts) === 2) {
                [$start, $end] = $parts;
                $start = trim($start);
                $end = trim($end);

                $timezone = resolveTimezoneHeader();

                $startDate = Carbon::createFromFormat('Ymd', $start, $timezone)
                    ->setTimezone('UTC')
                    ->startOfDay();

                $endDate = Carbon::createFromFormat('Ymd', $end, $timezone)
                    ->setTimezone('UTC')
                    ->endOfDay();

                if ($includeLY) {
                    $startDateLY = $startDate->copy()->subYear();
                    $endDateLY = $endDate->copy()->subYear();
                }

                $hasDateFilter = true;
            }
        }

        $alias = 'agg_' . substr(md5($timeSeriesTable . $frequency . ($prefix ?? '')), 0, 6);

        $subQuery = DB::table($timeSeriesTable)
            ->join($timeSeriesRecordsTable, "$timeSeriesRecordsTable.{$timeSeriesTable}_id", '=', "$timeSeriesTable.id")
            ->where("$timeSeriesTable.frequency", $frequency)
            ->groupBy("$timeSeriesTable.$foreignKey")
            ->select("$timeSeriesTable.$foreignKey");

        $recordsFrequency = TimeSeriesFrequencyEnum::tryFrom($frequency);

        if ($recordsFrequency) {
            $subQuery->where("$timeSeriesRecordsTable.frequency", $recordsFrequency->singleLetter());
        }

        if ($hasDateFilter) {
            $subQuery->where(function ($query) use ($timeSeriesRecordsTable, $recordsFrequency, $startDate, $endDate, $startDateLY, $endDateLY, $includeLY) {
                $query->where(function ($query) use ($timeSeriesRecordsTable, $recordsFrequency, $startDate, $endDate) {
                    $this->whereRecordsWithin($query, $timeSeriesRecordsTable, $recordsFrequency, $startDate, $endDate);
                });

                if ($includeLY) {
                    $query->orWhere(function ($query) use ($timeSeriesRecordsTable, $recordsFrequency, $startDateLY, $endDateLY) {
                        $this->whereRecordsWithin($query, $timeSeriesRecordsTable, $recordsFrequency, $startDateLY, $endDateLY);
                    });
                }
            });
        }

        foreach ($timeSeriesFilters as $column => $value) {
            $subQuery->where("{$timeSeriesTable}.{$column}", $value);
        }

        foreach ($recordsFilters as $column => $value) {
            $subQuery->where("{$timeSeriesRecordsTable}.{$column}", $value);
        }

        $selectRaw = [];

        foreach ($aggregateColumns as $column => $colAlias) {
            if ($hasDateFilter) {
                $subQuery->selectRaw(
                    "COALESCE(SUM(CASE WHEN {$timeSeriesRecordsTable}.from <= ? " .
                    "AND {$timeSeriesRecordsTable}.to >= ? " .
                    "THEN {$timeSeriesRecordsTable}.{$column} ELSE 0 END), 0) as {$colAlias}",
                    [$endDate->toDateTimeString(), $startDate->toDateTimeString()]
                );
            } else {
                $subQuery->selectRaw("COALESCE(SUM({$timeSeriesRecordsTable}.{$column}), 0) as {$colAlias}");
            }

            $selectRaw[$colAlias] = DB::raw("COALESCE({$alias}.{$colAlias}, 0) as {$colAlias}");

            if ($includeLY) {
                $aliasLY = $colAlias . '_ly';
                if ($hasDateFilter) {
                    $subQuery->selectRaw(
                        "COALESCE(SUM(CASE WHEN {$timeSeriesRecordsTable}.from <= ? " .
                        "AND {$timeSeriesRecordsTable}.to >= ? " .
                        "THEN {$timeSeriesRecordsTable}.{$column} ELSE 0 END), 0) as {$aliasLY}",
                        [$endDateLY->toDateTimeString(), $startDateLY->toDateTimeString()]
                    );

                    $selectRaw[$aliasLY] = DB::raw("COALESCE({$alias}.{$aliasLY}, 0) as {$aliasLY}");
                } else {
                    $selectRaw[$aliasLY] = DB::raw("0 as {$aliasLY}");
                }
            }
        }

        $mainTable = $this->getModel()->getTable();
        $joinColumn = $localKey ? "$mainTable.$localKey" : "$mainTable.id";

        $this->leftJoinSub($subQuery, $alias, function ($join) use ($alias, $foreignKey, $joinColumn) {
            $join->on("$alias.$foreignKey", '=', $joinColumn);
        });

        return [
            'hasDateFilter' => $hasDateFilter,
            'selectRaw' => $selectRaw,
            'alias' => $alias,
            'days' => $hasDateFilter ? (int) $startDate->diffInDays($endDate) + 1 : null,
        ];
    }

    private function whereRecordsWithin(
        Builder $query,
        string $timeSeriesRecordsTable,
        ?TimeSeriesFrequencyEnum $frequency,
        Carbon $startDate,
        Carbon $endDate
    ): void {
        $query->where("$timeSeriesRecordsTable.from", '<=', $endDate->toDateTimeString())
            ->where("$timeSeriesRecordsTable.to", '>=', $startDate->toDateTimeString());

        if ($frequency) {
            $query->where("$timeSeriesRecordsTable.from", '>=', $frequency->earliestPeriodStart($startDate)->toDateTimeString());
        }
    }
}
