<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\CrossDispatch;

use App\Actions\Helpers\CurrencyExchange\GetCurrencyExchange;
use App\Actions\Helpers\CurrencyExchange\GetHistoricCurrencyExchange;
use App\Models\Helpers\Currency;
use Illuminate\Support\Carbon;
use Lorisleiva\Actions\Concerns\AsObject;
use RuntimeException;

class GetCrossDispatchExchange
{
    use AsObject;

    /**
     * INI-484. The rate of a day between two companies' currencies, for a sale of one shipped by the other, or
     * today's when that day has none. Never a guess of 1: an amount in the wrong currency would go unnoticed in the sales history and in Intrastat.
     */
    public function handle(Currency $from, Currency $to, Carbon|string $date): float
    {
        if ($from->id === $to->id) {
            return 1.0;
        }

        $exchange = rescue(fn () => GetHistoricCurrencyExchange::run($from, $to, Carbon::parse($date)->startOfDay()), report: false)
            ?: GetCurrencyExchange::run($from, $to);

        return $exchange ?: throw new RuntimeException("No exchange rate from $from->code to $to->code on $date");
    }
}
