<?php

/*
 *  Author: Raul Perusquia <raul@inikoo.com>
 *  Created: Tue, 30 Aug 2022 13:05:43 Malaysia Time, Kuala Lumpur, Malaysia
 *  Copyright (c) 2022, Raul A Perusquia F
 */

namespace App\Actions\Dropshipping\CustomerSalesChannel;

use App\Actions\Dropshipping\Ebay\CheckEbayChannel;
use App\Actions\Dropshipping\Ebay\Product\ApplyPricingRuleToEbayPortfolios;
use App\Actions\Dropshipping\Ebay\Product\MoveEbayOfferToChannelPostagePolicy;
use App\Actions\Dropshipping\Ebay\UpdateEbayUser;
use App\Actions\Dropshipping\WooCommerce\Product\UpdateInventoryInEbayPortfolio;
use App\Actions\Dropshipping\Ebay\UpdateReturnPolicyEbayUser;
use App\Actions\Dropshipping\Ebay\UpdateShippingPolicyEbayUser;
use App\Actions\Maintenance\Dropshipping\SyncEbayChannelPoliciesFromEbay;
use App\Actions\OrgAction;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\Dropshipping\CustomerSalesChannelStateEnum;
use App\Enums\Dropshipping\CustomerSalesChannelStatusEnum;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Dropshipping\EbayUser;
use App\Rules\IUnique;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;

class UpdateEbayCustomerSalesChannel extends OrgAction
{
    use WithActionUpdate;


    private CustomerSalesChannel $customerSalesChannel;

    public function handle(CustomerSalesChannel $customerSalesChannel, array $modelData): CustomerSalesChannel
    {
        /** @var EbayUser $platformUser */
        $platformUser = $customerSalesChannel->user;

        $shippingService = Arr::pull($modelData, 'shipping_service');
        $shippingPrice = Arr::pull($modelData, 'shipping_price');
        $shippingDispatchTime = Arr::pull($modelData, 'shipping_max_dispatch_time');

        if (Arr::has($modelData, 'prices_follow_rrp')) {
            data_set($modelData, 'settings.do_not_update_prices', !Arr::pull($modelData, 'prices_follow_rrp'));
        }

        $repriceConfirmed = in_array(Arr::get($modelData, 'pricing_type'), ['percent', 'fixed'], true);

        if (Arr::has($modelData, 'pricing_type')) {
            $isNotFollow = Arr::get($modelData, 'pricing_type') === 'not_follow';
            data_set($modelData, 'settings.do_not_update_prices', $isNotFollow);

            if ($isNotFollow) {
                Arr::forget($modelData, ['pricing_type', 'pricing_value']);
            }
        }

        if (Arr::has($modelData, 'do_not_update_prices')) {
            data_set($modelData, 'settings.do_not_update_prices', (bool) Arr::pull($modelData, 'do_not_update_prices'));
        }

        if (Arr::has($modelData, 'upload_as_draft')) {
            data_set($modelData, 'settings.upload_as_draft', (bool) Arr::pull($modelData, 'upload_as_draft'));
        }

        if (Arr::has($modelData, 'is_vat_adjustment')) {
            data_set($modelData, 'settings.tax_category.checked', Arr::get($modelData, 'is_vat_adjustment'));
        }

        if (Arr::has($modelData, 'tax_category_id')) {
            data_set($modelData, 'settings.tax_category.id', Arr::get($modelData, 'tax_category_id'));
        }

        if ($shippingService) {
            $shippingServiceData = $platformUser->getServicesWithCarrierInfo()[$shippingService];
            data_set($modelData, 'settings.shipping', $shippingServiceData);
        }

        if (filled($shippingDispatchTime)) {
            data_set($modelData, 'settings.shipping.max_dispatch_time', (string) $shippingDispatchTime);
        }

        if (filled($shippingPrice)) {
            data_set($modelData, 'settings.shipping.price', (string) $shippingPrice);
        }

        $returnAccepted = Arr::pull($modelData, 'return_accepted');
        $returnPayer = Arr::pull($modelData, 'return_payer');
        $returnWithin = Arr::pull($modelData, 'return_within');
        $returnDescription = Arr::pull($modelData, 'return_description');

        $paymentPolicyId = Arr::pull($modelData, 'payment_policy_id');
        $returnPolicyId = Arr::pull($modelData, 'return_policy_id');
        $fulfillmentPolicyId = Arr::pull($modelData, 'fulfillment_policy_id');

        if ($returnAccepted) {
            $returnPayer = $returnPayer ?: (Arr::get($customerSalesChannel->settings, 'return.payer') ?: 'BUYER');
            $returnWithin = $returnWithin ?: (Arr::get($customerSalesChannel->settings, 'return.within') ?: 30);
        }

        if ($returnAccepted !== null) {
            data_set($modelData, 'settings.return.accepted', $returnAccepted);
        }
        if (! blank($returnPayer)) {
            data_set($modelData, 'settings.return.payer', $returnPayer);
        }
        if (! blank($returnWithin)) {
            data_set($modelData, 'settings.return.within', $returnWithin);
        }
        if ($returnDescription) {
            data_set($modelData, 'settings.return.description', $returnDescription);
        }

        data_forget($modelData, 'tax_category_id');
        data_forget($modelData, 'is_vat_adjustment');

        $resetAllPrices = (bool) Arr::pull($modelData, 'pricing_reset_all');

        $previousFulfillmentPolicyId = $platformUser->fulfillment_policy_id;

        if ($fulfillmentPolicyId) {
            data_forget($modelData, 'settings.shipping');
            UpdateEbayUser::run($platformUser, ['fulfillment_policy_id' => $fulfillmentPolicyId]);
        } elseif (filled($shippingService) || filled($shippingPrice) || filled($shippingDispatchTime)) {
            UpdateShippingPolicyEbayUser::run($platformUser, $modelData);
        }

        if (filled($previousFulfillmentPolicyId) && $platformUser->refresh()->fulfillment_policy_id !== $previousFulfillmentPolicyId) {
            MoveEbayOfferToChannelPostagePolicy::dispatchForChannel($customerSalesChannel, $previousFulfillmentPolicyId);
        }

        if ($returnPolicyId) {
            data_forget($modelData, 'settings.return');
            UpdateEbayUser::run($platformUser, ['return_policy_id' => $returnPolicyId]);
        } elseif ($returnAccepted !== null || $returnPayer || $returnWithin || $returnDescription) {
            UpdateReturnPolicyEbayUser::run($platformUser, $modelData);
        }

        $stockSettingsBefore = UpdateCustomerSalesChannel::stockSettings($customerSalesChannel);
        $pricingSettingsBefore = json_encode(Arr::get($customerSalesChannel->settings, 'pricing'));
        $doNotUpdatePricesBefore = (bool) Arr::get($customerSalesChannel->settings, 'do_not_update_prices');

        $customerSalesChannel = UpdateCustomerSalesChannel::run($customerSalesChannel, $modelData);

        if ($fulfillmentPolicyId || $returnPolicyId) {
            SyncEbayChannelPoliciesFromEbay::make()->handle($platformUser->refresh(), true);
            $customerSalesChannel->refresh();
        }

        if (
            !Arr::get($customerSalesChannel->settings, 'do_not_update_prices')
            && ($repriceConfirmed || $resetAllPrices || $doNotUpdatePricesBefore || $pricingSettingsBefore !== json_encode(Arr::get($customerSalesChannel->settings, 'pricing')))
        ) {
            ApplyPricingRuleToEbayPortfolios::dispatch($customerSalesChannel, $resetAllPrices);
        }

        if ($customerSalesChannel->stock_update && $stockSettingsBefore !== UpdateCustomerSalesChannel::stockSettings($customerSalesChannel)) {
            UpdateInventoryInEbayPortfolio::dispatch($customerSalesChannel, true);
        }

        if ($paymentPolicyId) {
            UpdateEbayUser::run($platformUser, [
                'payment_policy_id' => $paymentPolicyId,
            ]);
        }

        CheckEbayChannel::run($platformUser);

        return $customerSalesChannel;



    }

