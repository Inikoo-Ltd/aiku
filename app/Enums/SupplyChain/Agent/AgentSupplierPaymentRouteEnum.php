<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 09 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Enums\SupplyChain\Agent;

use App\Enums\EnumHelperTrait;

/**
 * Who pays an agent's supplier (HELP-5175). Direct and via the shipping company take the goods of its orders out of
 * the agent's money requests and give the buying company the payment box on the order: in both the buying company
 * sends the money itself, to the supplier or to the shipping company that pays it.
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

    public function paidByBuyingCompany(): bool
    {
        return in_array($this, [self::DIRECT, self::VIA_SHIPPING_COMPANY], true);
    }

    public static function descriptions(): array
    {
        return [
            'via_agent'            => __('The agent pays the supplier.'),
            'direct'               => __('The buying company pays the supplier itself and records it on the order.'),
            'via_shipping_company' => __('The buying company pays the shipping company, which pays the supplier, and records it on the order.'),
        ];
    }

    public static function cardOptions(): array
    {
        return collect(self::labels())->map(fn (string $label, string $value) => ['value' => $value, 'title' => $label, 'description' => self::descriptions()[$value]])->values()->all();
    }
}
