<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo\UI;

use App\Actions\Web\Seo\ToggleSeoReportSubscription;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithShopPpcPermissions;
use App\Actions\UI\Dashboards\ShowGroupDashboard;
use App\Actions\Web\Seo\GetSeoPortfolio;
use App\Enums\Web\Seo\SeoSitePlanEnum;
use App\Enums\Web\Seo\SeoSiteStatusEnum;
use App\Models\Helpers\Country;
use App\Models\Helpers\Language;
use App\Models\SysAdmin\Group;
use App\InertiaTable\InertiaTable;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowSeoPortfolio extends OrgAction
{
    use WithShopPpcPermissions;

    public function authorize(ActionRequest $request): bool
    {
        return $this->canViewGroupSeo($request->user());
    }

    public function asController(ActionRequest $request): Group
    {
        $this->initialisationFromGroup(group(), $request);

        return group();
    }

    public function htmlResponse(Group $group, ActionRequest $request): Response
    {
        $title = __('SEO sites');

        return Inertia::render(
            'Org/Web/SeoPortfolio',
            [
                'breadcrumbs' => $this->getBreadcrumbs(),
                'title'       => $title,
                'pageHead'    => [
                    'title' => $title,
                    'icon'  => [
                        'icon'  => ['fal', 'fa-globe'],
                        'title' => $title,
                    ],
                ],
                'data'        => GetSeoPortfolio::run(),
                'addSite'     => [
                    'route'   => ['name' => 'grp.models.group.seo_site.store', 'parameters' => []],
                    'options' => [
                        'countries' => Country::orderBy('name')->get(['code', 'name'])->map(fn (Country $country) => ['value' => $country->code, 'label' => $country->name])->all(),
                        'languages' => Language::orderBy('name')->get(['code', 'name'])->map(fn (Language $language) => ['value' => $language->code, 'label' => $language->name])->all(),
                        'statuses'  => collect(SeoSiteStatusEnum::cases())->map(fn (SeoSiteStatusEnum $status) => ['value' => $status->value, 'label' => __(ucfirst($status->value))])->all(),
                        'plans'     => collect(SeoSitePlanEnum::cases())->map(fn (SeoSitePlanEnum $plan) => ['value' => $plan->value, 'label' => __(ucfirst($plan->value))])->all(),
                    ],
                ],
                'reportSubscription' => [
                    'is_subscribed' => ToggleSeoReportSubscription::isSubscribed($request->user(), null),
                    'route'         => ['name' => 'grp.models.group.seo_report_subscription.toggle', 'parameters' => []],
                ],
            ]
        )->table(fn (InertiaTable $table) => $table->name('audit_estimate')
            ->column(key: 'label', label: __('Module'), canBeHidden: false)
            ->column(key: 'domains', label: __('Data to fetch'), canBeHidden: false, align: 'right')
            ->column(key: 'cost', label: __('Cost'), canBeHidden: false, align: 'right'));
    }

    /**
     * The root of every page in the SEO menu (INI-708).
     */
    public static function rootBreadcrumbs(): array
    {
        return [
            ...ShowGroupDashboard::make()->getBreadcrumbs(),
            [
                'type'   => 'simple',
                'simple' => [
                    'route' => ['name' => 'grp.seo.sites.index'],
                    'label' => __('SEO'),
                ],
            ],
        ];
    }

    public function getBreadcrumbs(): array
    {
        return [
            ...self::rootBreadcrumbs(),
            [
                'type'   => 'simple',
                'simple' => [
                    'route' => ['name' => 'grp.seo.sites.index'],
                    'label' => __('Sites'),
                ],
            ],
        ];
    }
}
