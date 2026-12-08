<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Exports\HumanResources;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

class GroupedReportExport implements FromArray, WithHeadings, ShouldAutoSize
{
    /**
     * @param array{columns: array<int, array<string, mixed>>, group_label: string, groups: array<int, array<string, mixed>>, totals: array<string, float>} $report
     */
    public function __construct(private readonly array $report)
    {
    }

    public function headings(): array
    {
        return [$this->report['group_label'], ...array_column($this->report['columns'], 'label')];
    }

    public function array(): array
    {
        $lines = [];

        foreach ($this->report['groups'] as $group) {
            foreach ($group['rows'] as $row) {
                $lines[] = [$group['label'], ...array_map(fn (array $column) => $row[$column['key']] ?? '', $this->report['columns'])];
            }
            $lines[] = $this->totalsLine(__('Total').' '.$group['label'], $group['totals']);
        }

        $lines[] = $this->totalsLine(__('Grand total'), $this->report['totals']);

        return $lines;
    }

    /**
     * @param array<string, float> $totals
     */
    private function totalsLine(string $label, array $totals): array
    {
        return [$label, ...array_map(fn (array $column) => $totals[$column['key']] ?? '', $this->report['columns'])];
    }
}
