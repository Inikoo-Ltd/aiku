<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Mon, 26 Aug 2024 14:04:18 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\WooCommerce\Product;

use App\Actions\Traits\Authorisations\WithCustomerSalesChannelEditAuthorisation;
use App\Actions\OrgAction;
use App\Models\Catalogue\Product;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Dropshipping\Portfolio;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Concerns\WithAttributes;

class StoreBulkNewProductToCurrentWooCommerce extends OrgAction
{
    use WithCustomerSalesChannelEditAuthorisation;
    use AsAction;
    use WithAttributes;

    public string $jobQueue = 'dropshipping-long';

    private function canGoWithoutItsBarcode(Portfolio $portfolio): bool
    {
        return Arr::get($portfolio->errors_response, 'code') === 'product_invalid_global_unique_id'
            && $portfolio->item instanceof Product
            && StoreWooCommerceProduct::make()->barcodeIsOnAnotherListing($portfolio, $portfolio->item);
    }

    /**
     * One progress counter for the whole upload, shared by every chunk, so the page sees
     * success + fail reach the total instead of each chunk starting again from zero.
     *
     * A product the store refused for its own SKU or barcode is left out: a customer uploading a
     * catalogue fifty at a time sent the same four refused products with every batch, one of them
     * 148 times (customer sales channel 81413, Dec 2026). Its own upload button still tries it, and
     * so does a bulk upload of nothing but refused products: the customer is asking for those, and
     * the page waits for an answer about each product it sent.
     *
     * @throws \Exception
     */
    public function handle(CustomerSalesChannel $customerSalesChannel, array $attributes): void
    {
        $asked = $customerSalesChannel
            ->portfolios()
            ->where('status', true)
            ->whereIn('id', Arr::get($attributes, 'portfolios'))
            ->get();

        $portfolios = $asked->reject(fn (Portfolio $portfolio) => !$portfolio->platform_product_id
            && in_array(Arr::get($portfolio->errors_response, 'code'), StoreNewProductToCurrentWooCommerce::REFUSALS_OF_ONE_PRODUCT, true)
            && !$this->canGoWithoutItsBarcode($portfolio));

        if ($portfolios->isEmpty()) {
            $portfolios = $asked;
        }

        $cacheKey = 'upload_progress_'.$customerSalesChannel->id.'_'.uniqid();
        Cache::put($cacheKey.'_success', 0, now()->addHours(StoreNewProductToCurrentWooCommerce::RETRY_FOR_HOURS));
        Cache::put($cacheKey.'_fail', 0, now()->addHours(StoreNewProductToCurrentWooCommerce::RETRY_FOR_HOURS));

        $bulkProgress = [
            'cache_key' => $cacheKey,
            'total'     => $portfolios->count(),
        ];

        foreach ($portfolios->values()->chunk(100) as $portfolioChunk) {
            StoreBulkDispatchProductToCurrentWooCommerce::dispatch($customerSalesChannel, $portfolioChunk, $bulkProgress);
        }
    }

    public function rules(): array
    {
        return [
            'portfolios'   => ['required', 'array'],
            'portfolios.*' => ['required', 'integer'],
        ];
    }

    /**
     * @throws \Exception
     */
    public function asController(CustomerSalesChannel $customerSalesChannel, ActionRequest $request): void
    {
        $this->initialisation($customerSalesChannel->organisation, $request);

        $this->handle($customerSalesChannel, $this->validatedData);
    }
}
