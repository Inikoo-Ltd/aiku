<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 11 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Accounting;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Which payee a supplier VAT or tax number belongs to, so every document it sends gets the same vendor.
 */
class BankPayeeTaxId extends Model
{
    protected $guarded = [];

    public function bankPayee(): BelongsTo
    {
        return $this->belongsTo(BankPayee::class);
    }

    /**
     * A VAT or tax number as country code, colon, then the number in upper case letters and digits: ESA61441523,
     * es-a61441523 and A61441523 read by a Spanish organisation are ES:A61441523, while DE123456789 and PT123456789
     * stay apart. A number without a country prefix takes the organisation's country.
     */
    public static function normalise(?string $taxId, ?string $defaultCountry): ?string
    {
        $key = preg_replace('/[^A-Z0-9]/', '', mb_strtoupper((string) $taxId));
        if (preg_match('/^([A-Z]{2})([A-Z]?\d.*)$/', $key, $parts)) {
            [, $country, $number] = $parts;
        } else {
            $country = mb_strtoupper((string) $defaultCountry);
            $number  = $key;
        }

        return strlen($number) < 5 || $country === '' ? null : "$country:$number";
    }
}
