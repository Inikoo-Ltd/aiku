<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 22 Aug 2026 14:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Json;

use App\Actions\Chat\Staff\Presence\StaffPresence;
use App\Models\Chat\ChatPhoneCall;
use App\Models\SysAdmin\User;
use App\Models\Tasks\StaffTask;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class GetStaffCoworkers
{
    use AsAction;

    public function rules(): array
    {
        return [
            'q'          => ['sometimes', 'nullable', 'string', 'max:64'],
            'model_type' => ['sometimes', 'nullable', Rule::in(array_unique([...StaffTask::LINKABLE_MODELS, ...StaffTask::PEOPLE_SCOPED_MODELS]))],
            'model_id'   => ['required_with:model_type', 'nullable', 'integer'],
            'presence'   => ['sometimes', 'boolean'],
            'people'     => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Checked through authTo() rather than a join on the permission tables so wildcard and masters grants count.
     * Cached for five minutes per permission set: a picker can lag a permission change, opening a task dialog cannot check every colleague each time.
     *
     * @param string[] $permissions
     * @return int[]
     */
    protected function userIdsAbleTo(int $groupId, array $permissions): array
    {
        return Cache::remember(
            'staff-coworkers-able:'.$groupId.':'.implode('|', $permissions),
            300,
            fn () => User::query()
                ->where('group_id', $groupId)
                ->where('status', true)
                ->get()
                ->filter(fn (User $user) => $user->authTo($permissions))
                ->pluck('id')
                ->all()
        );
    }

    /**
     * ponytail: closeness = shares an organisation with me (employee records or authorised); refine with warehouse/shop scope when pickers ask for it.
     * Raw pivot reads on purpose: eager loading these polymorphic pivots into models costs seconds for 160 users.
     *
     * @return array<int, int[]> user id => organisation ids
     */
    protected function organisationIdsByUser(array $userIds): array
    {
        $rows = DB::table('user_has_models')
            ->join('employees', 'employees.id', '=', 'user_has_models.model_id')
            ->where('user_has_models.model_type', 'Employee')
            ->whereIn('user_has_models.user_id', $userIds)
            ->select('user_has_models.user_id', 'employees.organisation_id as organisation_id')
            ->union(
                DB::table('user_has_authorised_models')
                    ->where('model_type', 'Organisation')
                    ->whereIn('user_id', $userIds)
                    ->select('user_id', 'model_id as organisation_id')
            )
            ->get();

        $map = [];
        foreach ($rows as $row) {
            if ($row->organisation_id) {
                $map[$row->user_id][] = (int) $row->organisation_id;
            }
        }

        return $map;
    }

    /**
     * The organisation each person is employed in, with its name, for grouping people by organisation (Online now).
     * Someone employed in several takes the first employment.
     *
     * @return array<int, array{id: int, name: string}> user id => organisation
     */
    protected function employersByUser(array $userIds): array
    {
        return DB::table('user_has_models')
            ->join('employees', 'employees.id', '=', 'user_has_models.model_id')
            ->join('organisations', 'organisations.id', '=', 'employees.organisation_id')
            ->where('user_has_models.model_type', 'Employee')
            ->whereIn('user_has_models.user_id', $userIds)
            ->orderBy('employees.id')
            ->get(['user_has_models.user_id', 'organisations.id as organisation_id', 'organisations.name as organisation_name'])
            ->unique('user_id')
            ->mapWithKeys(fn ($row) => [(int) $row->user_id => ['id' => (int) $row->organisation_id, 'name' => (string) $row->organisation_name]])
            ->all();
    }

    /**
     * @param Collection<int, User> $users
     * @return array<int, array|null> user id => picture sources
     */
    public function avatarsByUser(Collection $users): array
    {
        $keys = $users->filter(fn (User $user) => $user->image_id)
            ->mapWithKeys(fn (User $user) => [$user->id => 'staff-avatar:'.$user->id.':'.$user->image_id]);

        if ($keys->isEmpty()) {
            return [];
        }

        $avatars = Cache::many($keys->values()->all());
        $missing = $users->filter(fn (User $user) => $keys->has($user->id) && $avatars[$keys[$user->id]] === null);

        if ($missing->isNotEmpty()) {
            $missing->load('image');
            $fresh = $missing->mapWithKeys(fn (User $user) => [$keys[$user->id] => $user->imageSources(0, 48)])->all();
            Cache::putMany($fresh, now()->addDay());
            $avatars = array_merge($avatars, $fresh);
        }

        return $keys->map(fn (string $key) => User::chatAvatarOf($avatars[$key]))->all();
    }

    /**
     * @return array<int, array{id: int, name: string, avatar: array|null, organisation_ids: int[], employer: array{id: int, name: string}|null, is_bot: bool, handle?: string|null}>
     */
    protected function coworkerRows(int $groupId, string $query): array
    {
        $users = User::query()
            ->where('group_id', $groupId)
            ->where('status', true)
            ->when($query !== '', fn ($builder) => $builder->where(function ($builder) use ($query) {
                $builder->whereRaw('lower(contact_name) like ?', ['%'.$query.'%'])
                    ->orWhereRaw('lower(username) like ?', ['%'.$query.'%'])
                    ->orWhereRaw('lower(nickname) like ?', ['%'.$query.'%']);
            }))
            ->get(['id', 'username', 'contact_name', 'nickname', 'image_id', 'language_id', 'is_bot']);

        $orgIds    = $this->organisationIdsByUser($users->pluck('id')->all());
        $employers = $this->employersByUser($users->pluck('id')->all());
        $avatars = $this->avatarsByUser($users);

        return $users->map(fn (User $user) => [
            'id'               => $user->id,
            'name'             => $user->chatName(),
            'handle'           => $user->nickname ?: $user->username,
            'avatar'           => $avatars[$user->id] ?? null,
            'organisation_ids' => $orgIds[$user->id] ?? [],
            'employer'         => $employers[$user->id] ?? null,
            'is_bot'           => (bool) $user->is_bot,
        ])->all();
    }

    public function asController(ActionRequest $request): array
    {
        $me    = $request->user();
        $query = mb_strtolower(trim((string) $request->validated('q', '')));

        $rows = $query === ''
            ? Cache::remember('staff-coworkers:v2:'.$me->group_id, 60, fn () => $this->coworkerRows($me->group_id, ''))
            : $this->coworkerRows($me->group_id, $query);

        $rows = array_values(array_filter($rows, fn (array $row) => $row['id'] !== $me->id));
        if ($me->isVerbaGuest()) {
            $rows = array_map(fn (array $row) => array_diff_key($row, ['handle' => true]), $rows);
        }

        // The rail's minute refresh only needs who is online or on the telephone: the full rows
        // (avatars in every size) were 280 KB per tab per minute.
        if ($request->boolean('presence')) {
            return ['data' => $this->presenceOf($me->group_id, $rows), 'me' => StaffPresence::mine($me)];
        }

        if (in_array($modelType = $request->validated('model_type'), StaffTask::PEOPLE_SCOPED_MODELS, true)) {
            $ableIds = $this->userIdsAbleTo($me->group_id, StaffTask::viewPermissionsOf($modelType, (int) $request->validated('model_id'), $me->group_id));
            $rows    = array_values(array_filter($rows, fn (array $row) => in_array($row['id'], $ableIds)));
        }

        $myOrgIds = $this->organisationIdsByUser([$me->id])[$me->id] ?? [];
        $teamIds  = DB::table('user_has_team_members')->where('user_id', $me->id)->pluck('member_user_id')->all();

        // The rail asks for the people alone (people=1) and their presence apart: without the presence, which moves every
        // minute, the answer stays the same between page loads and the browser revalidates it by ETag (route cache.headers).
        $withPresence = !$request->boolean('people');
        $presence     = $withPresence ? collect($this->presenceOf($me->group_id, $rows))->keyBy('id') : null;

        $data = collect($rows)
            ->map(fn (array $row) => $row + [
                'is_close' => count(array_intersect($row['organisation_ids'], $myOrgIds)) > 0,
                'in_team'  => in_array($row['id'], $teamIds),
            ] + ($presence ? $presence[$row['id']] : []))
            ->sortBy([['in_team', 'desc'], ['is_close', 'desc'], ['name', 'asc']])
            ->values();

        return $withPresence ? ['data' => $data->all(), 'me' => StaffPresence::mine($me)] : ['data' => $data->all()];
    }

    /**
     * @param array<int, array{id: int}> $rows
     * @return array<int, array{id: int, last_active_at: int|null, slack_active: bool, status: array|null, quiet_until: string|null, leave_until: string|null, on_call: bool, on_call_since: string|null}>
     */
    protected function presenceOf(int $groupId, array $rows): array
    {
        $presence = StaffPresence::of($groupId, array_column($rows, 'id'));

        // Read outside the cached rows on purpose: somebody picking up the telephone has to show
        // within seconds, which is the whole reason a colleague looks at this list.
        $onCall = ChatPhoneCall::inProgress()->pluck('started_at', 'user_id');

        return array_map(fn (array $row) => [
            'id'             => $row['id'],
            ...$presence[$row['id']],
            'on_call'        => $onCall->has($row['id']),
            'on_call_since'  => $onCall->get($row['id'])?->toIso8601String(),
        ], $rows);
    }
}
