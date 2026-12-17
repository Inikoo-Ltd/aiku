<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo;

use App\Enums\Web\Seo\SeoAuditStateEnum;
use App\Enums\Web\Seo\SeoSiteOwnershipEnum;
use App\Enums\Web\Seo\SeoSitePlanEnum;
use App\Enums\Web\Seo\SeoSiteStatusEnum;
use App\Models\Web\SeoSite;
use Illuminate\Console\Command;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The monthly audit (INI-758): every active site of ours and every active external site on the Paid plan,
 * unless it was audited in the last week or an audit is running. One audit a minute, without a user.
 */
class RunScheduledSeoAudits
{
    use AsAction;

    public const int SKIP_DAYS = 7;

    public string $commandSignature = 'seo:run_scheduled_audits';

    public string $commandDescription = 'Queue the monthly audit of our SEO sites and the Paid external ones';

    public string $jobQueue = 'long-low-priority';

    public int $jobTries = 1;

    public function handle(): int
    {
        $sites = SeoSite::query()
            ->where('status', SeoSiteStatusEnum::ACTIVE)
            ->where(fn ($query) => $query->where('ownership', SeoSiteOwnershipEnum::INTERNAL)->orWhere('plan', SeoSitePlanEnum::PAID))
            ->whereDoesntHave('audits', fn ($query) => $query->where('state', SeoAuditStateEnum::RUNNING)
                ->orWhere(fn ($query) => $query->where('state', SeoAuditStateEnum::COMPLETED)->where('finished_at', '>=', now()->subDays(self::SKIP_DAYS))))
            ->orderBy('id')
            ->get();

        foreach ($sites->values() as $i => $site) {
            RunSeoAudit::dispatch($site)->delay(now()->addMinutes($i));
        }

        return $sites->count();
    }

    public function asCommand(Command $command): int
    {
        $command->line($this->handle().' audits queued');

        return 0;
    }
}
