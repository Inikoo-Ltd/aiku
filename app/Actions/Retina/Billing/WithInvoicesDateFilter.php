<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 02 Jan 2027, Kuala Lumpur, Malaysia
 * Copyright (c) 2027, Raul A Perusquia Flores
 */

namespace App\Actions\Retina\Billing;

use Carbon\Carbon;
use Exception;

trait WithInvoicesDateFilter
{
    public function filterInvoicesByDate($query, ?string $startDate, ?string $endDate): void
    {
        try {
            $start = $startDate ? Carbon::parse($startDate) : null;
            $end   = $endDate ? Carbon::parse($endDate) : null;
        } catch (Exception) {
            return;
        }

        if ($start && $end) {
            $query->whereBetween('invoices.date', [$start->startOfDay(), $end->endOfDay()]);
        } elseif ($start) {
            $query->whereDate('invoices.date', $start->toDateString());
        }
    }
}
