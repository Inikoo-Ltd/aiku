<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\ManufactureDayPlan;

use App\Actions\OrgAction;
use App\Actions\Traits\WithActionUpdate;
use App\Events\BroadcastManufactureFloorChanged;
use App\Models\Production\Production;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Redirect;
use Lorisleiva\Actions\ActionRequest;

/**
 * How long a day a plan fills, and whether artisans only get the steps of an approved plan. Each production has its own.
 */
class SetDayPlanSettings extends OrgAction
{
    use WithActionUpdate;
    use WithDayPlanAuthorisation;

    /**
     * @param  array{releases_by_day_plan?: bool, productive_minutes?: int}  $modelData
     */
    public function handle(Production $production, array $modelData): Production
    {
        $settings = [];
        if (array_key_exists('releases_by_day_plan', $modelData)) {
            $settings['releases_by_day_plan'] = (bool) $modelData['releases_by_day_plan'];
        }
        if (array_key_exists('productive_minutes', $modelData)) {
            $settings['day_plan_productive_minutes'] = (int) $modelData['productive_minutes'];
        }

        $production = $this->update($production, ['settings' => $settings], ['settings']);
        BroadcastManufactureFloorChanged::dispatch($production->id);

        return $production;
    }

    public function rules(): array
    {
        return [
            'releases_by_day_plan' => ['sometimes', 'boolean'],
            'productive_minutes'   => ['sometimes', 'integer', 'min:60', 'max:720'],
        ];
    }

    public function action(Production $production, array $modelData): Production
    {
        $this->asAction = true;
        $this->initialisationFromProduction($production, $modelData);

        return $this->handle($production, $this->validatedData);
    }

    public function asController(Production $production, ActionRequest $request): Production
    {
        $this->initialisationFromProduction($production, $request);

        return $this->handle($production, $this->validatedData);
    }

    public function htmlResponse(): RedirectResponse
    {
        return Redirect::back();
    }
}
