<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 16:10:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Assistant;

use App\Models\Chat\VerbaApproval;
use Lorisleiva\Actions\Concerns\AsAction;

class ExpireVerbaApproval
{
    use AsAction;

    public function handle(VerbaApproval $approval): void
    {
        $expired = VerbaApproval::whereKey($approval->id)
            ->where('status', VerbaApproval::STATUS_PENDING)
            ->where('expires_at', '<=', now())
            ->update(['status' => VerbaApproval::STATUS_EXPIRED, 'arguments' => null]);

        if ($expired) {
            DecideVerbaApproval::announce($approval->refresh());
        }
    }
}