    public function rules(): array
    {
        return [
            'reference'         => [
                'sometimes',
                'required',
                'max:255',
                'string',
                new IUnique(
                    table: 'customer_sales_channels',
                    extraConditions: [
                        ['column' => 'customer_id', 'value' => $this->customerSalesChannel->customer_id],
                        [
                            'column'   => 'id',
                            'operator' => '!=',
                            'value'    => $this->customerSalesChannel->id
                        ]
                    ]
                ),
            ],
            'is_vat_adjustment' => ['sometimes', 'boolean'],
            'do_not_update_prices' => ['sometimes', 'boolean'],
            'prices_follow_rrp' => ['sometimes', 'boolean'],
            'upload_as_draft' => ['sometimes', 'boolean'],
            'pricing_type' => ['sometimes', Rule::in(['percent', 'fixed', 'not_follow'])],
            'pricing_value' => ['sometimes', 'numeric', 'gte:-100'],
            'pricing_reset_all' => ['sometimes', 'boolean'],
            'tax_category_id'   => ['sometimes', 'integer', Rule::exists('tax_categories', 'id')],
            'status'            => ['sometimes', Rule::enum(CustomerSalesChannelStatusEnum::class)],
            'state'             => ['sometimes', Rule::enum(CustomerSalesChannelStateEnum::class)],
            'name'              => ['sometimes', 'string', 'max:255'],
            'shipping_service'              => ['sometimes', 'string', 'max:255'],
            'shipping_price'              => ['sometimes', 'string', 'min:0'],
            'shipping_max_dispatch_time'              => ['sometimes', 'string', 'max:255'],

            'return_policy_id' => ['sometimes', 'string'],
            'payment_policy_id' => ['sometimes', 'string'],
            'fulfillment_policy_id' => ['sometimes', 'string'],

            'stock_update' => ['sometimes', 'boolean'],
            'stock_threshold' => ['sometimes', 'nullable', 'numeric'],
            'max_quantity_advertise' => ['sometimes', 'nullable', 'numeric'],

            'return_accepted' => ['sometimes', 'boolean'],
            'return_payer' => ['required_if:return_accepted,true', 'string'],
            'return_within' => ['required_if:return_accepted,true', 'integer'],
            'return_description' => ['required_if:return_accepted,true', 'string', 'max:'.EbayUser::RETURN_DESCRIPTION_MAX_LENGTH],

            'closed_at'         => ['sometimes', 'date']
        ];
    }

    public function action(CustomerSalesChannel $customerSalesChannel, array $modelData, int $hydratorsDelay = 0): CustomerSalesChannel
    {
        $this->asAction             = true;
        $this->customerSalesChannel = $customerSalesChannel;
        $this->hydratorsDelay       = $hydratorsDelay;
        $this->initialisation($customerSalesChannel->organisation, $modelData);

        return $this->handle($customerSalesChannel, $this->validatedData);
    }

    public function asController(CustomerSalesChannel $customerSalesChannel, ActionRequest $request): CustomerSalesChannel
    {
        $this->customerSalesChannel = $customerSalesChannel;

        $this->initialisationFromShop($customerSalesChannel->shop, $request);

        return $this->handle($customerSalesChannel, $this->validatedData);
    }


}
