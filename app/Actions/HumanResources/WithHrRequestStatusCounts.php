<?php

namespace App\Actions\HumanResources;

use Closure;

trait WithHrRequestStatusCounts
{
    /**
     * The status capsule counts, built from the list's own filtered query so they match the table: Pending over all time, as its view has no dates; the others within the period shown.
     *
     * @param  Closure(array{status?: string|null, from?: string|null, to?: string|null}): mixed  $query
     *
     * @return array{pending: int, approved: int, rejected: int, all: int}
     */
    protected function statusCounts(Closure $query, string $statusColumn, ?string $from, ?string $to): array
    {
        $from ??= now()->startOfMonth()->toDateString();
        $to   ??= now()->endOfMonth()->toDateString();

        $byStatus = $query(['from' => $from, 'to' => $to])
            ->toBase()
            ->select($statusColumn.' as status')
            ->selectRaw('count(*) as count')
            ->groupBy($statusColumn)
            ->pluck('count', 'status');

        return [
            'pending'  => $query(['status' => 'pending'])->toBase()->count(),
            'approved' => (int) ($byStatus['approved'] ?? 0),
            'rejected' => (int) ($byStatus['rejected'] ?? 0),
            'all'      => (int) $byStatus->sum(),
        ];
    }
}
