<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 09 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Enums\SupplyChain\Agent;

use App\Enums\EnumHelperTrait;

/**
 * Who pays an agent's supplier (HELP-5175). Direct takes the goods of its orders out of the agent's money requests and
 * gives the buying company the payment box on the order; via the shipping company is recorded only for now.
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
            'direct'               => __('Direct'),
            'via_shipping_company' => __('Via the shipping company'),
        ];
    }

    public function label(): string
    {
        return self::labels()[$this->value];
    }

    public static function descriptions(): array
    {
        return [
            'via_agent'            => __('The agent pays the supplier.'),
            'direct'               => __('The buying company pays the supplier itself and records it on the order.'),
            'via_shipping_company' => __('The shipping company pays the supplier. Recorded only for now.'),
        ];
    }

    public static function cardOptions(): array
    {
        return collect(self::labels())->map(fn (string $label, string $value) => ['value' => $value, 'title' => $label, 'description' => self::descriptions()[$value]])->values()->all();
    }
}
