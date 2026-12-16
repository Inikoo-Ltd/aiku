<?php

/*
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Json;

use App\Actions\Chat\Staff\ArchiveVerbaLeaverChats;
use Illuminate\Http\JsonResponse;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class GetVerbaLeaversWithChats
{
    use AsAction;

    public function authorize(ActionRequest $request): bool
    {
        return ArchiveVerbaLeaverChats::mayClear($request->user());
    }

    public function asController(ActionRequest $request): JsonResponse
    {
        return response()->json(['data' => ArchiveVerbaLeaverChats::leaversWithChats($request->user()->group)]);
    }
}
