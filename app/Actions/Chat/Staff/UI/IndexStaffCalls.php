<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 27 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\UI;

use App\Models\Chat\StaffCallInvite;
use Illuminate\Support\Str;
use App\Actions\OrgAction;
use App\InertiaTable\InertiaTable;
use App\Models\Chat\StaffCall;
use App\Models\Chat\StaffCallRecording;
use App\Models\Chat\StaffMeetingGuest;
use App\Models\SysAdmin\User;
use App\Services\QueryBuilder;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use Spatie\QueryBuilder\AllowedFilter;

class IndexStaffCalls extends OrgAction
{
    use AsAction;

    public function authorize(ActionRequest $request): bool
    {
        abort_unless(StaffCall::isEnabled(), 404);

        return true;
    }

    public function asController(ActionRequest $request): LengthAwarePaginator
    {
        $this->initialisationFromGroup(app('group'), $request);

        return $this->handle($request->user());
    }

    /**
     * Every call this person was rung in or took part in: the calls of the conversations they are in, and any call they joined.
     */
    public function handle(User $user, string $prefix = 'calls'): LengthAwarePaginator
    {
        InertiaTable::updateQueryBuilderParameters($prefix);

        $whoMatches = AllowedFilter::callback('global', function ($query, $value) use ($user) {
            $query->where(fn ($where) => $where
                ->whereHas('conversation.participants', fn ($people) => $people->where('users.id', '!=', $user->id)->where(fn ($name) => $name->whereStartWith('users.contact_name', $value)->orWhereStartWith('users.nickname', $value)->orWhereStartWith('users.username', $value)))
                ->orWhereHas('conversation', fn ($conversation) => $conversation->whereStartWith('name', $value)));
        });

        $missedOnly = AllowedFilter::callback('missed', fn ($query, $value) => $value ? $this->missedBy($query, $user) : $query);

        return QueryBuilder::for(StaffCall::class)
            ->where('staff_calls.group_id', $user->group_id)
            ->where(fn ($query) => $query
                ->whereHas('conversation.participants', fn ($people) => $people->where('users.id', $user->id))
                ->orWhereHas('users', fn ($people) => $people->where('users.id', $user->id))
                ->orWhereHas('invites', fn ($invites) => $invites->where('user_id', $user->id)))
            ->with([
                'conversation.participants:id,username,contact_name,nickname,image_id',
                'startedBy:id,username,contact_name,nickname',
                'meeting',
                'users' => fn ($people) => $people->select('users.id', 'users.username', 'users.contact_name', 'users.nickname', 'users.image_id')->orderBy('staff_call_participants.joined_at'),
                'guests' => fn ($guests) => $guests->whereNotNull('joined_at')->orderBy('joined_at'),
                'invites' => fn ($invites) => $invites->where('user_id', $user->id),
                'recordings' => fn ($recordings) => $recordings->select('staff_call_recordings.*')
                    ->selectRaw('exists(select 1 from staff_call_recording_reads as reads where reads.staff_call_recording_id = staff_call_recordings.id and reads.user_id = ? and reads.read_at is null) as is_unread', [$user->id]),
            ])
            ->defaultSort('-started_at')
            ->allowedSorts(['started_at'])
            ->allowedFilters([$whoMatches, $missedOnly])
            ->withPaginator($prefix, tableName: request()->route()?->getName())
            ->withQueryString()
            ->through(fn (StaffCall $call) => $this->row($call, $user));
    }

    public const string SEEN_SETTING = 'verba_calls_seen_at';

    public const int MISSED_WITHOUT_SEEN_DAYS = 7;

    /**
     * Calls this person missed since they last opened Calls (the last week if they never did), for the Calls badge.
     */
    public static function unseenMissedCount(User $user): int
    {
        $seenAt = Arr::get($user->settings, self::SEEN_SETTING);
        $since  = is_string($seenAt) ? rescue(fn () => Carbon::parse($seenAt), null, false) : null;

        $query = StaffCall::where('staff_calls.group_id', $user->group_id)
            ->whereNotNull('ended_at')
            ->where(fn ($recent) => $recent->where('started_at', '>', $since ?? now()->subDays(self::MISSED_WITHOUT_SEEN_DAYS))
                ->orWhereHas('invites', fn ($invites) => $invites->where('user_id', $user->id)->where('missed_at', '>', $since ?? now()->subDays(self::MISSED_WITHOUT_SEEN_DAYS))))
            ->where(fn ($member) => $member->whereHas('conversation.participants', fn ($people) => $people->where('users.id', $user->id))
                ->orWhereHas('invites', fn ($invites) => $invites->where('user_id', $user->id)));

        return min(99, self::make()->missedBy($query, $user)->count());
    }

    /**
     * A call rang this person and they never picked up: missed, or the caller gave up before anyone answered. Someone who
     * was in the call, left and did not answer when called back missed that ring too.
     */
    private function missedBy($query, User $user)
    {
        return $query->where(fn ($missed) => $missed
            ->where(fn ($direct) => $direct->where('started_by_user_id', '!=', $user->id)->whereIn('outcome', ['missed', 'cancelled'])
                ->whereDoesntHave('users', fn ($people) => $people->where('users.id', $user->id)))
            ->orWhereHas('invites', fn ($invites) => $invites->where('user_id', $user->id)->whereNull('declined_at')->whereNotNull('missed_at')
                ->whereNotExists(fn ($joined) => $joined->from('staff_call_participants as mine')
                    ->whereColumn('mine.staff_call_id', 'staff_call_invites.staff_call_id')
                    ->where('mine.user_id', $user->id)
                    ->where(fn ($later) => $later->whereNull('mine.left_at')->orWhereColumn('mine.left_at', '>', 'staff_call_invites.rung_at')))));
    }

