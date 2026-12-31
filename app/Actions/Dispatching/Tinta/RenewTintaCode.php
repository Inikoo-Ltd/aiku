<?php

/*
 * Author Louis Perez
 * Created on 31-12-2026-13h-10m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Dispatching\Tinta;

use App\Models\Dispatching\TintaComputer;
use Illuminate\Http\JsonResponse;
use Lorisleiva\Actions\Concerns\AsAction;

class RenewTintaCode
{
    use AsAction;
    use WithTintaAuthorisation;

    /**
     * For a code that ran out, and for putting another computer in place of this one: the computer that was paired
     * stops printing at once.
     */
    public function handle(TintaComputer $tintaComputer): string
    {
        return IssueTintaPairingCode::make()->issueFor($tintaComputer);
    }

    public function asController(TintaComputer $tintaComputer): JsonResponse
    {
        $code = $this->handle($tintaComputer);

        return response()->json(['id' => $tintaComputer->id, 'name' => $tintaComputer->name, 'code' => $code]);
    }
}
