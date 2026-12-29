<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 22 Aug 2026 14:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Http\Resources\Chat;

use App\Actions\Chat\Staff\StaffChatWallpaper;
use App\Enums\Tasks\StaffTaskStatusEnum;
use App\Models\Chat\StaffConversation;
use App\Models\Chat\StaffConversationEvent;
use App\Models\SysAdmin\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin StaffConversation
 */
class StaffConversationResource extends JsonResource
{
    public const int LOG_TAKES_OVER_MARGIN_SECONDS = 2;

    /** The conversation list sends each person's avatar once beside the list instead of in every conversation they are in. */
    public bool $avatarsApart = false;

    /** The chat sent with the page itself leaves its Slack DM link to the conversation list, which loads after the page. */
    public bool $withoutSlackLink = false;

    /**
     * The conversation list sends a task's description cut short and its subtasks without titles: they were most of a
     * list loaded on every page. An open task chat reads the whole task (task.is_partial) through grp.tasks.conversation.
     */
    public bool $listedOnly = false;

    public const int LISTED_DESCRIPTION_LENGTH = 200;

    protected function contextUrl(): ?string
    {
        return self::urlFor($this->context_type, $this->context);
    }

    public static function urlFor(?string $type, mixed $context): ?string
    {
        if (!$context) {
            return null;
        }

        return match ($type) {
            'DeliveryNote' => route('grp.org.warehouses.show.dispatching.delivery_notes.show', [$context->organisation->slug, $context->warehouse->slug, $context->slug]),
            'Order'        => route('grp.org.shops.show.ordering.orders.show', [$context->organisation->slug, $context->shop->slug, $context->slug]),
            'StaffTask'    => route('grp.tasks.show', $context->reference),
            'ChatSession'  => route('grp.org.chat.conversations.detail', ['organisation' => $context->shop?->organisation?->slug, 'chatSession' => $context->id]),
            'PickingSession' => route('grp.org.warehouses.show.dispatching.picking_sessions.show', [$context->organisation->slug, $context->warehouse->slug, $context->slug]),
            'ReturnDeliveryNote' => route('grp.org.warehouses.show.incoming.return_delivery_notes.show', [$context->organisation->slug, $context->warehouse->slug, $context->slug]),
            default        => null,
        };
    }

    /**
     * @return array{reference: string, is_open: bool, requester_id: int, assignee_id: int|null, collaborator_ids: int[], subtasks: array<int, array{title: string, status: string}>}|null
     */
    protected function task(): ?array
    {
        if ($this->context_type !== 'StaffTask' || !$this->context) {
            return null;
        }

        $task     = $this->context;
        $subtasks = $task->data['subtasks'] ?? [];

        return [
            'reference'        => $task->reference,
            'is_open'          => $task->isOpen(),
            'status'           => $task->status->value,
            'status_label'     => StaffTaskStatusEnum::labels()[$task->status->value],
            'status_icon'      => StaffTaskStatusEnum::stateIcon()[$task->status->value],
            'requester_id'     => $task->requester_id,
            'assignee_id'      => $task->assignee_id,
            'collaborator_ids' => $task->collaborators->pluck('id')->all(),
            'subtasks'         => $this->listedOnly ? array_map(fn (array $subtask) => ['title' => '', 'status' => $subtask['status'] ?? 'todo'], $subtasks) : $subtasks,
            'description'      => $this->listedOnly && $task->description !== null ? Str::limit($task->description, self::LISTED_DESCRIPTION_LENGTH) : $task->description,
            'is_partial'       => $this->listedOnly,
            'model_label'      => $task->model?->reference ?? $task->model?->code ?? $task->model?->name,
            'model_url'        => self::urlFor($task->model_type, $task->model),
        ];
    }

    /**
     * An older Verba DM between two people who also have a Slack DM in Verba points to it (INI-593), so they carry on there.
     * The viewer's Slack DMs are read once per request: other person's aiku user id => Slack DM id.
     */
    protected function slackDirectUrl(?User $viewer, \Illuminate\Http\Request $request): ?string
    {
        if (!$viewer || $this->type !== 'dm') {
            return null;
        }
        $key = 'staff-chat-slack-direct-map:'.$viewer->id;
        if (!$request->attributes->has($key)) {
            $request->attributes->set($key, self::slackDirectMap($viewer));
        }
        $other = $this->participants->first(fn (User $user) => $user->id !== $viewer->id);
        $id    = $other ? ($request->attributes->get($key)[$other->id] ?? null) : null;

        return $id ? route('grp.chat.staff.direct.slack.show', $id) : null;
    }

