<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Wed, 16 Dec 2026 12:00:00 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Retina\Dropshipping\Portfolio;

use App\Enums\Ordering\Platform\PlatformTypeEnum;
use App\Models\Dropshipping\Portfolio;
use Illuminate\Support\Traits\Localizable;
use Lorisleiva\Actions\Concerns\AsAction;

class UpdateAndUploadRetinaPortfolioPriceInBackground
{
    use AsAction;
    use Localizable;

    public int $jobTries = 1;

    /** A product the customer removed while the job waited has no price left to push. */
    public bool $jobDeleteWhenMissingModels = true;

    /**
     * Nobody waits for this job, so a price the store refuses is kept on the product, where My Products shows it,
     * instead of being thrown. The refusal is saved as a finished sentence, so the job carries the customer's language.
     */
    public function handle(Portfolio $portfolio, array $modelData, bool $isDraft = false, ?string $locale = null): void
    {
        $this->withLocale($locale, fn () => UpdateAndUploadRetinaPortfolioToCurrentChannel::make()->updatePrice($portfolio, $modelData, $isDraft));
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
