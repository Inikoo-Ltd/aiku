<?php

/*
 * Author Raul Perusquia
 * Created on 18-12-2026
 * Copyright 2026
*/

namespace App\Actions\Goods\ProductDevelopment;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithProductDevelopmentAuthorisation;
use App\Models\Goods\ProductDevelopment;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;

/**
 * Production ticks (or unticks) a release check aiku cannot read by itself: recipe locked, raw materials in stock
 * or on order (HELP-5355).
 */
class TickProductDevelopmentReleaseCheck extends OrgAction
{
    use WithProductDevelopmentAuthorisation;

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        /** @var ProductDevelopment $productDevelopment */
        $productDevelopment = $request->route('productDevelopment');

        return $this->canViewProductDevelopment($request->user(), $productDevelopment)
            && $this->canMoveProductDevelopmentStage($request->user(), $productDevelopment)
            && ProductDevelopmentReleaseChecklist::isStarted($productDevelopment);
    }

    public function rules(): array
    {
        return [
            'key'  => ['required', Rule::in(ProductDevelopmentReleaseChecklist::MANUAL)],
            'done' => ['required', 'boolean'],
        ];
    }

    /**
     * @param array{key: string, done: bool} $modelData
     */
    public function handle(ProductDevelopment $productDevelopment, User $user, array $modelData): ProductDevelopment
    {
        $productDevelopment->refresh();
        $data = $productDevelopment->data ?? [];
        if ($modelData['done']) {
            $data['release_checks'][$modelData['key']] = ['user_id' => $user->id, 'name' => $user->contact_name ?: $user->username, 'at' => now()->toIso8601String()];
        } else {
            unset($data['release_checks'][$modelData['key']]);
        }

        $productDevelopment->updateQuietly(['data' => $data]);

        return $productDevelopment;
    }

    public function asController(ProductDevelopment $productDevelopment, ActionRequest $request): ProductDevelopment
    {
        $this->initialisationFromGroup(group(), $request);

        return $this->handle($productDevelopment, $request->user(), $this->validatedData);
    }

    public function htmlResponse(): RedirectResponse
    {
        return Redirect::back();
    }

    /**
     * @return array{rows: array<int, array<string, mixed>>}
     */
    public function jsonResponse(ProductDevelopment $productDevelopment): array
    {
        return ['rows' => ProductDevelopmentReleaseChecklist::rows($productDevelopment)];
    }
}
