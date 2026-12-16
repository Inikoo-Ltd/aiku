<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo;

use App\Models\Web\SeoSite;
use App\Models\Web\Website;
use App\Services\DataForSeo\DataForSeoException;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Keeps the ranked keywords of every live website and its shop's competitors at most four weeks
 * old, in the shop's own market, for the domain comparison and the keyword gap; for our own sites
 * also the top keywords of our other domains in that market, for the cannibalisation (INI-756).
 */
class FetchCompetitorResearch
{
    use AsAction;

    public string $commandSignature = 'seo:fetch_domain_keywords {website? : Website slug} {--site= : SEO site id, internal or external}';

    public string $commandDescription = 'Fetch the ranked keywords of our websites and their competitors that are older than four weeks';

    public string $jobQueue = 'long-low-priority';

    public int $jobTimeout = 7200;

    public int $jobTries = 1;

    /**
     * @throws DataForSeoException
     */
    public function handle(?SeoSite $site = null): int
    {
        $sites = $site ? collect([$site->loadMissing('website', 'competitors')]) : SeoSite::onSchedule()->with('website', 'competitors')->get();

        $fetched = 0;

        foreach ($sites as $eachSite) {
            if (!$eachSite->country_code || !$eachSite->language_code) {
                continue;
            }

            $domains = collect([$eachSite->domain, ...$eachSite->competitors->pluck('domain')->all()])
                ->mapWithKeys(fn (string $domain) => [StoreSerpResult::normaliseDomain($domain) => $eachSite->keywordLimit()])
                ->union(GetSeoCannibalisation::siblings($eachSite)->mapWithKeys(fn (string $domain) => [$domain => GetSeoCannibalisation::SIBLING_KEYWORDS]));

            foreach ($domains as $domain => $limit) {
                try {
                    $before = now();
                    $overview = FetchDomainKeywords::run($domain, $eachSite->country_code, $eachSite->language_code, $eachSite->website, limit: $limit);

                    if ($overview?->updated_at?->gte($before)) {
                        $fetched++;
                    }
                } catch (ValidationException) {
                    break;
                } catch (DataForSeoException $e) {
                    if ($e->isBudgetReached()) {
                        throw $e;
                    }
                }
            }
        }

        return $fetched;
    }

    public function asCommand(Command $command): int
    {
        $site = match (true) {
            (bool) $command->option('site')      => SeoSite::findOrFail($command->option('site')),
            (bool) $command->argument('website') => Website::where('slug', $command->argument('website'))->firstOrFail()->seoSite()->firstOrFail(),
            default                              => null,
        };

        try {
            $command->line($this->handle($site).' domains fetched');
        } catch (DataForSeoException $e) {
            $command->error($e->getMessage());

            return 1;
        }

        return 0;
    }
}
