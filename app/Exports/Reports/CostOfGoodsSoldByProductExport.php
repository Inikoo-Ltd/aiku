<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 04 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Exports\Reports;

use App\Actions\Maintenance\Inventory\OrgStockMovement\RebuildMissingPickedOrgStockMovements;
use App\Actions\Production\Artefact\GetArtefactsCostCompleteness;
use App\Actions\Production\JobOrder\GetJobOrderItemRecipeCost;
use App\Actions\Traits\WithMarginData;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;

/**
 * HELP-5112: margin of what was sold, line by line, rather than of what was picked in the month. A sale line's cost is the
 * cost of the picks of its delivery note, including the ones org_stock_movement:rebuild_missing_picks wrote back for it; whatever its picks do not cover of the quantity that left (dispatched, or packed when
 * the note was invoiced before it was marked dispatched) is estimated at that
 * SKO's average pick cost in the month (else its stock value) and reported apart, which fills the months whose Aurora picks
 * never reached aiku. A line with nothing to cost it by is counted as revenue without cost and kept out of the margin.
 * Materials cost is the recipe of the SKOs we make (raw materials only, at today's raw material prices) and the stock cost
 * of the SKOs we buy. SKOs made without a recipe, with an unpriced material, or whose recipe is outside the range production
 * trusts against the SKO's stock cost (GetJobOrderItemRecipeCost: a recipe written per carton for a SKO of one) have none.
 */
class CostOfGoodsSoldByProductExport implements FromCollection, WithHeadings, WithMapping, WithColumnWidths, WithTitle
{
    use WithMarginData;

    public const string BY_MONTH = 'month';

    public const string BY_FAMILY = 'family';

    public const string BY_PRODUCT = 'product';

    private const array SUMMED = ['revenue', 'costed_revenue', 'picked_cost', 'estimated_cost', 'materials_revenue', 'materials_cost'];

    public function __construct(
        protected int $organisationId,
        protected string $startDate,
        protected string $endDate,
        protected string $groupBy = self::BY_PRODUCT,
        protected ?Collection $productRows = null,
    ) {
    }

    public function title(): string
    {
        return 'Margin by '.$this->groupBy;
    }

    /**
     * Every sheet adds up the rows of each product and month, so a workbook runs the line query once. The product sheet
     * covers the whole period, one row per product: a year of products by month is too many rows to write in a request.
     */
    public function collection(): Collection
    {
        $this->productRows ??= $this->queryProductRows();

        return $this->productRows
            ->groupBy(fn (object $row) => implode('|', array_map(fn (string $key) => $row->$key, $this->keys())))
            ->map(function (Collection $rows) {
                $first = $rows->first();
                $row   = (object) array_combine($this->keys(), array_map(fn (string $key) => $first->$key, $this->keys()));
                foreach (self::SUMMED as $column) {
                    $row->$column = $rows->sum(fn (object $productRow) => (float) $productRow->$column);
                }

                return $row;
            })
            ->sortKeys()
            ->values();
    }

    public function queryProductRows(): Collection
    {
        $columns = 'month, shop, family_code, product_code, product_name';

        return collect(DB::connection('aiku_no_sticky')->select(
            $this->linesSql()."
            select $columns,
                sum(revenue) as revenue,
                sum(revenue) filter (where is_costed) as costed_revenue,
                sum(picked_cost) filter (where is_costed) as picked_cost,
                sum(estimated_cost) filter (where is_costed) as estimated_cost,
                sum(revenue) filter (where materials_cost is not null) as materials_revenue,
                sum(materials_cost) as materials_cost
            from lines
            group by $columns
            order by $columns
            ",
            $this->bindings()
        ));
    }

    /**
     * @return array<string, int|string>
     */
    public function bindings(): array
    {
        return [
            'organisation_id' => $this->organisationId,
            'start'           => $this->startDate,
            'end'             => $this->endDate,
        ];
    }

