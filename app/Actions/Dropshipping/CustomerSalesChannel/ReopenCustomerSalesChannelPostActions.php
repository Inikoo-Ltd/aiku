<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Tue, 15 Dec 2026 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\CustomerSalesChannel;

use App\Actions\Dropshipping\CustomerSalesChannel\Hydrators\CustomerSalesChannelsHydratePortfolios;
use App\Actions\Dropshipping\Portfolio\UpdatePortfolio;
use App\Actions\OrgAction;
use App\Enums\Dropshipping\CustomerSalesChannelStatusEnum;
use App\Models\Dropshipping\CustomerSalesChannel;
use DateTimeInterface;
use Illuminate\Support\Facades\Cache;

class ReopenCustomerSalesChannelPostActions extends OrgAction
{
    public string $jobQueue = 'urgent';

    public function handle(CustomerSalesChannel $customerSalesChannel, ?DateTimeInterface $closedAt = null): void
    {
        Cache::lock(CloseCustomerSalesChannelPostActions::statusLockKey($customerSalesChannel), 1800)->block(300, function () use ($customerSalesChannel, $closedAt) {
            if (CustomerSalesChannel::whereKey($customerSalesChannel->id)->useWritePdo()->value('status') !== CustomerSalesChannelStatusEnum::OPEN) {
                return;
            }

            $customerSalesChannel->portfolios()
                ->where('status', false)
                ->when($closedAt, fn ($query) => $query->where('updated_at', '>=', $closedAt))
                ->with(['group', 'organisation', 'shop'])
                ->lazyById(500)
                ->each(fn ($portfolio) => UpdatePortfolio::run($portfolio, ['status' => true]));
        });

        CustomerSalesChannelsHydratePortfolios::run($customerSalesChannel);
    }
}
