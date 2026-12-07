<?php

/*
 * Author Louis Perez
 * Created on 03-12-2026-20h-10m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

namespace App\Actions\Chat\Staff\Call;

use App\Actions\Chat\Staff\Meeting\ShareStaffCallLink;
use App\Events\StaffCallUpdated;
use App\Models\Chat\StaffCall;
use App\Models\Chat\StaffCallInvite;
use App\Models\SysAdmin\User;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class InviteToStaffCall
{
    use AsAction;

    public const int MAX_PEOPLE = 20;

    /**
     * Rings colleagues into a running call. A direct call becomes a meeting first, so the two people in it no longer end
     * it by leaving. Someone rung again gets a fresh ring; someone already in the call is skipped.
     *
     * @param array<int, int> $userIds
     * @return Collection<int, StaffCallInvite>
     */
    public function handle(StaffCall $call, User $inviter, array $userIds): Collection
    {
        if ($call->staff_meeting_id === null) {
            ShareStaffCallLink::make()->handle($call, $inviter);
            $call->refresh();
        }

        $present = $call->presentUsers()->pluck('users.id')->map(fn ($id) => (int) $id)->all();
        $people  = User::whereIn('id', $userIds)
            ->where('group_id', $call->group_id)
            ->where('status', true)
            ->where('id', '!=', $inviter->id)
            ->whereNotIn('id', $present)
            ->get();

        $invites = $people->map(fn (User $person) => StaffCallInvite::updateOrCreate(
            ['staff_call_id' => $call->id, 'user_id' => $person->id],
            ['invited_by_user_id' => $inviter->id, 'rung_at' => now(), 'declined_at' => null, 'missed_at' => null]
        ));

        if ($invites->isNotEmpty()) {
            StaffCallUpdated::dispatch($call->refresh());
            PushStaffCallInvite::dispatch($call->id, $invites->pluck('user_id')->all(), PushStaffCall::RING);
            ExpireStaffCallInvites::dispatch($call->id)->delay(now()->addSeconds(StaffCall::RING_SECONDS + 2));
        }

        return $invites;
    }

    public function authorize(ActionRequest $request): bool
    {
        abort_unless(StaffCall::isEnabled(), 404);

        /** @var StaffCall $call */
        $call = $request->route('staffCall');

        return $call->ended_at === null && $call->presentUsers()->where('users.id', $request->user()->id)->exists();
    }

    public function rules(): array
    {
        return [
            'user_ids'   => ['required', 'array', 'min:1', 'max:'.self::MAX_PEOPLE],
            'user_ids.*' => ['integer'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function asController(StaffCall $staffCall, ActionRequest $request): array
    {
        $this->handle($staffCall, $request->user(), array_map('intval', $request->validated('user_ids')));

        return ['call' => $staffCall->refresh()->toBroadcast()];
    }
}
