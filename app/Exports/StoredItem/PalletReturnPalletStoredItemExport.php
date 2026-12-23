<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 11 Jul 2023 12:40:17 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Exports\StoredItem;

use App\Models\Fulfilment\FulfilmentCustomer;
use App\Enums\Fulfilment\StoredItem\StoredItemStateEnum;
use App\Models\Fulfilment\StoredItem;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class PalletReturnPalletStoredItemExport implements FromQuery, WithHeadings, ShouldAutoSize, WithMapping
{
    use Exportable;

    protected $fulfilmentCustomer;

    public function __construct(FulfilmentCustomer $fulfilmentCustomer)
    {
        $this->fulfilmentCustomer = $fulfilmentCustomer;
    }

    public function query(): Builder
    {
        return StoredItem::query()
            ->where('fulfilment_customer_id', $this->fulfilmentCustomer->id)
            ->where('state', '!=', StoredItemStateEnum::DISCONTINUED)
            ->where('total_quantity', '>', 0)
            ->orderBy('reference');
    }

    public function map($row): array
    {
        /** @var StoredItem $row */
        return [
            $row->reference,
            $row->total_quantity,
            null,
        ];
    }

    public function headings(): array
    {
        return [
            'Reference',
            'Stock',
            'Quantity',
        ];
    }
}
