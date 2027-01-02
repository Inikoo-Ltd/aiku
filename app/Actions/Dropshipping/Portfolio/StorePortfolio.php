<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 10 Jun 2024 19:36:35 Central European Summer Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\Portfolio;

use App\Actions\Catalogue\Shop\Hydrators\ShopHydratePortfolios;
use App\Actions\Catalogue\ShopPlatformStats\ShopPlatformStatsHydratePortfolios;
use App\Actions\CRM\Customer\Hydrators\CustomerHydratePortfolios;
use App\Actions\Dropshipping\Bundle\CopyBundleToChannel;
use App\Actions\Dropshipping\CustomerSalesChannel\Hydrators\CustomerSalesChannelsHydratePortfolios;
use App\Actions\Dropshipping\Ebay\Product\CheckEbayPortfolio;
use App\Actions\Dropshipping\Shopify\Product\CheckShopifyPortfolio;
use App\Actions\Dropshipping\Tiktok\Product\CheckTiktokPortfolio;
use App\Actions\Dropshipping\Wix\Product\CheckWixPortfolio;
use App\Actions\OrgAction;
use App\Actions\SysAdmin\Group\Hydrators\GroupHydratePortfolios;
use App\Actions\SysAdmin\Organisation\Hydrators\OrganisationHydratePortfolios;
use App\Actions\Traits\Rules\WithNoStrictRules;
use App\Enums\Ordering\Platform\PlatformTypeEnum;
use App\Models\Catalogue\Product;
use App\Models\CRM\Customer;
use App\Models\Dropshipping\Bundle;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Dropshipping\Portfolio;
use App\Models\Fulfilment\StoredItem;
use App\Rules\IUnique;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use App\Actions\Retina\Dropshipping\Portfolio\ClearCustomerSalesChannelImagesZip;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

class StorePortfolio extends OrgAction
{
    use WithNoStrictRules;
    use WithPortfolioSKU;

    private Customer $customer;

    private bool $hydrateChannel = true;

    private bool $checkInPlatform = true;

