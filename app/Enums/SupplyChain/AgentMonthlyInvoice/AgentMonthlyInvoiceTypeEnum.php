<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 08 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Enums\SupplyChain\AgentMonthlyInvoice;

use App\Enums\EnumHelperTrait;

enum AgentMonthlyInvoiceTypeEnum: string
{
    use EnumHelperTrait;

    case COMMISSION = 'commission';
    case RETAINER = 'retainer';
    case COMBINED = 'combined';

    public static function labels(): array
    {
        return [
            'commission' => __('Commission'),
            'retainer'   => __('Retainer'),
            'combined'   => __('Commission & retainer'),
        ];
    }

    public function referencePrefix(): string
    {
        return match ($this) {
            self::COMMISSION => 'COM',
            self::RETAINER   => 'RET',
            self::COMBINED   => 'INV',
        };
    }
}
