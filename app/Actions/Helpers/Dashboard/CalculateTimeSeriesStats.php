<?php

namespace App\Actions\Helpers\Dashboard;

use App\Enums\UI\Dashboard\PartnerSalesTypeEnum;
use App\Enums\DateIntervals\DateIntervalEnum;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Lorisleiva\Actions\Concerns\AsObject;
use Illuminate\Support\Number;

class CalculateTimeSeriesStats
{
    use AsObject;

    protected int $chunkSize = 100;

    private const PARTNER_COLUMNS = [
        'sales_external'              => 'sales_internal',
        'sales_org_currency_external' => 'sales_org_currency_internal',
        'sales_grp_currency_external' => 'sales_grp_currency_internal',
        'invoices'                    => 'invoices_internal',
        'refunds'                     => 'refunds_internal',
    ];

    /**
     * @param  array<string, string>  $metricsMapping
     * @return array<string, string>
     */
    public static function withPartners(array $metricsMapping, PartnerSalesTypeEnum $partnerSales): array
    {
        if ($partnerSales === PartnerSalesTypeEnum::EXTERNAL) {
            return $metricsMapping;
        }

        return array_map(function (string $column) use ($partnerSales) {
            $partnerColumn = self::PARTNER_COLUMNS[$column] ?? null;
            if (!$partnerColumn) {
                return $column;
            }

            return "($column + ".($partnerSales === PartnerSalesTypeEnum::PRODUCTION ? str_replace('_internal', '_production', $partnerColumn) : $partnerColumn).')';
        }, $metricsMapping);
    }

    public function handle(
        array $timeSeriesIds,
        array $metricsMapping,
        string $tableName,
        string $foreignKey,
        $from_date = null,
        $to_date = null,
        array $additionalWhere = []
    ): array {
        if (empty($timeSeriesIds)) {
            return [];
        }

        if (count($timeSeriesIds) > $this->chunkSize) {
            return $this->handleChunked($timeSeriesIds, $metricsMapping, $tableName, $foreignKey, $from_date, $to_date, $additionalWhere);
        }

        return $this->processTimeSeriesIds($timeSeriesIds, $metricsMapping, $tableName, $foreignKey, $from_date, $to_date, $additionalWhere);
    }

    protected function handleChunked(
        array $timeSeriesIds,
        array $metricsMapping,
        string $tableName,
        string $foreignKey,
        $from_date,
        $to_date,
        array $additionalWhere
    ): array {
        $chunks = array_chunk($timeSeriesIds, $this->chunkSize);
        $results = [];

        foreach ($chunks as $chunk) {
            $chunkResults = $this->processTimeSeriesIds($chunk, $metricsMapping, $tableName, $foreignKey, $from_date, $to_date, $additionalWhere);
            $results = $results + $chunkResults;

            unset($chunkResults);
        }

        return $results;
    }

    protected function processTimeSeriesIds(
        array $timeSeriesIds,
        array $metricsMapping,
        string $tableName,
        string $foreignKey,
        $from_date,
        $to_date,
        array $additionalWhere
    ): array {
        $cacheHash = $this->buildAggregateCacheHash(
            $timeSeriesIds,
            $metricsMapping,
            $tableName,
            $foreignKey,
            $from_date,
            $to_date,
            $additionalWhere
        );
        $cachedResults = $this->getCachedAggregates($cacheHash);
        if ($cachedResults !== null) {
            return $cachedResults;
        }

        $mappedResults = $this->aggregateRanges($this->getRanges($from_date, $to_date), $metricsMapping, $tableName, $foreignKey, $timeSeriesIds, $additionalWhere);

        $this->storeCachedAggregates(
            $cacheHash,
            $timeSeriesIds,
            $metricsMapping,
            $tableName,
            $foreignKey,
            $from_date,
            $to_date,
            $additionalWhere,
            $mappedResults
        );

        return $mappedResults;
    }

    /**
     * @return array<string, array{0: Carbon, 1: Carbon}> keyed by interval value, with a "{interval}_ly" entry for the year before
     */
    public function getRanges($from_date = null, $to_date = null): array
    {
        $now    = now();
        $ranges = [];

        if ($from_date && $to_date) {
            $start = Carbon::parse($from_date)->startOfDay();
            $end   = Carbon::parse($to_date)->endOfDay();

            $ranges['ctm']    = [$start, $end];
            $ranges['ctm_ly'] = $this->getComparisonRange(DateIntervalEnum::CUSTOM, $start, $end);
        }

        foreach (DateIntervalEnum::cases() as $interval) {
            $range = $this->getIntervalRange($interval, $now);
            if (!$range) {
                continue;
            }

            $ranges[$interval->value]       = $range;
            $ranges[$interval->value.'_ly'] = $this->getComparisonRange($interval, $range[0], $range[1]);
        }

        return $ranges;
    }