    /**
     * @throws \Throwable
     */
    public function handle(CustomerSalesChannel $customerSalesChannel, Product|StoredItem $item, array $modelData): Portfolio
    {
        $this->assertItemBelongsToChannelShop($customerSalesChannel, $item);

        if ($item instanceof Product && $item->is_bundle && !Arr::get($modelData, 'bundle_id') && $item->bundle) {
            if ($item->bundle->customer_sales_channel_id !== $customerSalesChannel->id) {
                return $this->storeCopyOfBundle($customerSalesChannel, $item->bundle, $modelData);
            }

            data_set($modelData, 'is_bundle', true);
            data_set($modelData, 'bundle_id', $item->bundle->id);
        }

        $rrp = $item instanceof Product ? $item->dropshippingBasePrice() : 0;

        $pricingType  = Arr::get($customerSalesChannel->settings, 'pricing.type');
        $pricingValue = Arr::get($customerSalesChannel->settings, 'pricing.value');

        if (in_array($pricingType, ['percent', 'fixed']) && $pricingValue) {
            $addedValue = $pricingValue;
            if ($pricingType === 'percent') {
                $addedValue = $rrp * ($pricingValue / 100);
            }

            $adjustedRrp = round($rrp + $addedValue, 2);
            if ($adjustedRrp > 0) {
                $rrp = $adjustedRrp;
            }
        }

        $customerProductName = Arr::get($modelData, 'customer_product_name', $item instanceof Product ? $customerSalesChannel->productText($item, 'name') : $item->name);

        data_set($modelData, 'last_added_at', now(), overwrite: false);
        data_set($modelData, 'group_id', $customerSalesChannel->group_id);
        data_set($modelData, 'organisation_id', $customerSalesChannel->organisation_id);
        data_set($modelData, 'shop_id', $customerSalesChannel->shop_id);
        data_set($modelData, 'customer_id', $customerSalesChannel->customer_id);
        data_set($modelData, 'platform_id', $customerSalesChannel->platform_id);

        data_set($modelData, 'item_id', $item->id);
        data_set($modelData, 'item_type', class_basename($item));
        data_set($modelData, 'item_code', $item instanceof StoredItem ? $item->reference : $item->code);
        data_set($modelData, 'item_name', $item->name);
        data_set($modelData, 'customer_product_name', $customerProductName);
        data_set($modelData, 'customer_description', $item instanceof Product ? $customerSalesChannel->productText($item, 'description') : $item->description);
        data_set($modelData, 'selling_price', $rrp);
        data_set($modelData, 'customer_price', $rrp);
        data_set($modelData, 'barcode', $item->barcode);
        data_set($modelData, 'sku', $this->getSKU($item));

        data_set(
            $modelData,
            'platform_handle',
            Str::slug(Arr::get($modelData, 'customer_product_name'))
        );

        if ($item instanceof Product) {
            data_set($modelData, 'margin', CalculationsProfitMargin::run($rrp, $item->price));
        }

        if ($customerSalesChannel->platform->type == PlatformTypeEnum::MANUAL) {
            data_set($modelData, 'status', true);
            data_set($modelData, 'platform_status', true);
            data_set($modelData, 'has_valid_platform_product_id', true);
            data_set($modelData, 'exist_in_platform', true);
            data_set($modelData, 'platform_status', true);
        }

        try {
            $portfolio = DB::transaction(function () use ($customerSalesChannel, $modelData) {
                /** @var Portfolio $portfolio */
                $portfolio = $customerSalesChannel->portfolios()->create($modelData);
                $portfolio->stats()->create();
                $portfolio->setRelation('shop', $customerSalesChannel->shop);
                $portfolio->setRelation('platform', $customerSalesChannel->platform);

                return $portfolio;
            });
        } catch (UniqueConstraintViolationException $exception) {
            $addedMeanwhile = Arr::hasAny($modelData, ['platform_product_id', 'bundle_id'])
                ? null
                : $customerSalesChannel->portfolios()->where('item_type', class_basename($item))->where('item_id', $item->id)->first();

            if (!$addedMeanwhile) {
                throw $exception;
            }

            return $addedMeanwhile->status ? $addedMeanwhile : UpdatePortfolio::make()->action($addedMeanwhile, ['status' => true]);
        }

        if ($this->hydrateChannel) {
            ClearCustomerSalesChannelImagesZip::run($customerSalesChannel);
        }

        if ($this->checkInPlatform) {
            $portfolio = self::checkPortfolioInPlatform($customerSalesChannel->platform->type, $portfolio);
        }

        GroupHydratePortfolios::dispatch($customerSalesChannel->group)->delay(max($this->hydratorsDelay, 300));
        OrganisationHydratePortfolios::dispatch($customerSalesChannel->organisation)->delay(max($this->hydratorsDelay, 300));
        ShopHydratePortfolios::dispatch($customerSalesChannel->shop)->delay(max($this->hydratorsDelay, 60));
        CustomerHydratePortfolios::dispatch($customerSalesChannel->customer_id)->delay(5);
        if ($this->hydrateChannel) {
            CustomerSalesChannelsHydratePortfolios::run($customerSalesChannel);
        }
        ShopPlatformStatsHydratePortfolios::dispatch($portfolio->shop, $portfolio->platform)->delay(max($this->hydratorsDelay, 60));

        return $portfolio;
    }

    /**
     * A bundle belongs to one channel, so another channel gets its own copy of it, never a portfolio of its product
     * (PRE-203). What the caller asked for, such as the id of the product already in the store, goes on the copy.
     *
     * @throws \Throwable
     */
    private function storeCopyOfBundle(CustomerSalesChannel $customerSalesChannel, Bundle $bundle, array $modelData): Portfolio
    {
        if (!$bundle->status) {
            throw ValidationException::withMessages([
                'item_id' => __('Bundle :code has been stopped, so it cannot be added to another channel', ['code' => $bundle->bundleable?->code])
            ]);
        }

        $copy = CopyBundleToChannel::run($bundle, $customerSalesChannel);

        /** @var Portfolio $portfolio */
        $portfolio = Portfolio::where('bundle_id', $copy->id)->firstOrFail();

        $requestedData = Arr::whereNotNull(Arr::except($modelData, ['is_bundle', 'bundle_id', 'last_added_at']));
        if ($requestedData) {
            $portfolio->update($requestedData);
        }

        return $portfolio;
    }

