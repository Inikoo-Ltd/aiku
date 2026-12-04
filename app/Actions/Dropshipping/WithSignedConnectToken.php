<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 04 Dec 2026 18:50:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping;

use Illuminate\Support\Arr;

/**
 * A value that travels through a platform's own pages (the OAuth state, the code that carries a
 * newly authorised seller to our login) comes back on a route with no session, where anyone can
 * type it. Signed, it only says what we wrote, for the purpose we wrote it, until it expires.
 */
trait WithSignedConnectToken
{
    /**
     * @param  array<string, mixed>  $payload
     */
    protected function signConnectToken(string $purpose, array $payload, int $hours = 24): string
    {
        $body = $this->connectTokenBase64Url(json_encode($payload + ['expires_at' => now()->addHours($hours)->timestamp]));

        return $body.'.'.$this->connectTokenSignature($purpose, $body);
    }

    /**
     * @return array<string, mixed>|null null when the token is missing, not ours, altered, for another purpose or expired
     */
    protected function readConnectToken(string $purpose, mixed $token): ?array
    {
        if (!is_string($token) || !str_contains($token, '.')) {
            return null;
        }

        [$body, $signature] = explode('.', $token, 2);

        if (!hash_equals($this->connectTokenSignature($purpose, $body), $signature)) {
            return null;
        }

        $payload = json_decode((string) base64_decode(strtr($body, '-_', '+/')), true);

        return is_array($payload) && Arr::get($payload, 'expires_at', 0) > now()->timestamp ? $payload : null;
    }

    private function connectTokenSignature(string $purpose, string $body): string
    {
        return $this->connectTokenBase64Url(hash_hmac('sha256', $purpose.'|'.$body, (string) config('app.key'), true));
    }

    private function connectTokenBase64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
