<?php

/*
 * Author: Yudhistira Arya
 * Created: Tue, 15 Dec 2026
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Web\StaticWebsite;

use App\Actions\OrgAction;
use App\Actions\Traits\WithSettingsHistory;
use App\Models\Web\StaticWebsite;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Lorisleiva\Actions\ActionRequest;

/**
 * The settings of an info website, such as the Instagram account of its brand whose reels its video
 * carousel may show. The account's token is stored encrypted and never shown again; clearing the
 * account forgets its token too.
 */
class UpdateStaticWebsite extends OrgAction
{
    use WithSettingsHistory;

    /**
     * @param array{instagram_account_id?: string|null, instagram_access_token?: string|null} $modelData
     */
    public function handle(StaticWebsite $staticWebsite, array $modelData): StaticWebsite
    {
        $settings = $staticWebsite->settings ?? [];

        if (Arr::has($modelData, 'instagram_access_token')) {
            $token = trim((string) $modelData['instagram_access_token']);
            if ($token === '') {
                Arr::forget($settings, 'instagram.access_token');
            } else {
                data_set($settings, 'instagram.access_token', Crypt::encryptString($token));
            }
        }

        if (Arr::has($modelData, 'instagram_account_id')) {
            $instagramId = trim((string) $modelData['instagram_account_id']);
            if ($instagramId === '') {
                Arr::forget($settings, 'instagram');
            } else {
                data_set($settings, 'instagram.account_id', $instagramId);
            }
        }

        $this->updateSettings($staticWebsite, $settings);

        return $staticWebsite;
    }

    public function authorize(ActionRequest $request): bool
    {
        return $request->user()->authTo('group-webmaster.edit');
    }

    public function rules(): array
    {
        return [
            'instagram_account_id'   => ['sometimes', 'nullable', 'string', 'regex:/^\d*$/', 'max:30'],
            'instagram_access_token' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }

    public function asController(StaticWebsite $staticWebsite, ActionRequest $request): void
    {
        $this->initialisationFromGroup(group(), $request);
        abort_unless($staticWebsite->group_id === $this->group->id, 404);

        $this->handle($staticWebsite, $this->validatedData);
    }
}
