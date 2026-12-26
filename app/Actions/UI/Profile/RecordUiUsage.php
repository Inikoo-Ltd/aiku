<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 05 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\UI\Profile;

use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Staff UI usage, sent by each tab when it is hidden or left: active seconds and views per page
 * (element '') and clicks per named element, one ui_usage row per day, user, route and element.
 * appearance_usage holds the active seconds per day, user, chosen appearance and the view it gave on screen.
 */
class RecordUiUsage
{
    use AsAction;

    /**
     * @param  array<int, array{route: string, views?: int, seconds?: int}>  $pages
     * @param  array<int, array{route: string, element: string, clicks: int}>  $clicks
     * @param  array<int, array{choice: string, shown: string, seconds: int}>  $appearances
     */
    public function handle(int $userId, array $pages, array $clicks, array $appearances = []): void
    {
        $this->recordAppearances($userId, $appearances);

        $rows = [];

        foreach ($pages as $page) {
            $key          = $page['route']."\0";
            $rows[$key]   ??= [$page['route'], '', 0, 0, 0];
            $rows[$key][2] += (int) ($page['views'] ?? 0);
            $rows[$key][3] += (int) ($page['seconds'] ?? 0);
        }

        foreach ($clicks as $click) {
            $key           = $click['route']."\0".$click['element'];
            $rows[$key]    ??= [$click['route'], $click['element'], 0, 0, 0];
            $rows[$key][4] += (int) $click['clicks'];
        }

        $rows = array_filter($rows, fn (array $row) => Route::has($row[0]) && $row[2] + $row[3] + $row[4] > 0);

        if (!$rows) {
            return;
        }

        ksort($rows);

        $bindings = [];
        foreach ($rows as $row) {
            array_push($bindings, $userId, ...$row);
        }

        DB::statement(
            'INSERT INTO ui_usage (date, user_id, route, element, views, seconds, clicks) VALUES '
            .implode(', ', array_fill(0, count($rows), '(CURRENT_DATE, ?, ?, ?, ?, ?, ?)'))
            .' ON CONFLICT (date, user_id, route, element) DO UPDATE SET
                views = ui_usage.views + EXCLUDED.views,
                seconds = ui_usage.seconds + EXCLUDED.seconds,
                clicks = ui_usage.clicks + EXCLUDED.clicks',
            $bindings
        );

        // ponytail: a batch counts in the hour it arrives, so hours are accurate to the ~2 min send interval; record the send time per page if finer hours are needed
        DB::statement(
            "INSERT INTO ui_usage_hours (hour, user_id, seconds, views, clicks) VALUES (date_trunc('hour', now() AT TIME ZONE 'UTC'), ?, ?, ?, ?)
            ON CONFLICT (hour, user_id) DO UPDATE SET
                seconds = ui_usage_hours.seconds + EXCLUDED.seconds,
                views = ui_usage_hours.views + EXCLUDED.views,
                clicks = ui_usage_hours.clicks + EXCLUDED.clicks",
            [$userId, array_sum(array_column($rows, 3)), array_sum(array_column($rows, 2)), array_sum(array_column($rows, 4))]
        );
    }

    /** @param  array<int, array{choice: string, shown: string, seconds: int}>  $appearances */
    private function recordAppearances(int $userId, array $appearances): void
    {
        foreach (collect($appearances)->sortBy(['choice', 'shown']) as $appearance) {
            DB::statement(
                'INSERT INTO appearance_usage (date, user_id, choice, shown, seconds) VALUES (CURRENT_DATE, ?, ?, ?, ?)
                 ON CONFLICT (date, user_id, choice, shown) DO UPDATE SET seconds = appearance_usage.seconds + EXCLUDED.seconds',
                [$userId, $appearance['choice'], $appearance['shown'], (int) $appearance['seconds']]
            );
        }
    }

    public function rules(): array
    {
        $route = ['required', 'string', 'max:150', 'regex:/\A[A-Za-z0-9_.\-]+\z/'];

        return [
            'pages'            => ['sometimes', 'array', 'max:50'],
            'pages.*.route'    => $route,
            'pages.*.views'    => ['sometimes', 'integer', 'between:0,500'],
            'pages.*.seconds'  => ['sometimes', 'integer', 'between:0,7200'],
            'clicks'           => ['sometimes', 'array', 'max:200'],
            'clicks.*.route'   => $route,
            'clicks.*.element' => ['required', 'string', 'max:160', 'regex:/\A[A-Za-z0-9_.:\-]+\z/'],
            'clicks.*.clicks'  => ['required', 'integer', 'between:1,2000'],
            'appearances'           => ['sometimes', 'array', 'max:6'],
            'appearances.*.choice'  => ['required', Rule::in(['system', 'light', 'dark'])],
            'appearances.*.shown'   => ['required', Rule::in(['light', 'dark'])],
            'appearances.*.seconds' => ['required', 'integer', 'between:1,7200'],
        ];
    }

    public function asController(ActionRequest $request): Response
    {
        $this->handle($request->user()->id, $request->validated('pages', []), $request->validated('clicks', []), $request->validated('appearances', []));

        return response()->noContent();
    }
}
