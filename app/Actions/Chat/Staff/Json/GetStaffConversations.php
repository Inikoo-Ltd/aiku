<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 22 Aug 2026 14:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Json;

use App\Actions\Chat\Staff\StaffChatTabs;
use App\Actions\Chat\Staff\StaffUnreadNumber;
use App\Http\Resources\Chat\StaffConversationResource;
use App\Models\Chat\ChatSession;
use App\Models\Chat\StaffConversation;
use App\Models\Chat\StaffCall;
use App\Models\Chat\SlackMessage;
use App\Models\Chat\StaffMessage;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Inventory\PickingSession;
use App\Models\GoodsIn\ReturnDeliveryNote;
use App\Models\Ordering\Order;
use App\Models\SysAdmin\User;
use App\Models\Tasks\StaffTask;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class GetStaffConversations
{
    use AsAction;

    public function handle(User $user): Collection
    {
        $conversations = StaffConversation::query()
            ->join('staff_conversation_participants as me', function ($join) use ($user) {
                $join->on('me.staff_conversation_id', '=', 'staff_conversations.id')
                    ->where('me.user_id', $user->id)
                    ->whereNull('me.archived_at');
            })
            ->where(function ($query) use ($user) {
                $query->whereNotNull('staff_conversations.last_message_at')
                    ->orWhere('staff_conversations.created_by_user_id', $user->id)
                    ->orWhere(fn ($query) => $query->whereNotNull('staff_conversations.team_job_position_codes')->whereNull('me.left_at'))
                    ->orWhere(fn ($query) => $query->where('staff_conversations.is_open', true)->whereNull('me.left_at'));
            })
            ->select('staff_conversations.*')
            ->addSelect([
                'unread_count' => StaffMessage::selectRaw('count(*)')
                    ->whereColumn('staff_conversation_id', 'staff_conversations.id')
                    ->notWrittenBy($user->id)
                    ->where(fn ($query) => $query->whereNull('staff_call_id')->orWhereIn('body', StaffCall::MISSED_ENTRY_MARKERS))
                    ->whereRaw('staff_messages.created_at > coalesce(me.last_read_at, ?)', ['1970-01-01'])
                    ->whereRaw('(me.left_at is null or staff_messages.created_at <= me.left_at)'),
                'last_message_body' => StaffMessage::select('body')
                    ->whereColumn('staff_conversation_id', 'staff_conversations.id')
                    ->whereRaw('(me.left_at is null or staff_messages.created_at <= me.left_at)')
                    ->latest('id')
                    ->limit(1),
                'last_message_is_voice' => StaffMessage::selectRaw('voice is not null')
                    ->whereColumn('staff_conversation_id', 'staff_conversations.id')
                    ->whereRaw('(me.left_at is null or staff_messages.created_at <= me.left_at)')
                    ->latest('id')
                    ->limit(1),
                'last_message_user_id' => StaffMessage::select('user_id')
                    ->whereColumn('staff_conversation_id', 'staff_conversations.id')
                    ->whereRaw('(me.left_at is null or staff_messages.created_at <= me.left_at)')
                    ->latest('id')
                    ->limit(1),
                'slack_unread_count' => SlackMessage::selectRaw('count(*)')
                    ->whereColumn('slack_messages.slack_channel_id', 'staff_conversations.slack_channel_id')
                    ->whereNull('slack_messages.deleted_at')
                    ->where(fn ($query) => $query->whereNull('slack_messages.subtype')->orWhereIn('slack_messages.subtype', ['bot_message', 'thread_broadcast', 'file_share']))
                    ->where(fn ($query) => $query->whereNull('slack_messages.thread_ts')->orWhereColumn('slack_messages.thread_ts', 'slack_messages.ts')->orWhere('slack_messages.subtype', 'thread_broadcast'))
                    ->where(fn ($query) => $query->whereNull('slack_messages.user_id')->orWhere('slack_messages.user_id', '<>', $user->id))
                    ->whereRaw("slack_messages.ts > coalesce((select r.last_read_ts from slack_channel_reads r where r.user_id = ? and r.slack_channel_id = slack_messages.slack_channel_id), '0')", [$user->id])
                    ->whereExists(fn ($query) => $query->selectRaw('1')->from('slack_channels')->whereColumn('slack_channels.id', 'staff_conversations.slack_channel_id')->whereNull('slack_channels.detached_at'))
                    ->whereNull('me.left_at'),
                'pinned_count' => StaffMessage::selectRaw('count(*)')
                    ->whereColumn('staff_conversation_id', 'staff_conversations.id')
                    ->whereNotNull('pinned_at')
                    ->whereRaw('(me.left_at is null or staff_messages.created_at <= me.left_at)'),
                'mention_count' => StaffMessage::selectRaw('count(*)')
                    ->whereColumn('staff_conversation_id', 'staff_conversations.id')
                    ->notWrittenBy($user->id)
                    ->whereRaw('staff_messages.created_at > coalesce(me.last_read_at, ?)', ['1970-01-01'])
                    ->whereRaw('(me.left_at is null or staff_messages.created_at <= me.left_at)')
                    ->whereRaw('mentions @> ?', [json_encode([$user->id])]),
                'has_mention' => StaffMessage::selectRaw('count(*) > 0')
                    ->whereColumn('staff_conversation_id', 'staff_conversations.id')
                    ->notWrittenBy($user->id)
                    ->whereRaw('staff_messages.created_at > coalesce(me.last_read_at, ?)', ['1970-01-01'])
                    ->whereRaw('(me.left_at is null or staff_messages.created_at <= me.left_at)')
                    ->whereRaw('mentions @> ?', [json_encode([$user->id])]),
            ])
            ->with([
                'participants',
                'events.actor',
                'events.subject',
                'slackChannel:id,detached_at',
                'context' => fn (MorphTo $morphTo) => $morphTo->morphWith([
                    DeliveryNote::class   => ['organisation', 'warehouse'],
                    Order::class          => ['organisation', 'shop'],
                    PickingSession::class => ['organisation', 'warehouse'],
                    ReturnDeliveryNote::class => ['organisation', 'warehouse'],
                    ChatSession::class    => ['shop.organisation'],
                    StaffTask::class      => [
                        'collaborators',
                        'model' => fn (MorphTo $model) => $model->morphWith([
                            DeliveryNote::class => ['organisation', 'warehouse'],
                            Order::class        => ['organisation', 'shop'],
                            ChatSession::class  => ['shop.organisation'],
                        ]),
                    ],
                ]),
            ])
            ->orderByRaw('staff_conversations.last_message_at desc nulls last')
            ->limit(100)
            ->get();

        $conversations->filter(fn (StaffConversation $conversation) => $conversation->image_id)->load('image');

        return $conversations;
    }

    /**
     * The resources are resolved with the request the router holds, not with this ActionRequest, which is a copy with
     * its own attributes: what the list reads together (last seen, previews) goes on the router's request.
     */
    public function asController(ActionRequest $request): AnonymousResourceCollection
    {
        $conversations = $this->handle($request->user());
        $badgeCounts   = StaffUnreadNumber::byConversation($request->user(), $conversations);
        $conversations->each(fn (StaffConversation $conversation) => $conversation->setAttribute('badge_count', $badgeCounts[$conversation->id] ?? 0));
        $resources     = StaffConversationResource::collection($conversations);
        $resources->collection->each(function (StaffConversationResource $resource) {
            $resource->avatarsApart = true;
            $resource->listedOnly   = true;
        });
        $people = new Collection($conversations->pluck('participants')->flatten(1)->unique('id')->values()->all());
        $resolvedWith = request();
        $resolvedWith->attributes->set('staff-last-seen-wanted', $people->modelKeys());
        \App\Actions\Chat\Staff\Text\StaffMessageText::preparePreviews($resolvedWith, $conversations, $request->user());

        return $resources->additional(['avatars' => (object) GetStaffCoworkers::make()->avatarsByUser($people), 'tabs' => StaffChatTabs::of($request->user())]);
    }
}
