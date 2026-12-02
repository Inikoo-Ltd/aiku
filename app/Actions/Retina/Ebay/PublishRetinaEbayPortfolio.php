<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 30 Aug 2026 12:00:00 Central European Summer Time, Trnava, Slovakia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Retina\Ebay;

use App\Actions\Dropshipping\Ebay\Product\CheckEbayPortfolio;
use App\Actions\Dropshipping\Portfolio\Logs\StorePlatformPortfolioLog;
use App\Actions\Dropshipping\Portfolio\Logs\UpdatePlatformPortfolioLog;
use App\Actions\Dropshipping\Portfolio\UpdatePortfolio;
use App\Actions\Dropshipping\WithPortfolioErrorResponse;
use App\Actions\RetinaAction;
use App\Actions\Traits\WithRetinaCustomerOwnedRouteModels;
use App\Enums\Ordering\PlatformLogs\PlatformPortfolioLogsStatusEnum;
use App\Enums\Ordering\PlatformLogs\PlatformPortfolioLogsTypeEnum;
use App\Models\Dropshipping\EbayUser;
use App\Models\Dropshipping\Portfolio;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class PublishRetinaEbayPortfolio extends RetinaAction
{
    use WithRetinaCustomerOwnedRouteModels;
    use AsAction;
    use WithPortfolioErrorResponse;

    public function handle(Portfolio $portfolio): Portfolio
    {
        /** @var EbayUser $ebayUser */
        $ebayUser = $portfolio->customerSalesChannel->user;

        if (blank($portfolio->platform_product_id)) {
            $message = __('This product was never created on eBay, so there is nothing to publish. Upload it again and check the error it reports.');

            return UpdatePortfolio::run($portfolio, [
                'upload_warning'  => $message,
                'errors_response' => ['message' => $message],
            ]);
        }

        $log = StorePlatformPortfolioLog::run($portfolio, [
            'type' => PlatformPortfolioLogsTypeEnum::UPLOAD
        ]);

        $ebayUser->keepSellerPriceOnOffer((array) $ebayUser->getOffer($portfolio->platform_product_id));

        $publishedOffer = $ebayUser->publishListing($portfolio->platform_product_id);

        $errorMessage = $ebayUser::errorMessage($publishedOffer) ?? Arr::get($publishedOffer, 'error');
        if ($errorMessage) {
            $displayError = $ebayUser->getDisplayErrors($errorMessage) ?? $errorMessage;

            UpdatePlatformPortfolioLog::run($log, [
                'status'          => PlatformPortfolioLogsStatusEnum::FAIL,
                'response'        => $displayError,
                'platform_errors' => Arr::get($publishedOffer, 'errors')
            ]);

            if ($this->isTemporaryErrorOverRealRefusal($portfolio, $this->portfolioErrorMessage($displayError))) {
                return $portfolio;
            }

            return UpdatePortfolio::run($portfolio, [
                'upload_warning'  => $this->portfolioErrorMessage($displayError),
                'errors_response' => $this->portfolioErrorResponse($displayError) ?? ['message' => $displayError]
            ]);
        }

        $portfolio = UpdatePortfolio::run($portfolio, [
            'platform_product_variant_id' => Arr::get($publishedOffer, 'listingId'),
            'upload_warning'              => null,
            'errors_response'             => null,
            'data'                        => ['is_platform_draft' => false]
        ]);

        UpdatePlatformPortfolioLog::run($log, [
            'status' => PlatformPortfolioLogsStatusEnum::OK
        ]);

        return CheckEbayPortfolio::run($portfolio);
    }

    public function asController(Portfolio $portfolio, ActionRequest $request): void
    {
        $this->initialisation($request);
        $this->handle($portfolio);
    }
}