    /**
     * One row per sale line and SKO, with its revenue, costs and the SKO's recipe status, as a `lines` CTE.
     */
    public function linesSql(): string
    {
        $pickCost = $this->movementCostSql('it');
        $status   = GetArtefactsCostCompleteness::statusSql();

        $currentCost = 'coalesce(nullif(os.sku_value, 0), nullif(os.lpp_per_sku, 0), recipes.unit_cost * greatest(1, trunc(coalesce(os.packed_in, 0))))';
        $minRatio    = GetJobOrderItemRecipeCost::MIN_CURRENT_COST_RATIO;
        $maxRatio    = GetJobOrderItemRecipeCost::MAX_CURRENT_COST_RATIO;
        $rebuiltMarker = RebuildMissingPickedOrgStockMovements::MARKER;

        return "
            with month_pick_cost as (
                select org_stock_id, date_trunc('month', date)::date as month, sum(-org_amount) / nullif(sum(-quantity), 0) as unit_cost
                from org_stock_movements
                where organisation_id = :organisation_id and type = 'picked' and org_amount <> 0
                  and date >= date_trunc('month', cast(:start as date)) and date < cast(:end as date) + 1
                group by 1, 2
            ),
            rebuilt_picks as (
                select dni.transaction_id, dni.org_stock_id, sum(-osm.org_amount) as cost, sum(-osm.quantity) as quantity
                from org_stock_movements osm
                join delivery_note_items dni on dni.id = (osm.data->>'delivery_note_item_id')::bigint
                where osm.organisation_id = :organisation_id and osm.type = 'picked' and osm.org_amount <> 0 and osm.data->>'rebuilt' = '$rebuiltMarker'
                  and osm.date >= cast(:start as date) - interval '3 months' and osm.date < cast(:end as date) + interval '3 months'
                group by 1, 2
            ),
            recipes as (
                select distinct on (artefacts.org_stock_id) artefacts.org_stock_id, $status as status,
                    (select sum(step_material.quantity_per_unit * material.unit_cost)
                     from artefacts_manufacture_tasks step
                     join recipe_step_raw_materials step_material on step_material.artefact_manufacture_task_id = step.id
                     join raw_materials material on material.id = step_material.raw_material_id
                     where step.artefact_id = artefacts.id
                       and (material.org_stock_id is null or material.org_stock_id <> artefacts.org_stock_id)) as unit_cost
                from artefacts
                where artefacts.organisation_id = :organisation_id and artefacts.state = 'active' and artefacts.deleted_at is null and artefacts.org_stock_id is not null
                order by artefacts.org_stock_id, artefacts.id desc
            ),
            sale_lines as (
                select date_trunc('month', it.date)::date as month, shops.code as shop,
                    coalesce(family.code, 'No family') as family_code, coalesce(products.code, os.code) as product_code, coalesce(products.name, os.name) as product_name,
                    b.org_stock_id,
                    case
                        when recipes.status in ('complete', 'no_labour') and (coalesce(recipes.unit_cost, 0) <= 0 or recipes.unit_cost * greatest(1, trunc(coalesce(os.packed_in, 0))) not between $minRatio * $currentCost and $maxRatio * $currentCost) then 'recipe_out_of_range'
                        else recipes.status
                    end as recipe_status,
                    recipes.unit_cost * greatest(1, trunc(coalesce(os.packed_in, 0))) as recipe_sku_cost,
                    case when os.organisation_id = it.organisation_id then b.org_net_amount else b.net_amount * it.org_exchange end as revenue,
                    invoices.type = 'refund' as is_refund,
                    coalesce(it.quantity / nullif(t.quantity_ordered, 0), 1) as share,
                    dispatched.quantity as dispatched,
                    case when picked.cost is not null or rebuilt_picks.cost is not null then coalesce(picked.cost, 0) + coalesce(rebuilt_picks.cost, 0) end as picked_cost,
                    coalesce(picked.quantity, 0) + coalesce(rebuilt_picks.quantity, 0) as picked_quantity,
                    coalesce(month_pick_cost.unit_cost, nullif(os.sku_value, 0), nullif(os.lpp_per_sku, 0)) as estimate_unit_cost
                from invoice_transaction_has_org_stocks b
                join invoice_transactions it on it.id = b.invoice_transaction_id
                join invoices on invoices.id = it.invoice_id
                join org_stocks os on os.id = b.org_stock_id
                left join shops on shops.id = it.shop_id
                left join transactions t on t.id = it.transaction_id
                left join products on it.model_type = 'Product' and products.id = it.model_id
                left join product_categories family on family.id = products.family_id
                left join recipes on recipes.org_stock_id = b.org_stock_id
                left join rebuilt_picks on rebuilt_picks.transaction_id = it.transaction_id and rebuilt_picks.org_stock_id = b.org_stock_id
                left join month_pick_cost on month_pick_cost.org_stock_id = b.org_stock_id and month_pick_cost.month = date_trunc('month', it.date)::date
                left join lateral (
                    select coalesce(sum(greatest(coalesce(dni.quantity_dispatched, 0), coalesce(dni.quantity_packed, 0))), 0) as quantity
                    from delivery_note_items dni
                    where dni.transaction_id = it.transaction_id and dni.org_stock_id = b.org_stock_id and dni.state <> 'cancelled'
                ) dispatched on true
                left join lateral (
                    select sum($pickCost) as cost, sum(abs(osm.quantity)) as quantity
                    from delivery_note_items dni
                    join pickings pk on pk.delivery_note_item_id = dni.id
                    join org_stock_movements osm on osm.id = pk.org_stock_movement_id
                    where dni.transaction_id = it.transaction_id and dni.org_stock_id = b.org_stock_id and osm.org_amount <> 0
                ) picked on true
                where it.organisation_id = :organisation_id and it.deleted_at is null and invoices.deleted_at is null and invoices.in_process = false
                  and it.date >= cast(:start as date) and it.date < cast(:end as date) + 1
            ),
            costed_lines as (
                select *,
                    case when is_refund then 0 else coalesce(picked_cost, 0) * share end as line_picked_cost,
                    case when is_refund then 0 else greatest(dispatched - picked_quantity, 0) * share * estimate_unit_cost end as line_estimated_cost,
                    is_refund or (dispatched > 0 or picked_cost is not null) and (dispatched <= picked_quantity or estimate_unit_cost is not null) as is_costed
                from sale_lines
            ),
            lines as (
                select month, shop, family_code, product_code, product_name, org_stock_id, recipe_status, revenue, is_costed,
                    line_picked_cost as picked_cost, coalesce(line_estimated_cost, 0) as estimated_cost,
                    case
                        when is_refund then 0
                        when recipe_status is null and is_costed then line_picked_cost + coalesce(line_estimated_cost, 0)
                        when recipe_status in ('complete', 'no_labour') and dispatched > 0 then dispatched * share * recipe_sku_cost
                    end as materials_cost
                from costed_lines
            )
        ";
    }

