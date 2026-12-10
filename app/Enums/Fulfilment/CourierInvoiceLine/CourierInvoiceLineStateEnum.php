<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Enums\Fulfilment\CourierInvoiceLine;

use App\Enums\EnumHelperTrait;

enum CourierInvoiceLineStateEnum: string
{
    use EnumHelperTrait;

    case TO_CHARGE     = 'to_charge';
    case REVIEW        = 'review';
    case UNMATCHED     = 'unmatched';
    case NOT_RECHARGED = 'not_recharged';
    case CHARGED       = 'charged';
    case DISPUTED      = 'disputed';
    case SKIPPED       = 'skipped';

    public static function labels(): array
    {
        return [
            'to_charge'     => __('To charge'),
            'review'        => __('Review'),
            'unmatched'     => __('Unmatched'),
            'not_recharged' => __('Not recharged'),
            'charged'       => __('Charged'),
            'disputed'      => __('Disputed'),
            'skipped'       => __('Not charged'),
        ];
    }
}
