<?php

/*
 * Author Louis Perez
 * Created on 31-12-2026-13h-10m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Dispatching\Tinta;

use App\Models\Dispatching\TintaComputer;
use App\Models\Dispatching\TintaPrinter;
use App\Models\SysAdmin\User;
use Lorisleiva\Actions\ActionRequest;

trait WithTintaAuthorisation
{
    public function authorize(ActionRequest $request): bool
    {
        $printer = $request->route('tintaPrinter');
        $station = $printer instanceof TintaPrinter ? $printer->station : $request->route('tintaComputer');
        $user    = $request->user();

        return $station instanceof TintaComputer && $user instanceof User && $station->isManagedBy($user);
    }
}
