<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 13 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Enums\SupplyChain\Supplier;

use App\Enums\EnumHelperTrait;

enum SupplierArchiveReasonEnum: string
{
    use EnumHelperTrait;

    case OUT_OF_BUSINESS = 'out_of_business';
    case STOPPED_SUPPLYING = 'stopped_supplying';
    case DUPLICATE = 'duplicate';
    case OTHER = 'other';

    public static function labels(): array
    {
        return [
            'out_of_business'   => __('Out of business'),
            'stopped_supplying' => __('Stopped supplying us'),
            'duplicate'         => __('Duplicate of another supplier'),
            'other'             => __('Other'),
        ];
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public static function options(): array
    {
        return collect(self::labels())
            ->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])
            ->values()
            ->all();
    }
}
