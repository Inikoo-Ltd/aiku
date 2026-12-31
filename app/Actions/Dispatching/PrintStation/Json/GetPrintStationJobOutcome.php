<?php

/*
 * Author Louis Perez
 * Created on 31-12-2026-13h-10m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Dispatching\PrintStation\Json;

use App\Models\Dispatching\PrintStationJob;
use Illuminate\Http\JsonResponse;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Tells the person who pressed print what became of it, so a label that did not print is not found out at the van.
 */
class GetPrintStationJobOutcome
{
    use AsAction;

    public function authorize(ActionRequest $request): bool
    {
        return $request->route('printStationJob')->user_id === $request->user()->id;
    }

    /**
     * @return array{is_final: bool, message: string|null}
     */
    public function handle(PrintStationJob $printStationJob): array
    {
        $outcome  = $printStationJob->outcome();
        $computer = ['computer' => $printStationJob->printer->station->computerLabel()];

        return [
            'is_final' => $outcome['is_final'],
            'message'  => $printStationJob->printnode_failed
                ? ($printStationJob->claimed_at === null
                    ? __(':computer is not answering, and PrintNode could not print it either.', $computer)
                    : __(':computer could not print it, and PrintNode could not print it either.', $computer))
                : null,
        ];
    }

    public function asController(PrintStationJob $printStationJob): JsonResponse
    {
        return response()->json($this->handle($printStationJob));
    }
}