    /**
     * @return array<int, int>
     */
    public static function slackDirectMap(User $viewer): array
    {
        $ims = \App\Models\Chat\SlackChannel::directVisibleTo($viewer)->where('direct_type', 'im')->where('is_archived', false)->pluck('id');
        if ($ims->isEmpty()) {
            return [];
        }

        return \App\Models\Chat\SlackChannelMember::query()
            ->join('slack_channels', 'slack_channels.id', '=', 'slack_channel_members.slack_channel_id')
            ->join('slack_users', 'slack_users.slack_id', '=', 'slack_channel_members.slack_user_id')
            ->whereIn('slack_channel_members.slack_channel_id', $ims)
            ->whereNotIn('slack_channel_members.slack_user_id', \App\Models\Chat\SlackChannel::linkedSlackIds($viewer))
            ->whereNotNull('slack_users.user_id')
            ->where('slack_users.user_id', '!=', $viewer->id)
            ->orderByRaw('slack_channels.slack_team_id is null')
            ->orderBy('slack_channel_members.slack_channel_id')
            ->pluck('slack_channel_members.slack_channel_id', 'slack_users.user_id')
            ->all();
    }

    /** Every list shows the last message cut to a few dozen characters. */
    protected function listedLastMessage(?string $text): ?string
    {
        return $this->listedOnly && $text !== null ? Str::limit($text, self::LISTED_DESCRIPTION_LENGTH) : $text;
    }

    /**
     * The participants of every conversation in the request are read together on first use: one cache read and at most
     * one query, instead of one of each per participant.
     */
    public static function lastSeenAt(\Illuminate\Http\Request $request, int $userId): mixed
    {
        $seen = $request->attributes->get('staff-last-seen', []);
        if (!array_key_exists($userId, $seen)) {
            $ids  = array_values(array_unique([$userId, ...$request->attributes->get('staff-last-seen-wanted', [])]));
            $seen += self::lastSeenOf(array_diff($ids, array_keys($seen)));
            $request->attributes->set('staff-last-seen', $seen);
        }

        return $seen[$userId];
    }

    /**
     * Each person's newest request is read on its own from the (user_id, date) index: one max() over every id at once
     * walked all of their requests (6.8M rows, 288 ms for 15 people in production).
     *
     * @param int[] $userIds
     *
     * @return array<int, mixed> user id => last request date, null when never seen
     */
    public static function lastSeenOf(array $userIds): array
    {
        if (!$userIds) {
            return [];
        }
        $keys   = array_combine($userIds, array_map(fn (int $id) => 'staff-last-seen:'.$id, $userIds));
        $cached = Cache::many(array_values($keys));
        $seen   = [];
        $misses = [];
        foreach ($keys as $id => $key) {
            if ($cached[$key] !== null) {
                $seen[$id] = $cached[$key];
            } else {
                $misses[] = $id;
            }
        }
        if ($misses) {
            $fresh = collect(DB::select(
                'select wanted.user_id, (select max(user_requests.date) from user_requests where user_requests.user_id = wanted.user_id) as last_date from unnest(?::int[]) as wanted(user_id)',
                ['{'.implode(',', array_map('intval', $misses)).'}']
            ))->pluck('last_date', 'user_id');
            $store = [];
            foreach ($misses as $id) {
                $seen[$id] = $fresh[$id] ?? null;
                if ($seen[$id] !== null) {
                    $store[$keys[$id]] = $seen[$id];
                }
            }
            if ($store) {
                Cache::putMany($store, 120);
            }
        }

        return $seen;
    }

    /**
     * Asked once per request: the list shows many conversations of the same viewer.
     */
    private function canAskAiku(User $viewer, $request): bool
    {
        $key = 'can-ask-aiku:'.$viewer->id;
        if (!$request->attributes->has($key)) {
            $request->attributes->set($key, \App\Models\Chat\VerbaQuestion::routeFor($viewer) !== null);
        }

        return $request->attributes->get($key);
    }

