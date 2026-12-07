<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Slack;

use App\Actions\Chat\Staff\Slack\Write\SlackWriteAccess;
use App\Enums\SysAdmin\Authorisation\GroupPermissionsEnum;
use App\Models\Chat\SlackChannel;
use App\Models\Chat\StaffConversation;
use App\Models\SysAdmin\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Detach (INI-479, Raul 7 Dec 2026): a Verba admin moves one public Slack channel into Verba as an open V·Desk. The
 * conversation is made at once, closed and empty, and CopyDetachedSlackChannel fills it, archives the channel in
 * Slack and only then opens it. Starting again after a failure carries on with the same conversation.
 * Private channels and Slack DMs are never detached here.
 */
class DetachSlackChannel
{
    use AsAction;

    public string $commandSignature = 'slack:detach-channel {slackChannel : slack_channels id} {--by= : username of the Verba admin it is done as}';

    public string $commandDescription = 'Start, or start again, the Detach of a public Slack channel into Verba (INI-479)';

    /**
     * @return array{messages: int, files: int, members: int}
     */
    public static function preview(SlackChannel $channel): array
    {
        $copy = CopyDetachedSlackChannel::make();

        return [
            'messages' => $copy->copyable($channel)->count(),
            'files'    => \App\Models\Chat\SlackFile::whereIn('slack_message_id', $copy->copyable($channel)->select('id'))->where('is_private', false)->count(),
            'members'  => count($copy->peopleJoining($channel)),
        ];
    }

    public function handle(User $admin, SlackChannel $channel): StaffConversation
    {
        $this->ensureDetachable($admin, $channel);

        $claimed = DB::update(
            "update slack_channels set detach = coalesce(detach, '{}'::jsonb) || ?::jsonb
             where id = ? and (coalesce(detach->>'state', '') not in (?, ?)
               or (detach->>'state' = ? and coalesce(detach->>'heartbeat_at', detach->>'started_at')::timestamptz < ?))",
            [
                json_encode([
                    'state'        => CopyDetachedSlackChannel::STATE_COPYING,
                    'by_user_id'   => $admin->id,
                    'started_at'   => now()->toIso8601String(),
                    'heartbeat_at' => now()->toIso8601String(),
                    'before'       => self::preview($channel),
                    'reason'       => null,
                ]),
                $channel->id,
                CopyDetachedSlackChannel::STATE_COPYING,
                CopyDetachedSlackChannel::STATE_DONE,
                CopyDetachedSlackChannel::STATE_COPYING,
                now()->subMinutes(CopyDetachedSlackChannel::STALE_AFTER_MINUTES),
            ]
        );
        if (!$claimed) {
            throw ValidationException::withMessages(['slack_channel' => __('This channel is already being detached')]);
        }

        $conversation = $channel->staffConversation ?? StaffConversation::create([
            'group_id'           => $channel->group_id,
            'type'               => 'group',
            'name'               => $channel->name,
            'purpose'            => data_get($channel->data, 'purpose.value') ?: null,
            'is_open'            => false,
            'slack_channel_id'   => $channel->id,
            'created_by_user_id' => $admin->id,
        ]);

        CopyDetachedSlackChannel::dispatch($conversation->id);

        return $conversation;
    }

    private function ensureDetachable(User $admin, SlackChannel $channel): void
    {
        $refusal = match (true) {
            !$admin->authTo(GroupPermissionsEnum::VERBA_ADMIN->value)                         => __('Only Verba admins detach a Slack channel'),
            $channel->group_id !== $admin->group_id || !$channel->is_public || $channel->is_private || $channel->direct_type !== null || $channel->is_ignored || $channel->deleted_in_slack_at !== null
                                                                                               => __('Only public Slack channels can be detached'),
            $channel->detached_at !== null                                                    => __('This channel is already in Verba'),
            $channel->staffConversation !== null && $channel->detach === null                  => __('This channel belongs to a V·Desk connected to Slack'),
            (bool) data_get($channel->data, 'is_general')                                     => __('The general channel of the workspace cannot be archived'),
            !$channel->is_archived && !SlackWriteAccess::allows($admin)                       => __('Connect your Slack account first: the channel is archived in Slack as you'),
            default                                                                           => null,
        };
        if ($refusal) {
            throw ValidationException::withMessages(['slack_channel' => $refusal]);
        }
    }

    /**
     * What the confirm dialog shows before anything changes, and where a Detach already started stands.
     *
     * @return array{counts: array{messages: int, files: int, members: int}, detach: array<string, mixed>|null, ulid: string|null}
     */
    public function inPreview(SlackChannel $slackChannel, ActionRequest $request): array
    {
        abort_unless($request->user()->authTo(GroupPermissionsEnum::VERBA_ADMIN->value) && $slackChannel->group_id === $request->user()->group_id, 403);

        return ['counts' => self::preview($slackChannel), 'detach' => $slackChannel->detach, 'ulid' => $slackChannel->staffConversation?->ulid];
    }

    /**
     * @return array{ulid: string}
     */
    public function asController(SlackChannel $slackChannel, ActionRequest $request): array
    {
        return ['ulid' => $this->handle($request->user(), $slackChannel)->ulid];
    }

    public function asCommand(\Illuminate\Console\Command $command): int
    {
        $channel = SlackChannel::findOrFail((int) $command->argument('slackChannel'));
        $admin   = User::where('username', (string) $command->option('by'))->firstOrFail();
        $command->info('Detaching into V·Desk '.$this->handle($admin, $channel)->ulid.'; progress is in slack_channels.detach');

        return 0;
    }
}
