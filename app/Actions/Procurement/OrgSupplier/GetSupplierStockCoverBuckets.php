<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 31 Aug 2026 Malaga, Spain
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Procurement\OrgSupplier;

use App\Models\Inventory\OrgStockHasOrgSupplierProduct;
use App\Actions\Procurement\GetOrganisationStockCoverBuckets;
use App\Enums\Catalogue\HealthRankEnum;
use App\Enums\Inventory\OrgStock\OrgStockStateEnum;
use App\Enums\Procurement\OrgSupplierProduct\OrgSupplierProductStateEnum;
use App\Enums\Procurement\ShoppingListItem\ShoppingListItemStateEnum;
use App\Models\Procurement\OrgSupplier;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsObject;

class GetSupplierStockCoverBuckets
{
    use AsObject;

    public const BUCKETS = [
        'out'    => ['label' => 'Out of stock', 'tone' => 'red-deep'],
        'w1'     => ['label' => 'Doomed: gone before any delivery lands', 'tone' => 'red'],
        'w2'     => ['label' => 'Critical: out within :days days', 'tone' => 'orange'],
        'w3'     => ['label' => 'Danger: out within :days days', 'tone' => 'amber'],
        'w4'     => ['label' => 'Watch: out within :days days', 'tone' => 'yellow'],
        'ok'     => ['label' => 'Covered', 'tone' => 'green'],
        'dead'   => ['label' => 'Dead stock', 'tone' => 'gray'],
        'never'  => ['label' => 'We never stocked', 'tone' => 'violet'],
    ];

    public function bucketLabel(string $bucket, int $leadDays): string
    {
        $edges = ['w2' => 2, 'w3' => 3, 'w4' => 4];

        return __(self::BUCKETS[$bucket]['label'], ['days' => ($edges[$bucket] ?? 1) * $leadDays]);
    }

    /**
     * Per-row lead time, the same order the ordering card reads it: the SKO's own, the supplier product's, then the supplier median.
     */
    public function leadDaysExpression(int $leadDays): string
    {
        return "coalesce(os.measured_lead_time_days, os.estimated_lead_time_days, sp.measured_lead_time_days, sp.estimated_lead_time_days, $leadDays)";
    }

    private function bucketExpression(int $leadDays, string $draftOrderSkos = '0'): string
    {
        $lead       = $this->leadDaysExpression($leadDays);
        $understock = "coalesce((stock_families.data->'stock_cover'->>'understock_days')::int, 2 * $lead)";

        return "case
            when os.id is null then 'never'
            when os.state <> '".OrgStockStateEnum::ACTIVE->value."' then 'dead'
            ".GetOrganisationStockCoverBuckets::outOfStockCase('os', 's', GetOrganisationStockCoverBuckets::make()->overstockDaysExpression())."
            else ".GetOrganisationStockCoverBuckets::bucketOnCoverDaysExpression('os', 's', "greatest(4 * $lead, $understock)", "
                ".GetOrganisationStockCoverBuckets::atRiskCases($lead, $understock, GetOrganisationStockCoverBuckets::make()->overstockDaysExpression(), "4 * $lead")."
                when coalesce(s.predicted_daily_usage, 0) = 0 and s.stock_value > 0 then 'dead'
                else 'ok'", draftOrderSkos: $draftOrderSkos).' end';
    }

    /**
     * Everything this supplier can sell us and we would still order from it (no other supplier preferred for the SKO), with the org stock it feeds alongside it when we carry it.
     */
    public function scopedQuery(OrgSupplier $orgSupplier): Builder
    {
        return DB::table('org_supplier_products as p')
            ->join('supplier_products as sp', 'sp.id', 'p.supplier_product_id')
            ->leftJoin('org_stocks as os', function ($join) use ($orgSupplier) {
                $join->on('os.id', '=', DB::raw('(select link.org_stock_id
                        from org_stock_has_org_supplier_products link
                        where link.org_supplier_product_id = p.id and link.status
                        order by link.local_priority desc nulls last, link.id
                        limit 1)'))
                    ->where('os.organisation_id', $orgSupplier->organisation_id);
            })
            ->leftJoin('org_stock_stats as s', 's.org_stock_id', 'os.id')
            ->leftJoin('stocks', 'stocks.id', 'os.stock_id')
            ->leftJoin('stock_families', 'stock_families.id', 'stocks.stock_family_id')
            ->where('p.org_supplier_id', $orgSupplier->id)
            ->where('sp.supplier_id', $orgSupplier->supplier_id)
            ->where('p.is_available', true)
            ->where('p.state', OrgSupplierProductStateEnum::ACTIVE->value)
            ->where('sp.is_available', true)
            ->whereNull('sp.deleted_at')
            ->whereRaw('not '.self::outrankedSql());
    }

    /**
     * SQL true when another supplier is preferred for the SKO of a scopedQuery() row: nothing new is ordered or planned from this one.
     */
    public static function outrankedSql(): string
    {
        return 'exists (select 1 from org_stock_has_org_supplier_products link
            where link.org_supplier_product_id = p.id and link.org_stock_id = os.id and link.status and '.OrgStockHasOrgSupplierProduct::outrankedSql('link').')';
    }

