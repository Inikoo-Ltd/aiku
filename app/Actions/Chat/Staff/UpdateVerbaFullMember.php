<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff;

use App\Enums\SysAdmin\Authorisation\GroupPermissionsEnum;
use App\Models\Chat\StaffConversation;
use App\Models\Chat\StaffHelpGrant;
use App\Models\SysAdmin\Group;
use App\Models\SysAdmin\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * A Verba admin makes someone who only works for agents a full member of Verba, or a guest again (INI-724). It changes
 * Verba only: never their organisations or permissions.
 */
class UpdateVerbaFullMember
{
    use AsAction;

    public function authorize(ActionRequest $request): bool
    {
        $user = $request->route('user');

        return $request->user()->permissionsLender() === null
            && $request->user()->authTo(GroupPermissionsEnum::VERBA_ADMIN->value)
            && !$user->is($request->user())
            && $user->group_id === $request->user()->group_id
            && $user->worksOnlyForAgents();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['verba_full_member' => ['required', 'boolean']];
    }

    public function handle(User $user, bool $isFullMember): User
    {
        StaffHelpGrant::refuseLastingChange([$user]);
        $user->update(['verba_full_member' => $isFullMember]);
        if (!$isFullMember) {
            $this->leaveOpenDesksNotInvitedTo($user);
        }

        return $user;
    }

    /**
     * A guest is only where they were added (INI-724): open V·Desks they joined themselves (a joined event) are left;
     * desks they were put in at creation, by invite or by Move to Verba stay.
     */
    private function leaveOpenDesksNotInvitedTo(User $user): void
    {
        StaffConversation::where('group_id', $user->group_id)->where('is_open', true)
            ->whereHas('participants', fn ($participants) => $participants->where('users.id', $user->id)->whereNull('staff_conversation_participants.left_at'))
            ->whereHas('events', fn ($events) => $events->where('kind', 'joined')->where('actor_user_id', $user->id))
            ->whereDoesntHave('events', fn ($events) => $events->where('kind', 'invited')->where('subject_user_id', $user->id))
            ->get()
            ->each(fn (StaffConversation $desk) => LeaveStaffOpenChannel::run($desk, $user));
    }

    /**
     * @return Collection<int, array{id: int, name: string, username: string, verba_full_member: bool}>
     */
    public static function agentStaff(Group $group): Collection
    {
        return User::where('group_id', $group->id)->where('status', true)->where('is_bot', false)
            ->whereHas('authorisedAgentsOrganisations')
            ->orderBy('contact_name')->get()
            ->filter(fn (User $user) => $user->worksOnlyForAgents())
            ->map(fn (User $user) => [
                'id'                => $user->id,
                'name'              => (string) ($user->contact_name ?: $user->username),
                'username'          => $user->username,
                'verba_full_member' => $user->verba_full_member,
            ])->values();
    }

    public function asController(User $user, ActionRequest $request): JsonResponse
    {
        $user = $this->handle($user, $request->boolean('verba_full_member'));

        return response()->json(['verba_full_member' => $user->verba_full_member]);
    }
}
