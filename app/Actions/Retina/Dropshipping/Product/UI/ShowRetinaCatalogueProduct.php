<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Jul 2025 23:18:41 British Summer Time, Sheffield, UK
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Retina\Dropshipping\Product\UI;

use App\Actions\Catalogue\Product\UI\GetProductShowcase;
use App\Actions\Retina\Dropshipping\Catalogue\ShowRetinaCatalogue;
use App\Actions\RetinaAction;
use App\Enums\Catalogue\Product\ProductStateEnum;
use App\Enums\UI\Catalogue\RetinaProductTabsEnum;
use App\Http\Resources\Catalogue\ProductsResource;
use App\Models\Catalogue\Product;
use Illuminate\Database\Eloquent\Builder;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowRetinaCatalogueProduct extends RetinaAction
{
    public function handle(Product $product): Product
    {
        return $product;
    }

    public function asController(Product $product, ActionRequest $request): Product
    {
        $this->initialisation($request)->withTab(RetinaProductTabsEnum::values());

        if ($product->shop_id !== $this->shop->id) {
            abort(404);
        }

        if ($product->exclusive_for_customer_id && $product->exclusive_for_customer_id !== $this->customer?->id) {
            abort(404);
        }

        return $this->handle($product);
    }

    public function htmlResponse(Product $product, ActionRequest $request): Response
    {

        $title = $product->code;

        $actions[] = [
            'type'  => 'button',
            'style' => 'create',
            'label' => __('Portfolio'),
            'key'   => 'portofolio',
            'route' => [
                'method'     => 'post',
                'name'       => 'grp.models.refund.finalise',
                'parameters' => []
            ]
        ];

        return Inertia::render(
            'Dropshipping/Product/Product',
            [
                'title'       => __('Product'),
                'breadcrumbs' => $this->getBreadcrumbs(
                    $request->route()->getName(),
                    $request->route()->originalParameters(),
                ),
                'navigation'  => [
                    'previous' => $this->getPrevious($product, $request),
                    'next'     => $this->getNext($product, $request),
                ],
                'pageHead'    => [
                    'title' => $title,
                    'icon'  => [
                        'icon'  => ['fal', 'fa-cube'],
                        'title' => $title
                    ],
                    'model' => __('Product'),
                    'exports' => [
                        [
                            'routes' => [
                                [
                                    'label' => __('Images'),
                                    'key'   => 'images',
                                    'icon' => ['fal', 'fa-images'],
                                    'inside_popover' => true,
                                    'route' => [
                                        'name' => 'retina.catalogue.feeds.product.download',
                                        'parameters' => [
                                            'product' => $product->slug,
                                            'type'       => 'products_images'
                                        ]
                                    ],
                                ],
                                [
                                    'label' => 'CSV',
                                    'key'   => 'csv',
                                    'icon' => ['fal', 'fa-file-csv'],
                                    'popover' => false,
                                    'route' => [
                                        'name' => 'retina.catalogue.feeds.product.download',
                                        'parameters' => [
                                            'product' => $product->slug,
                                            'type'       => 'products_csv'
                                        ]
                                    ],
                                ],
                            ]
                        ]
                    ],
                ],
                'tabs'        => [
                    'current'    => $this->tab,
                    'navigation' => RetinaProductTabsEnum::navigation()
                ],


                RetinaProductTabsEnum::SHOWCASE->value => $this->tab == RetinaProductTabsEnum::SHOWCASE->value ?
                    fn () => GetProductShowcase::run($product)
                    : Inertia::optional(fn () => GetProductShowcase::run($product)),

            ]
        );
    }

    public function jsonResponse(Product $product): ProductsResource
    {
        return new ProductsResource($product);
    }

    public function getBreadcrumbs(string $routeName, array $routeParameters, $suffix = null): array
    {
        $headCrumb = function (Product $product, array $routeParameters, $suffix, string $indexLabel) {
            return [

                [
                    'type'           => 'modelWithIndex',
                    'modelWithIndex' => [
                        'index' => [
                            'route' => $routeParameters['index'],
                            'label' => $indexLabel
                        ],
                        'model' => [
                            'route' => $routeParameters['model'],
                            'label' => $product->code,
                        ],
                    ],
                    'suffix'         => $suffix,

                ],

            ];
        };

        $product = Product::where('slug', $routeParameters['product'])->first();

        return match ($routeName) {

            'retina.catalogue.products.show' =>
            array_merge(
                ShowRetinaCatalogue::make()->getBreadcrumbs($routeParameters),
                $headCrumb(
                    $product,
                    [
                        'index' => [
                            'name'       => 'retina.catalogue.products.index',
                            'parameters' => $routeParameters
                        ],
                        'model' => [
                            'name'       => 'retina.catalogue.products.show',
                            'parameters' => $routeParameters
                        ]
                    ],
                    $suffix,
                    __('Products')
                )
            ),
            'retina.catalogue.bundles.show' =>
            array_merge(
                ShowRetinaCatalogue::make()->getBreadcrumbs($routeParameters),
                $headCrumb(
                    $product,
                    [
                        'index' => [
                            'name'       => 'retina.catalogue.bundles.index',
                            'parameters' => $routeParameters
                        ],
                        'model' => [
                            'name'       => 'retina.catalogue.bundles.show',
                            'parameters' => $routeParameters
                        ]
                    ],
                    $suffix,
                    __('Bundles')
                )
            ),
            default => []
        };
    }

    public function getPrevious(Product $product, ActionRequest $request): ?array
    {
        $previous = $this->siblingsQuery($request)->where('code', '<', $product->code)->orderBy('code', 'desc')->first();

        return $this->getNavigation($previous, $request->route()->getName());
    }

    public function getNext(Product $product, ActionRequest $request): ?array
    {
        $next = $this->siblingsQuery($request)->where('code', '>', $product->code)->orderBy('code')->first();

        return $this->getNavigation($next, $request->route()->getName());
    }

    private function siblingsQuery(ActionRequest $request): Builder
    {
        $query = Product::whereIn('state', [ProductStateEnum::ACTIVE->value, ProductStateEnum::DISCONTINUING->value])
            ->where('shop_id', $this->shop->id);

        if ($request->route()->getName() === 'retina.catalogue.bundles.show') {
            return $query->where('is_bundle', true)
                ->where('exclusive_for_customer_id', $this->customer->id);
        }

        return $query->whereNull('exclusive_for_customer_id');
    }

    private function getNavigation(?Product $product, string $routeName): ?array
    {
        if (!$product) {
            return null;
        }

        if (!in_array($routeName, ['retina.catalogue.products.show', 'retina.catalogue.bundles.show'], true)) {
            return null;
        }

        return [
            'label' => $product->name,
            'route' => [
                'name'       => $routeName,
                'parameters' => [
                    'product'   => $product->slug
                ]
            ]
        ];
    }
}