    /**
     * One row per product this supplier can sell us, with the stock group and rank it sits in. On a
     * draft purchase order's page, what that order holds counts as coming.
     */
    public function bucketsQuery(OrgSupplier $orgSupplier, ?int $draftPurchaseOrderId = null): Builder
    {
        $draftOrderSkos = $draftPurchaseOrderId ? GetOrganisationStockCoverBuckets::draftOrderSkosExpression('os', $draftPurchaseOrderId) : '0';

        return $this->scopedQuery($orgSupplier)
            ->selectRaw('p.id, os.health_rank, '.$this->bucketExpression(GetSupplierLeadTime::run($orgSupplier)['days'], $draftOrderSkos).' as bucket');
    }

    private function onShoppingListExpression(): string
    {
        return "exists (select 1 from shopping_list_items sli
            where sli.org_supplier_product_id = p.id
                and sli.state = '".ShoppingListItemStateEnum::OPEN->value."'
                and sli.deleted_at is null)";
    }

    /**
     * @return array{total: int, lead_time: array<string, mixed>, buckets: array<int, array<string, mixed>>}
     */
    public function handle(OrgSupplier $orgSupplier): array
    {
        $leadTime   = GetSupplierLeadTime::run($orgSupplier);
        $expression = $this->bucketExpression($leadTime['days']);

        $rows = $this->scopedQuery($orgSupplier)
            ->selectRaw("$expression as bucket,
                os.health_rank,
                count(*) as total,
                count(*) filter (where ".$this->onShoppingListExpression().") as on_list,
                count(*) filter (where coalesce(s.on_the_way_po_count, 0) > 0) as on_the_way,
                count(*) filter (where coalesce(s.on_the_way_po_count, 0) > 0 or ".$this->onShoppingListExpression().") as handled,
                coalesce(sum(s.stock_value), 0) as stock_value")
            ->groupByRaw("$expression, os.health_rank")
            ->get()
            ->groupBy('bucket');

        $buckets = collect(self::BUCKETS)->map(function ($meta, $bucket) use ($rows, $leadTime) {
            $bucketRows = $rows->get($bucket, collect());
            $byRank     = $bucketRows->keyBy('health_rank');

            return [
                'bucket'      => $bucket,
                'label'       => in_array($bucket, ['out', 'ok', 'dead', 'never'], true)
                    ? __($meta['label'])
                    : $this->bucketLabel($bucket, $leadTime['days']),
                'tone'        => $meta['tone'],
                'count'       => (int) $bucketRows->sum('total'),
                'on_list'     => (int) $bucketRows->sum('on_list'),
                'on_the_way'  => (int) $bucketRows->sum('on_the_way'),
                'untouched'   => (int) max(0, $bucketRows->sum('total') - $bucketRows->sum('handled')),
                'stock_value' => (float) $bucketRows->sum('stock_value'),
                'ranks'       => $bucket === 'never' ? [] : collect(HealthRankEnum::cases())->map(fn ($rank) => [
                    'rank'    => $rank->value,
                    'count'   => (int) ($byRank->get($rank->value)->total ?? 0),
                    'on_list' => (int) ($byRank->get($rank->value)->on_list ?? 0),
                ])->values()->all(),
            ];
        })->values()->all();

        return [
            'total'     => collect($buckets)->sum('count'),
            'lead_time' => $leadTime,
            'buckets'   => $buckets,
        ];
    }

    /**
     * @return array<int, int> org supplier product ids in the given bucket
     */
    public function orgSupplierProductIdsInBucket(OrgSupplier $orgSupplier, string $bucket, ?string $rank = null): array
    {
        return $this->scopedQuery($orgSupplier)
            ->whereRaw($this->bucketExpression(GetSupplierLeadTime::run($orgSupplier)['days']).' = ?', [$bucket])
            ->when($rank, fn ($query) => $query->where('os.health_rank', $rank))
            ->orderByRaw("case os.health_rank when 'A' then 1 when 'B' then 2 when 'C' then 3 when 'D' then 4 when 'Z' then 5 end nulls last")
            ->when(
                $bucket === 'dead',
                fn ($query) => $query->orderByDesc('s.stock_value'),
                fn ($query) => $query->orderByRaw('s.days_of_cover nulls last')
            )
            ->pluck('p.id')
            ->all();
    }
}
