<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Search;

use App\Actions\Catalogue\Product\Json\WithIrisProductsInWebpage;
use App\Actions\IrisAction;
use App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum;
use App\Enums\Web\Webpage\WebpageStateEnum;
use App\Helpers\WebsiteLanguage;
use App\Http\Resources\Catalogue\IrisAuthenticatedProductsInWebpageResource;
use App\Models\Catalogue\Collection;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\ProductCategory;
use App\Models\Helpers\Brand;
use App\Models\Helpers\Tag;
use App\Services\QueryBuilder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;

class SearchIrisCataloguePage extends IrisAction
{
    use WithRawSearchResults;
    use WithIrisProductsInWebpage;

    /**
     * @param array{q: string, categories?: array<int, int>, page?: int, per_page?: int, sort?: string|null} $modelData
     *
     * @return array{results: array{orders: array<int, array<string, mixed>>, invoices: array<int, array<string, mixed>>, products: array<int, array<string, mixed>>, total: int, page: int, last_page: int, per_page: int, facets: array<string, array<int, array<string, mixed>>>, collections: array<int, array<string, mixed>>}}
     */
    public function handle(array $modelData): array
    {
        $query       = Arr::get($modelData, 'q');
        $categoryIds = array_map('intval', Arr::get($modelData, 'categories', []));
        $brandIds    = array_map('intval', Arr::get($modelData, 'brands', []));
        $tagIds      = array_map('intval', Arr::get($modelData, 'tags', []));
        $priceMin    = Arr::get($modelData, 'price_min');
        $priceMax    = Arr::get($modelData, 'price_max');
        $perPage     = (int) Arr::get($modelData, 'per_page', 15);
        $pageNumber  = (int) Arr::get($modelData, 'page', 1);
        $sort        = Arr::get($modelData, 'sort');

        [
            'ids'         => $matchedIds,
            'arm_counts'  => $armCounts,
            'facets'      => $facets,
            'collections' => $collections,
        ] = $this->queryMatches($query);
        $orders   = $pageNumber === 1 ? $this->matchedCustomerDocuments($query, SearchIrisOrders::class) : [];
        $invoices = $pageNumber === 1 ? $this->matchedCustomerDocuments($query, SearchIrisInvoices::class) : [];

        if (empty($matchedIds)) {
            return [
                'arm_counts' => $armCounts,
                'results'    => [
                    'orders'      => $orders,
                    'invoices'    => $invoices,
                    'products'    => [],
                    'total'       => 0,
                    'page'        => 1,
                    'last_page'   => 1,
                    'per_page'    => $perPage,
                    'facets'      => [
                        'departments'     => [],
                        'sub_departments' => [],
                        'families'        => [],
                        'brands'          => [],
                        'tags'            => [],
                        'price'           => ['min' => null, 'max' => null],
                    ],
                    'collections' => [],
                ],
            ];
        }

        $productsQuery = $this->getBaseQuery('all');
        $productsQuery->whereIn('products.id', $matchedIds);
        $productsQuery->where(function ($query) {
            $query
                ->whereNull('products.variant_id')
                ->orWhere('products.is_variant_leader', true);
        });
        $this->applyCategoryFilters($productsQuery, $categoryIds);

        if (!empty($brandIds)) {
            $productsQuery->whereHas('brands', fn ($brandQuery) => $brandQuery->whereIn('brands.id', $brandIds));
        }
        if (!empty($tagIds)) {
            $productsQuery->whereHas('tags', fn ($tagQuery) => $tagQuery->whereIn('tags.id', $tagIds));
        }
        if ($priceMin !== null && $priceMin !== '') {
            $productsQuery->where('products.price', '>=', (float) $priceMin);
        }
        if ($priceMax !== null && $priceMax !== '') {
            $productsQuery->where('products.price', '<=', (float) $priceMax);
        }

        $total    = $productsQuery->count();
        $lastPage = max(1, (int) ceil($total / $perPage));

        if ($sort === 'price_amount:asc' || $sort === 'price_amount:desc') {
            $productsQuery->orderBy('products.price', $sort === 'price_amount:asc' ? 'asc' : 'desc');
        } else {
            $productsQuery->orderByRaw('array_position(ARRAY['.implode(',', $matchedIds).']::bigint[], products.id)');
        }

        $products = IrisAuthenticatedProductsInWebpageResource::collection(
            $productsQuery
                ->select($this->getSelect([
                    DB::raw('products.variant_id IS NOT NULL as is_variant')
                ]))
                ->forPage($pageNumber, $perPage)
                ->get()
        )->resolve();

        return [
            'arm_counts' => $armCounts,
            'results'    => [
                'orders'      => $orders,
                'invoices'    => $invoices,
                'products'    => $products,
                'total'       => $total,
                'page'        => $pageNumber,
                'last_page'   => $lastPage,
                'per_page'    => $perPage,
                'facets'      => $facets,
                'collections' => $collections,
            ],
        ];
    }

