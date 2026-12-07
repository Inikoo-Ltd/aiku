<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Enums\Billables\Service;

use App\Enums\EnumHelperTrait;

enum ServiceChargeGroupEnum: string
{
    use EnumHelperTrait;

    case FULFILMENT = 'fulfilment';
    case RECHARGE = 'recharge';
    case ONE_OFF_JOB = 'one_off_job';
    case MATERIALS = 'materials';
    case NOT_FULFILMENT = 'not_fulfilment';

    public static function labels(): array
    {
        return [
            'fulfilment'     => __('Fulfilment'),
            'recharge'       => __('Re-charges'),
            'one_off_job'    => __('One-off jobs'),
            'materials'      => __('Materials'),
            'not_fulfilment' => __('Not fulfilment'),
        ];
    }

    /**
     * @return array<int, array{label: string, value: string}>
     */
    public static function options(): array
    {
        return collect(self::labels())->map(fn ($label, $value) => ['label' => $label, 'value' => $value])->values()->all();
    }
}
