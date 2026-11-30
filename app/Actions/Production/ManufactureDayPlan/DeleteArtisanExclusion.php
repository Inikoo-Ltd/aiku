<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Dec 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\ManufactureDayPlan;

use App\Actions\OrgAction;
use App\Models\Production\ArtisanExclusion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Redirect;
use Lorisleiva\Actions\ActionRequest;

/**
 * Lets aiku suggest and plan the product for the artisan again. Plans already proposed stay as they are.
 */
class DeleteArtisanExclusion extends OrgAction
{
    use WithDayPlanAuthorisation;

    public function handle(ArtisanExclusion $exclusion): void
    {
        $exclusion->delete();
    }

    public function action(ArtisanExclusion $exclusion): void
    {
        $this->asAction = true;
        $this->initialisationFromProduction($exclusion->production, []);
        $this->handle($exclusion);
    }

    public function asController(ArtisanExclusion $artisanExclusion, ActionRequest $request): void
    {
        $this->initialisationFromProduction($artisanExclusion->production, $request);
        $this->handle($artisanExclusion);
    }

    public function htmlResponse(): RedirectResponse
    {
        return Redirect::back();
    }
}
