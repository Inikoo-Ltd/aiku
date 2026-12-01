<?php

/*
 * Author Louis Perez
 * Created on 01-12-2026-15h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\UI\Profile;

use App\Actions\OrgAction;
use App\Models\SysAdmin\User;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class CheckProfilePushSubscription extends OrgAction
{
    use AsAction;

    public function handle(User $user, string $endpoint): bool
    {
        return $user->pushSubscriptions()->where('endpoint', $endpoint)->exists();
    }

    public function authorize(ActionRequest $request): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'endpoint' => ['required', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array{registered: bool}
     */
    public function asController(ActionRequest $request): array
    {
        $this->initialisationFromGroup(group(), $request);

        return [
            'registered' => $this->handle($request->user(), $this->validatedData['endpoint']),
        ];
    }
}
