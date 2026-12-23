<?php

/*
 * Author Louis Perez
 * Created on 23-12-2026-10h-00m
 * Github: https://github.com/louis-perez
 * Copyright: 2026
*/

namespace App\Actions\Chat\Staff\Slack;

use App\Actions\Chat\Staff\UI\ShowStaffSlackChannels;
use App\Events\BroadcastSlackChannelRead;
use App\Models\Chat\SlackChannel;
use App\Models\SysAdmin\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Takes a Slack direct or group chat out of one person's list, read, until a newer message comes (verba-platforms.md L21).
 * Slack itself is not told: the person stays in the chat there.
 */
class ArchiveSlackDirect
{
    use AsAction;

    private const string SETTING = 'slack_directs_archived';

    public function authorize(ActionRequest $request): bool
    {
        $slackChannel = $request->route('slackChannel');

        return $slackChannel->direct_type !== null
            && $slackChannel->isReadableBy($request->user())
            && ShowStaffSlackChannels::notesToSelfIds([$slackChannel->id], $request->user()) === [];
    }

    /**
     * Written in one statement, so a settings change saved at the same moment is not lost.
     */
    public function handle(User $user, SlackChannel $slackChannel): void
    {
        MarkSlackChannelRead::make()->upToNow($user, [$slackChannel->id]);
        DB::update(
            "UPDATE users SET settings = jsonb_set(
                CASE WHEN jsonb_typeof(settings) = 'object' THEN settings ELSE '{}'::jsonb END,
                '{".self::SETTING."}',
                CASE WHEN jsonb_typeof(settings->'".self::SETTING."') = 'object' THEN settings->'".self::SETTING."' ELSE '{}'::jsonb END || jsonb_build_object(?::text, ?::text)
            ) WHERE id = ?",
            [(string) $slackChannel->id, now()->toIso8601ZuluString('microsecond'), $user->id]
        );
        BroadcastSlackChannelRead::dispatch($user->id, [$slackChannel->id], isArchived: true);
    }

    public static function isHidden(User $user, int $slackChannelId, ?string $lastMessageAt): bool
    {
        $archivedAt = Arr::get((array) Arr::get($user->settings ?? [], self::SETTING, []), $slackChannelId);

        return $archivedAt !== null && ($lastMessageAt === null || Carbon::parse($lastMessageAt)->lte(Carbon::parse($archivedAt)));
    }

    public function asController(SlackChannel $slackChannel, ActionRequest $request): array
    {
        $this->handle($request->user(), $slackChannel);

        return ['ok' => true];
    }
}
