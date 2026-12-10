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
 * A private channel (INI-722) is moved only by an engineer on Raul's say-so, from the command (never the menu or a request):
 * it needs no Slack token, as the copy reads what aiku already holds, and it becomes an invite-only V·Desk with exactly the
 * people who read it today. Whoever starts it gains nothing. Nothing is posted or archived in Slack: a Slack owner does both.
 * Slack DMs are never detached here.
 */
class DetachSlackChannel
{
    use AsAction;

    public string $commandSignature = 'slack:detach-channel {slackChannel : slack_channels id} {--by= : username of the Verba admin it is done as} {--allow-missing-files : move a private channel although some of its files were never copied}';

    public string $commandDescription = 'Start, or start again, the Detach of a Slack channel into Verba: public (INI-479) or private (INI-722, engineers only)';

    /**
     * @return array{messages: int, files: int, files_missing: int, members: int, slack_members: int}
     */
    public static function preview(SlackChannel $channel): array
    {
        $copy = CopyDetachedSlackChannel::make();

        return [
            'files_missing' => (int) DB::table('slack_messages')
                ->crossJoin(DB::raw("jsonb_array_elements(case when jsonb_typeof(slack_messages.data->'files') = 'array' then slack_messages.data->'files' else '[]'::jsonb end) as listed(file)"))
                ->whereIn('slack_messages.id', $copy->copyable($channel)->select('id'))
                ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('slack_files')
                    ->whereRaw("slack_files.slack_id = listed.file->>'id'")
                    ->whereColumn('slack_files.slack_message_id', 'slack_messages.id')
                    ->where('slack_files.is_private', (bool) $channel->is_private)
                    ->where('slack_files.state', \App\Enums\CRM\Livechat\SlackFileStateEnum::COPIED))
                ->count(),
            'messages' => $copy->copyable($channel)->count(),
            'files'    => \App\Models\Chat\SlackFile::whereIn('slack_message_id', $copy->copyable($channel)->select('id'))->where('is_private', (bool) $channel->is_private)->count(),
            'members'       => count($copy->peopleJoining($channel)),
            'slack_members' => $channel->members()->count(),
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
                    'started_at'       => now()->toIso8601String(),
                    'first_started_at' => $channel->detach['first_started_at'] ?? now()->toIso8601String(),
                    'heartbeat_at' => now()->toIso8601String(),
                    'before'       => $channel->detached_at ? ($channel->detach['before'] ?? null) : self::preview($channel),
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

    private function ensureDetachable(User $mover, SlackChannel $channel): void
    {
        $refusal = match (true) {
            !$mover->authTo(GroupPermissionsEnum::VERBA_ADMIN->value)                         => __('Only Verba admins detach a Slack channel'),
            $channel->group_id !== $mover->group_id                                           => __('This channel is not in your group'),
            $channel->is_private                                                              => $this->privateRefusal($channel),
            $channel->group_id !== $mover->group_id || !$channel->is_public || $channel->direct_type !== null || $channel->is_ignored || $channel->deleted_in_slack_at !== null
                                                                                               => __('Only public Slack channels can be detached'),
            $channel->detached_at !== null                                                    => __('This channel is already in Verba'),
            $channel->staffConversation !== null && $channel->detach === null                  => __('This channel belongs to a V·Desk connected to Slack'),
            (bool) data_get($channel->data, 'is_general')                                     => __('The general channel of the workspace cannot be archived'),
            !$channel->is_archived && !SlackWriteAccess::allows($mover)                       => __('Connect your Slack account first: the channel is archived in Slack as you'),
            default                                                                           => null,
        };
        if ($refusal) {
            throw ValidationException::withMessages(['slack_channel' => $refusal]);
        }
    }

    /**
     * No membership or token is asked of whoever starts it (Raul, 10 Dec 2026): it reads only what aiku holds, writes nothing
     * to Slack, and they get no access from it. A run that stopped after the channel was hidden (detached_at, not done) is
     * started again here; a channel nobody can read in aiku would become a V·Desk nobody is in.
     */
    private function privateRefusal(SlackChannel $channel): ?string
    {
        return match (true) {
            $channel->direct_type !== null || $channel->is_public || $channel->is_ignored || $channel->deleted_in_slack_at !== null
                                                                                               => __('Only private Slack channels kept in aiku can be moved this way'),
            ($channel->detach['state'] ?? null) === CopyDetachedSlackChannel::STATE_DONE       => __('This channel is already in Verba'),
            $channel->staffConversation !== null && $channel->detach === null                  => __('This channel belongs to a V·Desk connected to Slack'),
            $channel->detached_at === null && CopyDetachedSlackChannel::make()->peopleJoining($channel) === []
                                                                                               => __('Nobody reads this channel in aiku, so nobody would be in its V·Desk'),
            default                                                                           => null,
        };
    }

    /**
     * What the confirm dialog shows before anything changes, and where a Detach already started stands.
     *
     * @return array{counts: array{messages: int, files: int, members: int, slack_members: int}, detach: array<string, mixed>|null, ulid: string|null}
     */
    public function inPreview(SlackChannel $slackChannel, ActionRequest $request): array
    {
        abort_unless(!$slackChannel->is_private && $request->user()->authTo(GroupPermissionsEnum::VERBA_ADMIN->value) && $slackChannel->group_id === $request->user()->group_id, 403);

        return ['counts' => self::preview($slackChannel), 'detach' => $slackChannel->detach, 'ulid' => $slackChannel->staffConversation?->ulid];
    }

    /**
     * @return array{ulid: string}
     */
    public function asController(SlackChannel $slackChannel, ActionRequest $request): array
    {
        abort_if($slackChannel->is_private, 403);

        return ['ulid' => $this->handle($request->user(), $slackChannel)->ulid];
    }

    public function asCommand(\Illuminate\Console\Command $command): int
    {
        $channel = SlackChannel::findOrFail((int) $command->argument('slackChannel'));
        $admin   = User::where('username', (string) $command->option('by'))->firstOrFail();
        if ($channel->is_private && $channel->detached_at === null) {
            $counts = self::preview($channel);
            $command->info(json_encode($counts));
            if ($counts['files_missing'] > 0 && !$command->option('allow-missing-files')) {
                $command->error("{$counts['files_missing']} files of this channel were never copied: run slack:copy-message-files --private first, or pass --allow-missing-files");

                return 1;
            }
        }
        $command->info('Detaching into V·Desk '.$this->handle($admin, $channel)->ulid.'; progress is in slack_channels.detach');

        return 0;
    }
}
