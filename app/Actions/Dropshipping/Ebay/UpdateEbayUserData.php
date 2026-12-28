<?php

/*
 * author Arya Permana - Kirin
 * created on 30-06-2025-16h-36m
 * github: https://github.com/KirinZero0
 * copyright 2025
*/

namespace App\Actions\Dropshipping\Ebay;

use App\Actions\OrgAction;
use App\Actions\Traits\WithActionUpdate;
use App\Models\Catalogue\Shop;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Dropshipping\EbayUser;
use App\Models\Helpers\Country;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Concerns\WithAttributes;

class UpdateEbayUserData extends OrgAction
{
    use AsAction;
    use WithAttributes;
    use WithActionUpdate;

    public $commandSignature = 'update:ebay {customerSalesChannel}';

    /**
     * @throws \Exception
     */
    public function handle(EbayUser $ebayUser): EbayUser
    {
        if ($ebayUser->fulfillment_policy_id && $ebayUser->return_policy_id && $ebayUser->payment_policy_id && $ebayUser->hasUsableLocationKey()) {
            return $ebayUser;
        }

        /** @var Shop $shop */
        $shop = $ebayUser->customer?->shop;

        $ebayUser->createOptInProgram();

        $fulfilmentPolicyId = $this->storedPolicyStillOnEbay($ebayUser->fulfillment_policy_id, fn () => $ebayUser->getUsableFulfilmentPolicyIds()->all())
            ?? Arr::get($ebayUser->createFulfilmentPolicy([]), 'fulfillmentPolicyId')
            ?? $ebayUser->getUsableFulfilmentPolicyId();

        $paymentPolicyId = $this->storedPolicyStillOnEbay($ebayUser->payment_policy_id, fn () => Arr::pluck(Arr::get($ebayUser->getPaymentPolicies(), 'paymentPolicies', []), 'paymentPolicyId'))
            ?? Arr::get($ebayUser->createPaymentPolicy(), 'paymentPolicyId')
            ?? Arr::get($ebayUser->getPaymentPolicies(), 'paymentPolicies.0.paymentPolicyId');

        $returnPolicyId = $this->storedPolicyStillOnEbay($ebayUser->return_policy_id, fn () => Arr::pluck(Arr::get($ebayUser->getReturnPolicies(), 'returnPolicies', []), 'returnPolicyId'))
            ?? Arr::get($ebayUser->createReturnPolicy(), 'returnPolicyId')
            ?? Arr::get($ebayUser->getReturnPolicies(), 'returnPolicies.0.returnPolicyId');

        return UpdateEbayUser::run($ebayUser, [
            'fulfillment_policy_id' => $fulfilmentPolicyId,
            'payment_policy_id' => $paymentPolicyId,
            'return_policy_id' => $returnPolicyId,
            'location_key' => $this->provisionLocationKey($ebayUser, $this->warehouseLocationData($shop)),
        ]);
    }

    /**
     * A policy the seller customised through the channel page lives on its id, so re-provisioning must not
     * replace it. The id is only kept when eBay still lists it, otherwise the policy is created as before.
     *
     * @param  callable(): array<int, string>  $policyIdsOnEbay
     */
    private function storedPolicyStillOnEbay(?string $storedPolicyId, callable $policyIdsOnEbay): ?string
    {
        if (blank($storedPolicyId)) {
            return null;
        }

        return in_array($storedPolicyId, $policyIdsOnEbay(), true) ? $storedPolicyId : null;
    }

    /**
     * A key is only written when eBay accepted the location or already has it. A refusal never wipes a key
     * that was usable before, since an outage on eBay's side is not evidence the location is gone.
     */
    private function provisionLocationKey(EbayUser $ebayUser, array $locationData): ?string
    {
        $locationKey = Arr::get($locationData, 'locationKey');
        $response    = $ebayUser->createInventoryLocation($locationData);

        if (!is_array($response) || !Arr::hasAny($response, ['error', 'errors'])) {
            return $locationKey;
        }

        if ($this->saysLocationAlreadyExists($response) || $this->hasLocationOnEbay($ebayUser, $locationKey)) {
            return $locationKey;
        }

        return $ebayUser->hasUsableLocationKey() ? $ebayUser->location_key : null;
    }

    /**
     * eBay refuses to publish with "Location information not found" when the seller's inventory location behind
     * the channel's key was deleted or disabled on eBay (PRE-42), or never existed on the account the channel is
     * connected to now (PRE-137). The key itself is kept: the location is created again under it, or enabled
     * again, so offers already pointing at it work too.
     */
    public function restoreLocation(EbayUser $ebayUser): bool
    {
        if (!$ebayUser->hasUsableLocationKey()) {
            return false;
        }

        $locationKey = $ebayUser->location_key;
        $locations   = $ebayUser->getInventoryLocations();

        if (!$this->isLocationList($locations)) {
            Log::warning('eBay inventory locations not read, location not restored', [
                'customer_sales_channel_id' => $ebayUser->customer_sales_channel_id,
                'location_key'              => $locationKey,
                'response'                  => $locations,
            ]);

            return false;
        }

        $location = collect(Arr::get($locations, 'locations', []))->firstWhere('merchantLocationKey', $locationKey);

        if ($location) {
            if (Arr::get($location, 'merchantLocationStatus') !== 'DISABLED') {
                return false;
            }

            $response = $ebayUser->enableInventoryLocation($locationKey);
        } else {
            $shop = $ebayUser->customer?->shop;

            if (!$shop || !Country::find(Arr::get($shop->settings, 'ebay.warehouse_country'))) {
                return false;
            }

            $response = $ebayUser->createInventoryLocation(['locationKey' => $locationKey] + $this->warehouseLocationData($shop));
        }

        return $this->ebayAccepted($response);
    }

