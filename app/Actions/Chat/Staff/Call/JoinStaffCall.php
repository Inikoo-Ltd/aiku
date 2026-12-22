<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 21 Nov 2026 16:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Call;

use App\Events\StaffCallUpdated;
use App\Models\Chat\StaffHelpGrant;
use App\Models\Chat\StaffCall;
use App\Models\Chat\StaffCallRecording;
use App\Models\SysAdmin\User;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class JoinStaffCall
{
    use AsAction;

    /**
     * The token is issued here and nowhere else. It is signed first, so a call server that cannot sign never leaves
     * anyone rung; the seat is then taken under a lock on the call row, so a join racing a hang-up either lands
     * before the end (and is closed with it) or is refused.
     *
     * @return array{call: StaffCall, token: string, url: string}
     */
    public function handle(StaffCall $call, User $user): array
    {
        abort_unless($call->mayBeJoinedBy($user), 403);
        if (DB::table('staff_call_participants')->where('staff_call_id', $call->id)->where('user_id', $user->id)->whereNotNull('removed_at')->exists()) {
            throw new \Illuminate\Http\Exceptions\HttpResponseException(response()->json(['message' => __('The host removed you from this meeting.'), 'reason' => 'removed'], 403));
        }

        $token = IssueStaffCallToken::run($call, $user);

        $this->leaveOtherCalls($call, $user);

        $browserSession = request()->hasSession() ? StaffHelpGrant::sessionHash(request()->session()->getId()) : null;

        $isFirstAnswer = DB::transaction(function () use ($call, $user, $browserSession): bool {
            $locked = StaffCall::whereKey($call->id)->lockForUpdate()->first();
            abort_if(!$locked || $locked->ended_at, 403);

            $now = now();
            DB::table('staff_call_participants')->upsert(
                [['staff_call_id' => $call->id, 'user_id' => $user->id, 'joined_at' => $now, 'left_at' => null, 'last_seen_at' => $now, 'browser_session' => $browserSession, 'created_at' => $now, 'updated_at' => $now]],
                ['staff_call_id', 'user_id'],
                ['left_at', 'last_seen_at', 'browser_session', 'updated_at']
            );

            if ($user->id !== $locked->started_by_user_id && $locked->answered_at === null) {
                return $locked->update(['answered_at' => $now]);
            }

            return false;
        });

        PushStaffCallInvite::stopRinging($call, $user);
        $call->invites()->where('user_id', $user->id)->delete();
        StaffCallRecording::noteJoined($call, $user);
        $call->refresh()->unsetRelation('users');
        \App\Actions\Chat\Staff\Meeting\StaffMeetingHost::settle($call, $user);
        StaffCallUpdated::dispatch($call);
        if ($isFirstAnswer) {
            PushStaffCall::queue($call, PushStaffCall::OVER);
        }

        return ['call' => $call, 'token' => $token, 'url' => config('services.livekit.url')];
    }

    /**
     * One call at a time: joining or starting a call leaves every other live call first, on every device, and the
     * media server drops the old connection so no tab or app keeps talking in the call that was left.
     */
    private function leaveOtherCalls(StaffCall $call, User $user): void
    {
        StaffCall::whereNull('ended_at')
            ->whereKeyNot($call->id)
            ->whereHas('presentUsers', fn ($query) => $query->where('users.id', $user->id))
            ->get()
            ->each(function (StaffCall $other) use ($user): void {
                LeaveStaffCall::run($other, $user);
                RemoveFromLiveKitRoom::dispatch($other, $user->id);
            });
    }

    public function authorize(ActionRequest $request): bool
    {
        abort_unless(StaffCall::isEnabled(), 404);

        return $request->route('staffCall')->mayBeJoinedBy($request->user());
    }

    /**
     * @return array<string, mixed>
     */
    public function asController(StaffCall $staffCall, ActionRequest $request): array
    {
        $result = $this->handle($staffCall, $request->user());

        return ['call' => $result['call']->toBroadcast(), 'token' => $result['token'], 'url' => $result['url']];
    }
}
