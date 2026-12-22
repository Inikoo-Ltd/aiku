<?php

namespace App\Actions\Web\Webpage\Iris;

use App\Actions\IrisAction;
use App\Http\Middleware\HideRetailPricesFromIrisVisitors;
use App\Http\Resources\Catalogue\ProductResource;
use App\Models\Catalogue\Product;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowIrisProduct extends IrisAction
{
    public function handle(Product $product): Product
    {
        return $product;
    }

    public function asController(Product $product, ActionRequest $request): Product
    {
        $this->initialisation($request);

        return $this->handle($product);
    }

    public function htmlResponse(Product $product, ActionRequest $request): Response
    {
        $productData = ProductResource::make($product)->resolve();

        return Inertia::render(
            'Catalogue/Product',
            [
                'catalogue_scope' => 'product',
                'title'           => $product->name,
                'pageHead'        => [
                    'title' => $product->name,
                    'model' => __('Product'),
                    'icon'  => [
                        'icon'  => ['fal', 'fa-cube'],
                        'title' => __('Product'),
                    ],
                ],
                'mini_breadcrumbs' => array_filter([
                    $product->department ? [
                        'label'   => $product->department->name,
                        'url'     => route('iris.catalogue.department.show', ['department' => $product->department->slug]),
                        'to'      => [
                            'name'       => 'iris.catalogue.department.show',
                            'parameters' => [
                                'department' => $product->department->slug,
                            ],
                        ],
                        'tooltip' => __('Department'),
                        'icon'    => ['fal', 'folder-tree'],
                    ] : [],
                    $product->subDepartment ? [
                        'label'   => $product->subDepartment->name,
                        'url'     => route('iris.catalogue.sub_department.show', ['subDepartment' => $product->subDepartment->slug]),
                        'to'      => [
                            'name'       => 'iris.catalogue.sub_department.show',
                            'parameters' => [
                                'subDepartment' => $product->subDepartment->slug,
                            ],
                        ],
                        'tooltip' => __('Sub-Department'),
                        'icon'    => ['fal', 'folder-download'],
                    ] : [],
                    $product->family ? [
                        'label'   => $product->family->name,
                        'url'     => route('iris.catalogue.family.show', ['family' => $product->family->slug]),
                        'to'      => [
                            'name'       => 'iris.catalogue.family.show',
                            'parameters' => [
                                'family' => $product->family->slug,
                            ],
                        ],
                        'tooltip' => __('Family'),
                        'icon'    => ['fal', 'folder'],
                    ] : [],
                    [
                        'label'   => $product->code,
                        'url'     => route('iris.catalogue.product.show', ['product' => $product->slug]),
                        'to'      => [
                            'name'       => 'iris.catalogue.product.show',
                            'parameters' => [
                                'product' => $product->slug,
                            ],
                        ],
                        'tooltip' => __('Product'),
                        'icon'    => ['fal', 'cube'],
                    ],
                ]),

                'data' => [
                    'product'       => $request->user('retina') ? $productData : HideRetailPricesFromIrisVisitors::withoutHiddenKeys($productData),
                    'data_feed_url' => route('iris.catalogue.feeds.product.download', ['product' => $product->slug]),
                ],
            ]
        );
    }
}
