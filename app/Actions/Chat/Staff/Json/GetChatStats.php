<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 20:40:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Json;

use App\Actions\Chat\Staff\Slack\GetSlackChannelMessages;
use App\Models\Chat\SlackChannel;
use App\Models\Chat\SlackMessage;
use App\Models\Chat\SlackUser;
use App\Models\Chat\StaffConversation;
use App\Models\Chat\StaffMessage;
use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Usage stats of one Verba conversation or Slack V·Desk (INI-607): when people chat, how much, streaks and who
 * writes most. Counts only, never message text, for the people who can read the conversation (a person who left
 * sees it up to when they left). Deleted messages, call entries and Slack bots and system notices are left out.
 * Everything is grouped in SQL in the viewer's timezone; only the per-day totals come back to PHP for the streaks.
 */
class GetChatStats
{
    use AsAction;

    public const array RANGES = ['7d', '30d', 'all'];

    public const int BURST_GAP_MINUTES = 10;

    public const int TOP_PEOPLE = 8;

    private const string WORDS_SQL = "case when coalesce(btrim(%s), '') = '' then 0 else coalesce(array_length(regexp_split_to_array(btrim(%s), '\\s+'), 1), 0) end";

    public function authorize(ActionRequest $request): bool
    {
        $slackChannel = $request->route('slackChannel');

        return $slackChannel instanceof SlackChannel
            ? $slackChannel->isReadableBy($request->user())
            : $request->route('staffConversation')->canBeAccessedBy($request->user());
    }

