<?php

namespace App\Actions\Web\WebpageAbTest;

use App\Enums\Ordering\Order\OrderStateEnum;
use App\Enums\Web\WebpageAbTest\WebpageAbTestDeviceClassEnum;
use App\Models\Web\WebpageAbTest;
use App\Models\Web\WebpageAbTestVariant;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

class GetWebpageAbTestResults
{
    use AsAction;

    public const string ALL_DEVICES = 'all';

    public const float SIGNIFICANCE_Z = 1.96;

    /**
     * Every metric per arm and device class. Registrations count new visitors who registered within
     * 30 days of first seeing the page; first orders count customers whose first ever order came
     * 30 or 60 days after, out of the new visitors seen at least that long ago.
     *
     * @return array<string, mixed>
     */
    public function handle(WebpageAbTest $test): array
    {
        $test->loadMissing('variants');

        $rows = collect(DB::select(<<<'SQL'
            with exposures as (
                select x.webpage_ab_test_variant_id as variant_id,
                       x.device_class,
                       x.is_new_visitor,
                       x.first_exposed_at,
                       x.number_clicks,
                       wv.is_bounce,
                       wv.page_views,
                       wu.created_at as registered_at,
                       (select min(o.submitted_at)
                          from orders o
                         where o.customer_id = wu.customer_id
                           and o.submitted_at is not null
                           and o.state <> ?
                           and o.deleted_at is null) as first_order_at
                  from webpage_ab_test_exposures x
                  left join website_visitors wv on wv.id = x.website_visitor_id
                  left join web_users wu on wu.id = x.web_user_id
                 where x.webpage_ab_test_id = ?
            )
            select variant_id,
                   coalesce(device_class, 'all') as device_class,
                   count(*) as visitors,
                   count(*) filter (where is_new_visitor) as new_visitors,
                   count(*) filter (where is_bounce) as bounces,
                   count(is_bounce) as visits_with_bounce,
                   coalesce(sum(page_views), 0) as page_views,
                   count(page_views) as visits_with_page_views,
                   coalesce(sum(number_clicks), 0) as clicks,
                   count(*) filter (where is_new_visitor and registered_at >= first_exposed_at - interval '1 minute' and registered_at < first_exposed_at + interval '30 days') as registrations,
                   count(*) filter (where is_new_visitor and first_exposed_at <= now() - interval '30 days') as new_visitors_30_days_ago,
                   count(*) filter (where is_new_visitor and first_exposed_at <= now() - interval '30 days' and first_order_at >= first_exposed_at - interval '1 minute' and first_order_at < first_exposed_at + interval '30 days') as first_orders_30_days,
                   count(*) filter (where is_new_visitor and first_exposed_at <= now() - interval '60 days') as new_visitors_60_days_ago,
                   count(*) filter (where is_new_visitor and first_exposed_at <= now() - interval '60 days' and first_order_at >= first_exposed_at - interval '1 minute' and first_order_at < first_exposed_at + interval '60 days') as first_orders_60_days
              from exposures
             group by grouping sets ((variant_id, device_class), (variant_id))
        SQL, [OrderStateEnum::CANCELLED->value, $test->id]));

        $speed = collect(DB::select(<<<'SQL'
            select webpage_ab_test_variant_id as variant_id,
                   case when device = 'phone' then 'mobile' else 'desktop' end as device_class,
                   count(lcp) as samples,
                   percentile_cont(0.75) within group (order by lcp) as lcp_p75
              from web_vital_samples
             where webpage_ab_test_variant_id in (select id from webpage_ab_test_variants where webpage_ab_test_id = ?)
               and lcp is not null
             group by 1, 2
        SQL, [$test->id]))->keyBy(fn ($row) => $row->variant_id.'|'.$row->device_class);

        $blocks = collect(DB::select(<<<'SQL'
            select x.webpage_ab_test_variant_id as variant_id, x.device_class, c.key as block, sum(c.value::int) as clicks
              from webpage_ab_test_exposures x
             cross join lateral jsonb_each_text(x.clicks) c
             where x.webpage_ab_test_id = ?
             group by 1, 2, 3
        SQL, [$test->id]));

        $devices = [self::ALL_DEVICES, ...WebpageAbTestDeviceClassEnum::values()];
        $results = [];

        foreach ($devices as $device) {
            $variants = [];
            foreach ($test->variants as $variant) {
                $row = $rows->first(fn ($row) => (int) $row->variant_id === $variant->id && $row->device_class === $device);

                $variants[] = $this->variantMetrics($variant, $row, $speed, $blocks, $device);
            }

            $results[$device] = [
                'device'   => $device,
                'variants' => $variants,
                'verdict'  => $this->verdict($test, $variants),
            ];
        }

        return $results;
    }

