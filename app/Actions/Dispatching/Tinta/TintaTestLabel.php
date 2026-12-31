<?php

/*
 * Author Louis Perez
 * Created on 31-12-2026-15h-40m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Dispatching\Tinta;

use App\Http\Middleware\AuthenticateTinta;
use App\Models\Dispatching\TintaPrinter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * A test label asked for on the computer itself. It always goes through the station, because that is what is tested.
 */
class TintaTestLabel
{
    use AsAction;

    public function asController(TintaPrinter $tintaPrinter, Request $request): JsonResponse
    {
        $station = $request->attributes->get(AuthenticateTinta::REQUEST_ATTRIBUTE);
        abort_unless($tintaPrinter->print_station_id === $station->id, 404);

        PrintTestLabel::make()->sendThroughStation(
            $tintaPrinter,
            $station->user?->timezone_name ?? $station->organisation?->timezone?->name ?? config('app.timezone')
        );

        return response()->json(['sent' => true]);
    }
}
