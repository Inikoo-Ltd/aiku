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
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class UpdatePrintStation
{
    use AsAction;
    use WithPrintStationAuthorisation;

    public function handle(PrintStation $printStation, bool $isShared): PrintStation
    {
        if ($isShared && ($printStation->user_id === null || $printStation->organisation_id === null)) {
            throw ValidationException::withMessages(['is_shared' => __('This computer cannot be shared, it belongs to no organisation')]);
        }

        $printStation->update(['is_shared' => $isShared]);

        return $printStation;
    }

    public function rules(): array
    {
        return ['is_shared' => ['required', 'boolean']];
    }

    public function asController(PrintStation $printStation, ActionRequest $request): JsonResponse
    {
        $printStation = $this->handle($printStation, (bool) $request->validated('is_shared'));

        return response()->json(['id' => $printStation->id, 'is_shared' => $printStation->is_shared]);
    }
}
