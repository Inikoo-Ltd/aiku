<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 18 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Web\Website\UI;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithWebAuthorisation;
use App\Actions\Web\WebpageAbTest\WithWebpageAbTestScope;
use App\InertiaTable\InertiaTable;
use App\Models\Catalogue\CatalogueTextVersion;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\ProductCategory;
use App\Models\Catalogue\Shop;
use App\Models\SysAdmin\Organisation;
use App\Models\Web\Website;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class IndexMasterChangedPages extends OrgAction
{
    use WithWebAuthorisation;
    use WithWebpageAbTestScope;

    public const string NEEDS_LOCAL_CHECK = 'needs_local_check';

    public function handle(Shop $shop, ?string $prefix = null): LengthAwarePaginator
    {
        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        $flagged = fn (string $table, string $type) => DB::table($table)
            ->where('shop_id', $shop->id)
            ->whereRaw("(data->'needs_local_check') is not null and (data->'needs_local_check') <> '[]'::jsonb and (data->'needs_local_check') <> '{}'::jsonb")
            ->selectRaw("'$type' as model_type, id as model_id, updated_at as changed_at");

        $union = DB::table('catalogue_text_versions')
            ->where('shop_id', $shop->id)
            ->whereIn('source', CatalogueTextVersion::MASTER_SOURCES)
            ->whereNull('checked_at')
            ->selectRaw('model_type, model_id, created_at as changed_at')
            ->unionAll($flagged('products', 'Product'))
            ->unionAll($flagged('product_categories', 'ProductCategory'));

        $paginator = QueryBuilder::for(CatalogueTextVersion::query()->fromSub($union, 'catalogue_text_versions'))
            ->groupBy('model_type', 'model_id')
            ->select(['model_type', 'model_id'])
            ->selectRaw('max(changed_at) as changed_at')
            ->defaultSort('-changed_at')
            ->allowedSorts(['changed_at'])
            ->withPaginator($prefix, tableName: request()->route()?->getName())
            ->withQueryString();

        $products   = Product::whereIn('id', $paginator->getCollection()->where('model_type', 'Product')->pluck('model_id'))->get()->keyBy('id');
        $categories = ProductCategory::whereIn('id', $paginator->getCollection()->where('model_type', 'ProductCategory')->pluck('model_id'))->get()->keyBy('id');

        $versionRows = CatalogueTextVersion::where('shop_id', $shop->id)
            ->whereIn('source', CatalogueTextVersion::MASTER_SOURCES)
            ->whereNull('checked_at')
            ->whereIn('model_id', $paginator->getCollection()->pluck('model_id'))
            ->get(['model_type', 'model_id', 'field', 'review_reason'])
            ->groupBy(fn ($version) => $version->model_type.'-'.$version->model_id);

        return $paginator->through(function ($row) use ($shop, $products, $categories, $versionRows) {
            $isProduct  = $row->model_type === 'Product';
            $model      = $isProduct ? $products->get($row->model_id) : $categories->get($row->model_id);
            $versions   = $versionRows->get($row->model_type.'-'.$row->model_id, collect());
            $flagFields = array_keys(array_filter($model?->data['needs_local_check'] ?? []));
            $fields     = $versions->pluck('field')->merge($flagFields)->unique()->values();
            $reason     = $flagFields ? self::NEEDS_LOCAL_CHECK : $versions->pluck('review_reason')->filter()->first();

            return [
                'model_type'    => $row->model_type,
                'model_id'      => $row->model_id,
                'type_label'    => $isProduct ? __('Product') : __('Family'),
                'code'          => $model?->code,
                'name'          => $model?->name,
                'fields'        => $fields->map(fn (string $field) => __(ucfirst(str_replace('_', ' ', $field))))->all(),
                'review_reason' => $reason === self::NEEDS_LOCAL_CHECK ? __('Needs a local check') : $reason,
                'changed_at'    => $row->changed_at,
                'edit_route'    => $model ? ($isProduct
                    ? ['name' => 'grp.org.shops.show.catalogue.products.all_products.edit', 'parameters' => [$shop->organisation->slug, $shop->slug, $model->slug]]
                    : ['name' => 'grp.org.shops.show.catalogue.families.edit', 'parameters' => [$shop->organisation->slug, $shop->slug, $model->slug]]) : null,
            ];
        });
    }

    public function tableStructure(?string $prefix = null): Closure
    {
        return function (InertiaTable $table) use ($prefix) {
            if ($prefix) {
                $table->name($prefix)->pageName($prefix.'Page');
            }

            $table
                ->withEmptyState([
                    'title'       => __('Nothing to check'),
                    'description' => __('Pages changed by a master edit that nobody has checked yet show here.'),
                    'count'       => 0,
                ])
                ->column(key: 'code', label: __('Code'))
                ->column(key: 'type_label', label: __('Type'))
                ->column(key: 'name', label: __('Name'))
                ->column(key: 'fields', label: __('Changed'))
                ->column(key: 'review_reason', label: __('Reason'))
                ->column(key: 'changed_at', label: __('Changed on'), sortable: true, type: 'date')
                ->column(key: 'actions', label: '')
                ->defaultSort('-changed_at');
        };
    }

    public function asController(Organisation $organisation, Shop $shop, Website $website, ActionRequest $request): LengthAwarePaginator
    {
        $this->ensureWebpageAbTestScope($shop, $website);
        $this->initialisationFromShop($shop, $request);

        return $this->handle($shop);
    }

    public function htmlResponse(LengthAwarePaginator $rows, ActionRequest $request): Response
    {
        $routeParameters = $request->route()->originalParameters();

        return Inertia::render('Websites/MasterChangedPages', [
            'title'       => __('Master changed'),
            'breadcrumbs' => $this->getBreadcrumbs($routeParameters),
            'pageHead'    => [
                'title' => __('Master changed'),
                'icon'  => ['title' => __('Master changed'), 'icon' => 'fal fa-flag'],
            ],
            'canEdit'     => $this->canEdit,
            'checkRoute'  => ['name' => 'grp.models.org.shop.catalogue_text_versions.check', 'parameters' => ['organisation' => $this->organisation->id, 'shop' => $this->shop->id]],
            'data'        => $rows,
        ])->table($this->tableStructure());
    }

    public function getBreadcrumbs(array $routeParameters): array
    {
        /** @var Website $website */
        $website = request()->route()->parameter('website');

        return array_merge(
            ShowWebsite::make()->getBreadcrumbs($website, 'grp.org.shops.show.web.websites.show', $routeParameters),
            [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'route' => [
                            'name'       => 'grp.org.shops.show.web.master_changed.index',
                            'parameters' => Arr::only($routeParameters, ['organisation', 'shop', 'website']),
                        ],
                        'label' => __('Master changed'),
                    ],
                ],
            ]
        );
    }
}
