<?php

/*
 * Author: Steven Wicca stewicalf@gmail.com
 * Created: Fri, 27 Nov 2026 Central Indonesia Time, Lembeng Beach, Bali, Indonesia
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Website\Analytics;

use App\Actions\Web\WebsiteVisitor\IsBot;
use App\Models\Web\Website;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Counts what our own cookie banner does, per website and day, for the accept / reject / ignore
 * rates marketing reports every month (INI-572). Only counters are kept, nothing about the visitor,
 * so it needs no consent itself. "shown" is sent once per browser a month while the visitor has no
 * choice saved, so the rates are per visitor like CookieScript's (INI-627); "choice" only for their
 * first choice; "change" for a later different choice from Cookie settings, counted apart in
 * changed_* so the first-choice rates do not move (INI-627). Bots never choose, so counting them
 * would only inflate the ignore rate: requests without a user agent or from a known bot are dropped.
 */
class RecordCookieConsentStat
{
    use AsAction;

    public const array CATEGORIES = ['analytics', 'marketing', 'preferences'];

    public function handle(Website $website, array $modelData): void
    {
        if (!Arr::get($website->settings, 'own_cookie_banner')) {
            return;
        }

        $counts = array_fill_keys(['shown', 'accepted_all', 'rejected_all', 'partial', ...self::CATEGORIES, 'changed_accepted_all', 'changed_rejected_all', 'changed_partial'], 0);

        if ($modelData['event'] === 'shown') {
            $counts['shown'] = 1;
        } else {
            $granted = array_values(array_filter(self::CATEGORIES, fn (string $category) => (bool) Arr::get($modelData, $category)));

            $outcome = match (count($granted)) {
                0                       => 'rejected_all',
                count(self::CATEGORIES) => 'accepted_all',
                default                 => 'partial',
            };

            if ($modelData['event'] === 'change') {
                $counts['changed_'.$outcome] = 1;
            } else {
                $counts[$outcome] = 1;

                foreach ($granted as $category) {
                    $counts[$category] = 1;
                }
            }
        }

        $columns = array_keys($counts);

        DB::statement(
            'INSERT INTO website_cookie_consent_stats AS stats (website_id, date, '.implode(', ', $columns).', created_at, updated_at)
             VALUES (?, ?, '.implode(', ', array_fill(0, count($columns), '?')).', now(), now())
             ON CONFLICT (website_id, date) DO UPDATE SET '
            .implode(', ', array_map(fn (string $column) => "$column = stats.$column + excluded.$column", $columns))
            .', updated_at = now()',
            [$website->id, now()->toDateString(), ...array_values($counts)]
        );
    }

    public function rules(): array
    {
        return [
            'event'       => ['required', 'in:shown,choice,change'],
            'analytics'   => ['sometimes', 'boolean'],
            'marketing'   => ['sometimes', 'boolean'],
            'preferences' => ['sometimes', 'boolean'],
        ];
    }

    public function asController(ActionRequest $request): void
    {
        $userAgent = (string) $request->userAgent();
        // IsBot does not flag headless browsers, which scrapers drive with a real browser's user agent.
        if ($userAgent === '' || str_contains($userAgent, 'HeadlessChrome') || IsBot::run($userAgent)) {
            return;
        }

        $this->handle($request->website, $request->validated());
    }
}
