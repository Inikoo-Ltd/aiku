<?php

namespace App\Actions\Dispatching\DeliveryNote\UI\Traits;

use App\Models\Dispatching\DeliveryNote;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

trait WithDeliveryNoteTariffCodesQuery
{
    protected function getTariffCodesBaseQuery(DeliveryNote $deliveryNote): Builder
    {
        return $this->getTariffCodesQueryForDeliveryNotes([$deliveryNote->id], $deliveryNote->organisation_id);
    }

    /**
     * Free lines (gold reward gifts, promotions) are left out, as on the export invoice: customs only declare goods with a value (HELP-5152).
     *
     * @param array<int, int> $deliveryNoteIds
     * @param string $quantity column counted: required for a note being worked on, packed for goods on a truck (HELP-4482)
     */
    protected function getTariffCodesQueryForDeliveryNotes(array $deliveryNoteIds, int $organisationId, string $quantity = 'quantity_required'): Builder
    {
        // ponytail: an org stock with several trade units would be counted once per tariff code row
        // (units and amount inflated). No such org stock exists, split the quantity if one ever does.
        $origin     = 'COALESCE(c.code, tu.country_of_origin)';
        $incomplete = "(tu.tariff_code IS NULL OR $origin IS NULL)";
        $tariffCode = "COALESCE(left(replace(tu.tariff_code, ' ', ''), 6) || tco.national_extension, tu.tariff_code)";
        $share      = $this->getTransactionShareSql($quantity);

        return DB::table('delivery_note_items as dni')
            ->leftJoin('model_has_trade_units as mhtu', function ($join) {
                $join->on('mhtu.model_id', '=', 'dni.org_stock_id')
                    ->where('mhtu.model_type', 'OrgStock');
            })
            ->leftJoin('trade_units as tu', 'tu.id', '=', 'mhtu.trade_unit_id')
            ->leftJoin('trade_unit_tariff_code_overrides as tco', function ($join) use ($organisationId) {
                $join->on('tco.trade_unit_id', '=', 'tu.id')
                    ->where('tco.organisation_id', $organisationId);
            })
            ->leftJoin('org_stocks as os', 'os.id', '=', 'dni.org_stock_id')
            ->leftJoin('countries as c', 'c.id', '=', 'tu.origin_country_id')
            ->leftJoin('tariff_codes as tc', 'tc.hs_code', '=', DB::raw("left(regexp_replace(tu.tariff_code, '\\D', '', 'g'), 6)"))
            ->leftJoinLateral(
                DB::table('tariff_codes as tcn')
                    ->select(['tcn.name', 'tcn.name_i8n'])
                    ->whereNotNull('tcn.name')
                    ->where(function ($query) use ($tariffCode) {
                        $query->whereRaw("left(tcn.hs_code, 8) = left(regexp_replace($tariffCode, '\\D', '', 'g'), 8)")
                            ->orWhereRaw("tcn.hs_code = left(regexp_replace($tariffCode, '\\D', '', 'g'), 6)");
                    })
                    ->orderByDesc('tcn.level')
                    ->limit(1),
                'tcn'
            )
            ->leftJoin('transactions as t', 't.id', '=', 'dni.transaction_id')
            ->leftJoinSub($this->getTransactionPartsQuery($deliveryNoteIds, $quantity), 'tp', 'tp.transaction_id', '=', 'dni.transaction_id')
            ->whereIn('dni.delivery_note_id', $deliveryNoteIds)
            ->where(fn ($query) => $query->whereNull('t.id')->orWhere('t.net_amount', '!=', 0))
            ->groupBy(
                DB::raw("CASE WHEN $incomplete THEN NULL ELSE $tariffCode END"),
                DB::raw("CASE WHEN $incomplete THEN NULL ELSE $origin END")
            )
            ->select([
                DB::raw("CASE WHEN $incomplete THEN NULL ELSE $tariffCode END as tariff_code"),
                DB::raw("bool_or($incomplete) as is_incomplete"),
                DB::raw("COALESCE(MAX(tcn.name) FILTER (WHERE NOT $incomplete), MAX(tc.description) FILTER (WHERE NOT $incomplete)) as description"),
                DB::raw("COALESCE(MAX(tcn.name_i8n->>'sk') FILTER (WHERE NOT $incomplete), MAX(tcn.name) FILTER (WHERE NOT $incomplete), MAX(tc.description_i8n->>'sk') FILTER (WHERE NOT $incomplete), MAX(tc.description) FILTER (WHERE NOT $incomplete)) as description_sk"),
                DB::raw("COALESCE(MAX(tcn.name_i8n->>'es') FILTER (WHERE NOT $incomplete), MAX(tcn.name) FILTER (WHERE NOT $incomplete), MAX(tc.description_i8n->>'es') FILTER (WHERE NOT $incomplete), MAX(tc.description) FILTER (WHERE NOT $incomplete)) as description_es"),
                DB::raw("CASE WHEN $incomplete THEN NULL ELSE $origin END as origin"),
                DB::raw('MAX(c.name) as origin_name'),
                DB::raw("bool_or(tu.un_number IS NOT NULL AND tu.un_number <> 'None') as dg"),
                DB::raw("string_agg(DISTINCT tu.un_number, ', ') FILTER (WHERE tu.un_number IS NOT NULL AND tu.un_number <> 'None') as un_numbers"),
                DB::raw("string_agg(DISTINCT os.code, ', ' ORDER BY os.code) FILTER (WHERE os.code IS NOT NULL) as parts"),
                DB::raw('COUNT(DISTINCT os.code) as num_parts'),
                DB::raw("jsonb_agg(DISTINCT jsonb_build_object(
                    'part', os.code,
                    'org_stock_slug', os.slug,
                    'trade_unit_slug', tu.slug,
                    'trade_unit_code', tu.code,
                    'trade_unit_name', tu.name,
                    'missing_tariff_code', tu.tariff_code IS NULL,
                    'missing_origin', $origin IS NULL
                )) FILTER (WHERE $incomplete) as offenders"),
                DB::raw("COALESCE(SUM(dni.$quantity), 0) as units"),
                DB::raw("ROUND(COALESCE(SUM(tu.gross_weight * mhtu.quantity * dni.$quantity), 0)::numeric / 1000, 3) as weight"),
                DB::raw("ROUND(COALESCE(SUM(tu.net_weight * mhtu.quantity * dni.$quantity), 0)::numeric / 1000, 3) as net_weight"),
                DB::raw("ROUND(COALESCE(SUM(t.net_amount * $share), 0)::numeric, 2) as amount"),
            ]);
    }

    /**
     * A product made of several parts (HELP-3131: roller + pouch) has one transaction but one delivery note
     * item per part, so the transaction amount is split between the parts. Per transaction the best basis
     * every part has is used: its own selling price, else supplier cost, else stock value, else the quantities, else equal shares.
     *
     * @return array<string, string>
     */
    protected function getPartValueSources(): array
    {
        return [
            'price' => 'sku_commercial_value',
            'cost'  => 'current_supplier_sku_cost',
            'value' => 'sku_value',
        ];
    }

    protected function getTransactionShareSql(string $quantity = 'quantity_required'): string
    {
        $cases = '';
        foreach ($this->getPartValueSources() as $key => $column) {
            $cases .= " WHEN tp.all_have_$key AND tp.{$key}_sum > 0 THEN dni.$quantity * os.$column / tp.{$key}_sum";
        }

        return "CASE$cases WHEN tp.quantity_sum > 0 THEN dni.$quantity / tp.quantity_sum ELSE 1.0 / COALESCE(tp.parts_count, 1) END";
    }

    /**
     * @param array<int, int> $deliveryNoteIds
     */
    protected function getTransactionPartsQuery(array $deliveryNoteIds, string $quantity = 'quantity_required'): Builder
    {
        $selects = ['x.transaction_id', DB::raw('COUNT(*) as parts_count'), DB::raw("SUM(x.$quantity) as quantity_sum")];
        foreach ($this->getPartValueSources() as $key => $column) {
            $selects[] = DB::raw("bool_and(COALESCE(xos.$column, 0) > 0) as all_have_$key");
            $selects[] = DB::raw("SUM(x.$quantity * COALESCE(xos.$column, 0)) as {$key}_sum");
        }

        return DB::table('delivery_note_items as x')
            ->leftJoin('org_stocks as xos', 'xos.id', '=', 'x.org_stock_id')
            ->whereIn('x.delivery_note_id', $deliveryNoteIds)
            ->groupBy('x.transaction_id')
            ->select($selects);
    }
}
