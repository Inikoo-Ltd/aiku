<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Mon, 10 Mar 2025 16:53:20 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\Tiktok\User;

use App\Actions\Dropshipping\CustomerSalesChannel\StoreCustomerSalesChannel;
use App\Actions\Dropshipping\WithSignedConnectToken;
use App\Actions\RetinaAction;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\Dropshipping\CustomerSalesChannelStateEnum;
use App\Models\CRM\Customer;
use App\Models\Dropshipping\TiktokUser;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Concerns\WithAttributes;

class ProcessUnregisterCustomerTiktokUser extends RetinaAction
{
    use AsAction;
    use WithAttributes;
    use WithActionUpdate;
    use WithSignedConnectToken;

    /**
     * Gives a seller who authorised from TikTok before having an account to the customer who signs
     * in or registers with the code that authorisation ended on. Only a code we signed counts, and
     * only a seller that has no customer yet: one that already belongs to a customer never moves.
     */
    public function handle(Customer $customer, array $modelData): void
    {
        $decodedData = $this->readConnectToken(AuthenticateTiktokAccount::ONBOARDING_CODE_PURPOSE, Arr::get($modelData, 'tiktok_code'));
        $tiktokUserId = Arr::get($decodedData, 'tiktok_user_id');

        if (! $tiktokUserId) {
            return;
        }

        $tiktokUser = TiktokUser::whereNull('customer_id')->find($tiktokUserId);

        if (! $tiktokUser) {
            return;
        }

        $customerSalesChannel = StoreCustomerSalesChannel::make()->action($customer, $tiktokUser->platform, [
            'platform_user_type' => class_basename($tiktokUser),
            'platform_user_id' => $tiktokUser->id,
            'reference' => $tiktokUser->name,
            'state' => CustomerSalesChannelStateEnum::AUTHENTICATED
        ]);

        $tiktokUser->updateQuietly([
            'group_id' => $customer->group_id,
            'organisation_id' => $customer->organisation_id,
            'customer_sales_channel_id' => $customerSalesChannel->id,
            'customer_id' => $customer->id
        ]);

        $tiktokUser->refresh();

        CheckTiktokChannel::run($tiktokUser);
    }

    public $commandSignature = 'tiktok:unregister_customer {customer} {tiktokUser}';

    public function asCommand(Command $command): void
    {
        $customer = $command->argument('customer');
        $customer = Customer::where('slug', $customer)->firstOrFail();

        $this->handle($customer, [
            'tiktok_code' => $this->signConnectToken(AuthenticateTiktokAccount::ONBOARDING_CODE_PURPOSE, ['tiktok_user_id' => (int) $command->argument('tiktokUser')])
        ]);
    }
}
