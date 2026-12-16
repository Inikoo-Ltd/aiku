<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 03 Dec 2026 19:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Reports;

use App\Enums\Goods\TradeUnit\TradeUnitBatteryTypeEnum;
use App\Enums\Goods\TradeUnit\TradeUnitElectronicsCategoryEnum;
use App\Enums\Goods\TradeUnit\TradeUnitNonPackagingMaterialEnum;
use App\Models\Helpers\Country;
use App\Models\SysAdmin\Organisation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Kg per month of packaging, non-packaging materials, batteries and electronics in what an organisation sold in its
 * own country, exported or received from suppliers, split into products from EU and non-EU countries, and within each
 * of the four into the categories of the compliance return (packaging materials, non-packaging materials, battery types,
 * WEEE categories).
 *
 * The country is the trade unit's country of origin, or the country of the supplier: for goods received the one they
 * came from, for goods sold the one the SKO was last received from. Batteries and electronics are the gross weight of
 * the products that contain them, as trade units record only the battery type and the WEEE category.
 *
 * Packaging components record paper and cardboard as one material and a polymer for only some plastics, so the paper,
 * cardboard and moulded pulp lines and the XPS line stay empty: that weight is on "Paper or cardboard, not split" and
 * "Plastic, type not recorded".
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

    private const array NAMED_POLYMERS = ['pet', 'hdpe', 'pvc', 'ldpe', 'pp', 'ps', 'eps'];

    /**
     * The categories of each tier, in the order of the return, each with the group of the return it belongs to.
     *
     * @return array<string, array<string, array{label: string, group: string|null}>>
     */
    public static function categories(): array
    {
        $plastics = __('Plastics excluding PET');
        $paper    = __('Paper and cardboard');
        $metals   = __('Metals');

        $flat = fn (array $labels) => array_map(fn (string $label) => ['label' => $label, 'group' => null], $labels);

        return [
            'packaging'     => [
                'glass'                => ['label' => __('Glass'), 'group' => null],
                'pet'                  => ['label' => 'PET', 'group' => null],
                'hdpe'                 => ['label' => 'HDPE', 'group' => $plastics],
                'pvc'                  => ['label' => 'PVC', 'group' => $plastics],
                'ldpe'                 => ['label' => 'LDPE', 'group' => $plastics],
                'pp'                   => ['label' => 'PP', 'group' => $plastics],
                'ps'                   => ['label' => 'PS', 'group' => $plastics],
                'xps'                  => ['label' => 'XPS', 'group' => $plastics],
                'eps'                  => ['label' => 'EPS', 'group' => $plastics],
                'other_plastics'       => ['label' => __('Other plastics'), 'group' => $plastics],
                'plastic_not_recorded' => ['label' => __('Plastic, type not recorded'), 'group' => $plastics],
                'paper'                => ['label' => __('Paper'), 'group' => $paper],
                'cardboard'            => ['label' => __('Cardboard'), 'group' => $paper],
                'moulded_pulp'         => ['label' => __('Moulded pulp'), 'group' => $paper],
                'paper_cardboard'      => ['label' => __('Paper or cardboard, not split'), 'group' => $paper],
                'ferrous'              => ['label' => __('Ferrous metals'), 'group' => $metals],
                'aluminium'            => ['label' => __('Aluminium'), 'group' => $metals],
                'wood'                 => ['label' => __('Wood'), 'group' => null],
                'other'                => ['label' => __('Other'), 'group' => null],
            ],
            'non_packaging' => $flat(TradeUnitNonPackagingMaterialEnum::labels()),
            'batteries'     => array_map(
                fn (array $category) => [...$category, 'group' => __('Portable batteries – up to 5 kg')],
                $flat(TradeUnitBatteryTypeEnum::labels())
            ),
            'electronics'   => $flat(TradeUnitElectronicsCategoryEnum::labels()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function handle(Organisation $organisation, Carbon $from, Carbon $to, string $flow = 'sold', string $countryBy = 'origin'): array
    {
        $flow      = array_key_exists($flow, self::FLOWS) ? $flow : 'sold';
        $countryBy = $countryBy === 'supplier' ? 'supplier' : 'origin';

        $activities = implode(', ', array_map(fn (string $activity) => DB::getPdo()->quote($activity), self::FLOWS[$flow]));
        $euCodes    = implode(', ', array_map(fn (string $code) => DB::getPdo()->quote($code), Country::getCountryCodesInEU()));
        $polymers   = implode(', ', array_map(fn (string $polymer) => DB::getPdo()->quote($polymer), self::NAMED_POLYMERS));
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
            ), weights AS (
                SELECT lines.month, lines.country_id, 'packaging' AS tier,
                    CASE pc.material_category
                        WHEN 'glass' THEN 'glass'
                        WHEN 'plastic' THEN CASE WHEN pc.polymer IN ($polymers) THEN pc.polymer WHEN pc.polymer IS NOT NULL THEN 'other_plastics' ELSE 'plastic_not_recorded' END
                        WHEN 'paper_cardboard' THEN 'paper_cardboard'
                        WHEN 'steel' THEN 'ferrous'
                        WHEN 'aluminium' THEN 'aluminium'
                        WHEN 'wood' THEN 'wood'
                        ELSE 'other'
                    END AS category,
                    lines.quantity * pc.weight_g * fhc.quantity_per_unit AS weight_g
                FROM lines
                JOIN packaging_families pf ON pf.id = lines.packaging_family_id AND NOT pf.is_product_itself
                JOIN packaging_family_has_components fhc ON fhc.packaging_family_id = pf.id
                JOIN packaging_components pc ON pc.id = fhc.packaging_component_id
                WHERE pc.weight_g > 0
                UNION ALL
                SELECT lines.month, lines.country_id, 'non_packaging', m.key, lines.quantity * m.value::numeric
                FROM lines, jsonb_each_text(COALESCE(lines.compliance->'non_packaging_materials', '{}'::jsonb)) m
                UNION ALL
                SELECT lines.month, lines.country_id, 'batteries', lines.compliance->'batteries'->>'type', lines.quantity * lines.gross_weight
                FROM lines
                WHERE lines.compliance->'batteries'->>'type' IS NOT NULL
                UNION ALL
                SELECT lines.month, lines.country_id, 'electronics', lines.compliance->'electronics'->>'category', lines.quantity * lines.gross_weight
                FROM lines
                WHERE lines.compliance->'electronics'->>'category' IS NOT NULL
            )
            SELECT weights.month, weights.tier, weights.category,
                CASE WHEN c.id IS NULL THEN 'unknown' WHEN c.code IN ($euCodes) THEN 'eu' ELSE 'non_eu' END AS region,
                SUM(weights.weight_g) / 1000 AS kg
            FROM weights
            LEFT JOIN countries c ON c.id = weights.country_id
            GROUP BY 1, 2, 3, 4
            ORDER BY 1
            SQL,
            ['supplier_organisation_id' => $organisation->id, 'organisation_id' => $organisation->id, 'from' => $from->toDateString(), 'to' => $to->toDateString()]
        );

        $months = [];
        foreach ($rows as $row) {
            $months[$row->month][$row->tier][$row->category][$row->region] = (float)$row->kg;
        }

        $categories = self::categories();
        $regions    = fn (array $kg) => [
            'eu'      => round($kg['eu'] ?? 0.0, 3),
            'non_eu'  => round($kg['non_eu'] ?? 0.0, 3),
            'unknown' => round($kg['unknown'] ?? 0.0, 3),
        ];

        return [
            'from'       => $from->toDateString(),
            'to'         => $to->toDateString(),
            'flow'       => $flow,
            'country_by' => $countryBy,
            'months'     => collect($months)->map(fn (array $tiers, string $month) => [
                'month' => $month,
                'tiers' => collect(self::TIERS)->map(function (string $tier) use ($tiers, $categories, $regions) {
                    $weights = $tiers[$tier] ?? [];
                    $rows    = [];
                    foreach ($categories[$tier] as $key => $category) {
                        $rows[] = ['category' => $key, ...$category, ...$regions($weights[$key] ?? [])];
                    }
                    // A value saved before its category was in the list still counts, under its own key.
                    foreach (array_diff_key($weights, $categories[$tier]) as $key => $kg) {
                        $rows[] = ['category' => (string)$key, 'label' => (string)$key, 'group' => null, ...$regions($kg)];
                    }
                    $total = [];
                    foreach ($weights as $kg) {
                        foreach ($kg as $region => $value) {
                            $total[$region] = ($total[$region] ?? 0) + $value;
                        }
                    }

                    return ['tier' => $tier, ...$regions($total), 'categories' => $rows];
                })->all(),
            ])->values()->all(),
        ];
    }
}
