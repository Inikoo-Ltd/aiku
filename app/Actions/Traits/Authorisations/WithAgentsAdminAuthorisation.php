<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 08 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Traits\Authorisations;

use App\Enums\SysAdmin\Authorisation\GroupPermissionsEnum;
use Lorisleiva\Actions\ActionRequest;

/**
 * Creating, editing and deleting agents, and the terms they invoice their partners on, is for agents admins only.
 */
trait WithAgentsAdminAuthorisation
{
    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return $request->user()->authTo(GroupPermissionsEnum::AGENTS_ADMIN->value);
    }
}
