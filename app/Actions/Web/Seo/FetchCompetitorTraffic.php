<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo;

use App\Models\Web\SeoSite;
use App\Services\DataForSeo\DataForSeoException;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Once a month, the Google search traffic of our live websites and their competitors with its
 * history, one request per market (country and language) for all the shops in it.
 */
class FetchCompetitorTraffic
{
    use AsAction;

    public string $commandSignature = 'seo:fetch_competitor_traffic {--site= : SEO site id, internal or external}';

    public string $commandDescription = 'Fetch the monthly search traffic of our websites and their competitors from DataForSEO Labs';

    public string $jobQueue = 'long-low-priority';

    public int $jobTimeout = 3600;

    public int $jobTries = 1;

    /**
     * @throws DataForSeoException
     */
    public function handle(?SeoSite $site = null): int
    {
        $fetched = 0;

        $markets = ($site ? collect([$site->loadMissing('website', 'competitors')]) : SeoSite::onSchedule()->with('website', 'competitors')->get())
            ->filter(fn (SeoSite $eachSite) => $eachSite->country_code && $eachSite->language_code)
            ->groupBy(fn (SeoSite $eachSite) => $eachSite->country_code.'|'.strtolower($eachSite->language_code));

        foreach ($markets as $sites) {
            /** @var Collection<int, SeoSite> $sites */
            $first   = $sites->first();
            $domains = $sites->flatMap(fn (SeoSite $eachSite) => [$eachSite->domain, ...$eachSite->competitors->pluck('domain')->all()])->all();

            try {
                $fetched += FetchDomainTraffic::run($domains, $first->country_code, $first->language_code, $first->website);
            } catch (ValidationException) {
                continue;
            } catch (DataForSeoException $e) {
                if ($e->isBudgetReached()) {
                    throw $e;
                }
            }
        }

        return $fetched;
    }

    public function asCommand(Command $command): int
    {
        try {
            $command->line($this->handle($command->option('site') ? SeoSite::findOrFail($command->option('site')) : null).' domains fetched');
        } catch (DataForSeoException $e) {
            $command->error($e->getMessage());

            return 1;
        }

        return 0;
    }
}
