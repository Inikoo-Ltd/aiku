<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 26 Nov 2026 04:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\UI;

use App\Actions\Chat\Staff\Slack\SlackWorkspace;
use App\Actions\Chat\Staff\Slack\Write\SlackWriteAccess;
use App\Models\Chat\StaffConversation;
use App\Actions\OrgAction;
use App\Actions\UI\WithInertia;
use App\InertiaTable\InertiaTable;
use App\Models\Chat\SlackChannel;
use App\Models\Chat\SlackConnection;
use App\Models\Chat\SlackUser;
use App\Enums\SysAdmin\Authorisation\RolesEnum;
use App\Models\Helpers\Ticket;
use App\Models\SysAdmin\Group;
use App\Models\SysAdmin\User;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use Spatie\QueryBuilder\AllowedFilter;

class ShowStaffChatReports extends OrgAction
{
    use AsAction;
    use WithInertia;

    public const array PERIODS = [7, 30, 90];

    public const int MIN_CALL_PEOPLE = 3;

    private int $days = 30;

    private string $by = 'day';

    public function authorize(ActionRequest $request): bool
    {
        return $request->user()->hasGroupAccess();
    }

    public function rules(): array
    {
        return [
            'days' => ['sometimes', 'integer', 'in:'.implode(',', self::PERIODS)],
            'by'   => ['sometimes', 'string', 'in:day,week'],
            'joining_status' => ['sometimes', 'string', Rule::in(['connected', 'not_connected', ...self::CONNECTED_STATUSES, ...self::NOT_CONNECTED_STATUSES])],
        ];
    }

    public function asController(ActionRequest $request): Group
    {
        $this->initialisationFromGroup(app('group'), $request);
        $this->days = (int) $request->query('days', 30);
        $this->by   = $request->query('by', $this->days > 30 ? 'week' : 'day');

        return $this->group;
    }

    /**
     * @return array{from: Carbon, to: Carbon, previous_from: Carbon}
     */
    public function window(int $days, ?Carbon $now = null): array
    {
        $to   = ($now ?? now())->copy();
        $from = $to->copy()->subDays($days - 1)->startOfDay();

        return ['from' => $from, 'to' => $to, 'previous_from' => $from->copy()->subDays($days)];
    }

    public function handle(Group $group, int $days, string $by, ?Carbon $now = null): array
    {
        $window = $this->window($days, $now);

        return [
            'days'     => $days,
            'by'       => $by,
            'from'     => $window['from']->toIso8601String(),
            'to'       => $window['to']->toIso8601String(),
            'current'  => $this->totals($group, $window['from'], $window['to']),
            'previous' => $this->totals($group, $window['previous_from'], $window['from']),
            'series'   => $this->series($group, $window['from'], $window['to'], $by),
            'organisation_calls' => $this->organisationCalls($group, $window['from'], $window['to']),
        ];
    }

    private function slackChannelIds(Group $group): array
    {
        return SlackChannel::query()->kept()->where('group_id', $group->id)->pluck('id')->all();
    }

    private function allMessagesScope(): string
    {
        return 'from staff_messages m join staff_conversations c on c.id = m.staff_conversation_id
            where c.group_id = :group and m.staff_call_id is null and m.deleted_at is null
            and m.created_at >= :from and m.created_at < :to';
    }

    private function messageScope(): string
    {
        return $this->allMessagesScope().' and c.context_type is null';
    }

    private function workMessageCounts(): string
    {
        return "count(*) filter (where c.context_type = 'StaffTask') as task_messages,
            count(distinct m.user_id) filter (where c.context_type = 'StaffTask') as task_people,
            count(*) filter (where c.context_type <> 'StaffTask') as record_messages,
            count(distinct m.user_id) filter (where c.context_type <> 'StaffTask') as record_people";
    }

