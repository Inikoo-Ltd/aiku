<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Thu, 05 Mar 2026 16:53:20 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\Allegro\User;

use App\Actions\Dropshipping\CustomerSalesChannel\UpdateCustomerSalesChannel;
use App\Enums\Dropshipping\CustomerSalesChannelStateEnum;
use App\Models\Dropshipping\AllegroUser;
use App\Models\Dropshipping\CustomerSalesChannel;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\Concerns\AsAction;
use Sentry;

class CheckAllegroChannel
{
    use AsAction;

    /**
     * Only Allegro's own answer changes the channel: an account it lets us read is connected, a
     * 401 or 403 is not, and a call that failed for any other reason leaves the channel as it was.
     */
    public function handle(AllegroUser $allegroUser): void
    {
        $platformStatus = $canConnectToPlatform = $existInPlatform = false;

        $customerSalesChannel = $allegroUser->customerSalesChannel;

        if (!$customerSalesChannel) {
            return;
        }

        try {
            $response = $allegroUser->restApi()->get('/me');
        } catch (\Exception $e) {
            Sentry::captureException($e);

            return;
        }

        if ($response->successful() && Arr::get($response->json(), 'id')) {
            $platformStatus = $canConnectToPlatform = $existInPlatform = true;
        } elseif (!in_array($response->status(), [401, 403])) {
            return;
        }

        $data = [
            'platform_status'         => $platformStatus,
            'can_connect_to_platform' => $canConnectToPlatform,
            'exist_in_platform'       => $existInPlatform
        ];

        if ($platformStatus) {
            $data['state']                 = CustomerSalesChannelStateEnum::AUTHENTICATED;
            $data['ban_stock_update_util'] = null;
        } else {
            $data['state'] = CustomerSalesChannelStateEnum::NOT_READY;
        }

        UpdateCustomerSalesChannel::run($customerSalesChannel, $data);
    }

    public string $commandSignature = 'allegro:check {customerSalesChannel}';

    public function asCommand(Command $command): void
    {
        $customerSalesChannel = CustomerSalesChannel::where('slug', $command->argument('customerSalesChannel'))->firstOrFail();

        $this->handle($customerSalesChannel->user);
    }
}
