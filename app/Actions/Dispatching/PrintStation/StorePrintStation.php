<?php

/*
 * Author Louis Perez
 * Created on 31-12-2026-13h-10m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Dispatching\PrintStation;

use App\Models\Dispatching\PrintStation;
use App\Models\Inventory\Warehouse;
use App\Models\SysAdmin\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class StorePrintStation
{
    use AsAction;

    /**
     * A computer that belongs to a warehouse, or to one person who works in an office. Nothing prints through it until
     * one of its printers is switched over.
     *
     * @return array{0: PrintStation, 1: string} the station and its pairing code, which is shown once
     */
    public function handle(Warehouse|User $owner, string $name): array
    {
        $station = new PrintStation(['group_id' => $owner->group_id, 'name' => $name]);

        if ($owner instanceof Warehouse) {
            $station->fill(['organisation_id' => $owner->organisation_id, 'warehouse_id' => $owner->id]);
        } else {
            $station->fill([
                'organisation_id' => $owner->employed_in_organisation_id ?? $owner->authorisedOrganisations()->orderBy('organisations.id')->value('organisations.id'),
                'user_id'         => $owner->id,
            ]);
        }

        return [$station, IssuePrintStationPairingCode::make()->issueFor($station)];
    }

    public function authorize(ActionRequest $request): bool
    {
        $warehouse = $request->route('warehouse');

        return !$warehouse instanceof Warehouse || $request->user()->authTo([
            "supervisor-locations.$warehouse->id",
            "locations.$warehouse->id.edit",
        ]);
    }

    public function prepareForValidation(ActionRequest $request): void
    {
        $request->merge(['name' => trim((string) $request->input('name'))]);
    }

    public function rules(ActionRequest $request): array
    {
        $warehouse = $request->route('warehouse');
        $isTaken   = $warehouse instanceof Warehouse
            ? Rule::unique('print_stations', 'name')->where('warehouse_id', $warehouse->id)
            : Rule::unique('print_stations', 'name')->where('user_id', $request->user()->id);

        return ['name' => ['required', 'string', 'max:64', $isTaken]];
    }

    public function getValidationMessages(): array
    {
        return [
            'name.required' => __('Give it a name first'),
            'name.unique'   => __('There is already a computer with this name'),
        ];
    }

    public function asController(ActionRequest $request, ?Warehouse $warehouse = null): JsonResponse
    {
        [$station, $code] = $this->handle($warehouse ?? $request->user(), $request->validated('name'));

        return response()->json(['id' => $station->id, 'name' => $station->name, 'code' => $code], 201);
    }
}
