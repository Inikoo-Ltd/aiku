<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 19 Jul 2025 09:01:58 British Summer Time, Trnava, Slovakia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\WooCommerce;

use App\Actions\Dropshipping\CustomerSalesChannel\UpdateCustomerSalesChannel;
use App\Actions\Dropshipping\WooCommerce\Product\DispatchWooUploadQueue;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\Dropshipping\CustomerSalesChannelStateEnum;
use App\Enums\Dropshipping\WooCommerceConnectionFailureEnum;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Dropshipping\WooCommerceUser;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\Concerns\AsAction;

class CheckWooChannel
{
    use AsAction;
    use WithActionUpdate;

    public function handle(WooCommerceUser $wooCommerceUser): CustomerSalesChannel
    {
        $platformStatus = $canConnectToPlatform = $existInPlatform = false;

        $uploadsWerePaused = DispatchWooUploadQueue::isPaused($wooCommerceUser);
        $probe             = $wooCommerceUser->probeConnection();

        if ($probe['success']) {
            $platformStatus       = true;
            $canConnectToPlatform = true;
            $existInPlatform      = true;

            $this->refreshWebhooks($wooCommerceUser);
            $this->refreshWeightUnit($wooCommerceUser);

            if (blank(Arr::get($wooCommerceUser->settings, 'currency')) && $currency = $wooCommerceUser->getStoreCurrencySetting()) {
                $this->update($wooCommerceUser, [
                    'settings' => array_merge($wooCommerceUser->settings, [
                        'currency' => $currency
                    ])
                ]);
            }

            if (blank(Arr::get($wooCommerceUser->settings, 'dimension_option')) && $dimensionOption = $wooCommerceUser->getProductDimensionSettings()) {
                $this->update($wooCommerceUser, [
                    'settings' => array_merge($wooCommerceUser->settings, [
                        'dimension_option' => $dimensionOption
                    ])
                ]);
            }
        }

        $data = array_merge([
            'platform_status'         => $platformStatus,
            'can_connect_to_platform' => $canConnectToPlatform,
            'exist_in_platform'       => $existInPlatform,
        ], self::connectionFailureData($probe['failure']));

        if (blank($wooCommerceUser->customerSalesChannel->name)) {
            $data['name'] = $wooCommerceUser->name;
        }

        if ($platformStatus) {
            $data['state']                 = CustomerSalesChannelStateEnum::AUTHENTICATED;
            $data['ban_stock_update_util'] = null;
            $data['ping_error_count']      = 0;
        } else {
            $data['state'] = CustomerSalesChannelStateEnum::NOT_READY;
        }

        $customerSalesChannel = UpdateCustomerSalesChannel::run($wooCommerceUser->customerSalesChannel, $data);

        if ($canConnectToPlatform && $uploadsWerePaused) {
            DispatchWooUploadQueue::resume($wooCommerceUser);
        }

        return $customerSalesChannel;
    }

    /**
     * A create can time out after the store saved the webhook, so what the store already has is read
     * before creating: adding one whenever we hold no id left stores with thousands of copies.
     */
    private function refreshWebhooks(WooCommerceUser $wooCommerceUser): void
    {
        $inStore = $wooCommerceUser->listOwnWooCommerceWebhooks('active', stopOnceAllFound: true);

        if ($inStore === null) {
            return;
        }

        $stored   = Arr::get($wooCommerceUser->settings, 'webhooks') ?? [];
        $webhooks = [];
        foreach ($inStore as $key => $copies) {
            $webhooks[$key] = $stored[$key] ?? $copies[0]['id'] ?? $wooCommerceUser->registerWooCommerceWebhook($key);
        }
        $webhooks = array_filter($webhooks);

        if ($webhooks !== $stored) {
            $this->update($wooCommerceUser, [
                'settings' => array_merge($wooCommerceUser->settings ?? [], [
                    'webhooks' => $webhooks
                ])
            ]);
        }
    }

    /**
     * Read again on every check, so a store that changes its unit, or was read wrongly once, gets its
     * next weights in the right unit. A failed read keeps the unit already stored.
     */
    public function refreshWeightUnit(WooCommerceUser $wooCommerceUser): void
    {
        $weightUnit = $wooCommerceUser->getProductWeightSettings();

        if ($weightUnit && $weightUnit !== Arr::get($wooCommerceUser->settings, 'weight_option')) {
            $this->update($wooCommerceUser, [
                'settings' => array_merge($wooCommerceUser->settings ?? [], [
                    'weight_option' => $weightUnit
                ])
            ]);
        }
    }

    /**
     * The reason also feeds the not-connected banner the customer sees on the channel.
     *
     * @return array{is_blocked: bool, connection_failure: WooCommerceConnectionFailureEnum|null, settings: array<string, mixed>}
     */
    public static function connectionFailureData(?WooCommerceConnectionFailureEnum $failure): array
    {
        return [
            'is_blocked'         => (bool) $failure?->isBlocked(),
            'connection_failure' => $failure,
            'settings'           => ['woocommerce' => ['not_ready_reason' => $failure?->customerMessage()]],
        ];
    }


    public function getCommandSignature(): string
    {
        return 'woo:check {customerSalesChannel}';
    }

    public function asCommand(Command $command): void
    {
        $customerSalesChannel = CustomerSalesChannel::where('slug', $command->argument('customerSalesChannel'))->firstOrFail();
        $updatedChannel       = $this->handle($customerSalesChannel->user);

        $statusData = [
            ['Customer Sales Channel', $updatedChannel->slug],
            ['Platform Status', $updatedChannel->platform_status ? 'Yes' : 'No'],
            ['Can Connect to Platform', $updatedChannel->can_connect_to_platform ? 'Yes' : 'No'],
            ['Exist in Platform', $updatedChannel->exist_in_platform ? 'Yes' : 'No'],
            ['Ban', $updatedChannel->ban_stock_update_util ?? '-']
        ];


        $command->info("\nCustomer Sales Channel Status:");
        $command->table(['Field', 'Value'], $statusData);

        $command->info("\nShop data updated successfully.");
    }
}
