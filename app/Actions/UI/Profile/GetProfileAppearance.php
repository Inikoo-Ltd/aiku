<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 25 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\UI\Profile;

use App\Models\SysAdmin\User;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class GetProfileAppearance
{
    use AsAction;

    /**
     * @return array<string, array{label: string, value: mixed, options?: array<mixed>}>
     */
    public function handle(User $user): array
    {
        return collect(EditProfileSettings::make()->generateBlueprint($user)['formData']['blueprint'])
            ->firstWhere('key', 'appearance')['fields'];
    }

    public function asController(ActionRequest $request): array
    {
        return $this->handle($request->user());
    }
}
