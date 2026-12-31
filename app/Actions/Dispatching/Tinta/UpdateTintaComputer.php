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
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class UpdateTintaComputer
{
    use AsAction;
    use WithTintaAuthorisation;

    public function handle(TintaComputer $tintaComputer, bool $isShared): TintaComputer
    {
        if ($isShared && ($tintaComputer->user_id === null || $tintaComputer->organisation_id === null)) {
            throw ValidationException::withMessages(['is_shared' => __('This computer cannot be shared, it belongs to no organisation')]);
        }

        $tintaComputer->update(['is_shared' => $isShared]);

        return $tintaComputer;
    }

    public function rules(): array
    {
        return ['is_shared' => ['required', 'boolean']];
    }

    public function asController(TintaComputer $tintaComputer, ActionRequest $request): JsonResponse
    {
        $tintaComputer = $this->handle($tintaComputer, (bool) $request->validated('is_shared'));

        return response()->json(['id' => $tintaComputer->id, 'is_shared' => $tintaComputer->is_shared]);
    }
}
