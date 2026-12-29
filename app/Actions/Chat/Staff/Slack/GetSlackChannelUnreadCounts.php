<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 21 Nov 2026 19:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Slack;

use App\Actions\Chat\Staff\StaffUnreadNumber;
use App\Models\Chat\SlackChannel;
use App\Models\Chat\SlackUser;
use App\Models\SysAdmin\User;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Unread messages per Slack channel for one person, in one query over the (slack_channel_id, ts) index. Counted like
 * the main stream: thread replies stay out unless also sent to the channel, and so do system lines, deleted messages
 * and the person's own messages. Each channel stops counting at CAP, as the list shows 99+.
 * In a public V·Desk the mentions are what is for the person alone, of the last DAYS days and also inside threads: whoever
 * mentions them, and replies in threads they wrote in. @here and @channel count there only when they are in it or starred it
 * (verba-platforms.md L28).
 */
class GetSlackChannelUnreadCounts
{
    use AsObject;

    public const int CAP = 100;

    public const int DAYS = 30;

    /**
     * $slackChannelIds must come from SlackChannel::visibleTo or privateVisibleTo: a read position outlives a channel turned private.
     *
     * @param  list<int>  $slackChannelIds
     * @return array<int, array{count: int, mentions: int, last_read_ts: string}>
     */
    public function handle(User $user, array $slackChannelIds): array
    {
        if ($slackChannelIds === []) {
            return [];
        }

        $mySlackIds   = SlackUser::where('user_id', $user->id)->pluck('slack_id')->all();
        $notMine      = $mySlackIds === [] ? '' : 'AND (m.slack_user_id IS NULL OR m.slack_user_id NOT IN ('.implode(',', array_fill(0, count($mySlackIds), '?')).'))';
        $system       = implode(',', array_fill(0, count(GetSlackChannelMessages::SYSTEM_SUBTYPES), '?'));
        $placeholders = implode(',', array_fill(0, count($slackChannelIds), '?'));
        $asArray      = fn (array $tags): string => '{'.implode(',', array_map(fn (string $tag) => '"'.$tag.'"', $tags)).'}';
        $myTags       = $asArray(array_map(fn (string $slackId) => '%<@'.$slackId.'>%', $mySlackIds));
        $everyoneTags = $asArray(['%<!channel>%', '%<!here>%']);

        $rows = DB::select(
            "SELECT r.slack_channel_id, r.last_read_ts, unread.count, unread.mine, unread.everyone FROM slack_channel_reads r
            CROSS JOIN LATERAL (
                SELECT count(*) AS count, count(*) FILTER (WHERE mentions_me) AS mine, count(*) FILTER (WHERE calls_everyone AND mentions_me IS NOT TRUE) AS everyone FROM (
                    SELECT m.text LIKE ANY (?::text[]) AS mentions_me, m.text LIKE ANY (?::text[]) AS calls_everyone FROM slack_messages m
                    WHERE m.slack_channel_id = r.slack_channel_id AND m.ts > r.last_read_ts AND m.deleted_at IS NULL
                    AND (m.thread_ts IS NULL OR m.thread_ts = m.ts OR m.subtype = 'thread_broadcast')
                    AND (m.subtype IS NULL OR m.subtype NOT IN ($system))
                    AND m.user_id IS DISTINCT FROM ?
                    $notMine
                    LIMIT ".self::CAP."
                ) capped
            ) unread
            WHERE r.user_id = ? AND r.slack_channel_id IN ($placeholders)",
            [$myTags, $everyoneTags, ...GetSlackChannelMessages::SYSTEM_SUBTYPES, $user->id, ...$mySlackIds, $user->id, ...$slackChannelIds]
        );

        $publicIds = SlackChannel::whereIn('id', $slackChannelIds)->where('is_public', true)->whereNull('direct_type')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $counted   = $publicIds === [] ? [] : array_flip(StaffUnreadNumber::countedPublicDeskIds($user));
        $forMe     = $this->forThePersonAlone($user, $publicIds, $mySlackIds, array_keys($counted));
        $isPublic  = array_flip($publicIds);

        return collect($rows)->mapWithKeys(function ($row) use ($counted, $forMe, $isPublic) {
            $id       = (int) $row->slack_channel_id;
            $everyone = !isset($isPublic[$id]) || isset($counted[$id]) ? (int) $row->everyone : 0;

            return [$id => ['count' => (int) $row->count, 'mentions' => $everyone + max((int) $row->mine, $forMe[$id] ?? 0), 'last_read_ts' => $row->last_read_ts]];
        })->all();
    }

    /**
     * @param  list<int>  $publicIds
     * @param  list<string>  $mySlackIds
     * @param  list<int>  $countedIds  where @here and @channel count, so a reply that also calls everyone in the channel is not counted twice
     * @return array<int, int> channel id => unread mentions and replies in the person's threads
     */
    private function forThePersonAlone(User $user, array $publicIds, array $mySlackIds, array $countedIds): array
    {
        if ($publicIds === []) {
            return [];
        }
        $unread = fn () => DB::table('slack_messages as m')
            ->join('slack_channel_reads as r', fn ($join) => $join->on('r.slack_channel_id', '=', 'm.slack_channel_id')->where('r.user_id', $user->id))
            ->whereIn('m.slack_channel_id', $publicIds)
            ->where('m.sent_at', '>=', now()->subDays(self::DAYS))
            ->whereColumn('m.ts', '>', 'r.last_read_ts')
            ->whereNull('m.deleted_at')
            ->where(fn ($query) => $query->whereNull('m.subtype')->orWhereIn('m.subtype', array_filter(NotifySlackMentions::SUBTYPES)))
            ->where(fn ($query) => $query->whereNull('m.user_id')->orWhere('m.user_id', '<>', $user->id))
            ->when($mySlackIds, fn ($query) => $query->where(fn ($query) => $query->whereNull('m.slack_user_id')->orWhereNotIn('m.slack_user_id', $mySlackIds)));
        $pattern  = $mySlackIds === [] ? null : '<@('.implode('|', array_map(fn (string $id) => preg_replace('/\W/', '', $id), $mySlackIds)).')[|>]';
        $mentions = $pattern === null ? collect() : $unread()->whereRaw("m.text like '%<@%'")->where('m.text', '~', $pattern)->pluck('m.slack_channel_id');
        $myThread = fn (string $column) => fn ($mine) => $mine->from('slack_messages as mine')
            ->whereColumn('mine.slack_channel_id', 'm.slack_channel_id')->whereColumn($column, 'm.thread_ts')->whereNull('mine.deleted_at')
            ->where(fn ($who) => $who->where('mine.user_id', $user->id)->when($mySlackIds, fn ($query) => $query->orWhereIn('mine.slack_user_id', $mySlackIds)));
        $replies  = $unread()->whereNotNull('m.thread_ts')->whereColumn('m.thread_ts', '<>', 'm.ts')
            ->when($pattern, fn ($query) => $query->whereRaw("coalesce(m.text, '') !~ ?", [$pattern]))
            ->when($countedIds, fn ($query) => $query->where(fn ($query) => $query->whereNull('m.subtype')->orWhere('m.subtype', '<>', 'thread_broadcast')
                ->orWhereNotIn('m.slack_channel_id', $countedIds)->orWhereRaw("coalesce(m.text, '') !~ '<!(channel|here)>'")))
            ->where(fn ($query) => $query->whereExists($myThread('mine.thread_ts'))->orWhereExists($myThread('mine.ts')))
            ->pluck('m.slack_channel_id');

        return $mentions->merge($replies)->countBy()->map(fn (int $count) => min($count, self::CAP))->all();
    }
}
