<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Tue, 20 Jun 2023 15:21:51 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Exports\Inventory;

use App\Models\Goods\StockFamily;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class StockFamiliesExport implements FromQuery, WithMapping, ShouldAutoSize, WithHeadings
{
    public function __construct(private readonly ?int $organisationId = null)
    {
    }

    public function query(): Relation|\Illuminate\Database\Eloquent\Builder|StockFamily|Builder
    {
        return StockFamily::query()->when(
            $this->organisationId,
            fn ($query) => $query->whereHas('orgStockFamilies', fn ($query) => $query->where('organisation_id', $this->organisationId))
        );
    }

    /** @var StockFamily $row */
    public function map($row): array
    {
        return [
            $row->id,
            $row->slug,
            $row->state->value,
            $row->name,
            $row->created_at
        ];
    }

    public function headings(): array
    {
        return [
            '#',
            'Slug',
            'Value',
            'Name',
            'Created At'
        ];
    }
}
