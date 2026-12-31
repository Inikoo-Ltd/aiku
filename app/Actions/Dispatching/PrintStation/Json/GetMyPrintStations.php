<?php

/*
 * Author Louis Perez
 * Created on 31-12-2026-13h-10m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Dispatching\PrintStation\Json;

use App\Actions\Dispatching\PrintStation\GetPrintStationsOverview;
use Illuminate\Http\JsonResponse;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class GetMyPrintStations
{
    use AsAction;

    public function asController(ActionRequest $request): JsonResponse
    {
        return response()->json(['stations' => GetPrintStationsOverview::run($request->user())['stations']]);
    }
}
