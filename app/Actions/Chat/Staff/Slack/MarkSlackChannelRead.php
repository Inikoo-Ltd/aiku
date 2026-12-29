<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 21 Nov 2026 19:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Slack;

use App\Models\Chat\SlackUser;
use App\Models\Chat\SlackMessage;
use App\Models\Chat\SlackChannelMember;
use App\Actions\Chat\Staff\PushSlackDirectMessage;
use App\Actions\Chat\Staff\StaffUnreadNumber;
use App\Events\BroadcastSlackChannelRead;
use App\Models\Chat\SlackChannel;
use App\Models\SysAdmin\User;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * A person's read position in a Slack channel, kept by aiku and independent of Slack's own. It only moves forward.
 */
class MarkSlackChannelRead
{
    use AsAction;

    private const string NOW_TS = "to_char(extract(epoch FROM now()), 'FM9999999999.000000')";

    public function authorize(ActionRequest $request): bool
    {
        return $request->route('slackChannel')->isReadableBy($request->user());
    }

    public function rules(): array
    {
        return [
            'ts' => ['sometimes', 'nullable', 'string', 'regex:/^\d{10}\.\d{6}$/'],
        ];
    }

    public function handle(User $user, SlackChannel $slackChannel, ?string $ts = null): void
    {
        if ($ts === null || $this->isNewestInStream($slackChannel, $ts)) {
            $this->upToNow($user, [$slackChannel->id]);

            return;
        }

        DB::statement(
            "INSERT INTO slack_channel_reads (user_id, slack_channel_id, last_read_ts, created_at, updated_at)
            SELECT ?, ?, least(?, coalesce((SELECT m.ts FROM slack_messages m WHERE m.slack_channel_id = ? ORDER BY m.ts DESC LIMIT 1), ".self::NOW_TS.')), now(), now()
            ON CONFLICT (user_id, slack_channel_id) DO UPDATE SET last_read_ts = greatest(slack_channel_reads.last_read_ts, excluded.last_read_ts), updated_at = now()',
            [$user->id, $slackChannel->id, $ts, $slackChannel->id]
        );
        StaffUnreadNumber::forgetSlack($user->id);
    }

    /**
     * An app that read up to the newest message on screen has also seen the replies the channel shows under its threads,
     * which are newer than that message: without them their number would stay (verba-platforms.md L28).
     */
    private function isNewestInStream(SlackChannel $slackChannel, string $ts): bool
    {
        return !DB::table('slack_messages')->where('slack_channel_id', $slackChannel->id)->where('ts', '>', $ts)->whereNull('deleted_at')
            ->where(fn ($query) => $query->whereNull('thread_ts')->orWhereColumn('thread_ts', 'ts')->orWhere('subtype', 'thread_broadcast'))
            ->exists();
    }

    /**
     * Someone without a read position in the channel starts just before this new message, so the first message of a new
     * chat is unread and older ones, brought over later, never are. Only for people who already have a position somewhere:
     * whoever never opened Verba finds every chat read the first time, not weeks of messages read in Slack long ago.
     * Without $userIds: every member.
     *
     * @param list<int>|null $userIds
     */
    public static function startBefore(SlackMessage $message, ?array $userIds = null): void
    {
        if ($message->sent_at->lt(now()->subMinutes(PushSlackDirectMessage::LATE_MINUTES))) {
            return;
        }
        $userIds ??= SlackUser::whereIn('slack_id', SlackChannelMember::where('slack_channel_id', $message->slack_channel_id)->select('slack_user_id'))
            ->whereNotNull('user_id')->pluck('user_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $userIds = DB::table('slack_channel_reads')->whereIn('user_id', $userIds)->distinct()->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        if ($userIds === []) {
            return;
        }
        [$seconds, $fraction] = explode('.', $message->ts.'.0');
        $justBefore           = (int) $seconds * 1000000 + (int) str_pad(substr($fraction, 0, 6), 6, '0') - 1;
        $before               = sprintf('%010d.%06d', intdiv($justBefore, 1000000), $justBefore % 1000000);

        DB::table('slack_channel_reads')->insertOrIgnore(array_map(fn (int $userId) => [
            'user_id' => $userId, 'slack_channel_id' => $message->slack_channel_id, 'last_read_ts' => $before, 'created_at' => now(), 'updated_at' => now(),
        ], $userIds));
    }

    /**
     * Read up to the newest message of each channel, in one statement. $onlyMissing gives a channel seen for the
     * first time a position, so it opens with nothing unread instead of its whole history.
     *
     * @param  list<int>  $slackChannelIds
     */
    public function upToNow(User $user, array $slackChannelIds, bool $onlyMissing = false): void
    {
        if ($slackChannelIds === []) {
            return;
        }

        $placeholders = implode(',', array_fill(0, count($slackChannelIds), '?'));
        $onConflict   = $onlyMissing
            ? 'DO NOTHING'
            : 'DO UPDATE SET last_read_ts = greatest(slack_channel_reads.last_read_ts, excluded.last_read_ts), updated_at = now()';

        DB::statement(
            "INSERT INTO slack_channel_reads (user_id, slack_channel_id, last_read_ts, created_at, updated_at)
            SELECT ?, c.id, coalesce((SELECT m.ts FROM slack_messages m WHERE m.slack_channel_id = c.id ORDER BY m.ts DESC LIMIT 1), ".self::NOW_TS."), now(), now()
            FROM slack_channels c WHERE c.id IN ($placeholders)
            ON CONFLICT (user_id, slack_channel_id) $onConflict",
            [$user->id, ...$slackChannelIds]
        );
        StaffUnreadNumber::forgetSlack($user->id);
    }

    public function asController(SlackChannel $slackChannel, ActionRequest $request): array
    {
        $this->handle($request->user(), $slackChannel, $request->validated('ts'));
        BroadcastSlackChannelRead::dispatch($request->user()->id, [$slackChannel->id], $request->validated('ts'));

        return ['ok' => true];
    }

    /**
     * Every V·Desk the person may read, private ones too, or with only=directs their Slack direct and group chats.
     */
    public function inAllChannels(ActionRequest $request): array
    {
        $user = $request->user();
        if ($request->input('only') === 'directs') {
            $directs = SlackChannel::directVisibleTo($user)->pluck('id')->all();
            $this->upToNow($user, $directs);
            foreach (array_chunk($directs, 500) as $channelIds) {
                BroadcastSlackChannelRead::dispatch($user->id, $channelIds);
            }

            return ['ok' => true];
        }

        $this->upToNow($user, SlackChannel::readableBy($user)->whereNull('direct_type')->pluck('id')->all());
        BroadcastSlackChannelRead::dispatch($user->id, null);

        return ['ok' => true];
    }
}
