<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Dec 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\ManufactureDayPlan;

use App\Actions\OrgAction;
use App\Actions\Production\JobOrder\UI\IndexJobOrderPlan;
use App\Models\Production\Artefact;
use App\Models\Production\ArtisanExclusion;
use App\Models\Production\ManufactureDayPlan;
use App\Models\Production\Production;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;

/**
 * Stops aiku suggesting or planning a product for an artisan. From a draft plan, their work on that product is
 * unlocked and the plan proposed again; an approved plan is never changed.
 */
class StoreArtisanExclusion extends OrgAction
{
    use WithDayPlanAuthorisation;

    /**
     * @param  array{employee_id: int, artefact_id: int, manufacture_day_plan_id?: int|null}  $modelData
     */
    public function handle(Production $production, array $modelData, ?User $user = null): ArtisanExclusion
    {
        return DB::transaction(function () use ($production, $modelData, $user) {
            $exclusion = ArtisanExclusion::firstOrCreate(Arr::only($modelData, ['employee_id', 'artefact_id']), [
                'group_id'            => $production->group_id,
                'organisation_id'     => $production->organisation_id,
                'production_id'       => $production->id,
                'excluded_by_user_id' => $user?->id,
            ]);

            $plan = ManufactureDayPlan::where('production_id', $production->id)->lockForUpdate()->find(Arr::get($modelData, 'manufacture_day_plan_id'));
            if ($plan && !$plan->isApproved() && $plan->date->toDateString() >= IndexJobOrderPlan::today($production)) {
                $steps = $plan->steps()
                    ->whereHas('jobOrderItemTask.jobOrderItem', fn ($query) => $query->where('artefact_id', $exclusion->artefact_id))
                    ->get(['id', 'lead_id'])
                    ->map(fn ($step) => $step->lead_id ?? $step->id);
                $plan->steps()->whereIn('id', $steps)->where('employee_id', $exclusion->employee_id)->update(['is_locked' => false]);
                ProposeManufactureDayPlan::make()->handle($production, $plan->date->toDateString(), $user);
            }

            return $exclusion;
        });
    }

    public function rules(): array
    {
        return [
            'employee_id'             => ['required', 'integer', Rule::exists('employees', 'id')->where('organisation_id', $this->organisation->id)],
            'artefact_id'             => ['required', 'integer', Rule::exists('artefacts', 'id')->where('production_id', $this->production->id)],
            'manufacture_day_plan_id' => ['sometimes', 'nullable', 'integer'],
        ];
    }

    public function afterValidator(Validator $validator): void
    {
        $artefact = Artefact::where('production_id', $this->production->id)->find((int) $this->get('artefact_id'));
        if ($artefact?->artisans()->where('employees.id', (int) $this->get('employee_id'))->exists()) {
            $validator->errors()->add('employee_id', __('They are set as the maker of :code: change its maker first', ['code' => $artefact->code]));
        }
    }

    public function action(Production $production, array $modelData, ?User $user = null): ArtisanExclusion
    {
        $this->asAction = true;
        $this->initialisationFromProduction($production, $modelData);

        return $this->handle($production, $this->validatedData, $user);
    }

    public function asController(Production $production, ActionRequest $request): ArtisanExclusion
    {
        $this->initialisationFromProduction($production, $request);

        return $this->handle($production, $this->validatedData, $request->user());
    }

    public function htmlResponse(): RedirectResponse
    {
        return Redirect::back();
    }
}
