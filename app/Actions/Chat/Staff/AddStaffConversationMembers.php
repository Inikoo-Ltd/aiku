<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 09 Dec 2026 10:40:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff;

use App\Events\StaffConversationMembersChanged;
use App\Http\Resources\Chat\StaffConversationResource;
use App\Models\Chat\StaffConversation;
use App\Models\Chat\StaffConversationEvent;
use App\Models\SysAdmin\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Invite people to a V·Desk (INI-703): anyone in it adds them, nobody joins by themselves. Only V·Desks that live in aiku:
 * V·Teams and the Alerts feed take their members from positions, and a V·Desk linked to Slack from its Slack channel.
 */
class AddStaffConversationMembers
{
    use AsAction;

    /** @var Collection<int, User> */
    public Collection $notInvited;

    /**
     * @param  list<int>  $userIds
     */
    public function handle(StaffConversation $conversation, User $inviter, array $userIds): StaffConversation
    {
        $people = User::whereIn('id', $userIds)
            ->where('group_id', $inviter->group_id)
            ->where('status', true)
            ->where('is_bot', false)
            ->whereNotIn('id', $conversation->activeParticipants()->pluck('users.id'))
            ->get();
        [$invitable, $this->notInvited] = $people->partition(fn (User $user) => StaffConversation::isInvitable($user));
        if ($invitable->isEmpty()) {
            self::ensureInvitable($this->notInvited);
        }

        $now = now()->format(StaffConversation::PRECISE_DATE_FORMAT);
        foreach ($invitable as $person) {
            $conversation->addParticipants([$person->id]);
            $conversation->participants()->updateExistingPivot($person->id, ['last_read_at' => $now, 'created_at' => $now]);
            StaffConversationEvent::record($conversation, 'invited', $inviter, $person);
            StaffConversationMembersChanged::dispatch($conversation, $person);
        }

        return $conversation;
    }

    /**
     * @param  Collection<int, User>  $people
     */
    public static function ensureInvitable(Collection $people): void
    {
        $notOptedIn = $people->reject(fn (User $user) => StaffConversation::isInvitable($user));
        if ($notOptedIn->isNotEmpty()) {
            throw ValidationException::withMessages(['user_ids' => self::notInVerbaMessage($notOptedIn)]);
        }
    }

    /**
     * @param  Collection<int, User>  $people
     */
    public static function notInVerbaMessage(Collection $people): string
    {
        return __('Not in Verba yet, so they cannot be invited: :names. They can be once they bring their Slack to Verba (their profile, Slack section).', [
            'names' => $people->map(fn (User $user) => $user->chatName())->implode(', '),
        ]);
    }

    public static function allows(StaffConversation $conversation, User $user): bool
    {
        return $conversation->isVerbration() && !$conversation->isTeam() && !$conversation->isAlertsFeed() && $conversation->slack_channel_id === null
            && $conversation->isActiveParticipant($user);
    }

    public function authorize(ActionRequest $request): bool
    {
        return self::allows($request->route('staffConversation'), $request->user());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'user_ids'   => ['required', 'array', 'min:1', 'max:200'],
            'user_ids.*' => ['integer'],
        ];
    }

    public function asController(StaffConversation $staffConversation, ActionRequest $request): StaffConversationResource
    {
        $conversation = $this->handle($staffConversation, $request->user(), $request->validated('user_ids'));
        $conversation->load('participants');

        return (new StaffConversationResource($conversation))->additional([
            'not_invited' => $this->notInvited->isEmpty() ? null : self::notInVerbaMessage($this->notInvited),
        ]);
    }
}