    /**
     * Answered calls by the organisations of the people in them. A row needs MIN_CALL_PEOPLE callers from each
     * organisation; the rest is added up in one row that always mixes several groups, so no small group can be
     * worked out from the totals on the page.
     *
     * @return array<int, array{organisations: array<int, string>|null, calls: int, minutes: int}>
     */
    private function organisationCalls(Group $group, Carbon $from, Carbon $to): array
    {
        $participants = DB::select(
            "select sc.id as call_id, p.user_id, employer.name as organisation,
                coalesce(extract(epoch from sc.ended_at - sc.answered_at), 0) as seconds
            from staff_calls sc
            join staff_call_participants p on p.staff_call_id = sc.id
            left join lateral (
                select o.name from user_has_models uhm
                join employees e on e.id = uhm.model_id and e.deleted_at is null
                join organisations o on o.id = e.organisation_id
                where uhm.user_id = p.user_id and uhm.model_type = 'Employee'
                order by (e.state = 'working') desc, e.id
                limit 1
            ) employer on true
            where sc.group_id = :group and sc.answered_at is not null and sc.started_at >= :from and sc.started_at < :to",
            ['group' => $group->id, 'from' => $from, 'to' => $to]
        );

        $groups = collect($participants)
            ->groupBy('call_id')
            ->groupBy(fn ($call) => $call->pluck('organisation')->map(fn ($name) => $name ?? '')->unique()->sort()->values()->toJson())
            ->map(function ($calls, string $key) {
                $people = $calls->flatten(1)->unique('user_id');

                return [
                    'organisations' => json_decode($key, true),
                    'calls'         => $calls->count(),
                    'seconds'       => $calls->sum(fn ($call) => (float) $call->first()->seconds),
                    'user_ids'      => $people->pluck('user_id')->all(),
                    'fewest_people' => $people->countBy(fn ($person) => $person->organisation ?? '')->min(),
                ];
            })
            ->sortByDesc('calls')
            ->values();

        [$shown, $hidden] = $groups->partition(
            fn (array $row) => !in_array('', $row['organisations'], true) && $row['fewest_people'] >= self::MIN_CALL_PEOPLE
        );

        while ($hidden->isNotEmpty() && $shown->isNotEmpty()
            && ($hidden->count() < 2 || $hidden->pluck('user_ids')->flatten()->unique()->count() < self::MIN_CALL_PEOPLE)) {
            $hidden->push($shown->pop());
        }

        if ($shown->isEmpty()) {
            return [];
        }

        $row = fn (?array $organisations, int $calls, float $seconds) => [
            'organisations' => $organisations,
            'calls'         => $calls,
            'minutes'       => (int) round($seconds / 60),
        ];

        $rows = $shown->map(fn (array $shownRow) => $row($shownRow['organisations'], $shownRow['calls'], $shownRow['seconds']))->values()->all();

        return $hidden->isEmpty() ? $rows : [...$rows, $row(null, $hidden->sum('calls'), $hidden->sum('seconds'))];
    }

    private function totals(Group $group, Carbon $from, Carbon $to): array
    {
        $bindings = ['group' => $group->id, 'from' => $from, 'to' => $to];

        $messages = DB::selectOne(
            "select count(*) as messages, count(distinct m.user_id) as people,
                count(distinct m.staff_conversation_id) as conversations,
                count(*) filter (where c.type = 'dm') as direct_messages
            ".$this->messageScope(),
            $bindings
        );

        $work = DB::selectOne('select '.$this->workMessageCounts().' '.$this->allMessagesScope(), $bindings);

        $reply = DB::selectOne(
            'select percentile_cont(0.5) within group (order by gap) as median_seconds, count(*) as replies from (
                select extract(epoch from lead(created_at) over (partition by conversation_id order by created_at) - created_at) as gap
                from (
                    select m.staff_conversation_id as conversation_id, m.created_at, m.user_id,
                        lag(m.user_id) over (partition by m.staff_conversation_id order by m.created_at) as previous_user_id
                    '.$this->messageScope().'
                ) as messages
                where previous_user_id is distinct from user_id
            ) as turns where gap is not null',
            $bindings
        );

