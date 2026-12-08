<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026 19:10:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\Artefact;

use App\Actions\OrgAction;
use App\Actions\Production\ManufactureTaskSession\OverrideManufactureTaskSessionBand;
use App\Enums\Production\Artisan\ArtisanPayTypeEnum;
use App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionActivityTypeEnum;
use App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionBandOverrideReasonEnum;
use App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionStateEnum;
use App\Models\Production\Artefact;
use App\Models\Production\ManufacturePayrollAdjustment;
use App\Models\Production\ManufactureTaskSession;
use App\Models\Production\Production;
use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;

/**
 * HELP-5140: a product, or one of its steps, switched to development after it was worked on. Its sessions of the weeks not
 * yet locked for payroll that were paid by speed are paid as development, each through the band override, so every one keeps
 * who did it and why and can be put back one by one on Performance.
 */
class RerateArtefactSessionsAsDevelopment extends OrgAction
{
    public function handle(Artefact $artefact, User $user): int
    {
        $sessions = self::candidates($artefact, $user);

        DB::transaction(function () use ($sessions, $user) {
            foreach ($sessions as $session) {
                OverrideManufactureTaskSessionBand::make()->action($session, [
                    'band_code' => OverrideManufactureTaskSessionBand::DEVELOPMENT,
                    'reason'    => ManufactureTaskSessionBandOverrideReasonEnum::IN_DEVELOPMENT->value,
                ], $user);
            }
        });

        return $sessions->count();
    }

    /**
     * @return Collection<int, ManufactureTaskSession>
     */
    public static function candidates(Artefact $artefact, User $user): Collection
    {
        if (!$artefact->production->paysDevelopment() || (!$artefact->isFollowedAsDevelopment() && !$artefact->isPaidAsDevelopment())) {
            return new Collection();
        }

        return ManufactureTaskSession::whereHas('jobOrderItemTask.jobOrderItem', fn ($query) => $query->where('artefact_id', $artefact->id))
            ->with('jobOrderItemTask.recipeStep', 'jobOrderItemTask.jobOrderItem.artefact')
            ->where('state', ManufactureTaskSessionStateEnum::CLOSED)
            ->where('activity_type', ManufactureTaskSessionActivityTypeEnum::PRODUCTION)
            ->where(fn ($query) => $query->whereNull('artisan_pay_type')->orWhere('artisan_pay_type', '!=', ArtisanPayTypeEnum::HOURLY))
            ->whereNotNull('band_code')
            ->whereNull('band_override_code')
            ->where('started_at', '>=', ManufacturePayrollAdjustment::lockedBefore($artefact->production))
            ->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', '!=', $user->id))
            ->orderBy('started_at')
            ->get()
            ->filter(fn (ManufactureTaskSession $session) => $session->jobOrderItemTask->isPaidAsDevelopment())
            ->values();
    }

    public function authorize(ActionRequest $request): bool
    {
        return $request->user()->authTo("org-supervisor.{$this->organisation->id}");
    }

    public function asController(Production $production, Artefact $artefact, ActionRequest $request): int
    {
        $this->initialisationFromProduction($production, $request);

        return $this->handle($artefact, $request->user());
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
