<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 24 May 2023 20:59:08 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\Catalogue\ProductCategory\UI;

use App\Actions\Catalogue\ProductCategory\SaveFamilyPageScore;
use App\Actions\Discounts\Offer\UI\IndexOffers;
use App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum;
use App\Enums\Web\Webpage\WebpageStateEnum;
use App\Http\Resources\Catalogue\DepartmentResource;
use App\Http\Resources\Catalogue\FamilyResource;
use App\Http\Resources\Catalogue\OfferResource;
use App\Http\Resources\Catalogue\SubDepartmentResource;
use App\Models\Catalogue\ProductCategory;
use Lorisleiva\Actions\Concerns\AsObject;

class GetProductCategoryShowcase
{
    use AsObject;

    public function handle(ProductCategory $productCategory): array
    {
        $routeName = request()->route()->getName();

        if ($productCategory->type == ProductCategoryTypeEnum::DEPARTMENT) {

            $data = [
                'department' => DepartmentResource::make($productCategory)->toArray(request()),
            ];
            $data['routeList'] = [
                'collectionRoute' => [
                    'name' => 'grp.org.shops.show.catalogue.departments.show.collection.create',
                    'parameters' => [
                        'organisation' => $productCategory->organisation->slug,
                        'shop'         => $productCategory->shop->slug,
                        'department'   => $productCategory->slug,
                    ],
                    'method' => 'get'
                ],
                'collections_route' =>  [
                    'name'       => 'grp.json.shop.catalogue.collections',
                    'parameters' => [
                        'shop'         => $productCategory->shop->slug,
                        'scope'   => $productCategory->shop->slug
                    ],
                    'method' => 'get'
                ]
            ];
        } elseif ($productCategory->type == ProductCategoryTypeEnum::SUB_DEPARTMENT) {
            $data = [
                'subDepartment' => SubDepartmentResource::make($productCategory)->toArray(request()),
            ];
            $data['routeList'] = [
                'collectionRoute' => [
                    'name' => 'grp.org.shops.show.catalogue.departments.show.sub_departments.show.collection.create',
                    'parameters' => [
                        'organisation' => $productCategory->organisation->slug,
                        'shop'         => $productCategory->shop?->slug,
                        'department'   => $productCategory->department->slug,
                        'subDepartment' => $productCategory->slug,
                    ],
                    'method' => 'get'
                ],
                'moveProductRoute' => [
                    'name' => 'grp.models.product.move_family',
                    'parameters' => [
                        //add product id
                    ],
                    'method' => 'patch'
                ],
                'collections_route' =>  [
                    'name'       => 'grp.json.shop.catalogue.collections',
                    'parameters' => [
                        'shop'         => $productCategory->shop->slug,
                        'scope'   => $productCategory->shop->slug
                    ],
                    'method' => 'get'
                ]
            ];
        } else {
            $data = [
                'family'      => FamilyResource::make($productCategory),
                'bestSellers' => GetFamilyBestSellers::run($productCategory),
            ];
            if ($routeName == 'grp.org.shops.show.catalogue.families.show') {
                $data['routeList'] = [
                    'collectionRoute' => [
                        'name' => 'grp.org.shops.show.catalogue.families.show.collection.create',
                        'parameters' => [
                            'organisation' => $productCategory->organisation->slug,
                            'shop'         => $productCategory->shop?->slug,
                            'family' => $productCategory->slug,
                        ],
                        'method' => 'get'
                    ],
                    'collections_route' =>  [
                        'name'       => 'grp.json.shop.catalogue.collections',
                        'parameters' => [
                            'shop'         => $productCategory->shop->slug,
                            'scope'   => $productCategory->shop->slug
                        ],
                        'method' => 'get'
                    ]
                ];
            } elseif ($routeName == 'grp.org.shops.show.catalogue.departments.show.families.show') {
                $data['routeList'] = [
                    'collectionRoute' => [
                        'name' => 'grp.org.shops.show.catalogue.departments.show.families.show.collection.create',
                        'parameters' => [
                            'organisation' => $productCategory->organisation->slug,
                            'shop'         => $productCategory->shop->slug,
                            'department'   => $productCategory->department->slug,
                            'family'       => $productCategory->slug,
                        ],
                        'method' => 'get'
                    ],
                    'collections_route' =>  [
                        'name'       => 'grp.json.shop.catalogue.collections',
                        'parameters' => [
                            'shop'         => $productCategory->shop->slug,
                            'scope'   => $productCategory->shop->slug
                        ],
                        'method' => 'get'
                    ]
                ];
            } elseif ($routeName == 'grp.org.shops.show.catalogue.departments.show.sub_departments.show.family.show') {
                $data['routeList'] = [
                    'collectionRoute' => [
                        'name' => 'grp.org.shops.show.catalogue.departments.show.sub_departments.show.family.show.collection.create',
                        'parameters' => [
                            'organisation' => $productCategory->organisation->slug,
                            'shop'         => $productCategory->shop->slug,
                            'department'   => $productCategory->parent->parent->slug,
                            'subDepartment'   => $productCategory->parent->slug,
                            'family'       => $productCategory->slug,
                        ],
                        'method' => 'get'
                    ],
                    'collections_route' =>  [
                        'name'       => 'grp.json.shop.catalogue.collections',
                        'parameters' => [
                            'shop'         => $productCategory->shop->slug,
                            'scope'   => $productCategory->shop->slug
                        ],
                        'method' => 'get'
                    ]

                ];
            } elseif ($routeName == 'grp.org.shops.show.catalogue.departments.show.sub_departments.show') {
                $data['routeList'] = [
                    'collectionRoute' => [
                        'name' => 'grp.org.shops.show.catalogue.departments.show.sub_departments.show.families.show.collection.create',
                        'parameters' => [
                            'organisation' => $productCategory->organisation->slug,
                            'shop'         => $productCategory->shop?->slug,
                            'department'   => $productCategory->department->slug,
                            'subDepartment' => $productCategory->subDepartment?->slug,
                            'family'       => $productCategory->slug,
                        ],
                        'method' => 'get'
                    ],
                    'collections_route' =>  [
                        'name'       => 'grp.json.shop.catalogue.collections.in-product-category',
                        'parameters' => [
                            'shop'         => $productCategory->shop->slug,
                            'scope'   => $productCategory->slug
                        ],
                        'method' => 'get'
                    ]
                ];
            }
        }

        $data['routes'] = [
            'detach_family' => [
                'name'       => 'grp.models.sub-department.family.detach',
                'parameters' => [
                    'subDepartment' => $productCategory->slug,
                ],
                'method'     => 'delete'
            ],
        ];

        $offer = IndexOffers::make()->getFirstInProductCategory($productCategory, 'Category Quantity Ordered Order Interval');

        if (request()->routeIs('grp.*')) {
            $data['page_score']  = SaveFamilyPageScore::make()->scored($productCategory);
            $data['webpage_url'] = $productCategory->webpage?->state === WebpageStateEnum::LIVE ? $productCategory->webpage->getCanonicalUrl() : null;
        }
        $data['has_webpage'] = (bool)$productCategory->webpage;
        $data['is_shop_gr_active'] = (bool) data_get($productCategory->shop->offers_data, 'gr.active', false);
        $data['gr_offer_data'] = $offer ? OfferResource::make($offer) : null;

        $data['show_gr_vol'] = $data['gr_offer_data'] && $data['is_shop_gr_active'] && $offer && $offer->status ;

        $data['follow_master_gr'] = $productCategory->follow_master_gr;
        $data['tags'] = $productCategory->tradeUnitFamily?->tags;
        return $data;
    }
}