    public static function checksPortfoliosInPlatform(PlatformTypeEnum $platformType): bool
    {
        return in_array($platformType, [PlatformTypeEnum::SHOPIFY, PlatformTypeEnum::EBAY, PlatformTypeEnum::TIKTOK, PlatformTypeEnum::WIX]);
    }

    public static function checkPortfolioInPlatform(PlatformTypeEnum $platformType, Portfolio $portfolio): Portfolio
    {
        return match ($platformType) {
            PlatformTypeEnum::SHOPIFY => CheckShopifyPortfolio::run($portfolio),
            PlatformTypeEnum::EBAY => CheckEbayPortfolio::run($portfolio),
            PlatformTypeEnum::TIKTOK => CheckTiktokPortfolio::run($portfolio),
            PlatformTypeEnum::WIX => CheckWixPortfolio::run($portfolio),
            default => $portfolio
        };
    }

    /**
     * @throws \Illuminate\Validation\ValidationException
     */
    public function assertItemBelongsToChannelShop(CustomerSalesChannel $customerSalesChannel, Product|StoredItem $item): void
    {
        if (!$item instanceof Product || $item->shop_id == $customerSalesChannel->shop_id) {
            return;
        }

        throw ValidationException::withMessages([
            'item_id' => __('Product :code belongs to another shop', ['code' => $item->code])
        ]);
    }

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return $request->user()->authTo("crm.{$this->shop->id}.edit");
    }

    public function rules(): array
    {
        $rules = [
            'reference'                   => [
                'sometimes',
                'nullable',
                'string',
                'max:255',
                new IUnique(
                    table: 'portfolios',
                    extraConditions: [
                        ['column' => 'customer_id', 'value' => $this->customer->id],
                        ['column' => 'status', 'value' => true],
                    ]
                ),
            ],
            'status'                      => 'sometimes|boolean',
            'is_bundle'                   => 'sometimes|boolean',
            'bundle_id'                   => 'sometimes|integer',
            'platform_product_id'         => 'sometimes|string',
            'platform_product_variant_id' => 'sometimes|string',
            'platform_status'             => 'sometimes|boolean',
            'has_valid_platform_product_id' => 'sometimes|boolean',
            'exist_in_platform'           => 'sometimes|boolean',
            'platform_handle'             => 'sometimes|string',
            'last_added_at'               => 'sometimes|date'
        ];

        if (!$this->strict) {
            $rules['last_removed_at'] = ['sometimes', 'date'];
            $rules                    = $this->noStrictStoreRules($rules);
        }

        return $rules;
    }


    /**
     * @throws \Throwable
     */
    public function action(CustomerSalesChannel $customerSalesChannel, Product|StoredItem $item, array $modelData, int $hydratorsDelay = 0, bool $strict = true, $audit = true, bool $hydrateChannel = true, bool $checkInPlatform = true): Portfolio
    {
        $this->checkInPlatform = $checkInPlatform;
        if (!$audit) {
            Portfolio::disableAuditing();
        }
        $this->hydrateChannel = $hydrateChannel;
        $this->asAction       = true;
        $this->strict         = $strict;
        $this->hydratorsDelay = $hydratorsDelay;
        $this->customer       = $customerSalesChannel->customer;
        $this->initialisationFromShop($customerSalesChannel->shop, $modelData);

        return $this->handle($customerSalesChannel, $item, $this->validatedData);
    }

    /**
     * @throws \Throwable
     */
    public function asController(CustomerSalesChannel $customerSalesChannel, Product $product, ActionRequest $request): Portfolio
    {
        $this->customer = $customerSalesChannel->customer;

        $this->initialisationFromShop($customerSalesChannel->shop, $request);

        return $this->handle($customerSalesChannel, $product, $this->validatedData);
    }

    public function htmlResponse(): RedirectResponse
    {
        return Redirect::route('grp.org.shops.show.crm.customers.show.portfolios.index', [$this->customer->organisation->slug, $this->customer->shop->slug, $this->customer->slug]);
    }

}
