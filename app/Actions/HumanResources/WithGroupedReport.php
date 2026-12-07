<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\HumanResources;

use App\Exports\HumanResources\GroupedReportExport;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Mccarlosen\LaravelMpdf\Facades\LaravelMpdf as PDF;
use Symfony\Component\HttpFoundation\Response;

trait WithGroupedReport
{
    /**
     * @param Collection<int, array<string, mixed>> $rows
     * @param array<int, array{key: string, label: string, align?: string, total?: bool, decimals?: int}> $columns
     *
     * @return array{columns: array<int, array<string, mixed>>, group_label: string, groups: array<int, array{label: string, rows: array<int, array<string, mixed>>, count: int, totals: array<string, float>}>, count: int, totals: array<string, float>}
     */
    protected function groupReport(Collection $rows, array $columns, string $groupBy): array
    {
        $groupColumn = collect($columns)->firstWhere('key', $groupBy);
        $columns     = array_values(array_filter($columns, fn (array $column) => $column['key'] !== $groupBy));
        $totalKeys   = collect($columns)->where('total', true)->pluck('key');

        $sumTotals = fn (Collection $rows) => $totalKeys->mapWithKeys(fn (string $key) => [$key => round((float)$rows->sum($key), 2)])->all();

        $groups = $rows
            ->groupBy(fn (array $row) => (string)$row[$groupBy])
            ->sortKeys(SORT_NATURAL | SORT_FLAG_CASE)
            ->map(fn (Collection $groupRows, string $label) => [
                'label'  => $label,
                'rows'   => $groupRows->values()->all(),
                'count'  => $groupRows->count(),
                'totals' => $sumTotals($groupRows),
            ])
            ->values()
            ->all();

        return [
            'columns'     => $columns,
            'group_label' => $groupColumn['label'] ?? '',
            'groups'      => $groups,
            'count'       => $rows->count(),
            'totals'      => $sumTotals($rows),
        ];
    }

    /**
     * @param array{title: string, subtitle: string, report: array<string, mixed>} $data
     */
    protected function downloadGroupedReport(array $data, string $format): Response
    {
        $filename = str($data['title'])->slug().'.'.$format;

        if ($format === 'pdf') {
            $pdf = PDF::loadView('hr.pdf.grouped-report', $data, [], [
                'title'         => $data['title'],
                'format'        => 'A4-L',
                'margin_left'   => 8,
                'margin_right'  => 8,
                'margin_top'    => 8,
                'margin_bottom' => 8,
            ]);

            return response($pdf->output(), 200)
                ->header('Content-Type', 'application/pdf')
                ->header('Content-Disposition', 'inline; filename="'.$filename.'"');
        }

        return Excel::download(
            new GroupedReportExport($data['report']),
            $filename,
            $format === 'csv' ? ExcelFormat::CSV : ExcelFormat::XLSX
        );
    }
}
