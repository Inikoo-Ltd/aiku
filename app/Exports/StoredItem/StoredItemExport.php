<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 11 Jul 2023 12:40:17 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Exports\StoredItem;

use App\Models\Fulfilment\FulfilmentCustomer;
use App\Models\Fulfilment\StoredItem;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Events\AfterSheet;

class StoredItemExport implements FromQuery, WithHeadings, ShouldAutoSize, WithMapping, WithEvents, WithStrictNullComparison
{
    use Exportable;

    protected FulfilmentCustomer $fulfilmentCustomer;

    public function __construct(FulfilmentCustomer $fulfilmentCustomer)
    {
        $this->fulfilmentCustomer = $fulfilmentCustomer;
    }

    public function query(): Builder
    {
        return StoredItem::query()->where('fulfilment_customer_id', $this->fulfilmentCustomer->id);
    }

    public function map($row): array
    {
        /** @var StoredItem $row */
        $storedItem = $row;
        return [
            $storedItem->reference,
            $storedItem->name,
            $storedItem->units_per_carton,
        ];
    }

    public function headings(): array
    {
        return [
            ['Reference DO NOT MODIFY', 'Name', 'Units per carton (0 = not in cartons)']
        ];
    }


    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $event->sheet->getDelegate()->getStyle('A1:C1')->getFont()->setBold(true);
            }
        ];
    }
}
