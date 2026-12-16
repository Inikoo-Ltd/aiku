<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Wed, 16 Dec 2026 11:00:00 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\Bundle;

use App\Actions\CRM\Customer\Hydrators\CustomerHydrateBundles;
use App\Actions\Dropshipping\CustomerSalesChannel\Hydrators\CustomerSalesChannelsHydratePortfolios;
use App\Actions\Dropshipping\Portfolio\WithPortfolioSKU;
use App\Models\Catalogue\Product;
use App\Models\Dropshipping\Bundle;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Dropshipping\Portfolio;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * A bundle belongs to one channel, and UpdateBundle, DeleteBundle and the My Bundles tab all read it through its
 * own product and its one portfolio. Another channel therefore gets its own copy (DuplicateBundle), never a
 * portfolio of the original's product (PRE-203): that showed among My Products, could not be edited as a bundle,
 * and unlinking the original bundle unlinked it too.
 *
 * A channel already holding the original's product as a plain portfolio keeps that portfolio, with its link to the
 * store and its listed sku, moved onto the copy's product in place of the copy's own unlinked one.
 */
class CopyBundleToChannel
{
    use AsAction;
    use WithPortfolioSKU;

    /**
     * @throws \Throwable
     */
    public function handle(Bundle $bundle, CustomerSalesChannel $customerSalesChannel): Bundle
    {
        if ($bundle->customer_sales_channel_id === $customerSalesChannel->id) {
            return $bundle;
        }

        /** @var Bundle|null $existingCopy */
        $existingCopy = $customerSalesChannel->bundles()
            ->where('status', true)
            ->where('data->duplicated_from_bundle_id', $bundle->id)
            ->first();
        if ($existingCopy) {
            return $existingCopy;
        }

        /** @var Portfolio|null $plainPortfolio */
        $plainPortfolio = $customerSalesChannel->portfolios()
            ->where('item_type', class_basename(Product::class))
            ->where('item_id', $bundle->bundleable_id)
            ->where('is_bundle', false)
            ->where('status', true)
            ->first();

        $copy = DB::transaction(function () use ($bundle, $customerSalesChannel, $plainPortfolio) {
            $copy = DuplicateBundle::make()->action($bundle, $customerSalesChannel);

            if ($plainPortfolio) {
                $this->moveOntoCopy($plainPortfolio, $copy);
            }

            return $copy;
        });

        if ($plainPortfolio) {
            CustomerSalesChannelsHydratePortfolios::run($customerSalesChannel);
        }
        CustomerHydrateBundles::dispatch($customerSalesChannel->customer_id);

        return $copy;
    }

    private function moveOntoCopy(Portfolio $plainPortfolio, Bundle $copy): void
    {
        /** @var Product $copyProduct */
        $copyProduct = $copy->bundleable;
        $isListed    = $plainPortfolio->platform_product_id || $plainPortfolio->platform_product_variant_id;

        Portfolio::where('bundle_id', $copy->id)
            ->where('id', '!=', $plainPortfolio->id)
            ->get()
            ->each(function (Portfolio $copyPortfolio) {
                $copyPortfolio->stats()->delete();
                $copyPortfolio->delete();
            });

        $plainPortfolio->update(array_merge(
            [
                'item_id'   => $copyProduct->id,
                'item_code' => $copyProduct->code,
                'item_name' => $copyProduct->name,
                'is_bundle' => true,
                'bundle_id' => $copy->id,
            ],
            $isListed ? [] : ['sku' => $this->getSKU($copyProduct)]
        ));
    }
}