    public function rules(): array
    {
        return [
            'range' => ['sometimes', 'string', 'in:'.implode(',', self::RANGES)],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function handle(Builder $messages, string $timeColumn, string $textColumn, string $authorColumn, string $timezone, string $range, callable $people): array
    {
        $local = "({$timeColumn} at time zone '".str_replace("'", '', $timezone)."')";
        $words = sprintf(self::WORDS_SQL, $textColumn, $textColumn);
        $from  = match ($range) {
            '7d'    => Carbon::now($timezone)->startOfDay()->subDays(6),
            '30d'   => Carbon::now($timezone)->startOfDay()->subDays(29),
            default => null,
        };

        $base = $messages->when($from, fn (Builder $query) => $query->where($timeColumn, '>=', $from));

        $days = (clone $base)->toBase()
            ->selectRaw("({$local})::date as day, count(*) as messages, sum({$words}) as words")
            ->groupByRaw('1')->orderByRaw('1')->get()
            ->map(fn ($row) => ['day' => (string) $row->day, 'messages' => (int) $row->messages, 'words' => (int) $row->words])->all();

        $hours = (clone $base)->toBase()
            ->selectRaw("extract(isodow from {$local})::int as weekday, extract(hour from {$local})::int as hour, count(*) as messages")
            ->groupByRaw('1, 2')->get()
            ->map(fn ($row) => [(int) $row->weekday, (int) $row->hour, (int) $row->messages])->all();

        $byAuthor = (clone $base)->toBase()
            ->selectRaw("{$authorColumn} as author, count(*) as messages, sum({$words}) as words")
            ->whereNotNull(DB::raw($authorColumn))
            ->groupByRaw('1')->orderByDesc('messages')->get();

        $burstQuery = (clone $base)->toBase()->selectRaw("{$timeColumn} as at, case when {$timeColumn} - lag({$timeColumn}) over (order by {$timeColumn}) <= interval '".self::BURST_GAP_MINUTES." minutes' then 0 else 1 end as starts");
        $burst      = DB::query()
            ->fromSub(DB::query()->fromSub($burstQuery, 'gaps')->selectRaw('at, sum(starts) over (order by at) as burst'), 'bursts')
            ->selectRaw('count(*) as messages, min(at) as started_at, max(at) as ended_at')
            ->groupBy('burst')->orderByDesc('messages')->orderByDesc('started_at')->first();

        $activeDays = array_column($days, 'day');
        $busiest    = collect($days)->sortByDesc('messages')->first();

        return [
            'range'       => $range,
            'timezone'    => $timezone,
            'from'        => $from?->toDateString() ?? ($activeDays[0] ?? null),
            'to'          => Carbon::now($timezone)->toDateString(),
            'messages'    => array_sum(array_column($days, 'messages')),
            'words'       => array_sum(array_column($days, 'words')),
            'people'      => $byAuthor->count(),
            'active_days' => count($activeDays),
            'busiest_day' => $busiest,
            'streak'      => $this->currentStreak($activeDays, Carbon::now($timezone)),
            'best_streak' => $this->bestStreak($activeDays),
            'longest_burst' => $burst && $burst->messages > 1 ? [
                'messages'   => (int) $burst->messages,
                'minutes'    => (int) round(Carbon::parse($burst->started_at)->diffInMinutes(Carbon::parse($burst->ended_at))),
                'started_at' => Carbon::parse($burst->started_at)->toIso8601String(),
            ] : null,
            'days'        => $days,
            'hours'       => $hours,
            'top_people'  => $people($byAuthor->take(self::TOP_PEOPLE)->map(fn ($row) => ['author' => $row->author, 'messages' => (int) $row->messages, 'words' => (int) $row->words])->values()->all()),
        ];
    }

    /**
     * @param  list<string>  $activeDays  sorted Y-m-d
     */
    private function currentStreak(array $activeDays, Carbon $now): int
    {
        $active = array_flip($activeDays);
        $day    = $now->copy()->startOfDay();
        if (!isset($active[$day->toDateString()])) {
            $day->subDay();
        }
        $streak = 0;
        while (isset($active[$day->toDateString()])) {
            $streak++;
            $day->subDay();
        }

        return $streak;
    }

    /**
     * @param  list<string>  $activeDays  sorted Y-m-d
     */
    private function bestStreak(array $activeDays): int
    {
        $best = $run = 0;
        $previous = null;
        foreach ($activeDays as $day) {
            $date     = Carbon::parse($day);
            $run      = $previous && $previous->copy()->addDay()->isSameDay($date) ? $run + 1 : 1;
            $best     = max($best, $run);
            $previous = $date;
        }

        return $best;
    }

    /**
     * @return array<string, mixed>
     */
    public function asController(StaffConversation $staffConversation, ActionRequest $request): array
    {
        $viewer = $request->user();
        $leftAt = $staffConversation->leftAtFor($viewer);

        $messages = StaffMessage::query()
            ->where('staff_conversation_id', $staffConversation->id)
            ->whereNull('staff_call_id')
            ->when($leftAt, fn (Builder $query) => $query->where('created_at', '<=', $leftAt));

        return $this->handle($messages, 'created_at', 'body', 'user_id', $viewer->timezone_name, $request->validated('range', '30d'), function (array $rows) {
            $users = User::whereIn('id', array_column($rows, 'author'))->get()->keyBy('id');

            return array_map(fn (array $row) => $this->person($users->get($row['author']), null, $row), $rows);
        });
    }

    /**
     * Not asController, so authorize() does not run by itself (.ai/rules/actions.md): validate() runs it and the rules.
     *
     * @return array<string, mixed>
     */
    public function inSlackChannel(SlackChannel $slackChannel, ActionRequest $request): array
    {
        $viewer = $request->user();
        $request->validate();
        $range = $request->validated('range', '30d');

        return $this->handle($this->slackMessages($slackChannel), 'sent_at', 'text', 'slack_user_id', $viewer->timezone_name, $range, function (array $rows) {
            $slackUsers = SlackUser::whereIn('slack_id', array_column($rows, 'author'))->get()->keyBy('slack_id');
            $users      = User::whereIn('id', $slackUsers->pluck('user_id')->filter())->get()->keyBy('id');

            return array_map(function (array $row) use ($slackUsers, $users) {
                $slackUser = $slackUsers->get($row['author']);

                return $this->person($slackUser?->user_id ? $users->get($slackUser->user_id) : null, $slackUser, $row);
            }, $rows);
        });
    }

    private function slackMessages(SlackChannel $slackChannel): Builder
    {
        return SlackMessage::query()
            ->where('slack_channel_id', $slackChannel->id)
            ->whereNotNull('slack_user_id')
            ->where(fn (Builder $query) => $query->whereNull('subtype')->orWhereNotIn('subtype', [...GetSlackChannelMessages::SYSTEM_SUBTYPES, 'bot_message']))
            ->whereNotIn('slack_user_id', SlackUser::where('is_bot', true)->select('slack_id'));
    }

    /**
     * @param  array{author: mixed, messages: int, words: int}  $row
     * @return array{name: string, avatar: array<string, mixed>|null, messages: int, words: int}
     */
    private function person(?User $user, ?SlackUser $slackUser, array $row): array
    {
        return [
            'name'     => $user?->chatName() ?? $slackUser?->display_name ?: ($slackUser?->real_name ?: ($slackUser?->name ?? __('Someone'))),
            'avatar'   => $user?->image_id ? User::chatAvatarOf($user->imageSources(0, 48)) : null,
            'messages' => $row['messages'],
            'words'    => $row['words'],
        ];
    }
}
