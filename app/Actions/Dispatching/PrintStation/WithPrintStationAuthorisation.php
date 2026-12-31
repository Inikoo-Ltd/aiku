<?php

/*
 * Author Louis Perez
 * Created on 31-12-2026-13h-10m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Dispatching\PrintStation;

use App\Models\Dispatching\PrintStation;
use App\Models\Dispatching\PrintStationPrinter;
use App\Models\SysAdmin\User;
use Lorisleiva\Actions\ActionRequest;

trait WithPrintStationAuthorisation
{
    public function authorize(ActionRequest $request): bool
    {
        $printer = $request->route('printStationPrinter');
        $station = $printer instanceof PrintStationPrinter ? $printer->station : $request->route('printStation');
        $user    = $request->user();

        return $station instanceof PrintStation && $user instanceof User && $station->isManagedBy($user);
    }
}
