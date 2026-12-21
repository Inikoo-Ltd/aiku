<?php

/*
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Slack;

use App\Actions\Chat\Staff\StaffUnreadNumber;
use App\Models\Chat\SlackChannel;
use App\Models\Chat\SlackMessage;
use App\Models\Chat\SlackUser;
use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class MarkSlackChannelUnread
{
    use AsAction;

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

    /**
     * @return array{unread_count: int, unread_mentions: int, last_read_ts: string|null}
     */
    public function handle(User $user, SlackChannel $slackChannel, ?string $ts = null): array
    {
        $ts ??= $this->newestCountedTs($user, $slackChannel);

        if ($ts !== null) {
            DB::table('slack_channel_reads')->upsert(
                [['user_id' => $user->id, 'slack_channel_id' => $slackChannel->id, 'last_read_ts' => self::justBefore($ts), 'created_at' => now(), 'updated_at' => now()]],
                ['user_id', 'slack_channel_id'],
                ['last_read_ts', 'updated_at']
            );
            StaffUnreadNumber::forgetSlack($user->id);
        }

        $counts = GetSlackChannelUnreadCounts::make()->handle($user, [$slackChannel->id])[$slackChannel->id] ?? null;

        return [
            'unread_count'    => $counts['count'] ?? 0,
            'unread_mentions' => $counts['mentions'] ?? 0,
            'last_read_ts'    => $counts['last_read_ts'] ?? null,
        ];
    }

    public static function justBefore(string $ts): string
    {
        [$seconds, $micros] = explode('.', $ts);
        $total              = (int) $seconds * 1_000_000 + (int) $micros - 1;

        return sprintf('%d.%06d', intdiv($total, 1_000_000), $total % 1_000_000);
    }

    private function newestCountedTs(User $user, SlackChannel $slackChannel): ?string
    {
        $mySlackIds = SlackUser::where('user_id', $user->id)->pluck('slack_id')->all();

        return SlackMessage::query()
            ->where('slack_channel_id', $slackChannel->id)
            ->whereNull('deleted_at')
            ->where(fn (Builder $query) => $query->whereNull('thread_ts')->orWhereColumn('thread_ts', 'ts')->orWhere('subtype', 'thread_broadcast'))
            ->where(fn (Builder $query) => $query->whereNull('subtype')->orWhereNotIn('subtype', GetSlackChannelMessages::SYSTEM_SUBTYPES))
            ->where(fn (Builder $query) => $query->whereNull('user_id')->orWhere('user_id', '<>', $user->id))
            ->when($mySlackIds !== [], fn (Builder $query) => $query->where(fn (Builder $query) => $query->whereNull('slack_user_id')->orWhereNotIn('slack_user_id', $mySlackIds)))
            ->orderByDesc('ts')
            ->value('ts');
    }

    /**
     * @return array{unread_count: int, unread_mentions: int, last_read_ts: string|null}
     */
    public function asController(SlackChannel $slackChannel, ActionRequest $request): array
    {
        $ts = $request->validated('ts');
        if ($ts !== null && !SlackMessage::where('slack_channel_id', $slackChannel->id)->where('ts', $ts)->exists()) {
            abort(404);
        }

        return $this->handle($request->user(), $slackChannel, $ts);
    }
}
