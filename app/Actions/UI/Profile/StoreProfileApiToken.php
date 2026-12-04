<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 23 Jul 2026 00:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\UI\Profile;

use App\Actions\OrgAction;
use App\Models\SysAdmin\User;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class StoreProfileApiToken extends OrgAction
{
    use AsAction;

    public function handle(User $user, string $name, bool $seoOnly = false): array
    {
        return [
            'token' => $user->createToken($name, $seoOnly ? ['seo-read'] : ['*'])->plainTextToken
        ];
    }

    public function authorize(ActionRequest $request): bool
    {
        return (bool) $request->user()->can_use_mcp;
    }

    public function rules(): array
    {
        return [
            'name'     => ['required', 'string', 'max:64'],
            'seo_only' => ['sometimes', 'boolean'],
        ];
    }

    public function asController(ActionRequest $request): array
    {
        $this->initialisationFromGroup(group(), $request);

        return $this->handle($request->user(), $this->get('name'), (bool) $this->get('seo_only', false));
    }
}
