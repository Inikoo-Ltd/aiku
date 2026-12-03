<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 02 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Enums\Inventory\PalletMovement;

use App\Enums\EnumHelperTrait;

enum PalletMovementTypeEnum: string
{
    use EnumHelperTrait;

    case USED = 'used';
    case FREED = 'freed';
    case DISPATCHED = 'dispatched';
    case RETURNED = 'returned';
    case BROKEN = 'broken';
    case COLLECTED = 'collected';
    case COUNT = 'count';
    case REVERSAL = 'reversal';

    public function label(): string
    {
        return match ($this) {
            self::USED       => __('Used at goods in'),
            self::FREED      => __('Freed (consolidated or emptied)'),
            self::DISPATCHED => __('Dispatched with an order'),
            self::RETURNED   => __('Left with a fulfilment return'),
            self::BROKEN     => __('Broken'),
            self::COLLECTED  => __('Collected for repair'),
            self::COUNT      => __('Count'),
            self::REVERSAL   => __('Undone'),
        };
    }

    /**
     * @return array{floating: int, in_use: int, broken: int, off_property: int}
     */
    public function deltas(int $quantity, ?string $from = null): array
    {
        return match ($this) {
            self::USED       => ['floating' => -$quantity, 'in_use' => $quantity, 'broken' => 0, 'off_property' => 0],
            self::FREED      => ['floating' => $quantity, 'in_use' => -$quantity, 'broken' => 0, 'off_property' => 0],
            self::DISPATCHED => ['floating' => -$quantity, 'in_use' => 0, 'broken' => 0, 'off_property' => $quantity],
            self::RETURNED   => ['floating' => 0, 'in_use' => -$quantity, 'broken' => 0, 'off_property' => $quantity],
            self::BROKEN     => [
                'floating'     => $from === 'in_use' ? 0 : -$quantity,
                'in_use'       => $from === 'in_use' ? -$quantity : 0,
                'broken'       => $quantity,
                'off_property' => 0,
            ],
            self::COLLECTED  => ['floating' => 0, 'in_use' => 0, 'broken' => -$quantity, 'off_property' => $quantity],
            self::COUNT, self::REVERSAL => ['floating' => 0, 'in_use' => 0, 'broken' => 0, 'off_property' => 0],
        };
    }
}
