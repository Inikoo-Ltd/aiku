<?php

/*
 * Author Louis Perez
 * Created on 31-12-2026-13h-10m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Dispatching\PrintStation;

use App\Models\Dispatching\PrintStation;
use Illuminate\Http\JsonResponse;
use Lorisleiva\Actions\Concerns\AsAction;

class RenewPrintStationCode
{
    use AsAction;
    use WithPrintStationAuthorisation;

    /**
     * For a code that ran out, and for putting another computer in place of this one: the computer that was paired
     * stops printing at once.
     */
    public function handle(PrintStation $printStation): string
    {
        return IssuePrintStationPairingCode::make()->issueFor($printStation);
    }

    public function asController(PrintStation $printStation): JsonResponse
    {
        $code = $this->handle($printStation);

        return response()->json(['id' => $printStation->id, 'name' => $printStation->name, 'code' => $code]);
    }
}
