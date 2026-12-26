<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 27 Apr 2023 16:35:18 Malaysia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\Catalogue\ProductCategory\UI;

use App\Models\Goods\TradeUnit;
use App\Actions\Goods\TradeUnit\UI\GetTradeUnitDocuments;
use App\Actions\Catalogue\ProductCategory\RelatedProductCategories\GetRelatedProductCategories;
use App\Actions\Catalogue\ProductCategory\RelatedProducts\GetRelatedProducts;
use App\Actions\Catalogue\SalesAnalysis\GetSalesAnalysis;
use App\Actions\Catalogue\SalesAnalysis\SalesAnalysisScope;
use App\Actions\Catalogue\Shop\UI\ShowShop;
use App\Actions\Catalogue\Variant\IndexVariant;
use App\Actions\Catalogue\WithFamilySubNavigation;
use App\Actions\Comms\Mailshot\UI\IndexMailshots;
use App\Actions\CRM\Customer\UI\IndexCustomers;
use App\Actions\Discounts\Offer\UI\IndexOffers;
use App\Actions\Helpers\History\UI\IndexHistory;
use App\Actions\OrgAction;
use App\Actions\Reviews\UI\IndexReviews;
use App\Actions\Traits\Authorisations\WithCatalogueAuthorisation;
use App\Actions\Traits\Authorisations\WithReviewsPermissions;
use App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum;
use App\Enums\Catalogue\Review\ReviewContextEnum;
use App\Enums\Discounts\OfferCampaign\OfferCampaignTypeEnum;
use App\Enums\UI\Catalogue\FamilyTabsEnum;
use App\Http\Resources\Catalogue\DepartmentsResource;
use App\Http\Resources\Catalogue\OffersResource;
use App\Http\Resources\Catalogue\ReviewsResource;
use App\Http\Resources\Catalogue\VariantsResource;
use App\Http\Resources\CRM\CustomersResource;
use App\Http\Resources\History\HistoryResource;
use App\Models\Catalogue\ProductCategory;
use App\Models\Catalogue\Shop;
use App\Models\Reviews\ReviewRatingLabel;
use App\Models\SysAdmin\Organisation;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowFamily extends OrgAction
{
    use WithCatalogueAuthorisation;
    use WithFamilySubNavigation;
    use WithFamilyNavigation;
    use WithWebpageActions;
    use WithCategoryOfferPermissions;
    use WithReviewsPermissions;

    private Organisation|ProductCategory|Shop $parent;

    public function handle(ProductCategory $family): ProductCategory
    {
        if ($family->type != ProductCategoryTypeEnum::FAMILY) {
            abort(404);
        }

        return $family;
    }

    public function asController(Organisation $organisation, Shop $shop, ProductCategory $department, ProductCategory $family, ActionRequest $request): ProductCategory
    {
        $this->parent = $department;

        $this->initialisationFromShop($shop, $request)->withTab(FamilyTabsEnum::valuesExcept([FamilyTabsEnum::SALES]));

        return $this->handle($family);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inShop(Organisation $organisation, Shop $shop, ProductCategory $family, ActionRequest $request): ProductCategory
    {
        $this->parent = $shop;
        $this->initialisationFromShop($shop, $request)->withTab(FamilyTabsEnum::valuesExcept([FamilyTabsEnum::SALES]));

        return $this->handle($family);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inSubDepartment(Organisation $organisation, Shop $shop, ProductCategory $department, ProductCategory $subDepartment, ProductCategory $family, ActionRequest $request): ProductCategory
    {
        $this->parent = $subDepartment;

        $this->initialisationFromShop($shop, $request)->withTab(FamilyTabsEnum::valuesExcept([FamilyTabsEnum::SALES]));

        return $this->handle($family);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inSubDepartmentInShop(Organisation $organisation, Shop $shop, ProductCategory $subDepartment, ProductCategory $family, ActionRequest $request): ProductCategory
    {
        $this->parent = $subDepartment;

        $this->initialisationFromShop($shop, $request)->withTab(FamilyTabsEnum::valuesExcept([FamilyTabsEnum::SALES]));

        return $this->handle($family);
    }

    public function getActions(ProductCategory $family, ActionRequest $request): array
    {
        $actions = [];

        return array_merge($actions, [
            $this->getWebpageActions($family),
            $this->canEdit ? [
                'type'  => 'button',
                'style' => 'edit',
                'route' => [
                    'name'       => preg_replace('/show$/', 'edit', $request->route()->getName()),
                    'parameters' => $request->route()->originalParameters()
                ]
            ] : false,
        ]);
    }

    public function htmlResponse(ProductCategory $family, ActionRequest $request): Response
    {
        $categoryOfferCampaign = $family->shop->offerCampaigns()->where('type', OfferCampaignTypeEnum::CATEGORY_OFFERS)->first();

        $parentTag = [];

        if ($this->parent instanceof ProductCategory) {
            if ($this->parent->type == ProductCategoryTypeEnum::DEPARTMENT) {
                $parentTag = [
                    [
                        'label' => $family->department->name,
                        'route' => [
                            'name'       => 'grp.org.shops.show.catalogue.departments.index',
                            'parameters' => $request->route()->originalParameters()
                        ],
                        'icon'  => 'fal fa-folder-tree'
                    ]
                ];
            } elseif ($this->parent->type == ProductCategoryTypeEnum::SUB_DEPARTMENT) {
                if (request()->route()->getName() == 'grp.org.shops.show.catalogue.sub_departments.show.families.show') {
                    $route = 'grp.org.shops.show.catalogue.sub_departments.show';
                } else {
                    $route = 'grp.org.shops.show.catalogue.departments.show.sub_departments.show';
                }
                $parentTag = [
                    [
                        'label' => $family->subDepartment->name,
                        'route' => [
                            'name'       => $route,
                            'parameters' => $request->route()->originalParameters()
                        ],
                        'icon'  => 'fal fa-folder-tree'
                    ]
                ];
            }
        }

        $urlMaster = null;
        if ($family->master_product_category_id) {
            $urlMaster = [
                'name'       => 'grp.majordomo.redirect_master_product_category',
                'parameters' => [
                    $family->masterProductCategory->id
                ]
            ];
        }

        $urlMasterTuf = null;
        if ($family->tradeUnitFamily) {
            $urlMasterTuf = [
                'name'       => 'grp.trade_units.families.show',
                'parameters' => [
                    $family->tradeUnitFamily->slug
                ]
            ];
        }

        $iconLinks = [];
        if ($family->has_gr_vol_discount) {
            $iconLinks[] = [
                'icon'    => 'fal fa-medal',
                'tooltip' => __('Gold Reward Volume Discount'),
                'color'   => '#D97706',
            ];
            if (!$family->follow_master_gr) {
                $iconLinks[] = [
                    'icon'    => 'fal fa-starfighter',
                    'tooltip' => __('Not following master GR'),
                    'color'   => '#DC2626',
                ];
            }
        }

        $tabs = [
            FamilyTabsEnum::SHOWCASE->value => $this->tab == FamilyTabsEnum::SHOWCASE->value ?
                fn () => GetProductCategoryShowcase::run($family)
                : Inertia::optional(fn () => GetProductCategoryShowcase::run($family)),

            FamilyTabsEnum::SALES_ANALYSIS->value => $this->tab == FamilyTabsEnum::SALES_ANALYSIS->value ?
                Inertia::defer(fn () => GetSalesAnalysis::run(SalesAnalysisScope::forProductCategory($family), $request->only(['from', 'to', 'compareFrom', 'compareTo', 'organisations', 'shops', 'partners'])), 'sales_analysis')
                : Inertia::optional(fn () => GetSalesAnalysis::run(SalesAnalysisScope::forProductCategory($family), $request->only(['from', 'to', 'compareFrom', 'compareTo', 'organisations', 'shops', 'partners']))),

            'sales_analysis_teaser' => $this->tab == FamilyTabsEnum::SHOWCASE->value ?
                Inertia::defer(fn () => GetSalesAnalysis::make()->teaser(SalesAnalysisScope::forProductCategory($family)), 'sales_analysis_teaser')
                : Inertia::optional(fn () => GetSalesAnalysis::make()->teaser(SalesAnalysisScope::forProductCategory($family))),

            FamilyTabsEnum::CUSTOMERS->value => $this->tab == FamilyTabsEnum::CUSTOMERS->value ?
                fn () => CustomersResource::collection(IndexCustomers::run(parent: $family->shop, prefix: FamilyTabsEnum::CUSTOMERS->value))
                : Inertia::optional(fn () => CustomersResource::collection(IndexCustomers::run(parent: $family->shop, prefix: FamilyTabsEnum::CUSTOMERS->value))),

            FamilyTabsEnum::ATTACHMENTS->value => $this->tab == FamilyTabsEnum::ATTACHMENTS->value ?
                fn () => ['documents' => GetTradeUnitDocuments::run(TradeUnit::whereHas('products', fn ($query) => $query->where('products.family_id', $family->id))->get())]
                : Inertia::optional(fn () => ['documents' => GetTradeUnitDocuments::run(TradeUnit::whereHas('products', fn ($query) => $query->where('products.family_id', $family->id))->get())]),

            FamilyTabsEnum::HISTORY->value => $this->tab == FamilyTabsEnum::HISTORY->value ?
                fn () => HistoryResource::collection(IndexHistory::run($family, FamilyTabsEnum::HISTORY->value))
                : Inertia::optional(fn () => HistoryResource::collection(IndexHistory::run($family, FamilyTabsEnum::HISTORY->value))),

            FamilyTabsEnum::IMAGES->value => $this->tab == FamilyTabsEnum::IMAGES->value ?
                fn () => GetProductCategoryImages::run($family, $this->canEdit)
                : Inertia::optional(fn () => GetProductCategoryImages::run($family, $this->canEdit)),

            FamilyTabsEnum::CONTENT->value => $this->tab == FamilyTabsEnum::CONTENT->value ?
                fn () => GetProductCategoryContent::run($family)
                : Inertia::optional(fn () => GetProductCategoryContent::run($family)),

            FamilyTabsEnum::OFFERS->value => $this->tab == FamilyTabsEnum::OFFERS->value ?
                fn () => OffersResource::collection(IndexOffers::make()->inProductCategory(parent: $family, prefix: FamilyTabsEnum::OFFERS->value))
                : Inertia::optional(fn () => OffersResource::collection(IndexOffers::make()->inProductCategory(parent: $family, prefix: FamilyTabsEnum::OFFERS->value))),

            FamilyTabsEnum::REVIEWS->value => $this->tab == FamilyTabsEnum::REVIEWS->value ?
                fn () => $this->getReviewsTabData($family)
                : Inertia::optional(fn () => $this->getReviewsTabData($family)),

            FamilyTabsEnum::RELATED_PRODUCT_CATEGORY->value => $this->tab == FamilyTabsEnum::RELATED_PRODUCT_CATEGORY->value ?
                    fn () => GetRelatedProductCategories::run($family, $this->canEdit)
                    : Inertia::optional(fn () => GetRelatedProductCategories::run($family, $this->canEdit)),

            FamilyTabsEnum::RELATED_PRODUCTS->value => $this->tab == FamilyTabsEnum::RELATED_PRODUCTS->value ?
                fn () => GetRelatedProducts::run($family)
                : Inertia::optional(fn () => GetRelatedProducts::run($family)),

            FamilyTabsEnum::EDIT_PAGE->value => $this->tab == FamilyTabsEnum::EDIT_PAGE->value ?
                fn () => GetFamilyEditPage::run($family, $this->canEdit, $request->user())
                : Inertia::optional(fn () => GetFamilyEditPage::run($family, $this->canEdit, $request->user())),

            FamilyTabsEnum::VARIANTS->value => $this->tab === FamilyTabsEnum::VARIANTS->value ?
                fn () => VariantsResource::collection(IndexVariant::run($family, FamilyTabsEnum::VARIANTS->value))
                : Inertia::optional(fn () => VariantsResource::collection(IndexVariant::run($family, FamilyTabsEnum::VARIANTS->value))),
        ];

        return Inertia::render(
            'Org/Catalogue/Family',
            [
                'title'            => __('Family') . ' ' . $family->code,
                'breadcrumbs'      => $this->getBreadcrumbs(
                    $family,
                    $request->route()->getName(),
                    $request->route()->originalParameters()
                ),
                'navigation'       => [
                    'previous' => $this->getPreviousModel($family, $request),
                    'next'     => $this->getNextModel($family, $request),
                ],
                'mini_breadcrumbs' => array_filter(
                    [
                        $family->department ? [
                            'label'   => $family->department->name,
                            'to'      => [
                                'name'       => 'grp.org.shops.show.catalogue.departments.show',
                                'parameters' => [
                                    'organisation' => $this->organisation->slug,
                                    'shop'         => $this->shop->slug,
                                    'department'   => $family->department->slug
                                ]
                            ],
                            'tooltip' => __('Department'),
                            'icon'    => ['fal', 'folder-tree']
                        ] : [],
                        ($family->subDepartment && $family->department) ? [
                            'label'   => $family->subDepartment->name,
                            'to'      => [
                                'name'       => 'grp.org.shops.show.catalogue.departments.show.sub_departments.show',
                                'parameters' => [
                                    'organisation'  => $this->organisation->slug,
                                    'shop'          => $this->shop->slug,
                                    'department'    => $family->department->slug,
                                    'subDepartment' => $family->subDepartment->slug
                                ]
                            ],
                            'tooltip' => __('Sub-Department'),
                            'icon'    => ['fal', 'folder-download']
                        ] : [],

                    ],
                ),
                'pageHead'         => [
                    'title'     => $family->name,
                    'model'     => __('Family'),
                    'icon'      => [
                        'icon'  => ['fal', 'fa-folder'],
                        'title' => __('Department')
                    ],
                    'iconRight'  => $family->state->stateIcon()[$family->state->value],
                    'iconLinks'  => $iconLinks,
                    'actions'    => $this->getActions($family, $request),
                    'parentTag'  => $parentTag,

                    'subNavigation' => $this->getFamilySubNavigation($family, $this->parent, $request)
                ],
                'url_master'       => $urlMaster,
                'url_master_tuf'   => $urlMasterTuf,
                'tabs'             => [
                    'current'    => $this->tab,
                    'navigation' => FamilyTabsEnum::navigationExcept([FamilyTabsEnum::SALES]),
                ],
                'shop_data' => [
                    'id'       => $family->shop->id,
                    'slug'          => $family->shop->slug,
                    'organisation' => $family->shop->organisation->slug,
                    'offercampaign' => $categoryOfferCampaign?->slug,
                    'currency_code' => $family->shop->currency->code,
                    'default_dates' => [
                        'start' => now()->toDateString(),
                    ],
                ],
                'product_category_id'   =>  $family->id,
                'can_edit_offers'       => $this->canEditOffers($request),
                'is_orphan'             => !$family->department_id,
                'salesData'             => $this->tab == FamilyTabsEnum::SHOWCASE->value ?
                    fn () => GetProductCategoryTimeSeriesData::run($family)
                    : Inertia::optional(fn () => GetProductCategoryTimeSeriesData::run($family)),
                ...$tabs
            ]
        )
        ->table(IndexCustomers::make()->tableStructure(parent: $family->shop, prefix: FamilyTabsEnum::CUSTOMERS->value))
        ->table(IndexMailshots::make()->tableStructure(parent: $family))
        ->table(IndexHistory::make()->tableStructure(prefix: FamilyTabsEnum::HISTORY->value))
        ->table(IndexVariant::make()->tableStructure(parent: $family, prefix: FamilyTabsEnum::VARIANTS->value))
        ->table(IndexOffers::make()->tableStructure(parent: $family, prefix: FamilyTabsEnum::OFFERS->value))
        ->table(IndexReviews::make()->tableStructure(prefix: FamilyTabsEnum::REVIEWS->value, canManage: $this->canManageReviews($request->user(), $this->shop)));
    }

    public function jsonResponse(ProductCategory $family): DepartmentsResource
    {
        return new DepartmentsResource($family);
    }

    private function getReviewsTabData(ProductCategory $family): array
    {
        return [
            'data' => ReviewsResource::collection(
                IndexReviews::run(parent: $family, prefix: FamilyTabsEnum::REVIEWS->value, scope: 'family')
            ),
            'rating_labels' => $this->ratingLabelsForShop($family->shop->id, ReviewContextEnum::FAMILY),
            'reviewable_type' => 'ProductCategory',
        ];
    }

    private function ratingLabelsForShop(int $shopId, ReviewContextEnum $context): array
    {
        return ReviewRatingLabel::query()
            ->whereRaw('LOWER(model_type) = ?', ['shop'])
            ->where('model_id', $shopId)
            ->whereRaw('LOWER(review_context) = ?', [$context->value])
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('dimension')
            ->get(['dimension', 'label', 'is_required', 'weight'])
            ->map(fn (ReviewRatingLabel $reviewRatingLabel): array => [
                'dimension' => $reviewRatingLabel->dimension?->value ?? (string) $reviewRatingLabel->dimension,
                'label' => (string) $reviewRatingLabel->label,
                'is_required' => (bool) $reviewRatingLabel->is_required,
                'weight' => (float) $reviewRatingLabel->weight,
            ])
            ->values()
            ->all();
    }

    public function getBreadcrumbs(ProductCategory $family, string $routeName, array $routeParameters, $suffix = null): array
    {
        $headCrumb = function (ProductCategory $family, array $routeParameters, $suffix) {
            return [
                [
                    'type'           => 'modelWithIndex',
                    'modelWithIndex' => [
                        'index' => [
                            'route' => $routeParameters['index'],
                            'label' => __('Families')
                        ],
                        'model' => [
                            'route' => $routeParameters['model'],
                            'label' => $family->code,
                        ],
                    ],
                    'suffix'         => $suffix,
                ],
            ];
        };

        return match ($routeName) {
            'grp.org.shops.show.catalogue.families.show' =>
            array_merge(
                ShowShop::make()->getBreadcrumbs($routeParameters),
                $headCrumb(
                    $family,
                    [
                        'index' => [
                            'name'       => 'grp.org.shops.show.catalogue.families.index',
                            'parameters' => $routeParameters
                        ],
                        'model' => [
                            'name'       => 'grp.org.shops.show.catalogue.families.show',
                            'parameters' => $routeParameters
                        ]
                    ],
                    $suffix
                )
            ),
            'grp.org.shops.show.catalogue.departments.show.families.show' =>
            array_merge(
                (new ShowDepartment())->getBreadcrumbs('grp.org.shops.show.catalogue.departments.show', $routeParameters),
                $headCrumb(
                    $family,
                    [
                        'index' => [
                            'name'       => 'grp.org.shops.show.catalogue.departments.show.families.index',
                            'parameters' => $routeParameters
                        ],
                        'model' => [
                            'name'       => 'grp.org.shops.show.catalogue.departments.show.families.show',
                            'parameters' => $routeParameters
                        ]
                    ],
                    $suffix
                )
            ),
            'grp.org.shops.show.catalogue.departments.show.sub_departments.show.family.show' =>
            array_merge(
                (new ShowSubDepartment())->getBreadcrumbs(
                    $family->parent,
                    $routeName,
                    $routeParameters
                ),
                $headCrumb(
                    $family,
                    [
                        'index' => [
                            'name'       => 'grp.org.shops.show.catalogue.departments.show.sub_departments.show.family.index',
                            'parameters' => $routeParameters
                        ],
                        'model' => [
                            'name'       => 'grp.org.shops.show.catalogue.departments.show.sub_departments.show.family.show',
                            'parameters' => $routeParameters
                        ]
                    ],
                    $suffix
                )
            ),
            'grp.org.shops.show.catalogue.sub_departments.show.families.show',
            'grp.org.shops.show.catalogue.sub_departments.show.families.show.products.index',
            'grp.org.shops.show.catalogue.sub_departments.show.families.show.products.sales' =>
            array_merge(
                (new ShowSubDepartment())->getBreadcrumbs(
                    $family->parent,
                    $routeName,
                    $routeParameters
                ),
                $headCrumb(
                    $family,
                    [
                        'index' => [
                            'name'       => 'grp.org.shops.show.catalogue.sub_departments.show.families.index',
                            'parameters' => $routeParameters
                        ],
                        'model' => [
                            'name'       => 'grp.org.shops.show.catalogue.sub_departments.show.families.show',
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
