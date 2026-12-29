<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 11 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Accounting\RunningCosts\UI;

use App\Actions\Accounting\RunningCosts\GetRunningCosts;
use App\Actions\Accounting\UI\ShowAccountingDashboard;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithAccountingPagesAuthorisation;
use App\Models\SysAdmin\Organisation;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

/**
 * Running costs of the organisation for the last 12 months, read from the invoices its vendors send.
 */
class ShowRunningCosts extends OrgAction
{
    use WithAccountingPagesAuthorisation;

    public const int MONTHS = 12;

    /**
     * @return array<string, mixed>
     */
    public function handle(Organisation $organisation): array
    {
        return GetRunningCosts::make()->handle($organisation, now()->startOfMonth()->subMonths(self::MONTHS - 1), now());
    }

    /**
     * @return array<string, mixed>
     */
    public function asController(Organisation $organisation, ActionRequest $request): array
    {
        $this->initialisation($organisation, $request);

        return $this->handle($organisation);
    }

    public function htmlResponse(array $runningCosts, ActionRequest $request): Response
    {
        $vendorsHidden = !$request->user()->canSeeSensitiveInformation($this->organisation);

        return Inertia::render(
            'Org/Accounting/RunningCosts',
            [
                'breadcrumbs'  => $this->getBreadcrumbs($request->route()->originalParameters()),
                'title'        => __('Running costs'),
                'pageHead'     => [
                    'title' => __('Running costs'),
                    'icon'  => ['fal', 'fa-receipt'],
                ],
                'runningCosts'  => $vendorsHidden ? [...$runningCosts, 'vendors' => []] : $runningCosts,
                'vendorsHidden' => $vendorsHidden,
                'documentsUrl' => route('grp.org.accounting.received_e_invoices.index', [$this->organisation->slug]),
            ]
        );
    }

    public function getBreadcrumbs(array $routeParameters): array
    {
        return array_merge(
            ShowAccountingDashboard::make()->getBreadcrumbs('grp.org.accounting.dashboard', $routeParameters),
            [
                ['type' => 'simple', 'simple' => ['route' => ['name' => 'grp.org.accounting.running_costs.index', 'parameters' => $routeParameters], 'label' => __('Running costs')]],
            ]
        );
    }
}
