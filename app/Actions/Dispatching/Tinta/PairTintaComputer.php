<?php

/*
 * Author: Raul Perusquia
 * Created: Wed, 30 Dec 2026 13:20:00 Malaysia Time
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\Tinta;

use App\Models\Dispatching\TintaComputer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\Concerns\AsAction;

class PairTintaComputer
{
    use AsAction;

    private const int TOKEN_LENGTH = 64;

    /**
     * Trades a pairing code for the station's token. The code is given up in the same statement that
     * stores the token, so a code typed on two computers pairs only one of them.
     *
     * @return array{0: TintaComputer, 1: string}|null the station and its token, null when the code is wrong, used or expired
     */
    public function handle(string $code, ?string $computerName, ?string $platform = null): ?array
    {
        $token = Str::random(self::TOKEN_LENGTH);

        $station = TintaComputer::where('pairing_code_hash', TintaComputer::hashSecret(preg_replace('/[^A-Z0-9]/', '', strtoupper($code))))
            ->where('pairing_code_expires_at', '>', now())
            ->first();

        $paired = $station !== null && TintaComputer::whereKey($station->id)
            ->where('pairing_code_hash', $station->pairing_code_hash)
            ->update([
                'pairing_code_hash'       => null,
                'pairing_code_expires_at' => null,
                'token_hash'              => TintaComputer::hashSecret($token),
                'computer_name'           => $computerName,
                'platform'                => $platform,
                'paired_at'               => now(),
                'last_seen_at'            => now(),
            ]) === 1;

        return $paired ? [$station->refresh(), $token] : null;
    }

    public function asController(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code'          => ['required', 'string', 'max:32'],
            'computer_name' => ['nullable', 'string', 'max:255'],
            'platform'      => ['nullable', Rule::in(['windows', 'macos', 'linux'])],
        ]);

        $paired = $this->handle($validated['code'], $validated['computer_name'] ?? null, $validated['platform'] ?? null);
        abort_if($paired === null, 422, 'This pairing code is wrong, already used or expired');

        [$station, $token] = $paired;

        return response()->json([
            'token'        => $token,
            'station'      => ['id' => $station->id, 'name' => $station->name],
            'poll_seconds' => TintaComputer::POLL_SECONDS,
        ]);
    }
}
