<?php

/*
 * Author: Ganes <gustiganes@gmail.com>
 * Created on: 08-05-2025, Bali, Indonesia
 * Github: https://github.com/Ganes556
 * Copyright: 2025
 *
*/

namespace App\Actions\Web\Webpage\UI;

use App\Actions\OrgAction;
use App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum;
use App\Http\Resources\Catalogue\DepartmentResource;
use App\Http\Resources\Catalogue\FamiliesResource;
use App\Http\Resources\Catalogue\FamilyResource;
use App\Models\Catalogue\ProductCategory;
use App\Models\Catalogue\Shop;
use App\Models\Fulfilment\Fulfilment;
use App\Models\SysAdmin\Organisation;
use App\Models\Web\Webpage;
use Inertia\Inertia;
use Inertia\Response;
use App\Actions\Traits\Authorisations\WithWebAuthorisation;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use App\Models\Web\Website;
use App\Http\Resources\Web\WebBlockTypesResource;
use App\Models\Web\WebBlockType;
use App\Enums\Web\WebBlockType\WebBlockCategoryScopeEnum;

class ShowWorkshopBlueprint extends OrgAction
{
    use WithWebAuthorisation;
    use AsAction;
    use WithFooterSubNavigation;


    public function handle(Webpage $webpage): Webpage
    {
        return $webpage;
    }

    public function htmlResponse(Webpage $webpage, ActionRequest $request): Response
    {
        $families = [];

        /** @var ProductCategory $productCategory */
        $productCategory = $webpage->model;

        if (!$productCategory instanceof ProductCategory) {
            abort(404);
        }

        if ($productCategory->type === ProductCategoryTypeEnum::DEPARTMENT) {
            $families        = FamiliesResource::collection($productCategory->getFamilies());
            $productCategory = DepartmentResource::make($productCategory);
        } elseif ($productCategory->type === ProductCategoryTypeEnum::FAMILY) {
            $productCategory = FamilyResource::make($productCategory);
        }

        $web_block_types = WebBlockTypesResource::collection(
            WebBlockType::where(
                'category',
                $productCategory->type === ProductCategoryTypeEnum::DEPARTMENT
                    ? WebBlockCategoryScopeEnum::DEPARTMENT->value
                    : WebBlockCategoryScopeEnum::FAMILY->value
            )->get()
        );


        return Inertia::render(
            'Org/Web/Workshop/Blueprint/ProductCategoryBlueprint',
            [
                'breadcrumbs'     => $this->getBreadcrumbs(
                    $request->route()->getName(),
                    $request->route()->originalParameters()
                ),
                'title'           => __('blueprint'),
                'pageHead'        => [
                    'title' => $webpage->code,
                    'icon'  => [
                        'title' => __('Blueprint'),
                        'icon'  => 'fal fa-file-code'
                    ],
                ],
                'showcase'        => GetBlueprintShowcase::run($webpage),
                'productCategory' => $productCategory,
                'families'        => $families,
                'web_block_types' => $web_block_types,
                'updateRoute'     => [
                    'name'       => 'grp.models.product_category.update',
                    'parameters' => [
                        'productCategory' => $productCategory->id
                    ]
                ],
            ]
        );
    }


    public function asController(Organisation $organisation, Shop $shop, Website $website, Webpage $webpage, ActionRequest $request): Webpage
    {
        $this->initialisationFromShop($shop, $request);

        return $this->handle($webpage);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inFulfilment(Organisation $organisation, Fulfilment $fulfilment, Website $website, Webpage $webpage, ActionRequest $request): Webpage
    {
        $this->initialisationFromFulfilment($fulfilment, $request);

        return $this->handle($webpage);
    }


    public function getBreadcrumbs(string $routeName, array $routeParameters, $suffix = ''): array
    {
        $headCrumb = function (array $routeParameters, string $suffix) {
            return [
                [
                    'type'           => 'modelWithIndex',
                    'modelWithIndex' => [
                        'index' => [
                            'route' => $routeParameters['index'],
                            'label' => __('Workshop')
                        ],
                        'model' => [
                            'route' => $routeParameters['model'],
                            'label' => __('Footer'),
                        ],

                    ],
                    'suffix'         => $suffix
                ],
            ];
        };


        return match ($routeName) {
            'grp.org.shops.show.web.webpages.workshop.footer' => array_merge(
                ShowWebpageWorkshop::make()->getBreadcrumbs(
                    $routeName,
                    $routeParameters
                ),
                $headCrumb(
                    [
                        'index' => [
                            'name'       => 'grp.org.shops.show.web.webpages.workshop',
                            'parameters' => $routeParameters
                        ],
                        'model' => [
                            'name'       => 'grp.org.shops.show.web.webpages.workshop.footer',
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
