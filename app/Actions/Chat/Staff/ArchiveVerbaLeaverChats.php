<?php

/*
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff;

use App\Actions\Tasks\GetAikuAssistant;
use App\Enums\SysAdmin\Authorisation\GroupPermissionsEnum;
use App\Events\StaffConversationArchived;
use App\Events\StaffConversationMembersChanged;
use App\Models\Chat\StaffConversation;
use App\Models\Chat\StaffConversationEvent;
use App\Models\SysAdmin\Group;
use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * A Verba admin clears the chats of someone who left (INI-753): their direct chats are archived for everyone in them,
 * and they are taken off the group chats and V·Desks they were still in. Nothing is deleted: the messages stay as work
 * records, and a new message in one of those direct chats brings it back as any archived chat comes back.
 */
class ArchiveVerbaLeaverChats
{
    use AsAction;

    /**
     * @return Builder<StaffConversation>
     */
    public static function directChatsOf(User $leaver): Builder
    {
        return StaffConversation::where('group_id', $leaver->group_id)
            ->where('type', 'dm')
            ->whereHas('participants', fn ($participants) => $participants->where('users.id', $leaver->id))
            ->whereExists(fn ($query) => $query->select(DB::raw(1))
                ->from('staff_conversation_participants as shown')
                ->whereColumn('shown.staff_conversation_id', 'staff_conversations.id')
                ->whereNull('shown.archived_at'));
    }

    /**
     * @return Builder<StaffConversation>
     */
    public static function groupChatsOf(User $leaver): Builder
    {
        return StaffConversation::where('group_id', $leaver->group_id)
            ->where('type', 'group')
            ->whereNull('context_type')
            ->whereNull('team_job_position_codes')
            ->where('is_alerts_feed', false)
            ->whereHas('participants', fn ($participants) => $participants->where('users.id', $leaver->id)->whereNull('staff_conversation_participants.left_at'));
    }

    /**
     * @return array{direct_chats: int, group_chats: int}
     */
    public function handle(User $leaver, User $admin): array
    {
        $directChats = self::directChatsOf($leaver)->get();
        $groupChats  = self::groupChatsOf($leaver)->get();

        foreach ($directChats as $chat) {
            $chat->participants()->newPivotStatement()
                ->where('staff_conversation_id', $chat->id)
                ->whereNull('archived_at')
                ->update(['archived_at' => now()]);
            $chat->participants->each(fn (User $participant) => StaffConversationArchived::dispatch($chat, $participant));
        }

        foreach ($groupChats as $chat) {
            $chat->removeParticipants([$leaver->id]);
            StaffConversationEvent::record($chat, 'removed', $admin, $leaver);
            StaffConversationMembersChanged::dispatch($chat, $leaver);
        }

        return ['direct_chats' => $directChats->count(), 'group_chats' => $groupChats->count()];
    }

    public static function isLeaverOf(User $leaver, User $admin): bool
    {
        return !$leaver->status && !$leaver->is_bot && $leaver->username !== GetAikuAssistant::USERNAME && $leaver->group_id === $admin->group_id && !$leaver->is($admin);
    }

    public static function mayClear(User $admin): bool
    {
        return $admin->permissionsLender() === null && $admin->authTo(GroupPermissionsEnum::VERBA_ADMIN->value);
    }

    /**
     * @return Collection<int, array{id: int, name: string, username: string, direct_chats: int, group_chats: int}>
     */
    public static function leaversWithChats(Group $group): Collection
    {
        return User::where('group_id', $group->id)->where('status', false)->where('is_bot', false)->where('username', '!=', GetAikuAssistant::USERNAME)
            ->whereExists(fn ($query) => $query->select(DB::raw(1))
                ->from('staff_conversation_participants as membership')
                ->whereColumn('membership.user_id', 'users.id')
                ->whereNull('membership.left_at'))
            ->orderBy('contact_name')->get()
            ->map(fn (User $leaver) => [
                'id'           => $leaver->id,
                'name'         => $leaver->chatName(),
                'username'     => $leaver->username,
                'direct_chats' => self::directChatsOf($leaver)->count(),
                'group_chats'  => self::groupChatsOf($leaver)->count(),
            ])
            ->filter(fn (array $row) => $row['direct_chats'] + $row['group_chats'] > 0)
            ->values();
    }

    public function authorize(ActionRequest $request): bool
    {
        return self::mayClear($request->user()) && self::isLeaverOf($request->route('user'), $request->user());
    }

    /**
     * @return array{direct_chats: int, group_chats: int}
     */
    public function asController(User $user, ActionRequest $request): array
    {
        return $this->handle($user, $request->user());
    }
}
