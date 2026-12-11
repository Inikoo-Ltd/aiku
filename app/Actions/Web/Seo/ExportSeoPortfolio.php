<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithShopPpcPermissions;
use App\Exports\Web\SeoTableExport;
use Lorisleiva\Actions\ActionRequest;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The SEO portfolio of every live website as an Excel file.
 */
class ExportSeoPortfolio extends OrgAction
{
    use WithShopPpcPermissions;

    public function authorize(ActionRequest $request): bool
    {
        return $this->canViewGroupSeo($request->user());
    }

    /**
     * @param array{search?: string|null, ownership?: string|null, status?: string|null, plan?: string|null} $filters the filters the list shows now
     */
    public function handle(array $filters = []): BinaryFileResponse
    {
        $portfolio = GetSeoPortfolio::run();
        $search    = mb_strtolower(trim((string) ($filters['search'] ?? '')));

        return Excel::download(new SeoTableExport(
            ['Website', 'Shop', 'Ownership', 'Status', 'Plan', 'Country', 'Site health', 'Previous site health', 'Visitors (28 days)', 'Previous visitors', 'Google clicks (28 days)', 'Previous Google clicks', 'Position', 'Tracked keywords', 'Checked keywords', 'In the top 10', 'Referring domains', 'New referring domains', 'Lost referring domains', 'Rank', 'ChatGPT answers (28 days)', 'Answers naming us'],
            collect($portfolio['websites'])
                ->filter(fn (array $row) => ($search === '' || str_contains(mb_strtolower($row['domain'].' '.($row['shop'] ?? $row['name'] ?? '')), $search))
                    && (empty($filters['ownership']) || $row['ownership'] === $filters['ownership'])
                    && (empty($filters['status']) || $row['status'] === $filters['status'])
                    && (empty($filters['plan']) || $row['plan'] === $filters['plan']))
                ->map(fn (array $row) => [
                $row['domain'],
                $row['shop'],
                $row['ownership'],
                $row['status'],
                $row['plan'],
                $row['country_code'],
                $row['health'],
                $row['previous_health'],
                $row['visitors'],
                $row['previous_visitors'],
                $row['clicks'],
                $row['previous_clicks'],
                $row['position'],
                $row['tracked_keywords'],
                $row['checked_keywords'],
                $row['top_10'],
                $row['referring_domains'],
                $row['new_referring'],
                $row['lost_referring'],
                $row['rank'],
                $row['ai_answers'],
                $row['ai_mentioned'],
            ])->all()
        ), now()->format('Y-m-d').'-seo-portfolio.xlsx');
    }

    public function asController(ActionRequest $request): BinaryFileResponse
    {
        $this->initialisationFromGroup(group(), $request);

        return $this->handle($request->only(['search', 'ownership', 'status', 'plan']));
    }
}