    /**
     * Everything on the page that depends on the query alone: the matched ids, the facets
     * and the collections. Paging, sorting and filtering re-ask the same query (about half
     * of these requests repeat a query seen in the last minute), so this part is shared for
     * a minute; the product list itself, its total and the customer's own orders and invoices
     * stay live.
     *
     * @return array{ids: array<int, int>, arm_counts: array{keyword: int, vector: int}, facets: array<string, mixed>|null, collections: array<int, array<string, mixed>>}
     */
    private function queryMatches(string $query): array
    {
        return cache()->remember(
            rtrim('iris-search-page:'.$this->website->id.':'.md5($query).':'.WebsiteLanguage::translateTo(), ':'),
            60,
            function () use ($query) {
                ['ids' => $matchedIds, 'arm_counts' => $armCounts] = $this->matchedProductIds($query);

                if (empty($matchedIds)) {
                    return ['ids' => [], 'arm_counts' => $armCounts, 'facets' => null, 'collections' => []];
                }

                return [
                    'ids'         => $matchedIds,
                    'arm_counts'  => $armCounts,
                    'facets'      => array_merge(
                        $this->categoryFacets($matchedIds),
                        $this->brandTagFacets($matchedIds),
                        ['price' => $this->priceRange($matchedIds)],
                    ),
                    'collections' => $this->matchedCollections($query),
                ];
            }
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function matchedCustomerDocuments(string $query, string $searchAction): array
    {
        $customerId = $this->signedInCustomerId();
        if (!$customerId) {
            return [];
        }

        return $searchAction::run($query, [
            'shop_id'     => $this->shop->id,
            'customer_id' => $customerId,
        ]);
    }

    /**
     * Relevance-ordered product ids matching the query. Without an explicit take() the
     * Typesense engine runs a single request at its 250 per_page maximum; take(250) or more
     * would switch it to the paginated path capped by scout.typesense.max_total_results (100).
     *
     * @return array{ids: array<int, int>, arm_counts: array{keyword: int, vector: int}}
     */
    private function matchedProductIds(string $query): array
    {
        $strictHits = $this->catalogueHits($query, Product::class, SearchCatalogue::strictSearchOptions(...));
        $hits       = $strictHits ?: $this->fallbackCatalogueHits($query, Product::class);

        $ids = array_column(Arr::pluck($hits, 'document'), 'id');
        $ids = array_values(array_unique(array_map('intval', array_filter($ids))));

        $categoryHit = Arr::first(
            $this->catalogueHits($query, ProductCategory::class, SearchCatalogue::strictSearchOptions(...), 1)
                ?: $this->fallbackCatalogueHits($query, ProductCategory::class, 1)
        );

        return [
            'ids'        => $this->withBestMatchCategoryProducts($query, $categoryHit, $hits, $ids),
            'arm_counts' => $this->armCounts($strictHits),
        ];
    }

    /**
     * Same two passes as the search dropdown (SearchCatalogue): every word first, and only
     * when that finds nothing, a word-dropping pass against code and name.
     *
     * @return array<int, array<string, mixed>>
     */
    private function fallbackCatalogueHits(string $query, string $modelClass, ?int $limit = null): array
    {
        if (!SearchCatalogue::allowsFallback($query)) {
            return [];
        }

        return SearchCatalogue::fallbackHits(
            $this->catalogueHits($query, $modelClass, SearchCatalogue::fallbackSearchOptions(...), $limit),
            $query
        );
    }

    /**
     * @param callable(string): array<string, mixed> $passOptions
     *
     * @return array<int, array<string, mixed>>
     */
    private function catalogueHits(string $query, string $modelClass, callable $passOptions, ?int $limit = null): array
    {
        $searchQuery = $modelClass::search(SearchCatalogue::typesenseQuery($query, $this->shop->language->code))->where('shop_id', $this->shop->id)->where('is_in_website', true)
            ->options($passOptions(SearchCatalogue::queryBy($modelClass, WebsiteLanguage::translateTo())));

        if ($limit) {
            $searchQuery->take($limit);
        }

        return $this->rawHits($searchQuery);
    }

    /**
     * A query that is really a category ("jcg" -> the Healing Gongs family) can match none
     * of that category's own products by text, only lookalike codes (JCGB-...). When a
     * category is the strongest hit - exact code/name, or outscoring every product hit -
     * its products lead the page, ahead of the direct hits (HELP-3002). Same rule as the
     * search dropdown's best match in SearchIrisCatalogue.
     *
     * @param array<string, mixed>|null $categoryHit
     * @param array<int, array<string, mixed>> $productHits
     * @param array<int, int> $ids
     *
     * @return array<int, int>
     */
    public function withBestMatchCategoryProducts(string $query, ?array $categoryHit, array $productHits, array $ids): array
    {
        if (!$categoryHit) {
            return $ids;
        }

        $document        = Arr::get($categoryHit, 'document', []);
        $normalisedQuery = mb_strtolower(trim($query));
        $isExactMatch    = in_array($normalisedQuery, [
            mb_strtolower($document['code'] ?? ''),
            mb_strtolower($document['name'] ?? ''),
        ], true);

        $topProductScore = (int) (Arr::first($productHits)['text_match'] ?? 0);
        if (!$isExactMatch && (int) ($categoryHit['text_match'] ?? 0) <= $topProductScore) {
            return $ids;
        }

        $column = match ($document['type'] ?? null) {
            ProductCategoryTypeEnum::DEPARTMENT->value     => 'department_id',
            ProductCategoryTypeEnum::SUB_DEPARTMENT->value => 'sub_department_id',
            ProductCategoryTypeEnum::FAMILY->value         => 'family_id',
            default                                        => null,
        };
        if (!$column) {
            return $ids;
        }

        $categoryProductIds = Product::query()
            ->where($column, (int) $document['id'])
            ->where('shop_id', $this->shop->id)
            ->where('is_in_website', true)
            ->orderBy('code')
            ->limit(250)
            ->pluck('id')
            ->all();

        return array_values(array_unique(array_merge($categoryProductIds, $ids)));
    }

    /**
     * Selections within the same category type are OR-ed, across types AND-ed.
     *
     * @param array<int, int> $categoryIds
     */
    private function applyCategoryFilters(QueryBuilder $productsQuery, array $categoryIds): void
    {
        if (empty($categoryIds)) {
            return;
        }

        $columnByType = [
            ProductCategoryTypeEnum::DEPARTMENT->value     => 'department_id',
            ProductCategoryTypeEnum::SUB_DEPARTMENT->value => 'sub_department_id',
            ProductCategoryTypeEnum::FAMILY->value         => 'family_id',
        ];

        $selectedByType = ProductCategory::query()
            ->whereIn('id', $categoryIds)
            ->get(['id', 'type'])
            ->groupBy(fn (ProductCategory $category) => $category->type->value);

        foreach ($columnByType as $type => $column) {
            $ids = $selectedByType->get($type)?->pluck('id')->all();
            if ($ids) {
                $productsQuery->whereIn('products.'.$column, $ids);
            }
        }
    }

    /**
     * Category facets with the number of matched products per category, unaffected by the
     * active category filters so unchecking within a group stays possible.
     *
     * @param array<int, int> $matchedIds
     *
     * @return array{departments: array<int, array<string, mixed>>, sub_departments: array<int, array<string, mixed>>, families: array<int, array<string, mixed>>}
     */
    private function categoryFacets(array $matchedIds): array
    {
        $rows = Product::query()->whereIn('id', $matchedIds)->get(['department_id', 'sub_department_id', 'family_id']);

        $countsByColumn = [];
        foreach (['department_id', 'sub_department_id', 'family_id'] as $column) {
            $countsByColumn[$column] = $rows->pluck($column)->filter()->countBy()->all();
        }

        $allCategoryIds = collect($countsByColumn)->flatMap(fn (array $counts) => array_keys($counts))->unique()->values()->all();

        $categories = ProductCategory::query()
            ->whereIn('id', $allCategoryIds)
            ->with(['image', 'webpage' => fn ($webpageQuery) => $webpageQuery->where('website_id', $this->website->id)])
            ->get()
            ->keyBy('id');

        $buildGroup = fn (string $column) => collect($countsByColumn[$column])
            ->map(function (int $count, int $categoryId) use ($categories) {
                $category = $categories->get($categoryId);
                if (!$category) {
                    return null;
                }

                return [
                    'id'    => $category->id,
                    'name'  => WebsiteLanguage::text($category, 'name'),
                    'count' => $count,
                    'url'   => $this->canonicalUrl($category->webpage) ?: null,
                    'image' => $category->imageSources(200, 200) ?: Arr::get($category->web_images ?? [], 'main.thumbnail'),
                ];
            })
            ->filter()
            ->sortByDesc('count')
            ->values()
            ->all();

        return [
            'departments'     => $buildGroup('department_id'),
            'sub_departments' => $buildGroup('sub_department_id'),
            'families'        => $buildGroup('family_id'),
        ];
    }

    /**
     * Brand and tag facets counted from the matched products, capped to the 30 most frequent
     * per group to keep the side panel manageable.
     *
     * @param array<int, int> $matchedIds
     *
     * @return array{brands: array<int, array<string, mixed>>, tags: array<int, array<string, mixed>>}
     */
    private function brandTagFacets(array $matchedIds): array
    {
        $morphClass = (new Product())->getMorphClass();

        $buildGroup = function (string $table, string $column, string $modelClass) use ($matchedIds, $morphClass) {
            $counts = DB::table($table)
                ->where('model_type', $morphClass)
                ->whereIn('model_id', $matchedIds)
                ->select($column, DB::raw('count(distinct model_id) as count'))
                ->groupBy($column)
                ->pluck('count', $column);

            if ($counts->isEmpty()) {
                return [];
            }

            $models = $modelClass::query()->whereIn('id', $counts->keys()->all())->get()->keyBy('id');

            return $counts
                ->map(function ($count, $id) use ($models) {
                    $model = $models->get($id);
                    if (!$model) {
                        return null;
                    }

                    return [
                        'id'    => $model->id,
                        'name'  => $model->name,
                        'count' => (int) $count,
                    ];
                })
                ->filter()
                ->sortByDesc('count')
                ->take(30)
                ->values()
                ->all();
        };

        return [
            'brands' => $buildGroup('model_has_brands', 'brand_id', Brand::class),
            'tags'   => $buildGroup('model_has_tags', 'tag_id', Tag::class),
        ];
    }

    /**
     * @param array<int, int> $matchedIds
     *
     * @return array{min: float|null, max: float|null}
     */
    private function priceRange(array $matchedIds): array
    {
        $range = Product::query()
            ->whereIn('id', $matchedIds)
            ->selectRaw('min(price) as min_price, max(price) as max_price')
            ->first();

        return [
            'min' => $range?->min_price !== null ? (float) $range->min_price : null,
            'max' => $range?->max_price !== null ? (float) $range->max_price : null,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function matchedCollections(string $query): array
    {
        $collectionsQuery = Collection::search($query)->where('shop_id', $this->shop->id)->where('is_in_website', true);
        $ids              = array_map('intval', array_filter(array_column($this->rawDocuments($collectionsQuery), 'id')));

        if (empty($ids)) {
            return [];
        }

        return Collection::query()
            ->whereIn('id', $ids)
            ->with(['image', 'webpage' => fn ($webpageQuery) => $webpageQuery->where('website_id', $this->website->id)->where('state', WebpageStateEnum::LIVE)])
            ->get()
            ->filter(fn (Collection $collection) => $this->canonicalUrl($collection->webpage))
            ->map(fn (Collection $collection) => [
                'id'    => $collection->id,
                'code'  => $collection->code,
                'name'  => $collection->name,
                'image' => $collection->imageSources(200, 200) ?: Arr::get($collection->web_images ?? [], 'main.thumbnail'),
                'url'   => $this->canonicalUrl($collection->webpage) ?: null,
            ])
            ->values()
            ->all();
    }

    public function rules(): array
    {
        return [
            'q'            => ['required', 'string', 'max:100'],
            'categories'   => ['sometimes', 'array'],
            'categories.*' => ['integer'],
            'brands'       => ['sometimes', 'array'],
            'brands.*'     => ['integer'],
            'tags'         => ['sometimes', 'array'],
            'tags.*'       => ['integer'],
            'price_min'    => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'price_max'    => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'page'         => ['sometimes', 'integer', 'min:1'],
            'per_page'     => ['sometimes', 'integer', 'min:1', 'max:100'],
            'sort'         => ['sometimes', 'nullable', 'in:price_amount:asc,price_amount:desc'],
            'source'       => ['sometimes', 'nullable', 'string', 'max:64'],
            'assistant'    => ['sometimes', 'nullable', 'boolean'],
        ];
    }

    public function asController(ActionRequest $request): array
    {
        $this->initialisation($request);

        $results = $this->handle($this->validatedData);

        $results['search_log_ulid'] = $this->recordWebsiteSearchLog(
            $request,
            'catalogue_page',
            $this->validatedData['q'],
            (int) Arr::get($results, 'results.total', 0),
            Arr::pull($results, 'arm_counts')
        );

        return $results;
    }

    /**
     * Overrides WithIrisProductsInWebpage::jsonResponse, this action already returns the payload.
     *
     * @param array<string, mixed> $results
     *
     * @return array<string, mixed>
     */
    public function jsonResponse(array $results): array
    {
        return $results;
    }
}
