<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo\UI;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithShopPpcPermissions;
use App\Actions\Web\Seo\CompareSeoAudits;
use App\Actions\Web\Seo\FetchSeoPageSpeed;
use App\Actions\Web\Seo\GetSeoAuditSummary;
use App\Enums\Web\Seo\SeoAuditStateEnum;
use App\Models\Web\SeoAudit;
use App\Models\Web\SeoAuditScore;
use App\Models\Web\SeoSite;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Lorisleiva\Actions\ActionRequest;
use Mccarlosen\LaravelMpdf\Facades\LaravelMpdf as PDF;

/**
 * The Overview of one audit snapshot as a client-ready PDF (INI-688): the same stored snapshot,
 * scores and comparison as the page, every section with its source, one layout for Free and Paid
 * and no watermark (INI-669).
 */
class ExportSeoAuditPdf extends OrgAction
{
    use WithShopPpcPermissions;

    /** Keywords in the PDF: the page lists them all, paginated */
    public const int TOP_KEYWORDS = 25;

    public function authorize(ActionRequest $request): bool
    {
        return $this->canViewGroupSeo($request->user());
    }

    /**
     * @throws \Mpdf\MpdfException
     */
    public function handle(SeoSite $site, SeoAudit $audit, ?SeoAudit $previous = null): Response
    {
        $audit->loadMissing('scores');
        $previous?->loadMissing('scores');

        $html = view('seo.audit-pdf', [
            'site'       => $site->loadMissing('competitors'),
            'audit'      => $audit,
            'figures'    => $audit->figures ?? [],
            'summary'    => GetSeoAuditSummary::run($audit, $previous),
            'chromeAnswered' => FetchSeoPageSpeed::chromeAnswered($audit->id),
            'scores'     => $audit->scores->mapWithKeys(fn (SeoAuditScore $score) => [$score->score_key => ShowSeoSiteOverview::make()->score($score, $previous)]),
            'comparison' => $previous ? CompareSeoAudits::run($audit, $previous) : null,
            'topKeywords' => self::TOP_KEYWORDS,
        ])->render();

        $pdf      = PDF::loadHTML($html, ['format' => 'A4', 'margin_top' => 12, 'margin_bottom' => 14, 'margin_left' => 12, 'margin_right' => 12, 'autoScriptToLang' => true, 'autoLangToFont' => true]);
        $filename = Str::slug($site->domain).'-seo-audit-'.$audit->finished_at?->toDateString();

        return response($pdf->output(), 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="'.$filename.'.pdf"');
    }

    /**
     * @throws \Mpdf\MpdfException
     */
    public function asController(SeoSite $seoSite, SeoAudit $seoAudit, ActionRequest $request): Response
    {
        $this->initialisationFromGroup(group(), $request);

        abort_unless($seoAudit->seo_site_id === $seoSite->id && $seoAudit->state === SeoAuditStateEnum::COMPLETED, 404);

        $previous = SeoAudit::where('seo_site_id', $seoSite->id)->where('state', SeoAuditStateEnum::COMPLETED)
            ->when($request->integer('compare'), fn ($query, $id) => $query->whereKey($id), fn ($query) => $query->where('id', '<', $seoAudit->id)->orderByDesc('id'))
            ->first();

        return $this->handle($seoSite, $seoAudit, $previous);
    }
}
