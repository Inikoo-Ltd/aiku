<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 31 Mar 2026 20:41:11 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Inventory\OrganisationStockHistory\UI;

use App\Actions\Inventory\OrgStockHistory\UI\IndexLocationOrgStocksForOrganisationStockHistory;
use App\Actions\Inventory\OrgStockHistory\UI\IndexOrgStockHistories;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\Inventory\WithInventoryAuthorisation;
use App\Enums\UI\Inventory\OrganisationStockHistoryTabsEnum;
use App\Http\Resources\Inventory\LocationOrgStockHistoriesResource;
use App\Http\Resources\Inventory\OrgStockHistoryResource;
use App\Models\Inventory\OrganisationStockHistory;
use App\Models\Inventory\Warehouse;
use App\Models\SysAdmin\Organisation;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowOrganisationStockHistory extends OrgAction
{
    use WithInventoryAuthorisation;

    public function asController(Organisation $organisation, Warehouse $warehouse, OrganisationStockHistory $organisationStockHistory, ActionRequest $request): OrganisationStockHistory
    {
        $this->initialisationFromWarehouse($warehouse, $request)->withTab(OrganisationStockHistoryTabsEnum::values());
        abort_unless($organisationStockHistory->organisation_id === $warehouse->organisation_id, 404);

        return $this->handle($organisationStockHistory);
    }

    public function handle(OrganisationStockHistory $organisationStockHistory): OrganisationStockHistory
    {
        return $organisationStockHistory;
    }

    public function htmlResponse(OrganisationStockHistory $organisationStockHistory, ActionRequest $request): Response
    {
        return Inertia::render(
            'Org/Inventory/OrganisationStockHistory',
            [
                'breadcrumbs'    => $this->getBreadcrumbs(
                    $organisationStockHistory,
                    $request->route()->originalParameters()
                ),
                'title'          => __('Stock History').' '.$organisationStockHistory->date->format('D, M j, Y'),
                'pageHead'       => [
                    'icon'  => [
                        'title' => __('Stock History').' '.$organisationStockHistory->date->format('D, M j, Y'),
                        'icon'  => 'fal fa-inventory'
                    ],
                    'title' => __('Stock History').' '.$organisationStockHistory->date->format('D, M j, Y'),
                ],
                'wac_calculations_start_date' => $organisationStockHistory->organisation->wac_calculations_start_date,
                'tabs'           => [
                    'current'    => $this->tab,
                    'navigation' => OrganisationStockHistoryTabsEnum::navigation(),
                ],
                'download_route' => [
                    'name'       => 'grp.org.warehouses.show.inventory.org_stock_histories.show.export',
                    'parameters' => $request->route()->originalParameters(),
                ],

                OrganisationStockHistoryTabsEnum::ORG_STOCKS->value => $this->tab == OrganisationStockHistoryTabsEnum::ORG_STOCKS->value ?
                    fn () => OrgStockHistoryResource::collection(IndexOrgStockHistories::run($organisationStockHistory, OrganisationStockHistoryTabsEnum::ORG_STOCKS->value))
                    : Inertia::optional(fn () => OrgStockHistoryResource::collection(IndexOrgStockHistories::run($organisationStockHistory, OrganisationStockHistoryTabsEnum::ORG_STOCKS->value))),

                OrganisationStockHistoryTabsEnum::LOCATION_ORG_STOCKS->value => $this->tab == OrganisationStockHistoryTabsEnum::LOCATION_ORG_STOCKS->value ?
                    fn () => LocationOrgStockHistoriesResource::collection(IndexLocationOrgStocksForOrganisationStockHistory::run($organisationStockHistory, OrganisationStockHistoryTabsEnum::LOCATION_ORG_STOCKS->value))
                    : Inertia::optional(fn () => LocationOrgStockHistoriesResource::collection(IndexLocationOrgStocksForOrganisationStockHistory::run($organisationStockHistory, OrganisationStockHistoryTabsEnum::LOCATION_ORG_STOCKS->value))),

                OrganisationStockHistoryTabsEnum::OUT_OF_STOCK->value => $this->tab == OrganisationStockHistoryTabsEnum::OUT_OF_STOCK->value ?
                    fn () => OrgStockHistoryResource::collection(IndexOrgStockHistories::run($organisationStockHistory, OrganisationStockHistoryTabsEnum::OUT_OF_STOCK->value, 'out_of_stock'))
                    : Inertia::optional(fn () => OrgStockHistoryResource::collection(IndexOrgStockHistories::run($organisationStockHistory, OrganisationStockHistoryTabsEnum::OUT_OF_STOCK->value, 'out_of_stock'))),

                OrganisationStockHistoryTabsEnum::NOT_SOLD_1Y->value => $this->tab == OrganisationStockHistoryTabsEnum::NOT_SOLD_1Y->value ?
                    fn () => OrgStockHistoryResource::collection(IndexOrgStockHistories::run($organisationStockHistory, OrganisationStockHistoryTabsEnum::NOT_SOLD_1Y->value, 'not_sold_1y'))
                    : Inertia::optional(fn () => OrgStockHistoryResource::collection(IndexOrgStockHistories::run($organisationStockHistory, OrganisationStockHistoryTabsEnum::NOT_SOLD_1Y->value, 'not_sold_1y'))),

                OrganisationStockHistoryTabsEnum::DORMANT_STOCK_1Y->value => $this->tab == OrganisationStockHistoryTabsEnum::DORMANT_STOCK_1Y->value ?
                    fn () => OrgStockHistoryResource::collection(IndexOrgStockHistories::run($organisationStockHistory, OrganisationStockHistoryTabsEnum::DORMANT_STOCK_1Y->value, 'dormant_stock_1y'))
                    : Inertia::optional(fn () => OrgStockHistoryResource::collection(IndexOrgStockHistories::run($organisationStockHistory, OrganisationStockHistoryTabsEnum::DORMANT_STOCK_1Y->value, 'dormant_stock_1y'))),

            ]
        )->table(IndexOrgStockHistories::make()->tableStructure($organisationStockHistory, prefix: OrganisationStockHistoryTabsEnum::ORG_STOCKS->value))
            ->table(IndexLocationOrgStocksForOrganisationStockHistory::make()->tableStructure(prefix: OrganisationStockHistoryTabsEnum::LOCATION_ORG_STOCKS->value))
            ->table(IndexOrgStockHistories::make()->tableStructure($organisationStockHistory, prefix: OrganisationStockHistoryTabsEnum::OUT_OF_STOCK->value))
            ->table(IndexOrgStockHistories::make()->tableStructure($organisationStockHistory, prefix: OrganisationStockHistoryTabsEnum::NOT_SOLD_1Y->value))
            ->table(IndexOrgStockHistories::make()->tableStructure($organisationStockHistory, prefix: OrganisationStockHistoryTabsEnum::DORMANT_STOCK_1Y->value));
    }

    public function getBreadcrumbs(OrganisationStockHistory $organisationStockHistory, array $routeParameters): array
    {
        return array_merge(
            IndexOrganisationStockHistories::make()->getBreadcrumbs(Arr::except($routeParameters, 'organisationStockHistory')),
            [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'label' => $organisationStockHistory->date->format('D, M j, Y'),
                    ],
                ],
            ]
        );
    }
}
