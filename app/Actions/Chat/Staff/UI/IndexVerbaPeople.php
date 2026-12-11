<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026 23:55:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\UI;

use App\Actions\OrgAction;
use App\Actions\UI\WithInertia;
use App\InertiaTable\InertiaTable;
use App\Models\Chat\SlackChannel;
use App\Models\Chat\SlackChannelMember;
use App\Models\Chat\SlackMessage;
use App\Models\Chat\SlackUser;
use App\Models\Chat\StaffConversation;
use App\Models\SysAdmin\Group;
use App\Models\SysAdmin\User;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use Spatie\QueryBuilder\AllowedFilter;

/**
 * Verba people directory (HELP-5230): everyone in the company, current staff and ex-staff, each with the date of the
 * viewer's own last DM with them, linking to it. Ex-staff are aiku users switched off and Slack people deleted in Slack
 * with no aiku user; their old DMs leave the sidebar and are found here. Only the viewer's own chats are looked up.
 */
class IndexVerbaPeople extends OrgAction
{
    use AsAction;
    use WithInertia;

    private User $viewer;

    private ?array $elementGroupsMemo = null;

    private ?array $mergedSlackLeaversMemo = null;

    public function authorize(ActionRequest $request): bool
    {
        $user = $request->user();

        return $user->status && !$user->isVerbaGuest();
    }

    public function asController(ActionRequest $request): LengthAwarePaginator
    {
        $this->viewer = $request->user();
        $this->initialisationFromGroup(app('group'), $request);

        return $this->handle($this->group, $this->viewer);
    }

    public function handle(Group $group, User $viewer, string $prefix = 'people'): LengthAwarePaginator
    {
        InertiaTable::updateQueryBuilderParameters($prefix);

        $nameMatches = AllowedFilter::callback('global', fn ($query, $value) => $query->whereRaw('lower(people.name) like ?', ['%'.mb_strtolower(addcslashes($value, '%_\\')).'%']));

        $queryBuilder = QueryBuilder::for(User::query()->withoutGlobalScopes()->fromSub($this->peopleQuery($group), 'people'));
        foreach ($this->elementGroups($group) as $key => $elementGroup) {
            $queryBuilder->whereElementGroup(key: $key, allowedElements: array_keys($elementGroup['elements']), engine: $elementGroup['engine'], prefix: $prefix, default: 'current');
        }

        $people = $queryBuilder
            ->select('people.*')
            ->defaultSort('name')
            ->allowedSorts(['name'])
            ->allowedFilters([$nameMatches])
            ->withPaginator($prefix, tableName: request()->route()?->getName())
            ->withQueryString();

        $lastDms = $this->lastDms($viewer, collect($people->items()));

        return $people->through(fn (User $person) => [
            'key'          => $person->kind.'-'.$person->id,
            'user_id'      => $person->kind === 'user' ? $person->id : null,
            'name'         => $person->name,
            'is_current'   => (bool) $person->is_current,
            'last_dm'      => $lastDms[$person->kind.'-'.$person->id] ?? null,
        ]);
    }

    /**
     * Aiku users of the group, and Slack people deleted in Slack who never had an aiku user, as one list. A Slack leaver
     * that is certainly the same person as an aiku user (mergedSlackLeavers) shows once, as the aiku user.
     */
    private function peopleQuery(Group $group): \Illuminate\Database\Query\Builder
    {
        $slackLeavers = DB::table('slack_users')
            ->where('is_deleted', true)->where('is_bot', false)->whereNull('user_id')
            ->whereNotIn('slack_id', array_keys($this->mergedSlackLeavers($group)))
            ->selectRaw("'slack' as kind, id, coalesce(nullif(real_name, ''), nullif(display_name, ''), name, slack_id) as name, false as is_current, slack_id");

        return DB::table('users')
            ->where('group_id', $group->id)->where('is_bot', false)->whereNull('deleted_at')
            ->selectRaw("'user' as kind, id, coalesce(nullif(nickname, ''), nullif(contact_name, ''), username) as name, status as is_current, slack_user_id as slack_id")
            ->unionAll($slackLeavers);
    }

    /**
     * Slack leavers with no aiku user that are certainly one aiku user of the group (HELP-5230), for display only, nothing
     * is stored: the same email held by exactly one aiku user, or the same full name when that aiku user has also left,
     * has no Slack account and nobody else in aiku has that name. First names alone and shared names stay apart.
     *
     * @return array<string, int> Slack id => aiku user id
     */
    private function mergedSlackLeavers(Group $group): array
    {
        return $this->mergedSlackLeaversMemo ??= DB::table('slack_users as su')
            ->crossJoin('users as u')
            ->where('su.is_deleted', true)->where('su.is_bot', false)->whereNull('su.user_id')
            ->where('u.group_id', $group->id)->where('u.is_bot', false)->whereNull('u.deleted_at')
            ->where(function ($match) {
                $match->whereRaw("coalesce(su.email, '') <> '' and lower(u.email) collate \"C\" = lower(su.email) collate \"C\" and (select count(*) from users e where not e.is_bot and lower(e.email) collate \"C\" = lower(su.email) collate \"C\") = 1")
                    ->orWhereRaw("not u.status and u.slack_user_id is null and not exists (select 1 from slack_users s2 where s2.user_id = u.id) and coalesce(trim(su.real_name), '') <> '' and lower(trim(u.contact_name)) collate \"C\" = lower(trim(su.real_name)) collate \"C\" and (select count(*) from users n where not n.is_bot and lower(trim(n.contact_name)) collate \"C\" = lower(trim(su.real_name)) collate \"C\") = 1");
            })
            ->get(['su.slack_id', 'u.id'])
            ->unique('slack_id')
            ->mapWithKeys(fn ($row) => [$row->slack_id => (int) $row->id])
            ->all();
    }

