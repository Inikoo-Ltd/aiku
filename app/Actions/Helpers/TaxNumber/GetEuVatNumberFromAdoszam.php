<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 21 Dec 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Helpers\TaxNumber;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use SoapFault;

/**
 * PRE-223. Looks up in VIES the EU VAT number of the Hungarian adószám a customer typed in a tax number field, so the
 * field can ask whether to use it instead. Open to visitors registering, so limited per visitor and overall to spare
 * VIES, which also checks every saved number.
 */
class GetEuVatNumberFromAdoszam
{
    use AsAction;

    /**
     * @return array{vat_number: string|null, name: string|null}
     */
    public function handle(string $adoszam): array
    {
        $found = ValidateEuropeanTaxNumber::make()->euVatNumberFromAdoszam($adoszam);

        return ['vat_number' => $found['vat_number'] ?? null, 'name' => $found['name'] ?? null];
    }

    public function rules(): array
    {
        return ['adoszam' => ['required', 'string', 'max:20']];
    }

    /**
     * @return array{vat_number: string|null, name: string|null}
     */
    public function asController(ActionRequest $request): array
    {
        $adoszam  = $request->validated('adoszam');
        $cacheKey = ValidateEuropeanTaxNumber::adoszamLookupCacheKey($adoszam);
        $isCached = $cacheKey !== null && Cache::has($cacheKey);
        if (!$isCached && (!RateLimiter::attempt('adoszam-lookup:'.$request->ip(), 10, fn () => true) || !RateLimiter::attempt('adoszam-lookup', 120, fn () => true))) {
            abort(429);
        }

        try {
            return $this->handle($adoszam);
        } catch (SoapFault) {
            abort(503);
        }
    }
}