    /**
     * The location is created only at connect, and a live listing keeps the location its offer points at: changing
     * that location's address does not reach the listing, and neither does a price or quantity revise (PRE-102,
     * dssk said DE for a Slovak warehouse). So the shop's current warehouse location is provisioned, every offer of
     * the channel is moved onto it with nothing else changed, and the channel keeps it for new uploads.
     *
     * @return array{location_key: ?string, moved: int, already: int, failed: array<string, string>}
     */
    public function moveToWarehouseLocation(EbayUser $ebayUser): array
    {
        $shop   = $ebayUser->customer?->shop;
        $result = ['location_key' => null, 'moved' => 0, 'already' => 0, 'drafts' => 0, 'failed' => []];

        if (!$shop || !Country::find(Arr::get($shop->settings, 'ebay.warehouse_country'))) {
            return $result;
        }

        $locationData = $this->warehouseLocationData($shop);
        $locationKey  = Arr::get($locationData, 'locationKey');

        if ($ebayUser->location_key !== $locationKey && !$this->ebayAccepted($ebayUser->createInventoryLocation($locationData)) && !$this->hasLocationOnEbay($ebayUser, $locationKey)) {
            return $result;
        }

        $result['location_key'] = $locationKey;

        $offerIds = $ebayUser->customerSalesChannel->portfolios()->whereNotNull('platform_product_id')->pluck('platform_product_id')->unique();

        foreach ($offerIds as $offerId) {
            $offer = $ebayUser->getOffer($offerId);

            if (Arr::get($offer, 'merchantLocationKey') === $locationKey) {
                $result['already']++;
                continue;
            }

            if (Arr::get($offer, 'offerId') && Arr::get($offer, 'status') !== 'PUBLISHED') {
                $result['drafts']++;
                continue;
            }

            $error = Arr::get($offer, 'offerId')
                ? EbayUser::ebayResponseError($ebayUser->updateOffer($offerId, ['merchant_location_key' => $locationKey]))
                : (EbayUser::ebayResponseError($offer) ?? 'offer not found');

            if ($error) {
                $result['failed'][$offerId] = $error;
            } else {
                $result['moved']++;
            }
        }

        UpdateEbayUser::run($ebayUser, ['location_key' => $locationKey]);

        return $result;
    }

    private function ebayAccepted(mixed $response): bool
    {
        return blank($response) || (is_array($response) && !array_is_list($response) && !Arr::hasAny($response, ['error', 'errors']));
    }

    private function warehouseLocationData(Shop $shop): array
    {
        $country = Country::find(Arr::get($shop->settings, 'ebay.warehouse_country'));

        return [
            'locationKey' => $shop->slug . '-warehouse-' . $country->code,
            'city'        => Arr::get($shop->settings, 'ebay.warehouse_city'),
            'state'       => Arr::get($shop->settings, 'ebay.warehouse_state'),
            'country'     => $country->code
        ];
    }

    private function saysLocationAlreadyExists(array $response): bool
    {
        return collect(Arr::get($response, 'errors', []))
            ->contains(fn ($error) => str_contains(strtolower((string) Arr::get($error, 'message')), 'already exist'));
    }

    private function hasLocationOnEbay(EbayUser $ebayUser, string $locationKey): bool
    {
        $locations = $ebayUser->getInventoryLocations();

        if (!$this->isLocationList($locations)) {
            return false;
        }

        return collect(Arr::get($locations, 'locations', []))
            ->pluck('merchantLocationKey')
            ->contains($locationKey);
    }

    /**
     * eBay lists the locations as {"total": n, "locations": [...]}, but an account with none at all answers
     * {"locations": []} with no total (PRE-231: a channel moved to another eBay account never got its location
     * created, because the empty list was taken for an answer that could not be read). Either key is the list;
     * anything else is a refusal or an outage, and nothing is created on it.
     */
    private function isLocationList(mixed $locations): bool
    {
        return is_array($locations)
            && !Arr::hasAny($locations, ['error', 'errors'])
            && Arr::hasAny($locations, ['total', 'locations']);
    }

    public function asCommand(Command $command): void
    {
        $customerSalesChannel = CustomerSalesChannel::where('slug', $command->argument('customerSalesChannel'))->first();

        $this->handle($customerSalesChannel->user);
    }
}
