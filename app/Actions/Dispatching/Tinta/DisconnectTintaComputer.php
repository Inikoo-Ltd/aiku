<?php

/*
 * Author Louis Perez
 * Created on 31-12-2026-15h-40m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Dispatching\Tinta;

use App\Http\Middleware\AuthenticateTinta;
use App\Models\Dispatching\TintaComputer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Lorisleiva\Actions\Concerns\AsAction;

class DisconnectTintaComputer
{
    use AsAction;

    /**
     * The computer gives its token back. The station and the setup of its printers stay, so a new code brings it back
     * as it was; until then its printers print through PrintNode.
     */
    public function handle(TintaComputer $station): void
    {
        $station->update(['token_hash' => null, 'paired_at' => null, 'last_seen_at' => null]);
    }

    public function asController(Request $request): JsonResponse
    {
        $this->handle($request->attributes->get(AuthenticateTinta::REQUEST_ATTRIBUTE));

        return response()->json(['disconnected' => true]);
    }
}
