<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\ManufactureDayPlan;

use App\Actions\OrgAction;
use App\Models\Production\ManufactureDayPlan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

/**
 * Marks artisans off for the day of a draft and proposes it again without them.
 */
class UpdateManufactureDayPlan extends OrgAction
{
    use WithDayPlanAuthorisation;

    /**
     * @param  array{off_employee_ids: array<int, int>}  $modelData
     */
    public function handle(ManufactureDayPlan $plan, array $modelData): ManufactureDayPlan
    {
        return DB::transaction(function () use ($plan, $modelData) {
            $plan = ManufactureDayPlan::lockForUpdate()->findOrFail($plan->id);
            if ($plan->isApproved()) {
                throw ValidationException::withMessages(['off_employee_ids' => __('This plan is already approved: move its steps instead')]);
            }
            $plan->update(['off_employee_ids' => array_values(array_unique(array_map('intval', $modelData['off_employee_ids'])))]);

            return ProposeManufactureDayPlan::make()->handle($plan->production, $plan->date->toDateString(), request()->user());
        });
    }

    public function rules(): array
    {
        return [
            'off_employee_ids'   => ['present', 'array'],
            'off_employee_ids.*' => ['integer', Rule::exists('employees', 'id')->where('organisation_id', $this->organisation->id)],
        ];
    }

    public function action(ManufactureDayPlan $plan, array $modelData): ManufactureDayPlan
    {
        $this->asAction = true;
        $this->initialisationFromProduction($plan->production, $modelData);

        return $this->handle($plan, $this->validatedData);
    }

    public function asController(ManufactureDayPlan $manufactureDayPlan, ActionRequest $request): ManufactureDayPlan
    {
        $this->initialisationFromProduction($manufactureDayPlan->production, $request);

        return $this->handle($manufactureDayPlan, $this->validatedData);
    }

    public function htmlResponse(): RedirectResponse
    {
        return Redirect::back();
    }
}
