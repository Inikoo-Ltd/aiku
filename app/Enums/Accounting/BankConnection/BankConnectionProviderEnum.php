<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 11 Nov 2026 18:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Enums\Accounting\BankConnection;

use App\Enums\EnumHelperTrait;

enum BankConnectionProviderEnum: string
{
    use EnumHelperTrait;

    case WISE = 'wise';
    case FIO = 'fio';
    case TATRA = 'tatra';
    case PAYPAL = 'paypal';
    case OPEN_BANKING = 'open_banking';

    public function label(): string
    {
        return match ($this) {
            self::WISE         => 'Wise',
            self::FIO          => 'Fio banka',
            self::TATRA        => 'Tatra banka',
            self::PAYPAL       => 'PayPal',
            self::OPEN_BANKING => 'Open banking',
        };
    }
}
