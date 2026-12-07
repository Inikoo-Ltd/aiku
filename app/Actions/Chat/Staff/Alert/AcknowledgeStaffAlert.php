<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 06 Dec 2026 14:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Alert;

use App\Models\Chat\StaffAlert;
use App\Models\SysAdmin\User;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * "I'm on it": the first member to press it owns the alert; a second press, or one on a resolved alert, changes nothing.
 */
class AcknowledgeStaffAlert
{
    use AsAction;
    use WithStaffAlertMember;

    public function handle(StaffAlert $alert, User $user): StaffAlert
    {
        $changed = StaffAlert::whereKey($alert->id)
            ->where('status', StaffAlert::STATUS_OPEN)
            ->update([
                'status'                  => StaffAlert::STATUS_ACKNOWLEDGED,
                'acknowledged_by_user_id' => $user->id,
                'acknowledged_at'         => now(),
            ]);

        $alert->refresh();
        if ($changed) {
            RaiseStaffAlert::announce($alert);
        }

        return $alert;
    }

    public function authorize(ActionRequest $request): bool
    {
        return self::isFeedMember($request->route('staffAlert'), $request->user());
    }

    public function asController(StaffAlert $staffAlert, ActionRequest $request): array
    {
        return $this->handle($staffAlert, $request->user())->load('acknowledgedBy', 'resolvedBy')->summary();
    }
}
