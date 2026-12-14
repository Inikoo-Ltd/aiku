<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 19 Jul 2025 09:01:58 British Summer Time, Trnava, Slovakia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\Tiktok\User;

use App\Actions\RetinaAction;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\Dropshipping\CustomerSalesChannelStateEnum;
use App\Models\CRM\Customer;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Dropshipping\TiktokUser;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class AuthCheckCreateTiktokChannel extends RetinaAction
{
    use asAction;
    use WithActionUpdate;

    public function handle(Customer $customer): CustomerSalesChannel
    {
        $tiktokUser = $this->connectingTiktokUser($customer);

        if (!$tiktokUser) {
            if ($this->everyShopIsConnected($customer)) {
                throw ValidationException::withMessages(['message' => __('No new TikTok shop to connect: the shops of your TikTok account are already channels here. If you just added a shop in TikTok, press Auth Store again and finish all the steps in TikTok before pressing Next.')]);
            }

            throw ValidationException::withMessages(['message' => __('No authenticated TikTok channel found.')]);
        }

        $customerSalesChannel = CheckTiktokChannel::run($tiktokUser);

        if (!$customerSalesChannel->can_connect_to_platform) {
            throw ValidationException::withMessages(['message' => __('Your TikTok channel is not authorized yet. Please contact support.')]);
        }

        return $customerSalesChannel;
    }

    /**
     * The row the last authorisation continued with, or the newest one still waiting for its shop.
     * A ready channel is never handed to the shop picker: picking there would move its shop.
     */
    private function connectingTiktokUser(Customer $customer): ?TiktokUser
    {
        $waitingForShop = fn () => TiktokUser::where('customer_id', $customer->id)
            ->whereHas('customerSalesChannel', fn ($query) => $query->whereNot('state', CustomerSalesChannelStateEnum::READY));

        return $waitingForShop()->find(Cache::get(AuthenticateTiktokAccount::connectingCacheKey($customer)))
            ?? $waitingForShop()->orderByDesc('updated_at')->first();
    }

    private function everyShopIsConnected(Customer $customer): bool
    {
        return TiktokUser::where('customer_id', $customer->id)->whereNotNull('tiktok_shop_id')->exists();
    }

    public function asController(ActionRequest $request): CustomerSalesChannel
    {
        $this->initialisation($request);

        return $this->handle($this->customer);
    }
}
