<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 24 Jul 2025 11:35:56 British Summer Time, Trnava, Slovakia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\Shopify\Product;

use App\Actions\Traits\Authorisations\WithCustomerSalesChannelEditAuthorisation;
use App\Actions\Dropshipping\WithPortfolioErrorResponse;
use App\Actions\OrgAction;
use App\Events\UploadProductToSalesChannelProgressEvent;
use App\Models\Dropshipping\Portfolio;
use Illuminate\Support\Facades\Cache;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Decorators\JobDecorator;

class StoreNewProductToCurrentShopify extends OrgAction implements ShouldBeUnique
{
    use WithCustomerSalesChannelEditAuthorisation;
    use AsAction;
    use WithPortfolioErrorResponse;

    public string $jobQueue = 'shopify';

    public bool $jobDeleteWhenMissingModels = true;

    public int $jobTries = 4;

    public int $jobMaxExceptions = 1;

    private const int RETRY_SECONDS = 20;

    private bool $isWorthTryingLater = false;

    public function getJobUniqueId(Portfolio $portfolio): int
    {
        return $portfolio->id;
    }


    /**
     * A refusal that is only Shopify being busy puts the job back, with a longer wait each time, and nothing is
     * reported to the waiting page until the last attempt.
     */
    public function asJob(?JobDecorator $job, Portfolio $portfolio, ?array $bulkProgress = null): void
    {
        try {
            $portfolio = $this->handle($portfolio, []);
        } catch (\Throwable $e) {
            $this->recordPortfolioUploadFailure($portfolio, $e);

            if (!$bulkProgress) {
                throw $e;
            }
        }

        if ($job && $this->isWorthTryingLater && $job->attempts() < $this->jobTries) {
            $job->release(self::RETRY_SECONDS * $job->attempts() + random_int(0, 20));

            return;
        }

        if ($bulkProgress) {
            $this->broadcastBulkProgress($portfolio, $bulkProgress);
        }
    }

    /**
     * An upload with progress swallows its own errors, so it only fails here when the queue killed it
     * (timeout, lost worker); without this the page waiting for its result never hears back.
     */
    public function jobFailed(\Throwable $e, Portfolio $portfolio, ?array $bulkProgress = null): void
    {
        if (!$bulkProgress) {
            return;
        }

        $portfolio = $portfolio->fresh() ?? $portfolio;

        if (!$portfolio->platform_status) {
            $this->recordPortfolioUploadFailure($portfolio, $e);
        }

        $this->broadcastBulkProgress($portfolio, $bulkProgress);
    }

    public function broadcastBulkProgress(Portfolio $portfolio, array $bulkProgress): void
    {
        $cacheKey = $bulkProgress['cache_key'];
        Cache::increment($cacheKey.($portfolio->platform_status ? '_success' : '_fail'));

        UploadProductToSalesChannelProgressEvent::dispatch($portfolio->customerSalesChannel, $portfolio, [
            'total'   => $bulkProgress['total'],
            'success' => (int) Cache::get($cacheKey.'_success'),
            'fail'    => (int) Cache::get($cacheKey.'_fail'),
        ]);
    }

    public function handle(Portfolio $portfolio, array $modelData): Portfolio
    {
        $result = StoreShopifyProduct::run($portfolio, $modelData);
        $stored = $result[0];

        $this->isWorthTryingLater = !$stored && (($result[2] ?? false) || StoreShopifyProduct::isThrottle($result[1]));

        if ($stored) {
            $portfolio = CheckShopifyPortfolio::run($portfolio->refresh());
        }

        return $portfolio;
    }

    public function asController(Portfolio $portfolio, ActionRequest $request): void
    {
        $this->initialisation($portfolio->customerSalesChannel->organisation, $request);
        $this->handle($portfolio, $this->validatedData);
    }

}