    private function variantMetrics(WebpageAbTestVariant $variant, ?object $row, $speed, $blocks, string $device): array
    {
        $visitors    = (int) ($row->visitors ?? 0);
        $newVisitors = (int) ($row->new_visitors ?? 0);

        $lcp = $device === self::ALL_DEVICES ? null : $speed->get($variant->id.'|'.($device === 'tablet' ? 'desktop' : $device));

        $blockClicks = $blocks
            ->filter(fn ($block) => (int) $block->variant_id === $variant->id && ($device === self::ALL_DEVICES || $block->device_class === $device))
            ->groupBy('block')
            ->map(fn ($group) => (int) $group->sum('clicks'))
            ->sortDesc()
            ->take(5);

        return [
            'variant_id'                     => $variant->id,
            'code'                           => $variant->code,
            'label'                          => $variant->label,
            'is_control'                     => $variant->is_control,
            'visitors'                       => $visitors,
            'new_visitors'                   => $newVisitors,
            'bounce_rate'                    => $this->percent((int) ($row->bounces ?? 0), (int) ($row->visits_with_bounce ?? 0)),
            'pages_per_visit'                => ($row->visits_with_page_views ?? 0) ? round($row->page_views / $row->visits_with_page_views, 2) : null,
            'clicks_per_visitor'             => $visitors ? round($row->clicks / $visitors, 2) : null,
            'registrations'                  => (int) ($row->registrations ?? 0),
            'registrations_per_100'          => $this->percent((int) ($row->registrations ?? 0), $newVisitors),
            'new_visitors_30_days_ago'       => (int) ($row->new_visitors_30_days_ago ?? 0),
            'first_orders_30_days'           => (int) ($row->first_orders_30_days ?? 0),
            'first_orders_30_days_per_100'   => $this->percent((int) ($row->first_orders_30_days ?? 0), (int) ($row->new_visitors_30_days_ago ?? 0)),
            'new_visitors_60_days_ago'       => (int) ($row->new_visitors_60_days_ago ?? 0),
            'first_orders_60_days'           => (int) ($row->first_orders_60_days ?? 0),
            'first_orders_60_days_per_100'   => $this->percent((int) ($row->first_orders_60_days ?? 0), (int) ($row->new_visitors_60_days_ago ?? 0)),
            'lcp_p75_ms'                     => $lcp ? (int) round($lcp->lcp_p75) : null,
            'lcp_samples'                    => $lcp ? (int) $lcp->samples : 0,
            'top_blocks'                     => $blockClicks->map(fn ($clicks, $block) => ['block' => $block, 'clicks' => $clicks])->values()->all(),
        ];
    }

    /**
     * Registrations per 100 new visitors decide the winner, since they come in weeks rather than months.
     * A winner needs the minimum days, the minimum new visitors in every arm, and a two-proportion
     * z-test against the original at 95%.
     *
     * @return array{status: string, winner_code: string|null, days_running: int, days_left: int, new_visitors_needed: int, z_scores: array<string, float|null>}
     */
    public function verdict(WebpageAbTest $test, array $variants): array
    {
        $daysRunning = $test->started_at ? (int) $test->started_at->diffInDays($test->stopped_at ?? now()) : 0;
        $daysLeft    = max(0, $test->minimum_days - $daysRunning);

        $control = collect($variants)->firstWhere('is_control', true);
        $needed  = (int) collect($variants)->map(fn ($variant) => max(0, $test->minimum_new_visitors_per_variant - $variant['new_visitors']))->max();

        $zScores = [];
        $best    = null;
        foreach ($variants as $variant) {
            if ($variant['is_control'] || !$control) {
                continue;
            }

            $z = $this->zScore($control['registrations'], $control['new_visitors'], $variant['registrations'], $variant['new_visitors']);
            $zScores[$variant['code']] = $z;

            if ($z !== null && $z >= self::SIGNIFICANCE_Z && ($best === null || $z > $best['z'])) {
                $best = ['code' => $variant['code'], 'z' => $z];
            }
        }

        if ($best === null && $control && $zScores && collect($zScores)->filter()->every(fn ($z) => $z <= -self::SIGNIFICANCE_Z)) {
            $best = ['code' => $control['code'], 'z' => null];
        }

        $status = match (true) {
            !$test->started_at                => 'not_started',
            $daysLeft > 0 || $needed > 0      => 'collecting',
            $best !== null                    => 'winner',
            default                           => 'no_difference',
        };

        return [
            'status'              => $status,
            'winner_code'         => $status === 'winner' ? $best['code'] : null,
            'days_running'        => $daysRunning,
            'days_left'           => $daysLeft,
            'new_visitors_needed' => $needed,
            'z_scores'            => $zScores,
        ];
    }

    public function zScore(int $controlSuccesses, int $controlTotal, int $variantSuccesses, int $variantTotal): ?float
    {
        if ($controlTotal === 0 || $variantTotal === 0) {
            return null;
        }

        $pooled = ($controlSuccesses + $variantSuccesses) / ($controlTotal + $variantTotal);
        $error  = sqrt($pooled * (1 - $pooled) * (1 / $controlTotal + 1 / $variantTotal));

        if ($error == 0.0) {
            return null;
        }

        return round(($variantSuccesses / $variantTotal - $controlSuccesses / $controlTotal) / $error, 2);
    }

    private function percent(int $part, int $whole): ?float
    {
        return $whole ? round(100 * $part / $whole, 1) : null;
    }
}