    public function format(array $stats, array $metricsMapping, ?string $currencyCode = null): array
    {
        $formattedStats = [];

        $intervals = DateIntervalEnum::cases();

        foreach (array_keys($metricsMapping) as $metricKey) {
            $formattedStats[$metricKey] = [];
            $formattedStats[$metricKey . '_delta'] = [];

            foreach ($intervals as $interval) {
                $intervalValue = $interval->value;

                $currentValueKey = "{$metricKey}_{$intervalValue}";
                $lastYearValueKey = "{$currentValueKey}_ly";

                $currentValue = (float)($stats[$currentValueKey] ?? 0);
                $lastYearValue = (float)($stats[$lastYearValueKey] ?? 0);

                if (str_contains($metricKey, 'sales') || str_contains($metricKey, 'revenue')) {
                    $formattedValue = $currencyCode ? Number::currency($currentValue, $currencyCode) : $currentValue;
                } else {
                    $formattedValue = number_format($currentValue);
                }

                $formattedStats[$metricKey][$intervalValue] = [
                    'raw_value'       => $currentValue,
                    'tooltip'         => '', // You can add logic for tooltips if needed
                    'formatted_value' => $formattedValue,
                ];

                $delta = $this->calculateDelta($currentValue, $lastYearValue);
                $formattedStats[$metricKey . '_delta'][$intervalValue] = $delta;
            }
        }

        return $formattedStats;
    }

    private function calculateDelta(float $current, float $previous): array
    {
        if ($previous <= 0) {
            $percentageChange = $current > 0 ? 100 : 0;
        } else {
            $percentageChange = (($current - $previous) / $previous) * 100;
        }

        if ($percentageChange > 0) {
            $deltaIcon = ['icon' => 'fa-arrow-up', 'variant' => 'success'];
            $formattedValue = '+' . number_format($percentageChange, 1) . '%';
        } elseif ($percentageChange < 0) {
            $deltaIcon = ['icon' => 'fa-arrow-down', 'variant' => 'danger'];
            $formattedValue = number_format($percentageChange, 1) . '%';
        } else {
            $deltaIcon = ['icon' => 'fa-minus', 'variant' => 'secondary'];
            $formattedValue = '0.0%';
        }

        return [
            'raw_value'       => $percentageChange,
            'tooltip'         => (string)$previous,
            'formatted_value' => $formattedValue,
            'delta_icon'      => $deltaIcon,
        ];
    }

    /**
     * Records are joined to the ranges as rows and grouped by range, so each record is only summed
     * into the ranges it falls in. One SUM(CASE) column per metric and range made Postgres spend
     * most of the time planning hundreds of expressions and evaluating each on every record.
     *
     * @param  array<string, array{0: Carbon, 1: Carbon}>  $ranges  alias suffix => [start, end]
     * @return array<int|string, array<string, mixed>> keyed by time series id, "{metric}_{suffix}" columns
     */
    private function aggregateRanges(array $ranges, array $metricsMapping, string $tableName, string $foreignKey, array $timeSeriesIds, array $additionalWhere): array
    {
        $rangeRows = [];
        $rangeBindings = [];
        foreach ($ranges as $suffix => [$start, $end]) {
            $rangeRows[] = '(?::text, ?::timestamptz, ?::timestamptz)';
            array_push($rangeBindings, $suffix, $start, $end);
        }

        $query = DB::table($tableName)
            ->join(DB::raw('(values '.implode(', ', $rangeRows).') as ranges(suffix, starts_at, ends_at)'), function ($join) {
                $join->whereRaw('"from" >= ranges.starts_at')->whereRaw('"from" <= ranges.ends_at');
            })
            ->addBinding($rangeBindings, 'join')
            ->select([$foreignKey, 'ranges.suffix'])
            ->selectRaw(collect($metricsMapping)->map(fn ($column, $outputKey) => "COALESCE(SUM($column), 0) as $outputKey")->implode(', '))
            ->whereIn($foreignKey, $timeSeriesIds);

        foreach ($additionalWhere as $column => $value) {
            $query->where($column, $value);
        }

        $zeros = [];
        foreach (array_keys($ranges) as $suffix) {
            foreach (array_keys($metricsMapping) as $outputKey) {
                $zeros["{$outputKey}_$suffix"] = 0;
            }
        }

        $results = [];
        foreach ($query->groupBy($foreignKey, 'ranges.suffix')->get() as $row) {
            $row = (array) $row;
            $timeSeriesId = $row[$foreignKey];
            $results[$timeSeriesId] ??= [$foreignKey => $timeSeriesId] + $zeros;
            foreach (array_keys($metricsMapping) as $outputKey) {
                $results[$timeSeriesId]["{$outputKey}_{$row['suffix']}"] = $row[$outputKey];
            }
        }

        return $results;
    }

    protected function getComparisonRange(DateIntervalEnum $interval, Carbon $start, Carbon $end): array
    {
        return match ($interval->value) {
            'ld', 'tdy', 'wtd' => [$this->getSameDayPreviousYear($start), $this->getSameDayPreviousYear($end)],
            default => [$start->copy()->subYear(), $end->copy()->subYear()],
        };
    }