        $calls = DB::selectOne(
            "with calls as (
                select sc.*, (select count(*) from staff_call_participants p where p.staff_call_id = sc.id) as people
                from staff_calls sc where sc.group_id = :group and sc.started_at >= :from and sc.started_at < :to
            )
            select count(*) as calls,
                count(*) filter (where outcome = 'answered') as answered,
                count(*) filter (where outcome = 'missed') as missed,
                count(*) filter (where outcome = 'declined') as declined,
                count(*) filter (where outcome = 'cancelled') as cancelled,
                count(*) filter (where kind = 'voice') as voice,
                count(*) filter (where kind = 'video') as video,
                count(*) filter (where kind = 'screen') as screen,
                count(*) filter (where people >= 3) as meetings,
                avg(people) filter (where answered_at is not null) as people_per_call,
                percentile_cont(0.5) within group (order by extract(epoch from answered_at - started_at)) filter (where answered_at is not null) as answer_seconds,
                percentile_cont(0.5) within group (order by extract(epoch from ended_at - answered_at)) filter (where answered_at is not null and ended_at is not null) as median_call_seconds,
                coalesce(sum(extract(epoch from ended_at - answered_at)) filter (where answered_at is not null and ended_at is not null), 0) as talk_seconds
            from calls",
            $bindings
        );

        $personSeconds = DB::selectOne(
            'select coalesce(sum(extract(epoch from coalesce(p.left_at, p.last_seen_at) - p.joined_at)), 0) as seconds
            from staff_call_participants p join staff_calls sc on sc.id = p.staff_call_id
            where sc.group_id = :group and p.joined_at >= :from and p.joined_at < :to',
            $bindings
        );

        $quality = DB::selectOne(
            "select count(*) as measured,
                sum((p.quality->'rtt_ms'->>'sum')::float) / nullif(sum((p.quality->'rtt_ms'->>'n')::float), 0) as rtt_ms,
                max((p.quality->'rtt_ms'->>'max')::float) as rtt_max_ms,
                sum((p.quality->'loss_pct'->>'sum')::float) / nullif(sum((p.quality->'loss_pct'->>'n')::float), 0) as loss_pct,
                count(*) filter (where p.quality->'paths' ?? 'relay' or p.quality->'paths' ?? 'tcp') as not_direct,
                sum((p.quality->>'poor_samples')::float) / nullif(sum((p.quality->>'samples')::float), 0) * 100 as poor_pct
            from staff_call_participants p join staff_calls sc on sc.id = p.staff_call_id
            where sc.group_id = :group and p.joined_at >= :from and p.joined_at < :to and p.quality is not null",
            $bindings
        );

        $slackChannelIds = $this->slackChannelIds($group);
        $slack           = $slackChannelIds
            ? DB::table('slack_messages')
                ->whereIn('slack_channel_id', $slackChannelIds)
                ->whereNull('deleted_at')
                ->where('sent_at', '>=', $from)
                ->where('sent_at', '<', $to)
                ->selectRaw('count(*) as messages, count(*) filter (where sent_from_aiku) as from_aiku, count(distinct coalesce(user_id::text, slack_user_id)) as people')
                ->first()
            : null;

        return [
            'messages'              => (int) $messages->messages,
            'people'                => (int) $messages->people,
            'conversations'         => (int) $messages->conversations,
            'direct_messages'       => (int) $messages->direct_messages,
            'group_messages'        => (int) $messages->messages - (int) $messages->direct_messages,
            'task_messages'         => (int) $work->task_messages,
            'record_messages'       => (int) $work->record_messages,
            'reply_median_seconds'  => $reply->median_seconds === null ? null : (int) round($reply->median_seconds),
            'calls'                 => (int) $calls->calls,
            'answered'              => (int) $calls->answered,
            'missed'                => (int) $calls->missed,
            'declined'              => (int) $calls->declined,
            'cancelled'             => (int) $calls->cancelled,
            'voice'                 => (int) $calls->voice,
            'video'                 => (int) $calls->video,
            'screen'                => (int) $calls->screen,
            'meetings'              => (int) $calls->meetings,
            'people_per_call'       => $calls->people_per_call === null ? null : round((float) $calls->people_per_call, 1),
            'answer_median_seconds' => $calls->answer_seconds === null ? null : (int) round($calls->answer_seconds),
            'call_median_seconds'   => $calls->median_call_seconds === null ? null : (int) round($calls->median_call_seconds),
            'talk_minutes'          => (int) round($calls->talk_seconds / 60),
            'person_minutes'        => (int) round($personSeconds->seconds / 60),
            'quality_measured'      => (int) $quality->measured,
            'quality_rtt_ms'        => $quality->rtt_ms === null ? null : (int) round($quality->rtt_ms),
            'quality_rtt_max_ms'    => $quality->rtt_max_ms === null ? null : (int) round($quality->rtt_max_ms),
            'quality_loss_pct'      => $quality->loss_pct === null ? null : round((float) $quality->loss_pct, 1),
            'quality_not_direct'    => (int) $quality->not_direct,
            'quality_poor_pct'      => $quality->poor_pct === null ? null : round((float) $quality->poor_pct, 1),
            'slack_messages'        => (int) ($slack->messages ?? 0),
            'slack_from_aiku'       => (int) ($slack->from_aiku ?? 0),
            'slack_people'          => (int) ($slack->people ?? 0),
        ];
    }

    private function series(Group $group, Carbon $from, Carbon $to, string $by): array
    {
        $buckets = [];
        for ($bucket = $from->copy()->startOf($by === 'week' ? 'week' : 'day'); $bucket < $to; $by === 'week' ? $bucket->addWeek() : $bucket->addDay()) {
            $buckets[] = $bucket->toDateString();
        }

        $bindings = ['group' => $group->id, 'from' => $from, 'to' => $to, 'by' => $by];

        $messages = collect(DB::select(
            'select date_trunc(:by, m.created_at)::date as bucket, count(*) as messages, count(distinct m.user_id) as people '.
            $this->messageScope().' group by 1',
            $bindings
        ))->keyBy(fn ($row) => (string) $row->bucket);

        $work = collect(DB::select(
            'select date_trunc(:by, m.created_at)::date as bucket, '.$this->workMessageCounts().' '.$this->allMessagesScope().' group by 1',
            $bindings
        ))->keyBy(fn ($row) => (string) $row->bucket);

        $calls = collect(DB::select(
            "select date_trunc(:by, started_at)::date as bucket, count(*) as calls,
                count(*) filter (where outcome = 'answered') as answered,
                count(*) filter (where outcome in ('missed', 'declined')) as missed,
                coalesce(sum(extract(epoch from ended_at - answered_at)) filter (where answered_at is not null and ended_at is not null), 0) as talk_seconds
            from staff_calls where group_id = :group and started_at >= :from and started_at < :to group by 1",
            $bindings
        ))->keyBy(fn ($row) => (string) $row->bucket);

        $slackChannelIds = $this->slackChannelIds($group);
        $slack           = $slackChannelIds
            ? DB::table('slack_messages')
                ->whereIn('slack_channel_id', $slackChannelIds)
                ->whereNull('deleted_at')
                ->where('sent_at', '>=', $from)
                ->where('sent_at', '<', $to)
                ->selectRaw('date_trunc(?, sent_at)::date as bucket, count(*) as messages, count(distinct coalesce(user_id::text, slack_user_id)) as people', [$by])
                ->groupByRaw('1')
                ->get()
                ->keyBy(fn ($row) => (string) $row->bucket)
            : collect();

        $typedWhere = collect(DB::select(
            "select date_trunc(:by, m.sent_at)::date as bucket,
                count(*) filter (where ch.direct_type is not null and m.sent_from_aiku) as dm_verba,
                count(*) filter (where ch.direct_type is not null and not m.sent_from_aiku) as dm_slack,
                count(*) filter (where ch.direct_type is null and m.sent_from_aiku) as desk_verba,
                count(*) filter (where ch.direct_type is null and not m.sent_from_aiku) as desk_slack
            from slack_messages m join slack_channels ch on ch.id = m.slack_channel_id
            where ch.group_id = :group and m.deleted_at is null and m.sent_at >= :from and m.sent_at < :to group by 1",
            $bindings
        ))->keyBy(fn ($row) => (string) $row->bucket);

        return [
            'buckets'        => $buckets,
            'slack_dm_verba'   => array_map(fn ($bucket) => (int) ($typedWhere[$bucket]->dm_verba ?? 0), $buckets),
            'slack_dm_slack'   => array_map(fn ($bucket) => (int) ($typedWhere[$bucket]->dm_slack ?? 0), $buckets),
            'slack_desk_verba' => array_map(fn ($bucket) => (int) ($typedWhere[$bucket]->desk_verba ?? 0), $buckets),
            'slack_desk_slack' => array_map(fn ($bucket) => (int) ($typedWhere[$bucket]->desk_slack ?? 0), $buckets),
            'messages'       => array_map(fn ($bucket) => (int) ($messages[$bucket]->messages ?? 0), $buckets),
            'people'         => array_map(fn ($bucket) => (int) ($messages[$bucket]->people ?? 0), $buckets),
            'task_messages' => array_map(fn ($bucket) => (int) ($work[$bucket]->task_messages ?? 0), $buckets),
            'task_people' => array_map(fn ($bucket) => (int) ($work[$bucket]->task_people ?? 0), $buckets),
            'record_messages' => array_map(fn ($bucket) => (int) ($work[$bucket]->record_messages ?? 0), $buckets),
            'record_people' => array_map(fn ($bucket) => (int) ($work[$bucket]->record_people ?? 0), $buckets),
            'slack_messages' => array_map(fn ($bucket) => (int) ($slack[$bucket]->messages ?? 0), $buckets),
            'slack_people'   => array_map(fn ($bucket) => (int) ($slack[$bucket]->people ?? 0), $buckets),
            'calls'          => array_map(fn ($bucket) => (int) ($calls[$bucket]->calls ?? 0), $buckets),
            'answered'       => array_map(fn ($bucket) => (int) ($calls[$bucket]->answered ?? 0), $buckets),
            'missed'         => array_map(fn ($bucket) => (int) ($calls[$bucket]->missed ?? 0), $buckets),
            'talk_minutes'   => array_map(fn ($bucket) => (int) round(($calls[$bucket]->talk_seconds ?? 0) / 60), $buckets),
        ];
    }

    public function people(Group $group, Carbon $from, Carbon $to, string $prefix = 'people'): LengthAwarePaginator
    {
        InertiaTable::updateQueryBuilderParameters($prefix);

        $slackChannelIds = $this->slackChannelIds($group) ?: [0];
        $range           = [$from, $to];

        $allMessages = fn ($query) => $query->from('staff_messages')
            ->join('staff_conversations', 'staff_conversations.id', '=', 'staff_messages.staff_conversation_id')
            ->whereColumn('staff_messages.user_id', 'users.id')
            ->where('staff_conversations.group_id', $group->id)
            ->whereNull('staff_messages.staff_call_id')
            ->whereNull('staff_messages.deleted_at')
            ->whereBetween('staff_messages.created_at', $range);
        $messages     = fn ($query) => $allMessages($query)->whereNull('staff_conversations.context_type');
        $workMessages = fn ($query) => $allMessages($query)->whereNotNull('staff_conversations.context_type');
        $participations = fn ($query) => $query->from('staff_call_participants')
            ->join('staff_calls', 'staff_calls.id', '=', 'staff_call_participants.staff_call_id')
            ->whereColumn('staff_call_participants.user_id', 'users.id')
            ->where('staff_calls.group_id', $group->id)
            ->whereBetween('staff_call_participants.joined_at', $range);
        $slackMessages = fn ($query) => $query->from('slack_messages')
            ->whereColumn('slack_messages.user_id', 'users.id')
            ->whereIn('slack_messages.slack_channel_id', $slackChannelIds)
            ->whereNull('slack_messages.deleted_at')
            ->whereBetween('slack_messages.sent_at', $range);

        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(fn ($where) => $where->whereStartWith('users.contact_name', $value)->orWhereStartWith('users.username', $value));
        });

        return QueryBuilder::for(User::class)
            ->where('users.group_id', $group->id)
            ->where(fn ($query) => $query->whereExists($allMessages)->orWhereExists($participations)->orWhereExists($slackMessages))
            ->select(['users.id', 'users.username', 'users.contact_name'])
            ->selectSub(fn ($query) => $messages($query)->selectRaw('count(*)'), 'messages')
            ->selectSub(fn ($query) => $workMessages($query)->selectRaw('count(*)'), 'work_messages')
            ->selectSub(fn ($query) => $messages($query)->selectRaw('count(distinct staff_messages.staff_conversation_id)'), 'conversations')
            ->selectSub(fn ($query) => $query->from('staff_calls')->whereColumn('staff_calls.started_by_user_id', 'users.id')->where('staff_calls.group_id', $group->id)->whereBetween('staff_calls.started_at', $range)->selectRaw('count(*)'), 'calls_started')
            ->selectSub(fn ($query) => $participations($query)->selectRaw('count(*)'), 'calls')
            ->selectSub(fn ($query) => $participations($query)->selectRaw('coalesce(round(sum(extract(epoch from coalesce(staff_call_participants.left_at, staff_call_participants.last_seen_at) - staff_call_participants.joined_at)) / 60), 0)::int'), 'call_minutes')
            ->selectSub(fn ($query) => $participations($query)->selectRaw("round(sum((staff_call_participants.quality->'rtt_ms'->>'sum')::float) / nullif(sum((staff_call_participants.quality->'rtt_ms'->>'n')::float), 0))::int"), 'call_delay_ms')
            ->selectSub(fn ($query) => $participations($query)->selectRaw("round((sum((staff_call_participants.quality->'loss_pct'->>'sum')::float) / nullif(sum((staff_call_participants.quality->'loss_pct'->>'n')::float), 0))::numeric, 1)"), 'call_loss_pct')
            ->selectSub(fn ($query) => $participations($query)->selectRaw("round(coalesce(sum((staff_call_participants.quality->'received_audio_kbps'->>'sum')::float) / nullif(sum((staff_call_participants.quality->'received_audio_kbps'->>'n')::float), 0), 0) + coalesce(sum((staff_call_participants.quality->'received_video_kbps'->>'sum')::float) / nullif(sum((staff_call_participants.quality->'received_video_kbps'->>'n')::float), 0), 0))::int"), 'call_kbps')
            ->selectSub(fn ($query) => $slackMessages($query)->selectRaw('count(*)'), 'slack_messages')
            ->defaultSort('-messages')
            ->allowedSorts(['contact_name', 'messages', 'work_messages', 'conversations', 'calls_started', 'calls', 'call_minutes', 'call_delay_ms', 'call_loss_pct', 'call_kbps', 'slack_messages'])
            ->allowedFilters([$globalSearch])
            ->withPaginator($prefix, tableName: request()->route()?->getName())
            ->withQueryString();
    }

    public const array CONNECTED_STATUSES = ['main_private', 'main_channels', 'other_workspace'];

    public const array NOT_CONNECTED_STATUSES = ['asked_link', 'not_in_slack', 'later', 'not_yet'];

    public const array OPS_EVENTS = ['ops_bar_shown', 'ops_panel_shown', 'ops_not_now', 'ops_cant_connect', 'agreed', 'connected', 'failed'];

    public const int OPS_DAYS = 14;

    /**
     * People the V·Ops deadline will close (INI-635): active, a Slack person linked, no live private opt-in, in at least one
     * V·Ops chat. People who work only for agents are left in, so the count can be one or two higher than who is closed.
     */
    private function opsWaitingPeople(Group $group): Builder
    {
        return User::query()
            ->where('users.group_id', $group->id)
            ->where('users.status', true)
            ->whereExists(SlackUser::query()->whereColumn('slack_users.user_id', 'users.id')->where('slack_users.is_bot', false)->where('slack_users.is_deleted', false)
                ->where(fn ($query) => $query->whereNotNull('slack_users.link_confirmed_at')->orWhereRaw('lower(slack_users.email) = lower(users.email)'))
                ->whereRaw("coalesce((slack_users.data->>'is_restricted')::boolean, false) = false")
                ->toBase())
            ->whereNotExists(SlackConnection::query()->whereColumn('slack_connections.user_id', 'users.id')->whereNotNull('slack_connections.private_consented_at')->whereNull('slack_connections.revoked_at')->toBase())
            ->whereExists(fn ($query) => $query->from('staff_conversation_participants')
                ->join('staff_conversations', 'staff_conversations.id', '=', 'staff_conversation_participants.staff_conversation_id')
                ->whereColumn('staff_conversation_participants.user_id', 'users.id')
                ->whereNull('staff_conversation_participants.left_at')
                ->whereIn('staff_conversations.context_type', StaffConversation::OPS_CONTEXTS));
    }

    /**
     * The V·Ops deadline at a glance: people still to connect, and per day how many people saw the warning bar or the panel,
     * pressed Not now or Can't connect, started connecting, connected or failed.
     *
     * @return array{deadline: string|null, rehearsal_from: string|null, waiting: int, dates: array<int, string>, series: array<string, array<int, int>>}
     */
    public function opsDeadline(Group $group): array
    {
        $dates = collect(range(self::OPS_DAYS - 1, 0))->map(fn (int $daysAgo) => now()->subDays($daysAgo)->toDateString());
        $rows  = DB::table('verba_join_usage')
            ->join('users', 'users.id', '=', 'verba_join_usage.user_id')
            ->where('users.group_id', $group->id)
            ->where('verba_join_usage.date', '>=', $dates->first())
            ->whereIn('verba_join_usage.event', self::OPS_EVENTS)
            ->groupBy('verba_join_usage.date', 'verba_join_usage.event')
            ->selectRaw('verba_join_usage.date::text as day, verba_join_usage.event, count(distinct verba_join_usage.user_id) as people')
            ->get()
            ->keyBy(fn ($row) => $row->day.'|'.$row->event);
        $deadline = SlackWriteAccess::opsDeadline();

        return [
            'deadline'       => $deadline ? Carbon::parse($deadline)->toIso8601String() : null,
            'rehearsal_from' => SlackWriteAccess::$opsRehearsalOverride ?? SlackWriteAccess::OPS_REHEARSAL_DATE,
            'waiting'        => $this->opsWaitingPeople($group)->count(),
            'dates'          => $dates->all(),
            'series'         => collect(self::OPS_EVENTS)->mapWithKeys(fn (string $event) => [$event => $dates->map(fn (string $day) => (int) ($rows[$day.'|'.$event]->people ?? 0))->all()])->all(),
        ];
    }

    public function opsWaiting(Group $group, string $prefix = 'ops_waiting'): LengthAwarePaginator
    {
        InertiaTable::updateQueryBuilderParameters($prefix);

        $times = fn (string $event) => fn ($query) => $query->from('verba_join_usage')->whereColumn('verba_join_usage.user_id', 'users.id')
            ->where('verba_join_usage.event', $event)->selectRaw('coalesce(sum(verba_join_usage.count), 0)::int');
        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(fn ($where) => $where->whereStartWith('users.contact_name', $value)->orWhereStartWith('users.username', $value));
        });

        return QueryBuilder::for($this->opsWaitingPeople($group))
            ->select(['users.id', 'users.username', 'users.contact_name'])
            ->selectSub(fn ($query) => $query->from('staff_messages')
                ->join('staff_conversations', 'staff_conversations.id', '=', 'staff_messages.staff_conversation_id')
                ->whereColumn('staff_messages.user_id', 'users.id')
                ->whereIn('staff_conversations.context_type', StaffConversation::OPS_CONTEXTS)
                ->whereNull('staff_messages.deleted_at')
                ->where('staff_messages.created_at', '>=', now()->subDays(30))
                ->selectRaw('count(*)::int'), 'ops_messages')
            ->selectSub($times('ops_panel_shown'), 'panel_shown')
            ->selectSub($times('ops_not_now'), 'not_now')
            ->selectSub($times('ops_cant_connect'), 'cant_connect')
            ->selectSub($times('agreed'), 'tried')
            ->selectSub($times('failed'), 'failed')
            ->selectSub(fn ($query) => $query->from('verba_join_usage')->whereColumn('verba_join_usage.user_id', 'users.id')->whereIn('verba_join_usage.event', self::OPS_EVENTS)->selectRaw('max(verba_join_usage.date)'), 'last_seen')
            ->defaultSort('-ops_messages')
            ->allowedSorts(['contact_name', 'ops_messages', 'panel_shown', 'not_now', 'cant_connect', 'tried', 'failed', 'last_seen'])
            ->allowedFilters([$globalSearch])
            ->withPaginator($prefix, tableName: request()->route()?->getName())
            ->withQueryString();
    }

    public function opsWaitingTableStructure(string $prefix = 'ops_waiting'): Closure
    {
        return function (InertiaTable $table) use ($prefix) {
            $table->name($prefix)->pageName($prefix.'Page')
                ->withGlobalSearch()
                ->column(key: 'contact_name', label: __('Person'), canBeHidden: false, sortable: true, searchable: true)
                ->column(key: 'ops_messages', label: __('V·Ops messages, 30 days'), sortable: true, align: 'right')
                ->column(key: 'panel_shown', label: __('Saw the panel'), sortable: true, align: 'right')
                ->column(key: 'not_now', label: __('Not now'), sortable: true, align: 'right')
                ->column(key: 'cant_connect', label: __("Can't connect"), sortable: true, align: 'right')
                ->column(key: 'tried', label: __('Tried to connect'), sortable: true, align: 'right')
                ->column(key: 'failed', label: __('Failed'), sortable: true, align: 'right')
                ->column(key: 'last_seen', label: __('Last seen'), sortable: true, align: 'right')
                ->defaultSort('-ops_messages');
        };
    }

    /**
     * Where one person is now, the first that applies. Connected is their live Slack connection, however they made it
     * (the join page or their settings); asking to be linked or saying they are not in Slack counts only while no
     * Slack person is linked to them.
     */
    private function joiners(Group $group): Builder
    {
        $usage      = fn () => DB::table('verba_join_usage')->whereColumn('verba_join_usage.user_id', 'users.id');
        $connection = fn () => SlackConnection::query()->live()->whereColumn('slack_connections.user_id', 'users.id');
        $unlinked   = fn (string $event) => $usage()->where('verba_join_usage.event', $event)
            ->whereNotExists(SlackUser::query()->whereColumn('slack_users.user_id', 'users.id')->where('slack_users.is_bot', false)->where('slack_users.is_deleted', false)
                ->where(fn ($query) => $query->whereNotNull('slack_users.link_confirmed_at')->orWhereRaw('lower(slack_users.email) = lower(users.email)'))
                ->whereRaw("coalesce((slack_users.data->>'is_restricted')::boolean, false) = false")
                ->toBase());

        $statuses = [
            'main_private'    => $connection()->main()->whereNotNull('slack_connections.private_consented_at'),
            'main_channels'   => $connection()->main(),
            'other_workspace' => $connection(),
            'asked_link'      => $unlinked('asked_link'),
            'not_in_slack'    => $unlinked('not_in_slack'),
            'later'           => $usage()->where('verba_join_usage.event', 'later'),
        ];
        $cases    = collect($statuses)->map(fn ($query, string $status) => "when exists ({$query->toSql()}) then '$status'")->implode(' ');
        $bindings = collect($statuses)->flatMap(fn ($query) => $query->getBindings())->values()->all();

        return User::query()
            ->where('users.group_id', $group->id)
            ->where(fn ($query) => $query->whereExists($usage())->orWhereExists($connection()->toBase()))
            ->select('users.id')
            ->selectRaw("case $cases else 'not_yet' end as outcome", $bindings);
    }

    /**
     * How many people are at each status now, with the names of the Slack workspaces they connect.
     *
     * @return array{people: array<string, int>, main_workspace: string, other_workspaces: string}
     */
    public function joiningSummary(Group $group): array
    {
        $people = DB::query()->fromSub($this->joiners($group), 'joiners')
            ->groupBy('outcome')
            ->selectRaw('outcome, count(*) as people')
            ->pluck('people', 'outcome');

        return [
            'people'           => collect([...self::CONNECTED_STATUSES, ...self::NOT_CONNECTED_STATUSES])->mapWithKeys(fn (string $status) => [$status => (int) ($people[$status] ?? 0)])->all(),
            'main_workspace'   => SlackWorkspace::main()->displayName() ?? $group->name,
            'other_workspaces' => collect(SlackWorkspace::others())->map(fn (SlackWorkspace $workspace) => $workspace->displayName())->implode(', ') ?: __('Another Slack workspace'),
        ];
    }

    /**
     * Each person who reached the Verba join page or connected their Slack: how often they saw it, read the privacy policy
     * or chose Later, and where they are now, all of them or only those at one status.
     */
    public function joining(Group $group, ?string $status = null, string $prefix = 'joining'): LengthAwarePaginator
    {
        InertiaTable::updateQueryBuilderParameters($prefix);

        $usage = fn ($query) => $query->from('verba_join_usage')->whereColumn('verba_join_usage.user_id', 'users.id');
        $times = fn (string $event) => fn ($query) => $usage($query)->where('verba_join_usage.event', $event)->selectRaw('coalesce(sum(verba_join_usage.count), 0)::int');

        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(fn ($where) => $where->whereStartWith('users.contact_name', $value)->orWhereStartWith('users.username', $value));
        });

        $statuses = match ($status) {
            null            => null,
            'connected'     => self::CONNECTED_STATUSES,
            'not_connected' => self::NOT_CONNECTED_STATUSES,
            default         => [$status],
        };

        return QueryBuilder::for(User::class)
            ->joinSub($this->joiners($group), 'joiners', 'joiners.id', '=', 'users.id')
            ->when($statuses, fn ($query) => $query->whereIn('joiners.outcome', $statuses))
            ->select(['users.id', 'users.username', 'users.contact_name', 'joiners.outcome'])
            ->selectSub($times('shown'), 'shown')
            ->selectSub($times('policy_opened'), 'policy_opened')
            ->selectSub($times('later'), 'later')
            ->selectSub(fn ($query) => $usage($query)->selectRaw('coalesce(max(verba_join_usage.date), (select max(slack_connections.connected_at)::date from slack_connections where slack_connections.user_id = users.id))'), 'last_seen')
            ->defaultSort('-last_seen')
            ->allowedSorts(['contact_name', 'shown', 'policy_opened', 'later', 'outcome', 'last_seen'])
            ->allowedFilters([$globalSearch])
            ->withPaginator($prefix, tableName: request()->route()?->getName())
            ->withQueryString();
    }

    public function joiningTableStructure(string $prefix = 'joining'): Closure
    {
        return function (InertiaTable $table) use ($prefix) {
            $table->name($prefix)->pageName($prefix.'Page')
                ->withGlobalSearch()
                ->column(key: 'contact_name', label: __('Person'), canBeHidden: false, sortable: true, searchable: true)
                ->column(key: 'outcome', label: __('Status'), canBeHidden: false, sortable: true)
                ->column(key: 'shown', label: __('Saw the page'), sortable: true, align: 'right')
                ->column(key: 'policy_opened', label: __('Read the privacy policy'), sortable: true, align: 'right')
                ->column(key: 'later', label: __('Chose Not now'), sortable: true, align: 'right')
                ->column(key: 'last_seen', label: __('Last seen'), sortable: true, align: 'right')
                ->defaultSort('-last_seen');
        };
    }

    public function tableStructure(string $prefix = 'people'): Closure
    {
        return function (InertiaTable $table) use ($prefix) {
            $table->name($prefix)->pageName($prefix.'Page')
                ->withGlobalSearch()
                ->column(key: 'contact_name', label: __('Person'), canBeHidden: false, sortable: true, searchable: true)
                ->column(key: 'messages', label: __('Verbs'), canBeHidden: false, sortable: true, align: 'right')
                ->column(key: 'work_messages', label: __('Task and Ask chats'), sortable: true, align: 'right')
                ->column(key: 'conversations', label: __('Chats'), sortable: true, align: 'right')
                ->column(key: 'calls_started', label: __('Calls made'), sortable: true, align: 'right')
                ->column(key: 'calls', label: __('Calls joined'), sortable: true, align: 'right')
                ->column(key: 'call_minutes', label: __('Call minutes'), sortable: true, align: 'right')
                ->column(key: 'call_delay_ms', label: __('Call delay'), sortable: true, align: 'right')
                ->column(key: 'call_loss_pct', label: __('Packets lost'), sortable: true, align: 'right')
                ->column(key: 'call_kbps', label: __('Kbit/s received'), sortable: true, align: 'right')
                ->column(key: 'slack_messages', label: __('Slack'), sortable: true, align: 'right')
                ->defaultSort('-messages');
        };
    }

    public function htmlResponse(Group $group, ActionRequest $request): Response
    {
        $report = $this->handle($group, $this->days, $this->by);
        $window = $this->window($this->days);
        $title  = __('Verba analytics');
        $seesJoining = Ticket::canBeManagedBy($request->user()) || $request->user()->roles->where('name', RolesEnum::GROUP_ADMIN->value)->isNotEmpty();

        $response = Inertia::render(
            'Chat/StaffChatReports',
            [
                'breadcrumbs' => $this->getBreadcrumbs(),
                'title'       => $title,
                'pageHead'    => [
                    'title' => $title,
                    'icon'  => ['icon' => ['fal', 'fa-chart-line'], 'title' => $title],
                    'actions' => Ticket::canBeManagedBy($request->user()) ? [
                        [
                            'type'  => 'button',
                            'style' => 'tertiary',
                            'icon'  => 'fal fa-heartbeat',
                            'label' => __('Slack sync health'),
                            'route' => ['name' => 'grp.devops.slack_sync'],
                        ],
                    ] : [],
                ],
                'periods'     => self::PERIODS,
                'report'      => $report,
                'people'      => JsonResource::collection($this->people($group, $window['from'], $window['to'])),
                'assistant'   => $seesJoining ? \App\Actions\Chat\Staff\Assistant\GetVerbaAssistantReport::run($group, $window['from'], $window['to'], $this->by) : null,
                'joining'     => $seesJoining ? JsonResource::collection($this->joining($group, $request->query('joining_status'))) : null,
                'joining_status'  => $request->query('joining_status'),
                'joining_summary' => $seesJoining ? $this->joiningSummary($group) : null,
                'ops_deadline'    => $seesJoining ? $this->opsDeadline($group) : null,
                'ops_waiting'     => $seesJoining ? JsonResource::collection($this->opsWaiting($group)) : null,
            ]
        )->table($this->tableStructure());

        return $seesJoining ? $response->table($this->joiningTableStructure())->table($this->opsWaitingTableStructure()) : $response;
    }

    public function getBreadcrumbs(): array
    {
        return array_merge(
            ShowStaffMessaging::make()->getBreadcrumbs(null),
            [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'icon'  => 'fal fa-chart-line',
                        'route' => ['name' => 'grp.chat.staff.reports'],
                        'label' => __('Analytics'),
                    ],
                ],
            ]
        );
    }
}