    /**
     * Who joined or left a V·Desk and when (INI-479), for the lines in the stream: read from the participants' own rows,
     * so nothing is stored and nothing counts as unread. The people there when it was made are not listed as joining.
     *
     * @return list<array{user_id: int, name: string, kind: string, at: string}>
     */
    /**
     * The stream's member and access lines. From INI-703 they come from staff_conversation_events, which knows who did it;
     * for the time before, joined and left still come from the membership rows (INI-479). Never from messages.
     */
    private function memberEvents(): array
    {
        if (!$this->resource->isVerbration() || $this->resource->isTeam() || $this->resource->isAlertsFeed()) {
            return [];
        }
        $events   = $this->resource->loadMissing(["events.actor", "events.subject"])->events;
        $loggedAt = $events->first()?->created_at?->copy()->subSeconds(self::LOG_TAKES_OVER_MARGIN_SECONDS);
        $madeAt   = Carbon::parse($this->created_at)->addSeconds(10);

        $before = $this->participants
            ->flatMap(function (User $user) use ($madeAt) {
                $leftAt   = $user->pivot?->left_at ? Carbon::parse($user->pivot->left_at) : null;
                $joinedAt = $user->pivot?->created_at ? Carbon::parse($user->pivot->created_at) : null;
                if ($joinedAt && $leftAt && $joinedAt->gt($leftAt)) {
                    $joinedAt = $leftAt->copy();
                }

                return array_filter([
                    $joinedAt?->gt($madeAt) ? ['user_id' => $user->id, 'name' => $user->chatName(), 'kind' => 'joined', 'at' => $joinedAt] : null,
                    $leftAt ? ['user_id' => $user->id, 'name' => $user->chatName(), 'kind' => 'left', 'at' => $leftAt] : null,
                ]);
            })
            ->filter(fn (array $line) => !$loggedAt || $line['at']->lt($loggedAt));

        $logged = $events->map(fn (StaffConversationEvent $event) => [
            'user_id'      => $event->actor_user_id,
            'name'         => $event->actor?->chatName(),
            'kind'         => $event->kind,
            'at'           => $event->created_at,
            'subject_id'   => $event->subject_user_id,
            'subject_name' => $event->subject?->chatName(),
        ]);

        return $before->concat($logged)
            ->sortBy(fn (array $line) => $line['at']->getPreciseTimestamp())
            ->take(-50)
            ->map(fn (array $line) => [...$line, 'at' => $line['at']->toIso8601ZuluString('microsecond')])
            ->values()->all();
    }

