<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Exports\Inventory;

use App\Actions\Inventory\OrgStock\UI\IndexOrgStockFifoChanges;
use App\Models\Inventory\OrgStock;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class OrgStockFifoChangesExport implements FromCollection, WithMapping, WithHeadings, ShouldAutoSize, WithColumnFormatting
{
    public function __construct(protected OrgStock $orgStock)
    {
    }

    public function collection(): Collection
    {
        $indexAction = IndexOrgStockFifoChanges::make();
        $rows        = $indexAction->changesQuery($this->orgStock)->orderByDesc('date')->get();
        $indexAction->addReasons($rows, $this->orgStock);

        return $rows;
    }

    public function headings(): array
    {
        $currency = $this->orgStock->organisation->currency->code;

        return [
            __('Date'),
            __('Previous FIFO per SKO').' ('.$currency.')',
            __('FIFO per SKO').' ('.$currency.')',
            __('Change').' %',
            __('Stock'),
            __('FIFO value').' ('.$currency.')',
            __('Reason'),
        ];
    }

    public function map($row): array
    {
        $previous = $row->previous_fifo_per_sku === null ? null : (float)$row->previous_fifo_per_sku;
        $current  = (float)$row->fifo_per_sku;

        return [
            $row->date_key,
            $previous,
            $current,
            !$previous ? null : round(($current - $previous) / $previous * 100, 2),
            (float)$row->quantity_in_locations,
            $row->org_stock_fifo_value === null ? null : (float)$row->org_stock_fifo_value,
            collect($row->reasons)->map(fn ($reason) => IndexOrgStockFifoChanges::reasonLabel($reason))->implode(', '),
        ];
    }

    public function columnFormats(): array
    {
        return [
            'B' => '0.0000',
            'C' => '0.0000',
            'D' => '0.00',
            'E' => NumberFormat::FORMAT_NUMBER_00,
            'F' => NumberFormat::FORMAT_NUMBER_00,
        ];
    }
}
