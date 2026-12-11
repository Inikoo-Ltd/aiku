<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo;

use App\Actions\Web\Crawl\AuditWebsite;
use App\Enums\Web\Crawl\CrawlStateEnum;
use App\Enums\Web\Crawl\CrawlTriggerEnum;
use App\Enums\Web\Crawl\CrawlTypeEnum;
use App\Enums\Web\Seo\SeoAuditStateEnum;
use App\Enums\Web\Seo\SeoSiteOwnershipEnum;
use App\Models\Web\Crawl;
use App\Models\SysAdmin\User;
use App\Models\Web\SeoApiRequest;
use App\Models\Web\SeoAudit;
use App\Models\Web\SeoSite;
use App\Services\DataForSeo\DataForSeoClient;
use App\Services\DataForSeo\DataForSeoException;
use App\Services\SeoApi\SeoApiBudget;
use App\Services\SeoApi\SeoApiContext;
use Illuminate\Console\Command;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

/**
 * Collects the data of one SEO site and its competitors (INI-685): keywords and overview, traffic,
 * backlinks with referring domains, and AI mentions. Data younger than 7 days is reused, so a
 * re-run in the same week costs almost nothing. Every API request is traced to the site and the
 * audit, which ends with its actual cost.
 */
class RunSeoAudit
{
    use AsAction;

    /** DataForSEO Labs data updates weekly */
    public const int FRESH_DAYS = 7;

    public string $commandSignature = 'seo:run_audit {site : SEO site id}';

    public string $commandDescription = 'Run an SEO audit of one SEO site and its competitors';

    public string $jobQueue = 'long-low-priority';

    public int $jobTimeout = 3600;

    public int $jobTries = 1;

    public function handle(SeoSite $site, ?User $user = null, ?SeoAudit $audit = null): SeoAudit
    {
        if ($audit) {
            if ($audit->refresh()->state !== SeoAuditStateEnum::RUNNING) {
                return $audit;
            }

            $audit->update(['started_at' => now()]);
        } else {
            $audit = SeoAudit::create([
                'seo_site_id' => $site->id,
                'user_id'     => $user?->id,
                'state'       => SeoAuditStateEnum::RUNNING,
                'plan'        => $site->plan,
                'started_at'  => now(),
            ]);
        }

        try {
            return $this->collectAndScore($site, $user, $audit);
        } catch (Throwable $e) {
            report($e);

            return $this->finish($audit, SeoAuditStateEnum::FAILED, __('The audit stopped on an unexpected error.'));
        }
    }

    /**
     * @throws Throwable
     */
    private function collectAndScore(SeoSite $site, ?User $user, SeoAudit $audit): SeoAudit
    {
        if (SeoApiBudget::isReached()) {
            return $this->finish($audit, SeoAuditStateEnum::BLOCKED, __('The monthly SEO API budget is spent, so the audit did not run.'));
        }

        if (!DataForSeoClient::make()) {
            return $this->finish($audit, SeoAuditStateEnum::FAILED, __('DataForSEO is not set up.'));
        }

        try {
            SeoApiContext::run($site->id, $audit->id, function () use ($site) {
                FetchCompetitorResearch::run($site);
                FetchCompetitorTraffic::run($site);
                FetchBacklinks::make()->handle($site, false, self::FRESH_DAYS);
                FetchSeoAiMentions::run($site, today()->subDays(self::FRESH_DAYS - 1));
                $this->fetchDomainProfile($site);
                // Free Google request; a failure leaves the Performance card empty, not the audit
                FetchSeoPageSpeed::run($site);
            });
        } catch (DataForSeoException $e) {
            return $this->finish($audit, $e->isBudgetReached() ? SeoAuditStateEnum::BLOCKED : SeoAuditStateEnum::FAILED, $e->getMessage());
        }

        $this->crawlExternalSite($site, $user);

        return ScoreSeoAudit::run($this->finish($audit, SeoAuditStateEnum::COMPLETED));
    }

    /**
     * Technologies and WHOIS only fill the Overview: an error other than the budget leaves them out, not the audit.
     *
     * @throws DataForSeoException
     */
    private function fetchDomainProfile(SeoSite $site): void
    {
        try {
            FetchDomainProfile::run($site->domain, withWhois: $site->hasPaidFeatures());
        } catch (DataForSeoException $e) {
            if ($e->isBudgetReached()) {
                throw $e;
            }

            report($e);
        }
    }

    /**
     * A timeout or a dead worker: the audit of this job must not stay running.
     */
    public function jobFailed(Throwable $e, SeoSite $site, ?User $user = null, ?SeoAudit $audit = null): void
    {
        $running = SeoAudit::where('seo_site_id', $site->id)->where('state', SeoAuditStateEnum::RUNNING)
            ->when($audit, fn ($query) => $query->whereKey($audit->id))
            ->orderByDesc('id')
            ->first();

        if ($running) {
            $this->finish($running, SeoAuditStateEnum::FAILED, __('The audit was interrupted.'));
        }
    }

    /**
     * An external site has no scheduled crawl, so its audit starts one (INI-679) unless one ran to the end
     * this week or is running. It ends after the audit and scores Site Health then.
     */
    private function crawlExternalSite(SeoSite $site, ?User $user): void
    {
        if ($site->ownership !== SeoSiteOwnershipEnum::EXTERNAL) {
            return;
        }

        $recent = Crawl::where('seo_site_id', $site->id)->whereNull('website_id')->where('type', CrawlTypeEnum::AUDIT)
            ->where(fn ($query) => $query->where('state', '!=', CrawlStateEnum::FINISH)
                ->orWhere(fn ($query) => $query->where('end_at', '>=', now()->subDays(self::FRESH_DAYS))->whereIn('finish_reason', ['completed', 'max_pages_reached'])))
            ->exists();

        if (!$recent) {
            AuditWebsite::dispatch(AuditWebsite::startForSeoSite($site, CrawlTriggerEnum::USER, $user));
        }
    }

    private function finish(SeoAudit $audit, SeoAuditStateEnum $state, ?string $error = null): SeoAudit
    {
        $audit->update([
            'figures'     => $state === SeoAuditStateEnum::COMPLETED ? TakeSeoAuditSnapshot::run($audit->seoSite) : null,
            'state'       => $state,
            'error'       => $error,
            'cost'        => SeoApiRequest::where('seo_audit_id', $audit->id)->sum('cost'),
            'finished_at' => now(),
        ]);

        return $audit;
    }

    public function asCommand(Command $command): int
    {
        $audit = $this->handle(SeoSite::findOrFail($command->argument('site')));

        $command->line("Audit {$audit->id}: {$audit->state->value}, cost \${$audit->cost}".($audit->error ? " ({$audit->error})" : ''));

        return $audit->state === SeoAuditStateEnum::COMPLETED ? 0 : 1;
    }
}
