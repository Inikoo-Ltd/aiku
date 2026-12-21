<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 05 Nov 2025 12:46:09 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\CustomerSalesChannel;

use App\Actions\Dropshipping\Portfolio\UpdatePortfolio;
use App\Actions\OrgAction;
use App\Enums\Dropshipping\CustomerSalesChannelStatusEnum;
use App\Models\Dropshipping\CustomerSalesChannel;
use Illuminate\Support\Facades\Cache;

class CloseCustomerSalesChannelPostActions extends OrgAction
{
    public string $jobQueue = 'urgent';

    public static function statusLockKey(CustomerSalesChannel $customerSalesChannel): string
    {
        return 'customer-sales-channel-status:'.$customerSalesChannel->id;
    }

    public static function isClosed(CustomerSalesChannel $customerSalesChannel): bool
    {
        return CustomerSalesChannel::whereKey($customerSalesChannel->id)->useWritePdo()->value('status') === CustomerSalesChannelStatusEnum::CLOSED;
    }

    public function handle(CustomerSalesChannel $customerSalesChannel): void
    {
        Cache::lock(self::statusLockKey($customerSalesChannel), 1800)->block(300, function () use ($customerSalesChannel) {
            $customerSalesChannel->portfolios()
                ->where('status', true)
                ->with(['group', 'organisation', 'shop'])
                ->lazyById(500)
                ->each(function ($portfolio) use ($customerSalesChannel) {
                    if (!self::isClosed($customerSalesChannel)) {
                        return false;
                    }

                    UpdatePortfolio::run($portfolio, ['status' => false]);

                    return true;
                });
        });
    }
}
