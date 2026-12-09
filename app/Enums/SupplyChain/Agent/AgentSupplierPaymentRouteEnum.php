<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 09 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Enums\SupplyChain\Agent;

use App\Enums\EnumHelperTrait;

/**
 * Who pays an agent's supplier. Recorded only for now (HELP-5175): payments still work as via the agent.
 */
enum AgentSupplierPaymentRouteEnum: string
{
    use EnumHelperTrait;

    case VIA_AGENT = 'via_agent';
    case DIRECT = 'direct';
    case VIA_SHIPPING_COMPANY = 'via_shipping_company';

    public static function labels(): array
    {
        return [
            'via_agent'            => __('Via the agent'),
            'direct'               => __('Direct, by the buying company'),
            'via_shipping_company' => __('Via the shipping company'),
        ];
    }

    public function label(): string
    {
        return self::labels()[$this->value];
    }

    public static function selectOptions(): array
    {
        return collect(self::labels())->map(fn (string $label, string $value) => ['label' => $label, 'value' => $value])->values()->all();
    }
}
