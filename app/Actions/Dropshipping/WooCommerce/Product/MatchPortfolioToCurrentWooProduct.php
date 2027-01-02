<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 24 Jul 2025 11:35:56 British Summer Time, Trnava, Slovakia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\WooCommerce\Product;

use App\Actions\Traits\Authorisations\WithCustomerSalesChannelEditAuthorisation;
use App\Actions\OrgAction;
use App\Events\UploadProductToWooCommerceProgressEvent;
use App\Models\Catalogue\Product;
use App\Models\Dropshipping\Portfolio;
use App\Models\Dropshipping\WooCommerceUser;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class MatchPortfolioToCurrentWooProduct extends OrgAction
{
    use WithCustomerSalesChannelEditAuthorisation;
    use AsAction;

    public string $jobQueue = 'woo';

    public bool $jobDeleteWhenMissingModels = true;

    public function handle(Portfolio $portfolio, array $modelData): void
    {
        /** @var WooCommerceUser $wooCommerceUser */
        $wooCommerceUser = $portfolio->customerSalesChannel->user;

        $wooProductId = Arr::get($modelData, 'platform_product_id');

        $portfolio->update([
            'platform_product_id' => $wooProductId,
        ]);

        $portfolio->refresh();

        /** @var Portfolio $portfolio */
        $portfolio = CheckWooPortfolio::run($portfolio);

        if (!$portfolio->platform_status || !$portfolio->item instanceof Product) {
            UploadProductToWooCommerceProgressEvent::dispatch($wooCommerceUser, $portfolio);

            return;
        }

        $portfolio->update(['errors_response' => null]);

        $quantity = UpdateWooCustomerSalesChannelPortfolio::quantityToSend($portfolio->item, $portfolio->customerSalesChannel);
        $response = $wooCommerceUser->updateWooCommerceProductOrVariation($portfolio->platform_product_id, UpdateWooCustomerSalesChannelPortfolio::variationParentId($portfolio), [
            'manage_stock' => true,
            'stock_quantity' => $quantity,
            'stock_status' => $quantity > 0 ? 'instock' : 'outofstock'
        ]);

        if (Arr::has($response, 'manage_stock')) {
            UpdateBatchWooCustomerSalesChannelPortfolio::recordStockManagement($portfolio->customerSalesChannel, Arr::get($response, 'manage_stock') === false);
        }

        UploadProductToWooCommerceProgressEvent::dispatch($wooCommerceUser, $portfolio);
    }

    public function rules(): array
    {
        return [
            'platform_product_id' => ['required', 'string'],
        ];
    }

    public function asController(Portfolio $portfolio, ActionRequest $request): void
    {

        $this->initialisation($portfolio->customerSalesChannel->organisation, $request);
        $this->handle($portfolio, $this->validatedData);
    }

}
