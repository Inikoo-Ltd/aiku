<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithShopPpcPermissions;
use App\Models\Web\SeoSite;
use App\Models\SysAdmin\User;
use App\Models\Web\SeoReportSubscription;
use Illuminate\Http\RedirectResponse;
use Lorisleiva\Actions\ActionRequest;

/**
 * Turns the weekly SEO report email on or off for the person asking: for one SEO site, ours or
 * external, or for every website from the SEO portfolio (INI-718).
 */
class ToggleSeoReportSubscription extends OrgAction
{
    use WithShopPpcPermissions;

    public function authorize(ActionRequest $request): bool
    {
        return $this->canViewGroupSeo($request->user());
    }

    public function handle(User $user, ?SeoSite $site): bool
    {
        $subscription = SeoReportSubscription::where('user_id', $user->id)->where('seo_site_id', $site?->id)->first();

        if ($subscription) {
            $subscription->delete();

            return false;
        }

        SeoReportSubscription::create(['user_id' => $user->id, 'seo_site_id' => $site?->id, 'shop_id' => $site?->shop_id]);

        return true;
    }

    public static function isSubscribed(User $user, ?SeoSite $site): bool
    {
        return SeoReportSubscription::where('user_id', $user->id)->where('seo_site_id', $site?->id)->exists();
    }

    public function asController(SeoSite $seoSite, ActionRequest $request): bool
    {
        $this->initialisationFromGroup($seoSite->group, $request);

        return $this->handle($request->user(), $seoSite);
    }

    public function inPortfolio(ActionRequest $request): bool
    {
        $this->initialisationFromGroup(group(), $request);

        return $this->handle($request->user(), null);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
