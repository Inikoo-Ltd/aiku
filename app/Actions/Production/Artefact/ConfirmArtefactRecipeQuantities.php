<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 24 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\Artefact;

use App\Actions\OrgAction;
use App\Models\Production\Artefact;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\ActionRequest;

/**
 * INI-787: someone looked at a recipe that GetArtefactRecipeDoubts doubts and says its quantities are right, or takes that back.
 */
class ConfirmArtefactRecipeQuantities extends OrgAction
{
    public function handle(Artefact $artefact, bool $areRight, ?User $user = null): Artefact
    {
        $data = Arr::except($artefact->data ?? [], GetArtefactRecipeDoubts::CONFIRMED_KEY);
        if ($areRight) {
            $data[GetArtefactRecipeDoubts::CONFIRMED_KEY] = [
                'signature' => GetArtefactRecipeDoubts::make()->signature($artefact),
                'by'        => $user?->contact_name,
                'user_id'   => $user?->id,
                'at'        => now()->toIso8601String(),
            ];
        }
        $artefact->update(['data' => $data]);

        return $artefact;
    }

    public function rules(): array
    {
        return [
            'are_right' => ['required', 'boolean'],
        ];
    }

    public static function canConfirm(?User $user, Artefact $artefact): bool
    {
        return (bool) $user?->authTo(["org-supervisor.$artefact->organisation_id", "productions_rd.$artefact->production_id.edit"]);
    }

    public function authorize(ActionRequest $request): bool
    {
        return $this->asAction || self::canConfirm($request->user(), $request->route('artefact'));
    }

    public function action(Artefact $artefact, bool $areRight, ?User $user = null): Artefact
    {
        $this->asAction = true;
        $this->initialisationFromProduction($artefact->production, ['are_right' => $areRight]);

        return $this->handle($artefact, $areRight, $user);
    }

    public function asController(Artefact $artefact, ActionRequest $request): Artefact
    {
        $this->initialisationFromProduction($artefact->production, $request);

        return $this->handle($artefact, (bool) $this->validatedData['are_right'], $request->user());
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
