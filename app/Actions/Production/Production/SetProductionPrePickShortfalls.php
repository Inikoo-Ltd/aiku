<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 03 Dec 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\Production;

use App\Actions\OrgAction;
use App\Actions\Traits\WithActionUpdate;
use App\Models\Production\Production;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Redirect;
use Lorisleiva\Actions\ActionRequest;

/**
 * The Production Manager switches on, for one production, sending what a partly covered pre-pick line misses
 * to To produce (HELP-5102). Off, those lines wait in Pre-pick for the manager to decide.
 */
class SetProductionPrePickShortfalls extends OrgAction
{
    use WithActionUpdate;

    /**
     * @param  array{enabled: bool}  $modelData
     */
    public function handle(Production $production, array $modelData): Production
    {
        return $this->update($production, ['settings' => ['pre_pick_shortfalls_to_produce' => (bool) $modelData['enabled']]], ['settings']);
    }

    public static function canSet(User $user, Production $production): bool
    {
        return $user->authTo('org-supervisor.'.$production->organisation_id);
    }

    public function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
        ];
    }

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return self::canSet($request->user(), $this->production);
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
