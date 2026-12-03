<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 03 Dec 2026 19:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Reports;

use App\Models\Helpers\Country;
use App\Models\SysAdmin\Organisation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Kg per month of packaging, non-packaging materials, batteries and electronics in what an organisation sold in its
 * own country, exported or received from suppliers, split into products from EU and non-EU countries.
 *
 * The country is the trade unit's country of origin, or the country of the supplier: for goods received the one they
 * came from, for goods sold the one the SKO was last received from. Batteries and electronics are the gross weight of
 * the products that contain them, as trade units record only the battery type and the WEEE category.
 */
class GetEprMonthlyCompliance
{
    use AsAction;

    public const array FLOWS = [
        'sold'     => ['sold_domestic'],
        'exported' => ['exported'],
        'received' => ['bought_domestic', 'imported', 'purchase_unknown_origin'],
    ];

    public const array TIERS = ['packaging', 'non_packaging', 'batteries', 'electronics'];

    /**
     * @return array<string, mixed>
     */
    public function handle(Organisation $organisation, Carbon $from, Carbon $to, string $flow = 'sold', string $countryBy = 'origin'): array
    {
        $flow      = array_key_exists($flow, self::FLOWS) ? $flow : 'sold';
        $countryBy = $countryBy === 'supplier' ? 'supplier' : 'origin';

        $activities = implode(', ', array_map(fn (string $activity) => DB::getPdo()->quote($activity), self::FLOWS[$flow]));
        $euCodes    = implode(', ', array_map(fn (string $code) => DB::getPdo()->quote($code), Country::getCountryCodesInEU()));
        $countrySql = match (true) {
            $countryBy === 'origin' => 'tu.origin_country_id',
            $flow === 'received'    => 'l.counterparty_country_id',
            default                 => 'supplier.country_id',
        };

        $rows = DB::select(
            <<<SQL
            WITH supplier AS (
                SELECT DISTINCT ON (org_stock_id) org_stock_id, counterparty_country_id AS country_id
                FROM epr_flow_lines
                WHERE organisation_id = :supplier_organisation_id AND org_stock_id IS NOT NULL AND activity IN ('bought_domestic', 'imported')
                ORDER BY org_stock_id, date DESC
            ), lines AS (
                SELECT to_char(l.date, 'YYYY-MM') AS month, l.quantity, tu.gross_weight, tu.compliance, tu.packaging_family_id, $countrySql AS country_id
                FROM epr_flow_lines l
                JOIN trade_units tu ON tu.id = l.trade_unit_id
                LEFT JOIN org_stocks os ON os.id = l.org_stock_id
                LEFT JOIN supplier ON supplier.org_stock_id = l.org_stock_id
                WHERE l.organisation_id = :organisation_id AND l.date BETWEEN :from AND :to AND l.activity IN ($activities)
                  AND NOT COALESCE(os.is_shipment_packaging, FALSE)
            ), packaging AS (
                SELECT fhc.packaging_family_id, SUM(pc.weight_g * fhc.quantity_per_unit) AS weight_g
                FROM packaging_family_has_components fhc
                JOIN packaging_components pc ON pc.id = fhc.packaging_component_id
                JOIN packaging_families pf ON pf.id = fhc.packaging_family_id AND NOT pf.is_product_itself
                WHERE pc.weight_g > 0
                GROUP BY fhc.packaging_family_id
            )
            SELECT lines.month,
                CASE WHEN c.id IS NULL THEN 'unknown' WHEN c.code IN ($euCodes) THEN 'eu' ELSE 'non_eu' END AS region,
                SUM(lines.quantity * packaging.weight_g) / 1000 AS packaging,
                SUM(lines.quantity * (SELECT SUM(m.value::numeric) FROM jsonb_each_text(COALESCE(lines.compliance->'non_packaging_materials', '{}'::jsonb)) m)) / 1000 AS non_packaging,
                SUM(lines.quantity * lines.gross_weight) FILTER (WHERE lines.compliance->'batteries'->>'type' IS NOT NULL) / 1000 AS batteries,
                SUM(lines.quantity * lines.gross_weight) FILTER (WHERE lines.compliance->'electronics'->>'category' IS NOT NULL) / 1000 AS electronics
            FROM lines
            LEFT JOIN packaging ON packaging.packaging_family_id = lines.packaging_family_id
            LEFT JOIN countries c ON c.id = lines.country_id
            GROUP BY 1, 2
            ORDER BY 1
            SQL,
            ['supplier_organisation_id' => $organisation->id, 'organisation_id' => $organisation->id, 'from' => $from->toDateString(), 'to' => $to->toDateString()]
        );

        $months = [];
        foreach ($rows as $row) {
            foreach (self::TIERS as $tier) {
                $months[$row->month][$tier][$row->region] = round((float)$row->{$tier}, 3);
            }
        }

        return [
            'from'       => $from->toDateString(),
            'to'         => $to->toDateString(),
            'flow'       => $flow,
            'country_by' => $countryBy,
            'months'     => collect($months)->map(fn (array $tiers, string $month) => [
                'month' => $month,
                'tiers' => collect(self::TIERS)->map(fn (string $tier) => [
                    'tier'    => $tier,
                    'eu'      => $tiers[$tier]['eu'] ?? 0.0,
                    'non_eu'  => $tiers[$tier]['non_eu'] ?? 0.0,
                    'unknown' => $tiers[$tier]['unknown'] ?? 0.0,
                ])->all(),
            ])->values()->all(),
        ];
    }
}
