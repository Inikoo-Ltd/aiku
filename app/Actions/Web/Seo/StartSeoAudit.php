<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithShopPpcPermissions;
use App\Actions\Web\Seo\Json\GetSeoAuditEstimate;
use App\Enums\Web\Seo\SeoAuditStateEnum;
use App\Models\Web\SeoAudit;
use App\Models\Web\SeoSite;
use App\Services\DataForSeo\DataForSeoClient;
use App\Services\SeoApi\SeoApiBudget;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

/**
 * The Run audit button of the SEO dashboard (INI-685): checks the budget and that no audit of the site is running, then runs the audit in the background.
 */
class StartSeoAudit extends OrgAction
{
    use WithShopPpcPermissions;

    /** A running audit older than this lost its worker */
    public const int STALE_HOURS = 2;

    public function authorize(ActionRequest $request): bool
    {
        return $this->canViewGroupSeo($request->user());
    }

    /**
     * @throws ValidationException
     */
    public function handle(SeoSite $seoSite, ActionRequest $request): void
    {
        if (!DataForSeoClient::make()) {
            throw ValidationException::withMessages(['audit' => __('DataForSEO is not set up, so no audit can run.')]);
        }

        if (SeoApiBudget::isReached()) {
            throw ValidationException::withMessages(['audit' => __('The monthly SEO API budget is spent, so no audit can run until next month or until the budget is raised.')]);
        }

        $estimate = GetSeoAuditEstimate::make()->handle($seoSite);

        if ($estimate['total'] > $estimate['budget_left']) {
            throw ValidationException::withMessages(['audit' => __('The estimated cost of this audit ($:cost) is more than what is left of the monthly SEO API budget ($:left).', [
                'cost' => number_format($estimate['total'], 2),
                'left' => number_format($estimate['budget_left'], 2),
            ])]);
        }

        $audit = DB::transaction(function () use ($seoSite, $request) {
            SeoSite::whereKey($seoSite->id)->lockForUpdate()->first();

            SeoAudit::where('seo_site_id', $seoSite->id)->where('state', SeoAuditStateEnum::RUNNING)->where('started_at', '<', now()->subHours(self::STALE_HOURS))
                ->update(['state' => SeoAuditStateEnum::FAILED, 'error' => __('The audit was interrupted.'), 'finished_at' => now()]);

            if (SeoAudit::where('seo_site_id', $seoSite->id)->where('state', SeoAuditStateEnum::RUNNING)->exists()) {
                return null;
            }

            return SeoAudit::create([
                'seo_site_id' => $seoSite->id,
                'user_id'     => $request->user()?->id,
                'state'       => SeoAuditStateEnum::RUNNING,
                'plan'        => $seoSite->plan,
                'started_at'  => now(),
            ]);
        });

        if (!$audit) {
            throw ValidationException::withMessages(['audit' => __('An audit of this site is already running.')]);
        }

        RunSeoAudit::dispatch($seoSite, $request->user(), $audit);
    }

    /**
     * @throws ValidationException
     */
    public function asController(SeoSite $seoSite, ActionRequest $request): void
    {
        $this->initialisationFromGroup(group(), $request);

        $this->handle($seoSite, $request);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
