<?php

/*
 * Author Raul Perusquia
 * Created on 18-12-2026
 * Copyright 2026
*/

namespace App\Actions\Goods\ProductDevelopment\Recipe;

use App\Actions\Goods\ProductDevelopment\UI\GetProductDevelopmentBuyersList;
use App\Models\Goods\ProductDevelopment;
use Illuminate\Support\Carbon;

/**
 * When every component on the buyer's list of an in-house development will be at its production (HELP-5355). A
 * component is in once the production's available stock covers what is needed (goods received but not yet put
 * away are not counted: they would be counted twice once placed). Otherwise its date is the latest expected delivery of the orders still bringing
 * it; one with nothing (or not enough) on order, or on an order with no expected delivery, has no date, and then
 * neither has the development: "date incomplete" instead of a date that may be too early.
 */
class ProductDevelopmentComponentArrival
{
    /**
     * @return array{components: int, all_in: bool, date: string|null, set_by: array{code: string, name: string|null, supplier: string|null}|null, undated: array<int, string>, is_late: bool}
     */
    public static function of(ProductDevelopment $productDevelopment): array
    {
        return self::fromRows(GetProductDevelopmentBuyersList::make()->handle($productDevelopment, null)['rows']);
    }

    /**
     * @param array<int, array<string, mixed>> $rows the buyer's list rows
     *
     * @return array{components: int, all_in: bool, date: string|null, set_by: array{code: string, name: string|null, supplier: string|null}|null, undated: array<int, string>, is_late: bool}
     */
    public static function fromRows(array $rows): array
    {
        $undated = [];
        $latest  = null;

        foreach ($rows as $row) {
            $orders  = collect($row['purchase_orders']);
            $coming  = $orders->filter(fn (array $order) => $order['on_order'] > 0 || ($order['is_draft'] && $order['ordered'] > 0));
            if ($row['available'] >= $row['required']) {
                continue;
            }

            $notOrdered = $row['required'] > $row['available'] + $row['on_order'] + $coming->where('is_draft', true)->sum('ordered');
            if ($notOrdered || $coming->isEmpty() || $coming->contains(fn (array $order) => !$order['estimated_delivery'])) {
                $undated[] = $row['code'];
                continue;
            }

            $last = $coming->sortBy('estimated_delivery')->last();
            if ($latest === null || $last['estimated_delivery'] > $latest['date']) {
                $latest = [
                    'date'   => $last['estimated_delivery'],
                    'set_by' => ['code' => $row['code'], 'name' => $row['name'], 'supplier' => $last['supplier'] ?? null],
                ];
            }
        }

        $allIn = $rows !== [] && $undated === [] && $latest === null;
        $date  = $undated === [] ? $latest['date'] ?? null : null;

        return [
            'components' => count($rows),
            'all_in'     => $allIn,
            'date'       => $date,
            'set_by'     => $date ? $latest['set_by'] : null,
            'undated'    => $undated,
            'is_late'    => $date !== null && Carbon::parse($date)->isBefore(Carbon::today()),
        ];
    }
}
