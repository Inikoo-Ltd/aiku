<?php

/*
 * Author: Ganes <gustiganes@gmail.com>
 * Created on: 13-05-2025, Bali, Indonesia
 * GitHub: https://github.com/Ganes556
 * Copyright: 2025
 *
*/

namespace App\Actions\Api\Retina\Dropshipping\Portfolio;

use App\Actions\RetinaApiAction;
use App\Enums\Catalogue\Product\ProductStateEnum;
use App\Enums\Catalogue\Product\ProductStatusEnum;
use App\Http\Resources\Api\DropshippingApiPortfoliosResource;
use App\Models\Catalogue\Product;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Dropshipping\Portfolio;
use App\Services\QueryBuilder;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Concerns\WithAttributes;

class GetApiDropshippingPortfolios extends RetinaApiAction
{
    use AsAction;
    use WithAttributes;

    public function handle(CustomerSalesChannel $customerSalesChannel, array $modelData): LengthAwarePaginator
    {
        if ($customerSalesChannel->customer->is_fulfilment) {
            abort('422');
        }

        $query = QueryBuilder::for(Portfolio::class);
        $query->where('portfolios.customer_sales_channel_id', $customerSalesChannel->id);
        $query->where('portfolios.item_type', 'Product');

        if (Arr::get($modelData, 'search')) {
            $query->where(function ($q) use ($modelData) {
                $q->whereAnyWordStartWith('products.name', $modelData['search'])
                    ->orWhereAnyWordStartWith('products.code', $modelData['search']);
            });
        }


        $query->where('portfolios.status', true);

        $query->leftJoin('products', 'products.id', 'portfolios.item_id');

        if (!is_null(Arr::get($modelData, 'is_for_sale'))) {
            $sellable = Product::sellableThroughSalesChannelsSql();
            $query->whereRaw(filter_var($modelData['is_for_sale'], FILTER_VALIDATE_BOOLEAN) ? $sellable : 'not '.$sellable);
        }

        if (Arr::get($modelData, 'state')) {
            $query->where('products.state', $modelData['state']);
        }

        if (Arr::get($modelData, 'status')) {
            $query->where('products.status', $modelData['status']);
        }

        $paginator = $query->select('portfolios.id')
            ->orderBy('portfolios.id')
            ->withPaginator(null, queryName: 'per_page')
            ->withQueryString();

        $portfolioIds = $paginator->getCollection()->pluck('id');
        $portfolios   = Portfolio::query()
            ->whereIn('portfolios.id', $portfolioIds)
            ->leftJoin('products', 'products.id', 'portfolios.item_id')
            ->leftJoin('product_categories as department', 'products.department_id', 'department.id')
            ->leftJoin('product_categories as sub_department', 'products.sub_department_id', 'sub_department.id')
            ->leftJoin('product_categories as family', 'products.family_id', 'family.id')
            ->select(
                'portfolios.id',
                'portfolios.item_id',
                'portfolios.item_type',
                'portfolios.created_at',
                'portfolios.updated_at',
                'portfolios.customer_product_name',
                'portfolios.customer_description',
                'products.slug as product_slug',
                'products.code as product_code',
                'products.name as product_name',
                'products.description',
                'products.description_extra',
                'products.marketing_ingredients',
                'products.available_quantity as available_quantity',
                'products.gross_weight as gross_weight',
                'products.price as price',
                'products.barcode as barcode',
                DB::raw("jsonb_build_object('main', jsonb_build_object('gallery', products.web_images->'main'->'gallery')) as web_images"),
                'products.state as product_state',
                'products.status as product_status',
                'department.slug as department_slug',
                'department.name as department_name',
                'sub_department.slug as sub_department_slug',
                'sub_department.name as sub_department_name',
                'family.slug as family_slug',
                'family.name as family_name',
            )
            ->selectRaw(Product::sellableThroughSalesChannelsSql().' as is_for_sale')
            ->selectRaw('products.exclusive_for_customer_id is not null as is_exclusive')
            ->selectRaw("'{$customerSalesChannel->shop->currency->code}'  as currency_code")
            ->get()
            ->keyBy('id');

        return $paginator->setCollection($portfolioIds->map(fn (int $portfolioId) => $portfolios->get($portfolioId)));
    }

    public function asController(ActionRequest $request): LengthAwarePaginator
    {
        $this->initialisationFromDropshipping($request);

        return $this->handle($this->customerSalesChannel, $this->validatedData);
    }


    public function jsonResponse(LengthAwarePaginator $portfolio): AnonymousResourceCollection
    {
        return DropshippingApiPortfoliosResource::collection($portfolio);
    }

    public function rules(): array
    {
        return [
            'search'      => ['nullable', 'string'],
            'page'        => ['nullable', 'integer'],
            'per_page'    => ['nullable', 'integer'],
            'sort'        => ['nullable', 'string'],
            'is_for_sale' => ['nullable', 'in:true,false,1,0'],
            'state'       => ['nullable', Rule::enum(ProductStateEnum::class)],
            'status'      => ['nullable', Rule::enum(ProductStatusEnum::class)],
        ];
    }

    public function prepareForValidation(ActionRequest $request): void
    {
        $request->merge(
            [
                'search'      => $request->query('search'),
                'page'        => $request->query('page', 1),
                'per_page'    => $request->query('per_page', 50),
                'sort'        => $request->query('sort', 'id'),
                'is_for_sale' => $request->query('is_for_sale'),
                'state'       => $request->query('state'),
                'status'      => $request->query('status'),
            ]
        );
    }

}