    /**
     * @return array<string, array{label: string, elements: array<string, array{0: string, 1: int}>, engine: Closure}>
     */
    private function elementGroups(Group $group): array
    {
        return $this->elementGroupsMemo ??= $this->buildElementGroups($group);
    }

    private function buildElementGroups(Group $group): array
    {
        $counts = DB::query()->fromSub($this->peopleQuery($group), 'people')
            ->selectRaw('count(*) filter (where is_current) as current, count(*) filter (where not is_current) as ex_staff')
            ->first();

        return [
            'state' => [
                'label'    => __('State'),
                'elements' => [
                    'current'  => [__('Current'), (int) $counts->current],
                    'ex_staff' => [__('Ex-staff'), (int) $counts->ex_staff],
                ],
                'engine'   => function ($query, array $elements) {
                    if (count($elements) === 1) {
                        $query->where('people.is_current', in_array('current', $elements, true));
                    }
                },
            ],
        ];
    }

    /**
     * The viewer's own last DM with each person on the page: their Verba chat (one per pair) or their Slack DM
     * (directVisibleTo, so only DMs the viewer is a member of), whichever is newer.
     *
     * @param \Illuminate\Support\Collection<int, User> $people
     * @return array<string, array{at: string, url: string}>
     */
    private function lastDms(User $viewer, \Illuminate\Support\Collection $people): array
    {
        $found = [];

        $userIds = $people->where('kind', 'user')->pluck('id')->all();
        if ($userIds !== []) {
            $keys = collect($userIds)->mapWithKeys(fn (int $id) => [StaffConversation::dmKey([$viewer->id, $id]) => $id]);
            StaffConversation::where('type', 'dm')->where('group_id', $viewer->group_id)->whereIn('dm_key', $keys->keys())->whereNotNull('last_message_at')
                ->get(['id', 'ulid', 'dm_key', 'last_message_at'])
                ->filter(fn (StaffConversation $conversation) => $conversation->isActiveParticipant($viewer))
                ->each(function (StaffConversation $conversation) use (&$found, $keys) {
                    $found['user-'.$keys[$conversation->dm_key]] = ['at' => $conversation->last_message_at->toIso8601String(), 'url' => route('grp.chat.staff.show', $conversation->ulid)];
                });
        }

        $personBySlackId = [];
        foreach ($people as $person) {
            if ($person->slack_id) {
                $personBySlackId[$person->slack_id] = $person->kind.'-'.$person->id;
            }
        }
        SlackUser::whereIn('user_id', $userIds)->get(['slack_id', 'user_id'])
            ->each(function (SlackUser $slackUser) use (&$personBySlackId) {
                $personBySlackId[$slackUser->slack_id] ??= 'user-'.$slackUser->user_id;
            });
        foreach ($this->mergedSlackLeavers($viewer->group) as $slackId => $userId) {
            if (in_array($userId, $userIds, true)) {
                $personBySlackId[$slackId] ??= 'user-'.$userId;
            }
        }

        if ($personBySlackId !== []) {
            $ims = SlackChannel::directVisibleTo($viewer)->where('direct_type', 'im')->select('slack_channels.id');
            SlackChannelMember::whereIn('slack_channel_id', $ims)->whereIn('slack_user_id', array_keys($personBySlackId))
                ->addSelect(['last_at' => SlackMessage::selectRaw('max(sent_at)')->whereColumn('slack_messages.slack_channel_id', 'slack_channel_members.slack_channel_id')])
                ->get()
                ->filter(fn (SlackChannelMember $member) => $member->last_at !== null)
                ->each(function (SlackChannelMember $member) use (&$found, $personBySlackId) {
                    $key = $personBySlackId[$member->slack_user_id];
                    $at  = \Illuminate\Support\Carbon::parse($member->last_at);
                    if (!isset($found[$key]) || $at->gt($found[$key]['at'])) {
                        $found[$key] = ['at' => $at->toIso8601String(), 'url' => route('grp.chat.staff.direct.slack.show', $member->slack_channel_id)];
                    }
                });
        }

        return $found;
    }

    public function tableStructure(Group $group, string $prefix = 'people'): Closure
    {
        return function (InertiaTable $table) use ($group, $prefix) {
            $table->name($prefix)->pageName($prefix.'Page')
                ->withGlobalSearch()
                ->column(key: 'name', label: __('Name'), canBeHidden: false, sortable: true, searchable: true)
                ->column(key: 'last_dm', label: __('Last DM'), canBeHidden: false)
                ->column(key: 'actions', label: '', canBeHidden: false)
                ->defaultSort('name');
            foreach ($this->elementGroups($group) as $key => $elementGroup) {
                $table->elementGroup(key: $key, label: $elementGroup['label'], elements: $elementGroup['elements'], default: 'current');
            }
        };
    }

    public function getBreadcrumbs(): array
    {
        return array_merge(
            ShowStaffMessaging::make()->getBreadcrumbs(null),
            [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'icon'  => 'fal fa-address-book',
                        'route' => ['name' => 'grp.chat.staff.people.index'],
                        'label' => __('People'),
                    ],
                ],
            ]
        );
    }

    public function htmlResponse(LengthAwarePaginator $people): Response
    {
        $title = __('People');

        return Inertia::render(
            'Chat/VerbaPeople',
            [
                'breadcrumbs' => $this->getBreadcrumbs(),
                'title'       => $title,
                'pageHead'    => [
                    'title' => $title,
                    'icon'  => ['icon' => ['fal', 'fa-address-book'], 'title' => $title],
                ],
                'people'      => JsonResource::collection($people),
            ]
        )->table($this->tableStructure($this->group));
    }
}
