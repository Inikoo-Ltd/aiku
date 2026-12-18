<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 17 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Enums\SupplyChain\SupplierSubmission;

use App\Enums\EnumHelperTrait;

enum SupplierCannotMakeReasonEnum: string
{
    use EnumHelperTrait;

    case TOOLING = 'tooling';
    case RAW_MATERIAL = 'raw_material';
    case LINE_STOPPED = 'line_stopped';
    case OTHER = 'other';

    public static function labels(): array
    {
        return [
            'tooling'      => __('Moulds or tooling'),
            'raw_material' => __('Raw material no longer available'),
            'line_stopped' => __('Production line stopped'),
            'other'        => __('Other'),
        ];
    }
}
