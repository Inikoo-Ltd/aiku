<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 02:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Access;

use App\Models\Chat\StaffMessageAccessRequest;
use App\Models\SysAdmin\User;
use App\Notifications\StaffMessageAccessNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The second group administrator approves from their own sign-in, never the requester nor the person concerned; the
 * person is then told, unless the law forbids it. Any other group administrator can refuse it, or end it early.
 */
class DecideStaffMessageAccessRequest
{
    use AsAction;

    public function handle(StaffMessageAccessRequest $accessRequest, User $approvedBy): StaffMessageAccessRequest
    {
        $this->guard($accessRequest, $approvedBy);
        abort_if($accessRequest->requested_by_user_id === $approvedBy->id, 403, __('A second group administrator has to approve it'));
        abort_unless(StaffMessageAccessRequest::isOwnGroupAdmin($accessRequest->requestedBy), 403, __('Who asked is no longer a group administrator'));

        DB::transaction(function () use ($accessRequest, $approvedBy) {
            $approved = StaffMessageAccessRequest::whereKey($accessRequest->id)->where('status', 'pending')->update([
                'status'              => 'approved',
                'approved_by_user_id' => $approvedBy->id,
                'approved_at'         => now(),
                'expires_at'          => now()->addHours(StaffMessageAccessRequest::ACCESS_HOURS),
            ]);
            if (!$approved) {
                throw ValidationException::withMessages(['status' => __('This request is no longer waiting for approval')]);
            }
            $accessRequest->refresh();

            if (!$accessRequest->tell_forbidden) {
                $accessRequest->subject->notify(new StaffMessageAccessNotification(
                    __('Your messages can be opened'),
                    __(':requester asked to open your messages from :from to :to for :reason, and :approver approved it. Access ends on :expires UTC. Every look is recorded.', [
                        'requester' => $accessRequest->requestedBy->contact_name,
                        'approver'  => $approvedBy->contact_name,
                        'from'      => $accessRequest->period_from->toDateString(),
                        'to'        => $accessRequest->period_to->toDateString(),
                        'reason'    => $accessRequest->reasonLabel(),
                        'expires'   => $accessRequest->expires_at->utc()->format('Y-m-d H:i'),
                    ])
                ));
                $accessRequest->update(['subject_told_at' => now()]);
            }

            $accessRequest->requestedBy->notify(new StaffMessageAccessNotification(
                __('Your request to open messages was approved'),
                __(':approver approved it. You can read until :expires UTC.', [
                    'approver' => $approvedBy->contact_name,
                    'expires'  => $accessRequest->expires_at->utc()->format('Y-m-d H:i'),
                ]),
                route('grp.chat.staff.access.show', $accessRequest)
            ));
        });

        return $accessRequest;
    }

    public function end(StaffMessageAccessRequest $accessRequest, User $endedBy): StaffMessageAccessRequest
    {
        $this->guard($accessRequest, $endedBy);

        $ended = 0;
        foreach (['pending' => 'refused', 'approved' => 'closed'] as $from => $to) {
            $ended += StaffMessageAccessRequest::whereKey($accessRequest->id)->where('status', $from)->update([
                'status'           => $to,
                'ended_by_user_id' => $endedBy->id,
                'ended_at'         => now(),
            ]);
            if ($ended) {
                break;
            }
        }
        if (!$ended) {
            throw ValidationException::withMessages(['status' => __('This request has already ended')]);
        }

        return $accessRequest->refresh();
    }

    private function guard(StaffMessageAccessRequest $accessRequest, User $user): void
    {
        abort_unless(StaffMessageAccessRequest::isOwnGroupAdmin($user), 403);
        abort_if($accessRequest->group_id !== $user->group_id || $accessRequest->subject_user_id === $user->id, 404);
    }

    public function asController(StaffMessageAccessRequest $staffMessageAccessRequest, ActionRequest $request): JsonResponse
    {
        return $this->respond($this->handle($staffMessageAccessRequest, $request->user()));
    }

    public function inEnd(StaffMessageAccessRequest $staffMessageAccessRequest, ActionRequest $request): JsonResponse
    {
        return $this->respond($this->end($staffMessageAccessRequest, $request->user()));
    }

    private function respond(StaffMessageAccessRequest $accessRequest): JsonResponse
    {
        return response()->json(['id' => $accessRequest->ulid, 'status' => $accessRequest->status, 'expires_at' => $accessRequest->expires_at?->toIso8601String()]);
    }
}
