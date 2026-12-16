<?php

namespace App\Actions\HumanResources\Leave;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithHumanResourcesEditAuthorisation;
use App\Enums\HumanResources\Leave\LeaveStatusEnum;
use App\Models\Chat\StaffHelpGrant;
use App\Models\HumanResources\Leave;
use App\Models\HumanResources\LeaveApprover;
use App\Models\SysAdmin\Organisation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Lorisleiva\Actions\ActionRequest;

class DeleteLeave extends OrgAction
{
    use WithHumanResourcesEditAuthorisation {
        authorize as authorizeHumanResourcesEdit;
    }

    private Leave $leave;

    public function authorize(ActionRequest $request): bool
    {
        if ($this->authorizeHumanResourcesEdit($request)) {
            return true;
        }

        return self::approverMayDelete($this->leave);
    }

    public static function approverMayDelete(Leave $leave): bool
    {
        if (!in_array($leave->status, [LeaveStatusEnum::PENDING, LeaveStatusEnum::APPROVED], true)) {
            return false;
        }

        return LeaveApprover::query()
            ->where('organisation_id', $leave->organisation_id)
            ->where('user_id', Auth::id())
            ->where('is_active', true)
            ->forDepartment($leave->employee?->department)
            ->exists();
    }

    public function handle(Leave $leave): bool
    {
        StaffHelpGrant::refuseLastingChange($leave->coverEmployee->users ?? []);

        return DB::transaction(function () use ($leave) {
            if ($leave->trashed()) {
                return false;
            }

            $wasApproved = $leave->status === LeaveStatusEnum::APPROVED;
            $deleted     = (bool) $leave->delete();

            if ($deleted && $wasApproved) {
                RecalculateEmployeeLeaveBalance::make()->forLeave($leave, false);
            }

            if ($leave->coverEmployee) {
                SyncLeaveCoverRoles::run($leave->coverEmployee);
            }

            return $deleted;
        });
    }

    public function action(Leave $leave): bool
    {
        return $this->handle($leave);
    }

    public function asController(Organisation $organisation, Leave $leave, ActionRequest $request): bool
    {
        abort_unless($leave->organisation_id === $organisation->id, 404);
        $this->leave = $leave;
        $this->initialisation($organisation, $request);

        return $this->handle($leave);
    }

    public function htmlResponse(): RedirectResponse
    {
        request()->session()->flash('notification', [
            'status'      => 'success',
            'title'       => __('Success!'),
            'description' => __('Leave request successfully deleted.'),
        ]);

        return Redirect::back();
    }
}