    public function toArray($request): array
    {
        $viewer       = $request->user();
        $myPivot      = $this->participants->firstWhere('id', $viewer?->id)?->pivot;
        $myWallpaper  = $myPivot?->wallpaper ? json_decode($myPivot->wallpaper, true) : null;
        $myLeftAt     = $myPivot?->left_at;
        $isAikuDesk   = $this->resource->isAikuDesk();
        $isInDesk     = $viewer && $myPivot && !$myLeftAt && $isAikuDesk;
        $isCreator    = $viewer && $this->resource->isCreatedBy($viewer);
        $participants = $this->participants->filter(fn (User $user) => !$user->pivot?->left_at)->map(fn (User $user) => [
            'id'     => $user->id,
            'name'   => $user->chatName(),
            'handle' => $user->nickname ?: $user->username,
            ...($this->avatarsApart ? [] : ['avatar' => $user->image_id ? User::chatAvatarOf($user->imageSources(0, 48)) : null]),
            'last_seen_at' => self::lastSeenAt($request, $user->id),
            'last_read_at' => $user->pivot?->last_read_at ? Carbon::parse($user->pivot->last_read_at)->toIso8601ZuluString('microsecond') : null,
            'last_delivered_at' => $user->pivot?->last_delivered_at ? Carbon::parse($user->pivot->last_delivered_at)->toIso8601ZuluString('microsecond') : null,
        ])->values();

        return [
            'ulid'            => $this->ulid,
            'type'            => $this->type,
            'name'            => in_array($this->context_type, ['Order', 'DeliveryNote', 'PickingSession', 'ReturnDeliveryNote'], true) ? ($this->context?->reference ?? $this->name) : $this->name,
            'purpose'         => $this->purpose,
            'is_open'         => (bool) $this->is_open,
            'is_alerts_feed'  => (bool) $this->is_alerts_feed,
            'is_bot_direct'   => $this->resource->isBotDirect(),
            'context_type'    => $this->context_type,
            'context_id'      => $this->context_id,
            'context_label'   => $this->context?->reference ?? $this->name,
            'context_url'     => $this->contextUrl(),
            'task'            => $this->task(),
            'participants'    => $participants,
            'my_left_at'      => $myLeftAt ? Carbon::parse($myLeftAt)->toIso8601ZuluString() : null,
            'is_watching'     => (bool) ($myPivot?->is_watching ?? false),
            'wallpaper'       => $viewer ? StaffChatWallpaper::forConversation($viewer, $myWallpaper) : null,
            'wallpaper_is_set' => (bool) $myWallpaper,
            'can_call'        => $myPivot && !$myLeftAt && !$this->resource->isBotDirect() && \App\Models\Chat\StaffCall::isEnabled() && \App\Models\Chat\StaffCall::canBeHeldIn($this->resource),
            'can_get_help'    => $myPivot && !$myLeftAt && !$this->resource->isBotDirect() && \App\Models\Chat\StaffCall::canBeHeldIn($this->resource) && $participants->count() === 2,
            'can_ask_aiku'    => $viewer && $myPivot && !$myLeftAt && !$this->resource->isBotDirect() && $this->canAskAiku($viewer, $request),
            'last_message_at' => $this->last_message_at,
            'last_message'    => $this->listedLastMessage(\App\Actions\Chat\Staff\Text\StaffMessageText::previewOf($this->resource, $request)),
            'last_message_is_voice' => (bool) ($this->last_message_is_voice ?? false),
            'last_message_user_id' => $this->last_message_user_id ?? null,
            'unread_count'    => (int) ($this->unread_count ?? 0) + (int) ($this->slack_unread_count ?? 0),
            'has_mention'     => (bool) ($this->has_mention ?? false),
            'badge_count'     => isset($this->badge_count) ? (int) $this->badge_count : null,
            'mention_count'   => isset($this->mention_count) ? (int) $this->mention_count : null,
            'pinned_count'    => isset($this->pinned_count) ? (int) $this->pinned_count : null,
            'member_events'   => $this->memberEvents(),
            'slack_direct_url' => $this->withoutSlackLink ? null : $this->slackDirectUrl($viewer, $request),
            'slack_attached'  => \App\Actions\Chat\Staff\Json\GetStaffConversationSlackMessages::isAttached($this->resource),
            'can_attach_slack' => $viewer && $myPivot && !$myLeftAt && $this->slack_channel_id === null && $this->resource->isVerbration() && !$this->resource->isTeam() && !$this->resource->isAlertsFeed() && $viewer->authTo(\App\Enums\SysAdmin\Authorisation\GroupPermissionsEnum::VERBA_ADMIN->value),
            'can_invite'      => $isInDesk && ($isCreator || $this->members_can_invite !== false),
            'can_manage'      => $isInDesk && $isCreator,
            'can_leave'       => $viewer && $myPivot && !$myLeftAt && $this->resource->mayBeLeftBy($viewer),
            'creator_id'      => $isAikuDesk ? $this->created_by_user_id : null,
            'members_can_invite' => $isAikuDesk ? $this->members_can_invite !== false : null,
            'image'           => $isAikuDesk && $this->image_id ? $this->resource->imageSources(96, 96) : null,
            'is_muted'        => (bool) $myPivot?->muted_at,
            'team'            => $this->team(),
        ];
    }

    /**
     * @return array{region: string|null, crest: array<string, string>, logo: mixed, is_archived: bool}|null
     */
    protected function team(): ?array
    {
        if (!$this->resource->isTeam()) {
            return null;
        }
        $logoOwner = $this->image_id ? $this->resource : ($this->team_parent_id ? StaffConversation::find($this->team_parent_id) : null);

        return [
            'region'      => $this->team_region,
            'crest'       => $this->crest ?: (object) [],
            'logo'        => $logoOwner?->image_id ? $logoOwner->imageSources(96, 96) : null,
            'is_archived' => $this->team_archived_at !== null,
        ];
    }
}
