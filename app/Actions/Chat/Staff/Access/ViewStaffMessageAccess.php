<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 02:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Access;

use App\Models\Chat\SlackChannel;
use App\Models\Chat\SlackChannelMember;
use App\Models\Chat\SlackMessage;
use App\Models\Chat\SlackUser;
use App\Models\Chat\StaffConversation;
use App\Models\Chat\StaffMessage;
use App\Models\Chat\StaffMessageAccessRequest;
use App\Models\SysAdmin\User;
use App\Notifications\StaffMessageAccessNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Reading under an approved request (INI-602), by whoever asked and only while it lasts. The record of the look, and the
 * notice to the members of the opened conversation, are written in the same transaction before anything is returned.
 * Nothing is marked as read.
 */
class ViewStaffMessageAccess
{
    use AsAction;

    public const int PER_PAGE = 100;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function conversations(StaffMessageAccessRequest $accessRequest, User $viewer, ?string $ip = null): array
    {
        return $this->recorded($accessRequest, $viewer, function () use ($accessRequest, $viewer, $ip) {
            $rows = [];
            foreach ($accessRequest->sources as $source) {
                $column = $source === 'verba' ? 'staff_conversation_id' : 'slack_channel_id';
                $counts = ($source === 'verba' ? $accessRequest->verbaMessages() : $accessRequest->slackMessages())
                    ->toBase()
                    ->selectRaw("$column as conversation_id, count(*) as messages, count(deleted_at) as deleted")
                    ->groupBy($column)
                    ->orderBy($column)
                    ->get();
                $names = $source === 'verba' ? $this->verbaNames($counts->pluck('conversation_id')) : $this->slackNames($counts->pluck('conversation_id'));
                foreach ($counts as $count) {
                    $rows[] = ['source' => $source, 'id' => $count->conversation_id, ...$names[$count->conversation_id], 'messages' => $count->messages, 'deleted' => $count->deleted];
                }
            }
            $this->record($accessRequest, $viewer, null, null, [], [], [], $ip);

            return $rows;
        });
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function messages(StaffMessageAccessRequest $accessRequest, User $viewer, string $source, int $conversationId, int $page = 1, ?string $ip = null): array
    {
        return $this->recorded($accessRequest, $viewer, function () use ($accessRequest, $viewer, $source, $conversationId, $page, $ip) {
            abort_unless(in_array($source, $accessRequest->sources, true), 404);
            $query = $source === 'verba'
                ? $accessRequest->verbaMessages()->where('staff_conversation_id', $conversationId)->with(['user', 'slackAuthor', 'attachment'])->orderBy('created_at')
                : $accessRequest->slackMessages()->where('slack_channel_id', $conversationId)->with('slackUser')->orderBy('sent_at');
            abort_unless((clone $query)->exists(), 404);
            $messages = $query->orderBy('id')->forPage($page, self::PER_PAGE)->get();

            [$memberIds, $untold] = $source === 'verba'
                ? [$this->verbaMemberIds($accessRequest, $conversationId, $messages), []]
                : $this->slackMemberIds($accessRequest, $conversationId, $messages);
            $told = $this->tell($accessRequest, $memberIds);
            $this->record($accessRequest, $viewer, $source, $conversationId, $messages->pluck('id')->all(), $told, $untold, $ip);

            return $messages->map(fn (StaffMessage|SlackMessage $message) => $message instanceof StaffMessage ? [
                'id'         => $message->id,
                'at'         => $message->created_at->toIso8601String(),
                'author'     => $message->user?->contact_name ?? $message->authorName(),
                'text'       => \App\Actions\Chat\Staff\Text\StaffMessageText::forOldApps($message),
                'deleted_at' => $message->deleted_at?->toIso8601String(),
                'files'      => $message->attachment ? [$message->attachment->file_name] : [],
            ] : [
                'id'         => $message->id,
                'at'         => $message->sent_at->toIso8601String(),
                'author'     => $message->slackUser?->real_name ?? $message->slack_user_id,
                'text'       => $message->text,
                'deleted_at' => $message->deleted_at?->toIso8601String(),
                'files'      => array_values(array_filter(array_column($message->data['files'] ?? [], 'name'))),
            ])->all();
        });
    }

    private function recorded(StaffMessageAccessRequest $accessRequest, User $viewer, \Closure $look): array
    {
        return DB::transaction(function () use ($accessRequest, $viewer, $look) {
            $accessRequest->setRawAttributes(StaffMessageAccessRequest::whereKey($accessRequest->id)->lockForUpdate()->firstOrFail()->getAttributes(), true);
            abort_unless($accessRequest->isOpenTo($viewer), 403);

            return $look();
        });
    }

    /**
     * @param  array<int, int>  $messageIds
     * @param  array<int, int>  $toldUserIds
     * @param  array<int, string>  $untoldSlackUserIds
     */
    private function record(StaffMessageAccessRequest $accessRequest, User $viewer, ?string $source, ?int $conversationId, array $messageIds, array $toldUserIds, array $untoldSlackUserIds, ?string $ip): void
    {
        DB::table('staff_message_access_views')->insert([
            'staff_message_access_request_id' => $accessRequest->id,
            'user_id'                         => $viewer->id,
            'source'                          => $source,
            'conversation_id'                 => $conversationId,
            'message_ids'                     => json_encode($messageIds),
            'told_user_ids'                   => json_encode($toldUserIds),
            'untold_slack_user_ids'           => json_encode($untoldSlackUserIds),
            'ip_address'                      => $ip,
            'viewed_at'                       => now(),
        ]);
    }

    /**
     * Each member is told once per request, the first time a conversation of theirs is opened. The person concerned was
     * told at approval.
     *
     * @param  array<int, int>  $memberIds
     * @return array<int, int>
     */
    private function tell(StaffMessageAccessRequest $accessRequest, array $memberIds): array
    {
        if ($accessRequest->tell_forbidden) {
            return [];
        }
        $alreadyTold = DB::table('staff_message_access_views')->where('staff_message_access_request_id', $accessRequest->id)
            ->pluck('told_user_ids')->flatMap(fn (string $ids) => json_decode($ids, true))->push($accessRequest->subject_user_id)->all();

        $members = User::whereIn('id', array_diff($memberIds, $alreadyTold))->orderBy('id')->get();
        $members->each(fn (User $member) => $member->notify(new StaffMessageAccessNotification(
            __('A conversation of yours was opened'),
            __('Messages in a conversation you are part of were opened on :date for :reason. :requester asked for it and :approver approved it. Every look is recorded.', [
                'date'      => now()->utc()->toDateString(),
                'reason'    => $accessRequest->reasonLabel(),
                'requester' => $accessRequest->requestedBy->contact_name,
                'approver'  => $accessRequest->approvedBy->contact_name,
            ])
        )));

        return $members->pluck('id')->all();
    }

    /**
     * @return array<int, int>
     */
    private function verbaMemberIds(StaffMessageAccessRequest $accessRequest, int $conversationId, Collection $messages): array
    {
        $conversation = StaffConversation::findOrFail($conversationId);
        $participants = $conversation->hasParticipant($accessRequest->subject) ? $conversation->participants()->pluck('users.id') : collect();

        return $participants->merge($messages->pluck('user_id'))->unique()->values()->all();
    }

    /**
     * @return array{0: array<int, int>, 1: array<int, string>}
     */
    private function slackMemberIds(StaffMessageAccessRequest $accessRequest, int $channelId, Collection $messages): array
    {
        $slackIds = $messages->pluck('slack_user_id');
        if ($accessRequest->wholeSlackChannelIds()->whereKey($channelId)->exists()) {
            $slackIds = $slackIds->merge(SlackChannelMember::where('slack_channel_id', $channelId)->pluck('slack_user_id'));
        }
        $slackIds = $slackIds->filter()->unique()->values();
        $links    = StaffMessageAccessRequest::slackLinks()->whereIn('slack_id', $slackIds)->get();
        $bots     = SlackUser::whereIn('slack_id', $slackIds)->where('is_bot', true)->pluck('slack_id');

        return [
            $links->pluck('user_id')->unique()->values()->all(),
            $slackIds->diff($links->pluck('slack_id'))->diff($bots)->values()->all(),
        ];
    }

    /**
     * @return array<int, array{kind: string, name: string|null, members: array<int, string>}>
     */
    public function verbaNames(Collection $ids): array
    {
        return StaffConversation::whereIn('id', $ids)->with('participants')->get()->mapWithKeys(fn (StaffConversation $conversation) => [
            $conversation->id => [
                'kind'    => $conversation->context_type ?? $conversation->type,
                'name'    => $conversation->name,
                'members' => $conversation->participants->pluck('contact_name')->all(),
            ],
        ])->all();
    }

    /**
     * @return array<int, array{kind: string, name: string|null, members: array<int, string>}>
     */
    public function slackNames(Collection $ids): array
    {
        $channels = SlackChannel::whereIn('id', $ids)->with('members')->get();
        $people   = SlackUser::whereIn('slack_id', $channels->where('is_public', false)->flatMap->members->pluck('slack_user_id'))->pluck('real_name', 'slack_id');

        return $channels->mapWithKeys(fn (SlackChannel $channel) => [
            $channel->id => [
                'kind'    => $channel->direct_type ?? ($channel->is_public ? 'public_channel' : 'private_channel'),
                'name'    => $channel->name,
                'members' => $channel->is_public ? [] : $channel->members->map(fn (SlackChannelMember $member) => $people[$member->slack_user_id] ?? $member->slack_user_id)->all(),
            ],
        ])->all();
    }

    public function asController(StaffMessageAccessRequest $staffMessageAccessRequest, ActionRequest $request): JsonResponse
    {
        return $this->respond($this->conversations($staffMessageAccessRequest, $request->user(), $request->ip()));
    }

    public function inConversation(StaffMessageAccessRequest $staffMessageAccessRequest, string $source, int $conversationId, ActionRequest $request): JsonResponse
    {
        return $this->respond($this->messages($staffMessageAccessRequest, $request->user(), $source, $conversationId, max(1, $request->integer('page')), $request->ip()));
    }

    private function respond(array $data): JsonResponse
    {
        return response()->json(['data' => $data])->header('Cache-Control', 'no-store, private');
    }
}
