<?php

/*
 * Author: Ganes <gustiganes@gmail.com>
 * Created on: 23-06-2025, Bali, Indonesia
 * Github: https://github.com/Ganes556
 * Copyright: 2025
 *
*/

namespace App\Actions\Masters\MasterCollection\UI;

use App\Actions\Catalogue\Collection\UI\IndexCollectionsInMasterCollection;
use App\Actions\OrgAction;
use App\Actions\Helpers\History\UI\IndexHistory;
use App\Actions\Masters\MasterAsset\UI\IndexMasterProductsInMasterCollection;
use App\Actions\Masters\MasterCollection\GetMasterCollectionsImages;
use App\Actions\Masters\MasterCollection\GetMasterCollectionsInMasterCollection;
use App\Actions\Masters\MasterProductCategory\UI\IndexMasterFamiliesInMasterCollection;
use App\Actions\Masters\MasterProductCategory\UI\ShowMasterDepartment;
use App\Actions\Masters\MasterShop\UI\ShowMasterShop;
use App\Actions\Traits\Authorisations\WithMastersAuthorisation;
use App\Enums\Catalogue\MasterProductCategory\MasterProductCategoryTypeEnum;
use App\Enums\UI\SupplyChain\MasterCollectionTabsEnum;
use App\Http\Resources\Catalogue\CollectionsResource;
use App\Http\Resources\Catalogue\FamiliesInCollectionResource;
use App\Http\Resources\History\HistoryResource;
use App\Http\Resources\Masters\MasterCollectionsResource;
use App\Http\Resources\Masters\MasterCollectionTimeSeriesResource;
use App\Http\Resources\Masters\MasterProductsResource;
use App\Models\Masters\MasterCollection;
use App\Models\Masters\MasterProductCategory;
use App\Models\Masters\MasterShop;
use App\Models\SysAdmin\Group;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowMasterCollection extends OrgAction
{
    use WithMastersAuthorisation;
    use WithMasterCollectionNavigation;
    use WithMasterCollectionSubNavigation;

    private MasterShop|MasterProductCategory|Group $parent;

    public function handle(MasterCollection $masterCollection): MasterCollection
    {
        return $masterCollection;
    }

    public function asController(MasterShop $masterShop, MasterCollection $masterCollection, ActionRequest $request): MasterCollection
    {
        $this->parent = $masterShop;
        $group = group();

        $this->initialisationFromGroup($group, $request)->withTab(MasterCollectionTabsEnum::values());

        return $this->handle($masterCollection);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inMasterDepartmentInMasterShop(MasterShop $masterShop, MasterProductCategory $masterDepartment, MasterCollection $masterCollection, ActionRequest $request): MasterCollection
    {
        $this->parent = $masterDepartment;
        $group = group();

        $this->initialisationFromGroup($group, $request)->withTab(MasterCollectionTabsEnum::values());

        return $this->handle($masterCollection);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inMasterSubDepartmentInMasterShop(MasterShop $masterShop, MasterProductCategory $masterSubDepartment, MasterCollection $masterCollection, ActionRequest $request): MasterCollection
    {
        $this->parent = $masterSubDepartment;
        $group = group();

        $this->initialisationFromGroup($group, $request)->withTab(MasterCollectionTabsEnum::values());

        return $this->handle($masterCollection);
    }


    public function inGroup(MasterCollection $masterCollection, ActionRequest $request): MasterCollection
    {
        $group        = group();
        $this->parent = $group;
        $this->initialisationFromGroup($group, $request)->withTab(MasterCollectionTabsEnum::values());

        return $this->handle($masterCollection);
    }

    public function htmlResponse(MasterCollection $masterCollection, ActionRequest $request): Response
    {
        $subNavigation = $this->getMasterCollectionSubNavigation($masterCollection);

        return Inertia::render(
            'Masters/MasterCollection',
            [
                'title'       => __('Master collection').': '.$masterCollection->code,
                'breadcrumbs' => $this->getBreadcrumbs(
                    $masterCollection,
                    $request->route()->getName(),
                    $request->route()->originalParameters()
                ),
                'navigation'  => [
                    'previous' => $this->getPreviousModel($masterCollection, $request),
                    'next'     => $this->getNextModel($masterCollection, $request),
                ],
                'pageHead'    => [
                    'title'   => $masterCollection->name,
                    'model'   => __("Master collection"),
                    'icon'    => [
                        'icon'  => ['fal', 'fa-album-collection'],
                        'title' => __('Master collection')
                    ],
                    'iconRight' => $masterCollection->status ? [
                        'tooltip' => __('Active'),
                        'icon'    => 'fas fa-check-circle',
                        'class'   => 'text-green-400'
                    ] : [
                        'tooltip' => __('Closed'),
                        'icon'    => 'fas fa-times-circle',
                        'class'   => 'text-red-400'
                    ],
                    'actions' => $this->canEdit ? [
                        [
                            'type'    => 'button',
                            'style'   => 'edit',
                            'tooltip' => __('Edit'),
                            'route'   => [
                                'name'       => 'grp.masters.master_shops.show.master_collections.edit',
                                'parameters' => [
                                    'masterShop' => $masterCollection->masterShop->slug,
                                    'masterCollection' => $masterCollection->slug
                                ]
                            ]
                        ]
                    ] : [],
                    'subNavigation' => $subNavigation,
                ],
                'tabs'        => [
                    'current'    => $this->tab,
                    'navigation' => MasterCollectionTabsEnum::navigation()
                ],
                'routes'      => [
                    'families'    => [
                        'dataList'     => [
                            'name'       => 'grp.json.master_shop.master_families_not_attached_to_master_collection',
                            'parameters' => [
                                'masterShop'  => $masterCollection->masterShop->slug,
                                'scope' => $masterCollection->slug
                            ]
                        ],
                        'submitAttach' => [
                            'name'       => 'grp.models.master_collection.attach-models',
                            'parameters' => [
                                'masterCollection' => $masterCollection->id
                            ]
                        ],
                        'detach'       => [
                            'method'     => 'delete',
                            'name'       => 'grp.models.master_collection.detach-models',
                            'parameters' => [
                                'masterCollection' => $masterCollection->id
                            ]
                        ]
                    ],
                    'products'    => [
                        'dataList'     => [
                            'name'       => 'grp.json.master_shop.master_products_not_attached_to_master_collection',
                            'parameters' => [
                                'masterShop'          => $masterCollection->masterShop->slug,
                                'masterCollection'    => $masterCollection->slug
                            ]
                        ],
                        'submitAttach' => [
                            'name'       => 'grp.models.master_collection.attach-models',
                            'parameters' => [
                                'masterCollection' => $masterCollection->id
                            ]
                        ],
                        'detach'       => [
                            'method'     => 'delete',
                            'name'       => 'grp.models.master_collection.detach-models',
                            'parameters' => [
                                'masterCollection' => $masterCollection->id
                            ]
                        ]
                    ],
                    'collections' => [
                        'dataList'     => [
                            'name'       => 'grp.json.master_shop.master_collections_not_attached_to_master_collection',
                            'parameters' => [
                                'masterShop'  => $masterCollection->masterShop->slug,
                                'scope' => $masterCollection->slug
                            ]
                        ],
                        'submitAttach' => [
                            'name'       => 'grp.models.master_collection.attach-models',
                            'parameters' => [
                                'masterCollection' => $masterCollection->id
                            ]
                        ],
                        'detach'       => [
                            'method'     => 'delete',
                            'name'       => 'grp.models.master_collection.detach-models',
                            'parameters' => [
                                'masterCollection' => $masterCollection->id
                            ]
                        ]
                    ]
                ],

                MasterCollectionTabsEnum::SHOWCASE->value => $this->tab == MasterCollectionTabsEnum::SHOWCASE->value ?
                    fn () => GetMasterCollectionShowcase::run($masterCollection)
                    : Inertia::optional(fn () => GetMasterCollectionShowcase::run($masterCollection)),

                'salesData' => $this->tab == MasterCollectionTabsEnum::SHOWCASE->value ?
                    fn () => GetMasterCollectionTimeSeriesData::run($masterCollection)
                    : Inertia::optional(fn () => GetMasterCollectionTimeSeriesData::run($masterCollection)),

                MasterCollectionTabsEnum::SALES->value => $this->tab == MasterCollectionTabsEnum::SALES->value ?
                    fn () => MasterCollectionTimeSeriesResource::collection(IndexMasterCollectionTimeSeries::run($masterCollection, MasterCollectionTabsEnum::SALES->value))
                    : Inertia::optional(fn () => MasterCollectionTimeSeriesResource::collection(IndexMasterCollectionTimeSeries::run($masterCollection, MasterCollectionTabsEnum::SALES->value))),

                // MasterCollectionTabsEnum::FAMILIES->value => $this->tab == MasterCollectionTabsEnum::FAMILIES->value ?
                //     fn () => FamiliesInCollectionResource::collection(IndexMasterFamiliesInMasterCollection::run($masterCollection, prefix: MasterCollectionTabsEnum::FAMILIES->value))
                //     : Inertia::optional(fn () => FamiliesInCollectionResource::collection(IndexMasterFamiliesInMasterCollection::run($masterCollection, prefix: MasterCollectionTabsEnum::FAMILIES->value))),

                // MasterCollectionTabsEnum::PRODUCTS->value => $this->tab == MasterCollectionTabsEnum::PRODUCTS->value ?
                //     fn () => MasterProductsResource::collection(IndexMasterProductsInMasterCollection::run($masterCollection, prefix: MasterCollectionTabsEnum::PRODUCTS->value))
                //     : Inertia::optional(fn () => MasterProductsResource::collection(IndexMasterProductsInMasterCollection::run($masterCollection, prefix: MasterCollectionTabsEnum::PRODUCTS->value))),

                // MasterCollectionTabsEnum::COLLECTIONS->value => $this->tab == MasterCollectionTabsEnum::COLLECTIONS->value ?
                //     fn () => MasterCollectionsResource::collection(GetMasterCollectionsInMasterCollection::run($masterCollection, prefix: MasterCollectionTabsEnum::COLLECTIONS->value))
                //     : Inertia::optional(fn () => MasterCollectionsResource::collection(GetMasterCollectionsInMasterCollection::run($masterCollection, prefix: MasterCollectionTabsEnum::COLLECTIONS->value))),

                MasterCollectionTabsEnum::FAMILIES_ORDER->value => $this->tab == MasterCollectionTabsEnum::FAMILIES_ORDER->value ?
                    fn () => GetMasterCollectionFamiliesOrder::run($masterCollection, $this->canEdit)
                    : Inertia::optional(fn () => GetMasterCollectionFamiliesOrder::run($masterCollection, $this->canEdit)),

                MasterCollectionTabsEnum::PRODUCTS_ORDER->value => $this->tab == MasterCollectionTabsEnum::PRODUCTS_ORDER->value ?
                    fn () => GetMasterCollectionProductsOrder::run($masterCollection, $this->canEdit)
                    : Inertia::optional(fn () => GetMasterCollectionProductsOrder::run($masterCollection, $this->canEdit)),

                MasterCollectionTabsEnum::IMAGES->value => $this->tab == MasterCollectionTabsEnum::IMAGES->value ?
                    fn () =>  GetMasterCollectionsImages::run($masterCollection)
                    : Inertia::optional(fn () => GetMasterCollectionsImages::run($masterCollection)),

                MasterCollectionTabsEnum::HISTORY->value => $this->tab == MasterCollectionTabsEnum::HISTORY->value ?
                    fn () => HistoryResource::collection(IndexHistory::run($masterCollection, prefix: MasterCollectionTabsEnum::HISTORY->value))
                    : Inertia::optional(fn () => HistoryResource::collection(IndexHistory::run($masterCollection, prefix: MasterCollectionTabsEnum::HISTORY->value))),

                // MasterCollectionTabsEnum::SHOP_COLLECTIONS->value => $this->tab == MasterCollectionTabsEnum::SHOP_COLLECTIONS->value ?
                //     fn () => CollectionsResource::collection(IndexCollectionsInMasterCollection::run($masterCollection, prefix: MasterCollectionTabsEnum::SHOP_COLLECTIONS->value))
                //     : Inertia::optional(fn () => CollectionsResource::collection(IndexCollectionsInMasterCollection::run($masterCollection, prefix: MasterCollectionTabsEnum::SHOP_COLLECTIONS->value))),
            ]
        )
        // ->table(
        //     IndexMasterFamiliesInMasterCollection::make()->tableStructure(
        //         masterCollection: $masterCollection,
        //         prefix: MasterCollectionTabsEnum::FAMILIES->value,
        //     )
        // )
        // ->table(
        //     IndexMasterProductsInMasterCollection::make()->tableStructure(
        //         masterCollection: $masterCollection,
        //         prefix: MasterCollectionTabsEnum::PRODUCTS->value,
        //     )
        // )
        // ->table(
        //     GetMasterCollectionsInMasterCollection::make()->tableStructure(
        //         masterCollection: $masterCollection,
        //         prefix: MasterCollectionTabsEnum::COLLECTIONS->value,
        //     )
        // )
        // ->table(
        //     IndexCollectionsInMasterCollection::make()->tableStructure(
        //         masterCollection: $masterCollection,
        //         prefix: MasterCollectionTabsEnum::SHOP_COLLECTIONS->value,
        //     )
        // )
        ->table(
            IndexHistory::make()->tableStructure(
                prefix: MasterCollectionTabsEnum::HISTORY->value,
            )
        )
        ->table(
            IndexMasterCollectionTimeSeries::make()->tableStructure(MasterCollectionTabsEnum::SALES->value)
        );
    }

    public function jsonResponse(MasterCollection $masterCollection): CollectionsResource
    {
        return new CollectionsResource($masterCollection);
    }

    public function getBreadcrumbs(MasterCollection $masterCollection, string $routeName, array $routeParameters, $suffix = null): array
    {
        $headCrumb = function (MasterCollection $masterCollection, array $routeParameters, $suffix) {
            return [
                [
                    'type'           => 'modelWithIndex',
                    'modelWithIndex' => [
                        'index' => [
                            'route' => $routeParameters['index'],
                            'label' => __('Master Collections')
                        ],
                        'model' => [
                            'route' => $routeParameters['model'],
                            'label' => $masterCollection->code,
                        ],
                    ],
                    'suffix'         => $suffix,
                ],
            ];
        };

        $parentRoute = null;
        if ($routeName == 'grp.masters.master_shops.show.master_departments.show.master_collections.show') {
            $parentRoute = $this->parent ?? MasterProductCategory::where('type', MasterProductCategoryTypeEnum::DEPARTMENT)->where('slug', data_get($routeParameters, 'masterDepartment'))->first();
        }

        return match ($routeName) {
            'grp.masters.master_shops.show.master_collections.show' =>
            array_merge(
                ShowMasterShop::make()->getBreadcrumbs($masterCollection->masterShop),
                $headCrumb(
                    $masterCollection,
                    [
                        'index' => [
                            'name'       => 'grp.masters.master_shops.show.master_collections.index',
                            'parameters' => $routeParameters
                        ],
                        'model' => [
                            'name'       => 'grp.masters.master_shops.show.master_collections.show',
                            'parameters' => $routeParameters
                        ]
                    ],
                    $suffix
                )
            ),
            'grp.masters.master_shops.show.master_departments.show.master_collections.show' =>
            array_merge(
                ShowMasterDepartment::make()->getBreadcrumbs($masterCollection->masterShop, $parentRoute, $routeName, $routeParameters, $suffix),
                $headCrumb(
                    $masterCollection,
                    [
                        'index' => [
                            'name'       => 'grp.masters.master_shops.show.master_departments.show.master_collections.index',
                            'parameters' => $routeParameters
                        ],
                        'model' => [
                            'name'       => 'grp.masters.master_shops.show.master_departments.show.master_collections.show',
                            'parameters' => $routeParameters
                        ]
                    ],
                    $suffix
                )
            ),
            default => []
        };
    }

}
