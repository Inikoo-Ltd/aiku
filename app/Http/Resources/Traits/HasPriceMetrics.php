<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 06 Nov 2025 12:47:35 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Http\Resources\Traits;

trait HasPriceMetrics
{
    /**
     * Compute common pricing metrics used in resources.
     *
     *
     * A product of half a set (units 0.5) keeps its 0.5: cast to int it read as 0x on the website.
     *
     * @return array{0:mixed,1:float,2:float,3:float,4:int|float,5:float} [$margin, $rrpPerUnit, $profit, $profitPerUnit, $units, $pricePerUnit]
     */
    protected function getPriceMetrics(float|int|null $rrp, float|int $price, float|int $units): array
    {
        $margin        = 0;
        $rrpPerUnit    = 0;
        $profit        = 0;
        $units         = floor($units) == $units ? (int)$units : (float)$units;
        $profitPerUnit = 0;
        $pricePerUnit  = 0;

        $safeUnits     = $units > 0 ? $units : 1;

        if ($rrp > 0) {
            // Avoid division by zero for per-unit calculation
            $margin        = percentage(round((($rrp - $price) / $rrp) * 100, 1), 100);
            $rrpPerUnit    = round($rrp / $safeUnits, 2);
            $profit        = round($rrp - $price, 2);
            $profitPerUnit = round($profit / $safeUnits, 2);
        }

        $pricePerUnit  = round($price / $safeUnits, 2);

        return [$margin, $rrpPerUnit, $profit, $profitPerUnit, $units, $pricePerUnit];
    }
}
