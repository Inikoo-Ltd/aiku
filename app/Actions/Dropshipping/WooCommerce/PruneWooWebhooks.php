<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 17 Dec 2026 16:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\WooCommerce;

use App\Enums\Dropshipping\CustomerSalesChannelStatusEnum;
use App\Enums\Ordering\Platform\PlatformTypeEnum;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Dropshipping\WooCommerceUser;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Leaves one webhook of each kind in the store, or none once the channel is closed. Only webhooks
 * that deliver to this channel are touched, never the merchant's own or another channel's.
 */
class PruneWooWebhooks
{
    use AsAction;

    public string $jobQueue = 'dropshipping-long';

    public bool $jobDeleteWhenMissingModels = true;

    /**
     * @return array{order_created: int, product_deleted: int, surplus: int, deleted: int}|null Null when the store could not be read
     */
    public function handle(WooCommerceUser $wooCommerceUser, bool $countOnly = false): ?array
    {
        $wooCommerceUser->setTimeout(120);

        $inStore = $wooCommerceUser->listOwnWooCommerceWebhooks();

        if ($inStore === null) {
            return null;
        }

        $current  = $wooCommerceUser->fresh();
        $isClosed = $this->isClosed($current);
        $surplus  = [];

        foreach ($inStore as $key => $copies) {
            $ids = array_column($copies, 'id');

            if ($isClosed) {
                $surplus = [...$surplus, ...$ids];

                continue;
            }

            $activeIds = array_column(Arr::where($copies, fn (array $copy) => $copy['status'] === 'active'), 'id');

            if (!$activeIds) {
                continue;
            }

            $storedId = Arr::get($current->settings, "webhooks.$key");
            $keepId   = in_array($storedId, $activeIds) ? $storedId : $activeIds[0];
            $surplus  = [...$surplus, ...array_diff($ids, [$keepId])];
        }

        $result = [...array_map('count', $inStore), 'surplus' => count($surplus), 'deleted' => 0];

        if ($countOnly || !$surplus) {
            return $result;
        }

        $result['deleted'] = $this->delete($wooCommerceUser, $surplus, $isClosed);

        Log::info('WooCommerce webhooks pruned', ['woo_commerce_user_id' => $wooCommerceUser->id, ...$result]);

        return $result;
    }

    /**
     * A channel reconnected while its webhooks are being removed takes over the newest one left, so
     * the oldest go first and the rest stay as soon as the channel is open again.
     *
     * @param  array<int, int>  $webhookIds
     */
    private function delete(WooCommerceUser $wooCommerceUser, array $webhookIds, bool $wasClosed): int
    {
        sort($webhookIds);
        $deleted = 0;

        foreach (array_chunk($webhookIds, 100) as $batch) {
            if ($this->isClosed($wooCommerceUser->fresh()) !== $wasClosed) {
                break;
            }

            $deletedInBatch = $wooCommerceUser->deleteWooCommerceWebhooks($batch);

            if (!$deletedInBatch) {
                break;
            }

            $deleted += $deletedInBatch;
        }

        return $deleted;
    }

    private function isClosed(?WooCommerceUser $wooCommerceUser): bool
    {
        return !$wooCommerceUser || $wooCommerceUser->trashed();
    }

    public function getCommandSignature(): string
    {
        return 'woo:prune-webhooks {customerSalesChannel? : Slug, every connected channel when left out} {--delete : Delete the surplus, for one channel only}';
    }

    public function getCommandDescription(): string
    {
        return 'Count the copies of our webhooks in WooCommerce stores, or delete the surplus of one store';
    }

    public function asCommand(Command $command): int
    {
        $slug   = $command->argument('customerSalesChannel');
        $delete = (bool) $command->option('delete');

        if ($delete && !$slug) {
            $command->error('Name the channel to delete from');

            return 1;
        }

        $channels = CustomerSalesChannel::whereRelation('platform', 'type', PlatformTypeEnum::WOOCOMMERCE)
            ->where('status', CustomerSalesChannelStatusEnum::OPEN)
            ->when($slug, fn ($query) => $query->where('slug', $slug), fn ($query) => $query->where('can_connect_to_platform', true))
            ->get()
            ->filter(fn (CustomerSalesChannel $channel) => $channel->user instanceof WooCommerceUser);

        $rows = [];
        foreach ($channels as $channel) {
            $result = $this->handle($channel->user, countOnly: !$delete);
            $rows[] = [$channel->slug, ...($result ? array_values($result) : ['store not readable', '-', '-', '-'])];
        }

        $command->table(['Channel', 'Order created', 'Product deleted', 'Surplus', 'Deleted'], $rows);

        return $rows ? 0 : 1;
    }
}
