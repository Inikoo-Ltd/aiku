<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 30 Dec 2023 21:59:07 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Exports\HumanResources;

use App\Models\HumanResources\Workplace;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class WorkplacesExport implements FromQuery, WithMapping, ShouldAutoSize, WithHeadings
{
    public function __construct(private readonly int $organisationId)
    {
    }

    public function query(): Relation|\Illuminate\Database\Eloquent\Builder|Workplace|Builder
    {
        return Workplace::query()->where('organisation_id', $this->organisationId)->with('timezone');
    }

    /** @var Workplace $row */
    public function map($row): array
    {
        return [
            $row->id,
            $row->slug,
            $row->name,
            $row->type->value,
            $row->timezone?->name,
            implode(', ', array_filter([$row->location[2] ?? null, $row->location[1] ?? null]))
        ];
    }

    public function headings(): array
    {
        return [
            '#',
            'Slug',
            'Name',
            'Type',
            'Timezone',
            'Location'
        ];
    }
}
