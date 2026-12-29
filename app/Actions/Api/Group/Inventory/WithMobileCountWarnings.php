<?php

/*
 * Author Louis Perez
 * Created on 29-12-2026-18h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Api\Group\Inventory;

use App\Actions\Inventory\LocationOrgStock\AuditLocationOrgStock;
use App\Models\Inventory\LocationOrgStock;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

trait WithMobileCountWarnings
{
    /**
     * Only an app that sends confirm_count_warning can show the warning, so the counts of the
     * versions before it are still saved and reported afterwards by NotifyImplausibleStockCount.
     *
     * @param array<int, array<string, mixed>> $counts
     * @param Collection<int, LocationOrgStock> $links
     *
     * @throws ValidationException
     */
    protected function ensureCountWarningsConfirmed(array $counts, Collection $links, ?bool $isConfirmed): void
    {
        if ($isConfirmed !== false) {
            return;
        }

        $warnings = [];
        foreach ($counts as $count) {
            $link    = $links->get((int) $count['location_org_stock_id']);
            $warning = $link ? AuditLocationOrgStock::make()->countWarningFor($link, (float) $count['quantity']) : null;
            if ($warning) {
                $warnings[] = $this->countWarningText($link, $warning);
            }
        }

        if ($warnings) {
            throw ValidationException::withMessages([
                'count_warning' => [
                    __('This count looks implausible for this SKO. A wrong count changes the stock value in the accounts.'),
                    ...$warnings,
                ],
            ]);
        }
    }

    /**
     * @param array{current_stock: float, new_count: float, value_change: float, currency: string, largest_purchase: float, monthly_usage: float} $warning
     */
    private function countWarningText(LocationOrgStock $link, array $warning): string
    {
        return implode("\n", [
            $link->location?->code.' · '.$link->orgStock?->code,
            __('Current stock').': '.trimDecimalZeros($warning['current_stock']),
            __('New count').': '.trimDecimalZeros($warning['new_count']),
            __('Change in value').': '.$warning['currency'].' '.number_format($warning['value_change'], 2),
            __('Largest purchase ever').': '.trimDecimalZeros($warning['largest_purchase']),
            __('Typical monthly usage').': '.trimDecimalZeros($warning['monthly_usage']),
        ]);
    }
}
