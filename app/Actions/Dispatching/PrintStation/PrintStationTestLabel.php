<?php

/*
 * Author Louis Perez
 * Created on 31-12-2026-15h-40m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Dispatching\PrintStation;

use App\Http\Middleware\AuthenticatePrintStation;
use App\Models\Dispatching\PrintStationPrinter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * A test label asked for on the computer itself. It always goes through the station, because that is what is tested.
 */
class PrintStationTestLabel
{
    use AsAction;

    public function asController(PrintStationPrinter $printStationPrinter, Request $request): JsonResponse
    {
        $station = $request->attributes->get(AuthenticatePrintStation::REQUEST_ATTRIBUTE);
        abort_unless($printStationPrinter->print_station_id === $station->id, 404);

        PrintTestLabel::make()->sendThroughStation(
            $printStationPrinter,
            $station->user?->timezone_name ?? $station->organisation?->timezone?->name ?? config('app.timezone')
        );

        return response()->json(['sent' => true]);
    }
}