    private function missedCallBack(StaffCall $call, ?StaffCallInvite $invite, User $user): bool
    {
        $leftAt = $call->users->firstWhere('id', $user->id)?->pivot->left_at;

        return $invite?->missed_at !== null && $invite->declined_at === null && $leftAt !== null && Carbon::parse($leftAt)->lte($invite->rung_at);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(StaffCall $call, User $user): array
    {
        $isOutgoing = $call->started_by_user_id === $user->id;
        $others     = $call->conversation?->participants->where('id', '!=', $user->id) ?? collect();
        $other      = $call->conversation?->type === 'dm' ? $others->first() : null;

        $myInvite = $call->relationLoaded('invites') ? $call->invites->firstWhere('user_id', $user->id) : null;
        $joined   = $call->users->contains('id', $user->id);

        $status = match (true) {
            $call->ended_at === null                                     => 'live',
            $myInvite && !$joined && $myInvite->declined_at !== null     => 'declined',
            $myInvite && !$joined                                        => 'missed',
            $joined && $this->missedCallBack($call, $myInvite, $user)     => 'missed',
            $call->outcome === 'answered'                                => 'answered',
            !$isOutgoing && in_array($call->outcome, ['missed', 'cancelled']) => 'missed',
            $isOutgoing && $call->outcome === 'missed'                   => 'no_answer',
            default                                                      => $call->outcome ?? 'cancelled',
        };

        return [
            'ulid'              => $call->ulid,
            'direction'         => $isOutgoing ? 'outgoing' : 'incoming',
            'who'               => $other?->chatName() ?? $call->conversation?->name ?? $call->meeting?->title ?? $others->map->chatName()->join(', ') ?: __('Meeting'),
            'other_user_id'     => $other?->id,
            'avatar'            => $other?->image_id ? User::chatAvatarOf($other->imageSources(0, 64)) : null,
            'started_by'        => $call->startedBy?->chatName(),
            'kind'              => $call->kind,
            'status'            => $status,
            'started_at'        => $call->started_at,
            'duration_seconds'  => $call->answered_at && $call->ended_at ? (int) $call->answered_at->diffInSeconds($call->ended_at) : null,
            'conversation_ulid' => $call->conversation?->ulid,
            'can_call_back'     => $other !== null && $call->conversation && StaffCall::canBeHeldIn($call->conversation),
            'can_join'          => $call->mayBeJoinedBy($user),
            'participants'      => $this->participants($call, $user, $other),
            'summary'           => $this->summaryState($call, $user),
            ...$this->summaryGlance($call, $user),
        ];
    }

    /**
     * The first sentence of the newest finished summary and how many action items it lists, so the row says which call
     * it was without opening it.
     *
     * @return array{summary_preview: string|null, action_items_count: int|null}
     */
    private function summaryGlance(StaffCall $call, User $user): array
    {
        $done = $call->recordings
            ->filter(fn (StaffCallRecording $recording) => $recording->status === StaffCallRecording::STATUS_DONE && $recording->isVisibleTo($user))
            ->sortByDesc('started_at')
            ->first();
        if (!$done) {
            return ['summary_preview' => null, 'action_items_count' => null];
        }
        $text = trim((string) ($done->summary['summary'] ?? ''));

        return [
            'summary_preview'    => $text === '' ? null : Str::limit((string) Str::of($text)->before('. ')->finish('.'), 160),
            'action_items_count' => count((array) ($done->summary['action_items'] ?? [])),
        ];
    }

    private function summaryState(StaffCall $call, User $user): ?string
    {
        $recordings = $call->recordings->filter(fn (StaffCallRecording $recording) => $recording->isVisibleTo($user));

        return match (true) {
            $recordings->isEmpty()                                                   => null,
            $recordings->contains(fn (StaffCallRecording $recording) => (bool) $recording->is_unread) => 'unread',
            $recordings->contains(fn (StaffCallRecording $recording) => in_array($recording->status, [StaffCallRecording::STATUS_DONE, StaffCallRecording::STATUS_FAILED], true)) => 'read',
            default                                                                  => 'pending',
        };
    }

    /**
     * @return array<int, array{id: int|null, name: string, avatar: mixed, is_guest: bool}>
     */
    private function participants(StaffCall $call, User $user, ?User $other): array
    {
        $staff = $call->users
            ->reject(fn (User $person) => $person->id === $user->id || $person->id === $other?->id)
            ->map(fn (User $person) => [
                'id'       => $person->id,
                'name'     => $person->chatName(),
                'avatar'   => $person->image_id ? User::chatAvatarOf($person->imageSources(0, 64)) : null,
                'is_guest' => false,
            ]);

        $guests = $call->guests->map(fn (StaffMeetingGuest $guest) => [
            'id'       => null,
            'name'     => $guest->name,
            'avatar'   => null,
            'is_guest' => true,
        ]);

        return $staff->concat($guests)->values()->all();
    }

    public function jsonResponse(LengthAwarePaginator $calls): AnonymousResourceCollection
    {
        return JsonResource::collection($calls);
    }
}
