<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 04 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Exports\Reports;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;

/**
 * HELP-5112: what keeps the margin after materials from covering everything sold in the period, biggest revenue first: SKOs
 * we make with no recipe, with a raw material that has no cost or with a recipe far from the stock cost, and the raw materials of the recipes sold that have no
 * cost or a cost per unit high enough to check (a price per pack typed as a price per unit).
 */
class CostOfGoodsSoldCostsToFixExport implements FromCollection, WithHeadings, WithMapping, ShouldAutoSize, WithTitle
{
    public const float RAW_MATERIAL_UNIT_COST_TO_CHECK = 100;

    public function __construct(
        protected int $organisationId,
        protected string $startDate,
        protected string $endDate,
    ) {
    }

    public function title(): string
    {
        return 'Costs to fix';
    }

    public function collection(): Collection
    {
        $lines = new CostOfGoodsSoldByProductExport($this->organisationId, $this->startDate, $this->endDate);

        return collect(DB::connection('aiku_no_sticky')->select(
            $lines->linesSql().",
            sold as (
                select org_stock_id, recipe_status, sum(revenue) as revenue from lines group by 1, 2
            ),
            sold_recipe_materials as (
                select distinct sold.org_stock_id, sold.revenue, material.id as raw_material_id
                from sold
                join artefacts on artefacts.org_stock_id = sold.org_stock_id and artefacts.state = 'active' and artefacts.deleted_at is null
                join artefacts_manufacture_tasks step on step.artefact_id = artefacts.id
                join recipe_step_raw_materials step_material on step_material.artefact_manufacture_task_id = step.id
                join raw_materials material on material.id = step_material.raw_material_id
            )
            select 'SKO' as kind, os.code, os.name, sold.recipe_status as issue, null::numeric as unit_cost, null as unit, sold.revenue, 1 as products
            from sold
            join org_stocks os on os.id = sold.org_stock_id
            where sold.recipe_status in ('no_recipe', 'unpriced_material', 'recipe_out_of_range')
            union all
            select 'Raw material', material.code, material.description, case when material.deleted_at is not null or coalesce(material.unit_cost, 0) <= 0 then 'no_cost' else 'cost_to_check' end,
                material.unit_cost, material.unit, sum(used.revenue), count(*)
            from sold_recipe_materials used
            join raw_materials material on material.id = used.raw_material_id
            where material.deleted_at is not null or coalesce(material.unit_cost, 0) <= 0 or material.unit_cost > ".self::RAW_MATERIAL_UNIT_COST_TO_CHECK."
            group by material.id
            order by revenue desc nulls last
            ",
            $lines->bindings()
        ));
    }

    public function headings(): array
    {
        return ['What', 'Code', 'Name', 'Issue', 'Unit cost', 'Unit', 'Revenue in the period', 'SKOs sold that use it'];
    }

    public function map($row): array
    {
        return [
            $row->kind,
            $row->code,
            $row->name,
            match ($row->issue) {
                'no_recipe'           => 'Made by us, no recipe',
                'unpriced_material'   => 'Recipe has a raw material without cost',
                'recipe_out_of_range' => 'Recipe cost under half or over double the stock cost: check its quantities',
                'no_cost'             => 'No cost',
                default               => 'Cost per unit over '.self::RAW_MATERIAL_UNIT_COST_TO_CHECK.': check it is not a pack price',
            },
            $row->unit_cost === null ? null : round((float) $row->unit_cost, 4),
            $row->unit,
            round((float) $row->revenue, 2),
            $row->kind === 'SKO' ? null : (int) $row->products,
        ];
    }
}
