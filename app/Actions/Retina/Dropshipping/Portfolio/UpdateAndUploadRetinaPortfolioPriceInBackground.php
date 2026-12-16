<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Wed, 16 Dec 2026 12:00:00 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Retina\Dropshipping\Portfolio;

use App\Actions\Dropshipping\Portfolio\UpdatePortfolio;
use App\Enums\Ordering\Platform\PlatformTypeEnum;
use App\Models\Dropshipping\Portfolio;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;

class UpdateAndUploadRetinaPortfolioPriceInBackground
{
    use AsAction;

    public int $jobTries = 1;

    /**
     * Nobody waits for this job, so a price the store refuses is kept on the product, where My Products shows it,
     * instead of being thrown.
     */
    public function handle(Portfolio $portfolio, array $modelData, bool $isDraft = false): void
    {
        $update = UpdateAndUploadRetinaPortfolioToCurrentChannel::make();

        try {
            $update->handle($portfolio, $modelData, $isDraft);
            $update->throwIfShopifyRefusedPrice();
        } catch (ValidationException $e) {
            UpdatePortfolio::run($portfolio->refresh(), [
                'errors_response' => ['message' => collect($e->errors())->flatten()->first()]
            ]);
        }
    }

    public static function queueFor(Portfolio $portfolio): string
    {
        return match ($portfolio->platform?->type) {
            PlatformTypeEnum::SHOPIFY => 'shopify-bulk',
            PlatformTypeEnum::EBAY => 'ebay',
            PlatformTypeEnum::WOOCOMMERCE => 'woo',
            default => 'ds',
        };
    }
}