    protected function getSameDayPreviousYear(Carbon $date): Carbon
    {
        $previousYear = $date->year - 1;
        $isoWeek      = $date->isoWeek;
        $isoDayOfWeek = $date->dayOfWeekIso;

        $maxWeeks = Carbon::create($previousYear, 12, 28)->isoWeeksInYear();
        if ($isoWeek > $maxWeeks) {
            $isoWeek = $maxWeeks;
        }

        return Carbon::now()
            ->setISODate($previousYear, $isoWeek, $isoDayOfWeek)
            ->setTime($date->hour, $date->minute, $date->second);
    }

    protected function getIntervalRange(DateIntervalEnum $interval, Carbon $now): ?array
    {
        return match ($interval->value) {
            '1y'    => [$now->copy()->subYear()->startOfDay(), $now->copy()->endOfDay()],
            '1q'    => [$now->copy()->subQuarter()->startOfDay(), $now->copy()->endOfDay()],
            '1m'    => [$now->copy()->subMonth()->startOfDay(), $now->copy()->endOfDay()],
            '1w'    => [$now->copy()->subWeek()->startOfDay(), $now->copy()->endOfDay()],
            '3d'    => [$now->copy()->subDays(3)->startOfDay(), $now->copy()->endOfDay()],
            '1d'    => [$now->copy()->subDay()->startOfDay(), $now->copy()->endOfDay()],
            'ytd'   => [$now->copy()->startOfYear(), $now->copy()->endOfDay()],
            'qtd'   => [$now->copy()->startOfQuarter(), $now->copy()->endOfDay()],
            'mtd'   => [$now->copy()->startOfMonth(), $now->copy()->endOfDay()],
            'wtd'   => [$now->copy()->startOfWeek(), $now->copy()->endOfDay()],
            'tdy'   => [$now->copy()->startOfDay(), $now->copy()->endOfDay()],
            'lm'    => [$now->copy()->subMonth()->startOfMonth(), $now->copy()->subMonth()->endOfMonth()],
            'lw'    => [$now->copy()->subWeek()->startOfWeek(), $now->copy()->subWeek()->endOfWeek()],
            'ld'    => [$now->copy()->subDay()->startOfDay(), $now->copy()->subDay()->endOfDay()],
            'all'   => [Carbon::create(1970, 1, 1), $now->copy()->endOfDay()],
            default => null
        };
    }

    private function buildAggregateCacheHash(
        array $timeSeriesIds,
        array $metricsMapping,
        string $tableName,
        string $foreignKey,
        $fromDate,
        $toDate,
        array $additionalWhere
    ): string {
        sort($timeSeriesIds);
        ksort($metricsMapping);
        ksort($additionalWhere);

        return hash('sha256', json_encode([
            'table' => $tableName,
            'foreign_key' => $foreignKey,
            'ids' => $timeSeriesIds,
            'metrics' => $metricsMapping,
            'from_date' => $fromDate ? Carbon::parse((string) $fromDate)->toDateString() : 'all',
            'to_date' => $toDate ? Carbon::parse((string) $toDate)->toDateString() : 'all',
            'where' => $additionalWhere,
        ]));
    }

    private function getCachedAggregates(string $cacheHash): ?array
    {
        if (!Schema::hasTable('dashboard_time_series_aggregates')) {
            return null;
        }

        $cached = DB::table('dashboard_time_series_aggregates')
            ->where('cache_hash', $cacheHash)
            ->where('expires_at', '>', now())
            ->first();

        if (!$cached) {
            return null;
        }

        $payload = json_decode((string) $cached->payload, true);
        if (!is_array($payload)) {
            return null;
        }

        return $payload;
    }

    private function storeCachedAggregates(
        string $cacheHash,
        array $timeSeriesIds,
        array $metricsMapping,
        string $tableName,
        string $foreignKey,
        $fromDate,
        $toDate,
        array $additionalWhere,
        array $payload
    ): void {
        if (!Schema::hasTable('dashboard_time_series_aggregates')) {
            return;
        }

        DB::table('dashboard_time_series_aggregates')->upsert(
            [
                'cache_hash' => $cacheHash,
                'table_name' => $tableName,
                'foreign_key' => $foreignKey,
                'time_series_ids_hash' => hash('sha256', json_encode(array_values($timeSeriesIds))),
                'metrics_hash' => hash('sha256', json_encode($metricsMapping)),
                'additional_where_hash' => hash('sha256', json_encode($additionalWhere)),
                'from_date' => $fromDate ? Carbon::parse((string) $fromDate)->toDateString() : null,
                'to_date' => $toDate ? Carbon::parse((string) $toDate)->toDateString() : null,
                'payload' => json_encode($payload),
                'expires_at' => now()->addMinutes(30),
                'updated_at' => now(),
                'created_at' => now(),
            ],
            ['cache_hash'],
            [
                'table_name',
                'foreign_key',
                'time_series_ids_hash',
                'metrics_hash',
                'additional_where_hash',
                'from_date',
                'to_date',
                'payload',
                'expires_at',
                'updated_at',
            ]
        );
    }
}
