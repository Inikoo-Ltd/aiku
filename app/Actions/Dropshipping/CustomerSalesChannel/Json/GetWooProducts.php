<?php

/*
 * author Arya Permana - Kirin
 * created on 10-07-2025-10h-29m
 * github: https://github.com/KirinZero0
 * copyright 2025
*/

namespace App\Actions\Dropshipping\CustomerSalesChannel\Json;

use App\Actions\Dropshipping\WooCommerce\Product\GetProductForWooCommerce;
use App\Actions\Dropshipping\WooCommerce\Product\WarmWooListedProducts;
use App\Actions\OrgAction;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Dropshipping\WooCommerceUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Lorisleiva\Actions\ActionRequest;

class GetWooProducts extends OrgAction
{
    use WithRetinaOwnedCustomerSalesChannel;

    public function handle(CustomerSalesChannel $customerSalesChannel, array $modelData): array|null
    {
        return GetProductForWooCommerce::run(
            $customerSalesChannel->user,
            (string) Arr::get($modelData, 'query', ''),
            (int) Arr::get($modelData, 'offset', 0),
            (int) Arr::get($modelData, 'limit', 50)
        );
    }

    public function rules(): array
    {
        return [
            'query'  => ['nullable', 'string'],
            'offset' => ['nullable', 'numeric'],
            'limit'  => ['nullable', 'numeric', 'min:1', 'max:100']
        ];
    }

    public function prepareForValidation(ActionRequest $request): void
    {
        $request->merge([
            'query'  => $request->input('query'),
            'offset' => $request->input('offset'),
            'limit'  => $request->input('limit'),
        ]);
    }

    public function asController(CustomerSalesChannel $customerSalesChannel, ActionRequest $request)
    {
        $this->initialisation($customerSalesChannel->organisation, $request);

        return $this->handle($customerSalesChannel, $this->validatedData);
    }

    /**
     * Until the store's catalogue has been read once, the picker only has a short lookup to show,
     * so it tells the customer the list is still loading rather than that nothing was found.
     */
    public function jsonResponse(?array $products, ActionRequest $request): JsonResponse
    {
        $wooCommerceUser    = $request->route('customerSalesChannel')?->user;
        $catalogueIsLoading = $wooCommerceUser instanceof WooCommerceUser && !Cache::has(WarmWooListedProducts::cacheKey($wooCommerceUser));

        return response()->json($products ?? [])->header('X-Catalogue-Loading', $catalogueIsLoading ? '1' : '0');
    }
}