    public function headings(): array
    {
        $metrics = [
            'Revenue', 'Revenue costed', 'Cost from picks', 'Cost estimated', 'Cost', 'Gross profit', 'Margin %', 'Revenue without cost',
            'Revenue with materials cost', 'Materials cost', 'Margin after materials %', 'Revenue without materials cost',
        ];

        return match ($this->groupBy) {
            self::BY_MONTH  => ['Month', ...$metrics],
            self::BY_FAMILY => ['Month', 'Shop', 'Family', ...$metrics],
            default         => ['Shop', 'Family', 'Product code', 'Product', ...$metrics],
        };
    }

    public function map($row): array
    {
        $revenue          = (float) $row->revenue;
        $costedRevenue    = (float) $row->costed_revenue;
        $cost             = (float) $row->picked_cost + (float) $row->estimated_cost;
        $materialsRevenue = (float) $row->materials_revenue;
        $materialsCost    = (float) $row->materials_cost;

        $metrics = [
            round($revenue, 2),
            round($costedRevenue, 2),
            round((float) $row->picked_cost, 2),
            round((float) $row->estimated_cost, 2),
            round($cost, 2),
            round($costedRevenue - $cost, 2),
            $costedRevenue > 0 ? round(100 * ($costedRevenue - $cost) / $costedRevenue, 1) : null,
            round($revenue - $costedRevenue, 2),
            round($materialsRevenue, 2),
            round($materialsCost, 2),
            $materialsRevenue > 0 ? round(100 * ($materialsRevenue - $materialsCost) / $materialsRevenue, 1) : null,
            round($revenue - $materialsRevenue, 2),
        ];

        $labels = array_map(fn (string $key) => match ($key) {
            'month' => substr($row->month, 0, 7),
            'shop'  => $row->shop ?? 'No shop',
            default => $row->$key,
        }, $this->keys());

        return [...$labels, ...$metrics];
    }

    /**
     * Fixed widths: auto-sizing a year of product rows takes longer than the request may run.
     *
     * @return array<string, int>
     */
    public function columnWidths(): array
    {
        $labels = ['month' => 9, 'shop' => 10, 'family_code' => 14, 'product_code' => 16, 'product_name' => 40];
        $widths = array_map(fn (string $key) => $labels[$key], $this->keys());
        $widths = array_merge($widths, array_fill(0, 12, 16));

        return array_combine(array_map(fn (int $index) => \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($index + 1), array_keys($widths)), $widths);
    }

    /**
     * @return list<string>
     */
    private function keys(): array
    {
        return match ($this->groupBy) {
            self::BY_MONTH  => ['month'],
            self::BY_FAMILY => ['month', 'shop', 'family_code'],
            default         => ['shop', 'family_code', 'product_code', 'product_name'],
        };
    }
}
