<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Slack\Write;

use App\Actions\Chat\Staff\Slack\SlackWorkspace;
use App\Enums\SysAdmin\Authorisation\GroupPermissionsEnum;
use App\Models\Chat\SlackChannel;
use App\Models\Chat\StaffConversation;
use App\Models\SysAdmin\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

/**
 * Attach (INI-479, Raul 7 Dec 2026): a Verba admin gives an aiku-only V·Desk a new Slack channel of the same kind, public
 * for an open V·Desk and private for an invite-only one, created as the admin with the members who are on Slack. The
 * aiku history stays in Verba; the V·Desk then shows it followed by the channel's messages, like a direct chat with its
 * Slack DM. Members who can write in that channel (own token, or the stand-in bot in a public one) write in Slack; the
 * others keep writing in Verba only. The channel is kept out of the V·Desks list, so it is not listed twice.
 */
class AttachStaffConversationToSlack
{
    use AsAction;

    public function handle(User $admin, StaffConversation $conversation, ?string $name = null): SlackChannel
    {
        $this->ensureAttachable($admin, $conversation);
        $name ??= Str::of((string) $conversation->name)->ascii()->lower()->replaceMatches('/[^a-z0-9_-]+/', '-')->trim('-')->limit(80, '')->toString();

        $channel = $conversation->is_open
            ? $this->publicChannel($admin, $conversation, $name)
            : $this->privateChannel($admin, $conversation, $name);

        $conversation->update(['slack_channel_id' => $channel->id]);
        $channel->update(['is_hidden_in_lists' => true]);
        $this->announce($admin, $conversation, $channel->refresh());

        return $channel;
    }

    private function publicChannel(User $admin, StaffConversation $conversation, string $name): SlackChannel
    {
        $channel = StoreSlackPublicChannel::run($admin, $name, $conversation->purpose ? Str::limit($conversation->purpose, 250, '') : null);
        $people  = collect($this->membersOnSlack($admin, $conversation))
            ->map(fn (int $userId) => SlackWorkspace::main()->personOf(User::find($userId))?->slack_id)
            ->filter()->values()->all();
        if ($people !== []) {
            try {
                UpdateSlackPublicChannel::run($admin, $channel, ['operation' => 'invite', 'slack_user_ids' => $people]);
            } catch (ValidationException $exception) {
                report($exception);
            }
        }

        return $channel;
    }

    /**
     * Every other member goes in: StoreSlackPrivateChannel names anyone not on Slack and refuses, as a private channel is
     * read only by its Slack members and they would be left out of the V·Desk. If Slack made the channel but would not add
     * the people, the channel is still linked, so trying again never meets name_taken; they can be added in Slack.
     */
    private function privateChannel(User $admin, StaffConversation $conversation, string $name): SlackChannel
    {
        $others = $conversation->activeParticipants()->where('users.id', '!=', $admin->id)->pluck('users.id')->all();
        try {
            return StoreSlackPrivateChannel::run($admin, $name, $others);
        } catch (ValidationException $exception) {
            $made = SlackChannel::where('brought_by_user_id', $admin->id)->where('name', $name)->where('is_private', true)
                ->where('created_at', '>=', now()->subMinutes(5))->whereDoesntHave('staffConversation')->latest('id')->first();
            if (!$made) {
                throw $exception;
            }
            report($exception);

            return $made;
        }
    }

    /**
     * @return list<int>
     */
    private function membersOnSlack(User $admin, StaffConversation $conversation): array
    {
        return $conversation->activeParticipants()->where('users.id', '!=', $admin->id)->get()
            ->filter(fn (User $member) => SlackWorkspace::main()->personOf($member) !== null)
            ->pluck('id')->values()->all();
    }

    private function announce(User $admin, StaffConversation $conversation, SlackChannel $channel): void
    {
        try {
            SendSlackMessage::run($admin, $channel, __('This channel continues the V·Desk :name in Verba: :url. Its earlier messages are there.', ['name' => $conversation->name, 'url' => route('grp.chat.staff.show', $conversation->ulid)]), null, 'attach-'.$conversation->id);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private function ensureAttachable(User $admin, StaffConversation $conversation): void
    {
        $refusal = match (true) {
            !$admin->authTo(GroupPermissionsEnum::VERBA_ADMIN->value)                    => __('Only Verba admins connect a V·Desk to Slack'),
            $conversation->group_id !== $admin->group_id || !$conversation->isVerbration() || $conversation->isTeam() || $conversation->isAlertsFeed()
                                                                                          => __('Only V·Desks can be connected to Slack'),
            $conversation->slack_channel_id !== null                                     => __('This V·Desk already has a Slack channel'),
            !$conversation->isActiveParticipant($admin)                                  => __('Join this V·Desk first'),
            default                                                                      => null,
        };
        if ($refusal) {
            throw ValidationException::withMessages(['name' => $refusal]);
        }
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return ['name' => ['sometimes', 'nullable', 'string', 'max:80', 'regex:/^[\p{Ll}\p{Lo}\p{N}_-]+$/u']];
    }

    /**
     * @return array{slack_channel_id: int}
     */
    public function asController(StaffConversation $staffConversation, ActionRequest $request): array
    {
        return ['slack_channel_id' => $this->handle($request->user(), $staffConversation, $request->validated('name'))->id];
    }
}
