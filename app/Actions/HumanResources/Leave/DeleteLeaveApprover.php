<?php

namespace App\Actions\HumanResources\Leave;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithHumanResourcesEditAuthorisation;
use App\Actions\UI\Grp\BreakUserUiProps;
use App\Models\HumanResources\LeaveApprover;
use App\Models\SysAdmin\Organisation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Redirect;
use Lorisleiva\Actions\ActionRequest;

class DeleteLeaveApprover extends OrgAction
{
    use WithHumanResourcesEditAuthorisation;

    public function handle(LeaveApprover $leaveApprover): bool
    {
        $deleted = (bool) $leaveApprover->delete();
        if ($leaveApprover->user) {
            BreakUserUiProps::dispatch($leaveApprover->user);
        }

        return $deleted;
    }

    public function action(LeaveApprover $leaveApprover): bool
    {
        return $this->handle($leaveApprover);
    }

    public function asController(Organisation $organisation, LeaveApprover $leaveApprover, ActionRequest $request): bool
    {
        abort_unless($leaveApprover->organisation_id === $organisation->id, 404);
        $this->initialisation($organisation, $request);

        return $this->handle($leaveApprover);
    }

    public function htmlResponse(): RedirectResponse
    {
        return Redirect::back();
    }
}
