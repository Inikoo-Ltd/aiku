<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Crawl;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithWebAuthorisation;
use App\Actions\Web\Crawl\UI\ShowSiteAudit;
use App\Exports\Web\SiteAuditExport;
use App\Models\Web\SeoSite;
use Illuminate\Support\Str;
use Lorisleiva\Actions\ActionRequest;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The latest finished audit of a website as an Excel file: its numbers, the issue types compared
 * with the previous audit, and every page with every issue found on it.
 */
class ExportSiteAudit extends OrgAction
{
    use WithWebAuthorisation;

    public function handle(SeoSite $site): BinaryFileResponse
    {
        $audit  = ShowSiteAudit::make()->handle($site);
        $latest = $audit['latest'] ?? abort(404);

        $overview = [
            ['Website', $site->domain],
            ['Audit finished', $latest['end_at']?->toDateTimeString()],
            ['Health score', $latest['health_score']],
            ['Pages crawled', $latest['pages']],
            ['Pages found', $latest['urls_found']],
            ['Pages with errors', $latest['pages_with_errors']],
            ['Errors', $latest['errors']],
            ['Warnings', $latest['warnings']],
            ['Notices', $latest['notices']],
        ];

        $issueTypes = array_map(fn (array $issue) => [
            $issue['severity'],
            $issue['label'],
            $issue['description'],
            $issue['pages'],
            $issue['previous_pages'],
        ], $audit['issues']);

        return Excel::download(
            new SiteAuditExport($latest['id'], $overview, $issueTypes),
            now()->format('Y-m-d').'-site-audit-'.Str::slug($site->domain).'.xlsx'
        );
    }

    public function asController(SeoSite $seoSite, ActionRequest $request): BinaryFileResponse
    {
        $this->initialisationFromGroup(group(), $request);

        return $this->handle($seoSite);
    }
}
