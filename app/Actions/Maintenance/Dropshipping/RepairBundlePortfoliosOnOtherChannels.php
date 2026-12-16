<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Wed, 16 Dec 2026 11:30:00 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Maintenance\Dropshipping;

use App\Actions\Dropshipping\Bundle\CopyBundleToChannel;
use App\Models\Catalogue\Product;
use App\Models\Dropshipping\Bundle;
use App\Models\Dropshipping\Portfolio;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Laravel\Nightwatch\Facades\Nightwatch;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

class RepairBundlePortfoliosOnOtherChannels
{
    use AsAction;

    /**
     * PRE-203: cloning a channel gave the other channel a plain portfolio of each bundle's product, so the bundles
     * showed among My Products there and My Bundles stayed empty. Each one becomes that channel's own copy of the
     * bundle (CopyBundleToChannel), keeping the portfolio, its link to the store and its listed sku. Nothing is sent
     * to the store.
     *
     * A bundle the customer has since stopped (Unlink Bundle) is left alone: its product is discontinued and a copy
     * would start selling it again.
     *
     * @return array{copied: array<int, array{portfolio: int, channel: int, bundle: int, copy: int, listed: bool}>, stopped: array<int>, failed: array<int, string>}
     */
    public function handle(?int $customerSalesChannelId = null, bool $dryRun = false): array
    {
        $result = ['copied' => [], 'stopped' => [], 'failed' => []];

        foreach ($this->plainBundlePortfolios($customerSalesChannelId) as $portfolio) {
            /** @var Bundle $bundle */
            $bundle = $portfolio->item->bundle;

            if (!$bundle->status) {
                $result['stopped'][] = $portfolio->id;
                continue;
            }

            $row = [
                'portfolio' => $portfolio->id,
                'channel'   => $portfolio->customer_sales_channel_id,
                'bundle'    => $bundle->id,
                'copy'      => 0,
                'listed'    => (bool) ($portfolio->platform_product_id || $portfolio->platform_product_variant_id),
            ];

            if (!$dryRun) {
                try {
                    $row['copy'] = CopyBundleToChannel::run($bundle, $portfolio->customerSalesChannel)->id;
                } catch (Throwable $e) {
                    $result['failed'][$portfolio->id] = $e->getMessage();
                    continue;
                }
            }

            $result['copied'][] = $row;
        }

        return $result;
    }

    /**
     * @return Collection<int, Portfolio>
     */
    private function plainBundlePortfolios(?int $customerSalesChannelId): Collection
    {
        return Portfolio::query()
            ->select('portfolios.*')
            ->join('products', 'products.id', '=', 'portfolios.item_id')
            ->join('bundles', function ($join) {
                $join->on('bundles.bundleable_id', '=', 'products.id')
                    ->where('bundles.bundleable_type', class_basename(Product::class));
            })
            ->where('portfolios.item_type', class_basename(Product::class))
            ->where('products.is_bundle', true)
            ->where('portfolios.is_bundle', false)
            ->where('portfolios.status', true)
            ->whereColumn('bundles.customer_sales_channel_id', '!=', 'portfolios.customer_sales_channel_id')
            ->when($customerSalesChannelId, fn ($query) => $query->where('portfolios.customer_sales_channel_id', $customerSalesChannelId))
            ->orderBy('portfolios.id')
            ->with(['item.bundle', 'customerSalesChannel'])
            ->get();
    }

    public function getCommandSignature(): string
    {
        return 'repair:bundle_portfolios_on_other_channels {--channel= : only this customer sales channel id} {--dry-run}';
    }

    public function asCommand(Command $command): int
    {
        Nightwatch::dontSample();

        $dryRun = (bool) $command->option('dry-run');
        $result = $this->handle($command->option('channel') ? (int) $command->option('channel') : null, $dryRun);

        $command->table(
            ['portfolio', 'channel', 'bundle', $dryRun ? 'copy' : 'copy made', 'listed'],
            array_map(fn (array $row) => [$row['portfolio'], $row['channel'], $row['bundle'], $row['copy'] ?: '-', $row['listed'] ? 'yes' : 'no'], $result['copied'])
        );

        $command->info(($dryRun ? 'To copy: ' : 'Copied: ').count($result['copied']));
        $command->info('Left alone, bundle stopped: '.(implode(',', $result['stopped']) ?: '-'));

        foreach ($result['failed'] as $portfolioId => $message) {
            $command->error("Portfolio $portfolioId: $message");
        }

        return $result['failed'] ? 1 : 0;
    }
}
