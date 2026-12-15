<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 14 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Enums\Fulfilment\FulfilmentWorkSession;

use App\Enums\EnumHelperTrait;

enum FulfilmentWorkSessionActivityEnum: string
{
    use EnumHelperTrait;

    case PICKING_PACKING   = 'picking_packing';
    case GOODS_IN          = 'goods_in';
    case PUT_AWAY          = 'put_away';
    case LOADING_UNLOADING = 'loading_unloading';
    case OTHER             = 'other';

    public static function labels(): array
    {
        return [
            'picking_packing'   => __('Picking and packing'),
            'goods_in'          => __('Goods in'),
            'put_away'          => __('Put-away'),
            'loading_unloading' => __('Loading and unloading'),
            'other'             => __('Other manual work'),
        ];
    }
}
