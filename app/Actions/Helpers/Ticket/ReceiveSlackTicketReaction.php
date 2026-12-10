<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 12 Sep 2026 12:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Helpers\Ticket;

use App\Actions\Chat\Staff\Slack\StoreSlackMessage;
use App\Actions\Chat\Staff\Slack\StoreSlackPrivateMessage;
use App\Actions\Chat\Staff\Slack\StoreSlackDirectMessage;
use App\Actions\Chat\Staff\Slack\StoreSlackEmoji;
use App\Actions\Chat\Staff\Slack\StoreSlackMessageReaction;
use App\Actions\Chat\Staff\Slack\StoreSlackPin;
use App\Actions\Chat\Staff\Slack\UpdateSlackChannelFromEvent;
use App\Actions\Chat\Staff\Slack\UpdateSlackChannelMember;
use App\Actions\Chat\Staff\Slack\StoreSlackUser;
use App\Actions\Chat\Staff\Slack\SlackWorkspace;
use App\Models\Chat\SlackChannel;
use App\Models\Chat\StaffMessageLink;
use App\Actions\Helpers\Ticket\Concerns\WithSlack;
use App\Models\Helpers\Ticket;
use App\Models\SysAdmin\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

class ReceiveSlackTicketReaction
{
    use AsAction;
    use WithSlack;

    public function handle(Group $group, string $channel, string $ts, ?string $reactedBy = null): ?Ticket
    {
        $existing = Ticket::where(
            fn ($query) => $query
            ->where(fn ($origin) => $origin->where('data->slack->ts', $ts)->where('data->slack->channel_id', $channel))
            ->orWhere(fn ($alert) => $alert->where('data->slack_alert->ts', $ts)->where('data->slack_alert->channel', $channel))
        )->first() ?? $this->ticketRaisedInVerba($channel, $ts);
        if ($existing) {
            return $existing;
        }

        $client  = $this->slackClient();
        $message = $client?->get('conversations.history', ['channel' => $channel, 'latest' => $ts, 'oldest' => $ts, 'inclusive' => true, 'limit' => 1])->json('messages.0');
        if (!$message) {
            Log::warning('Slack ticket reaction: message not found', ['channel' => $channel, 'ts' => $ts]);

            return null;
        }

        $reporterId = Arr::get($message, 'user');
        if ($reporterId && !$this->slackUserToAikuUser($reporterId)) {
            $reporterId = $reactedBy;
        }
        [$subject, $description] = array_pad(explode("\n", trim((string) Arr::get($message, 'text', '')), 2), 2, null);

        return StoreTicketFromSlack::run($group, [
            'user_id'     => $reporterId ?: Arr::get($message, 'user'),
            'channel_id'  => $channel,
            'ts'          => $ts,
            'subject'     => $subject,
            'description' => $description,
            'files'       => Arr::get($message, 'files', []),
        ]);
    }

    private function ticketRaisedInVerba(string $channel, string $ts): ?Ticket
    {
        $link = StaffMessageLink::where('model_type', 'Ticket')
            ->where('type', StaffMessageLink::RAISED)
            ->whereHas('slackMessage', fn ($message) => $message->where('ts', $ts)->whereHas('channel', fn ($slackChannel) => $slackChannel->where('slack_id', $channel)))
            ->first();

        return $link?->model;
    }

    public function asController(Request $request): JsonResponse
    {
        $workspace = $this->slackSigningWorkspace($request);
        abort_unless((bool) $workspace, 401);

        if ($request->input('type') === 'url_verification') {
            return response()->json(['challenge' => $request->input('challenge')]);
        }

        $event     = $request->input('event', []);
        $channelId = self::eventChannelId($event);
        $isDirectMessage = Arr::get($event, 'type') === 'message' && in_array(Arr::get($event, 'channel_type'), StoreSlackDirectMessage::TYPES, true);
        if ($channelId && !$workspace->owns(SlackChannel::where('slack_id', $channelId)->first())) {
            if ($isDirectMessage) {
                return response()->json(['ok' => true]);
            }

            return $workspace->isMain() ? $this->ticketsOnly($event) : response()->json(['ok' => true]);
        }
        if (!$workspace->isMain()) {
            return $this->fromOtherWorkspace($workspace, $event, $channelId, (array) $request->input('authorizations.0', []));
        }
        if (in_array(Arr::get($event, 'type'), ['user_change', 'team_join'], true)) {
            if (!SlackWorkspace::isOtherTeam(Arr::get($event, 'user.team_id'))) {
                StoreSlackUser::dispatch((array) Arr::get($event, 'user', []));
            }

            return response()->json(['ok' => true]);
        }
        if (Arr::get($event, 'type') === 'emoji_changed') {
            dispatch(fn () => StoreSlackEmoji::make()->fromEvent($event));

            return response()->json(['ok' => true]);
        }
        if (in_array(Arr::get($event, 'type'), ['pin_added', 'pin_removed'], true)) {
            $this->pin($event, (array) $request->input('authorizations.0', []), $workspace);

            return response()->json(['ok' => true]);
        }
        if (in_array(Arr::get($event, 'type'), UpdateSlackChannelFromEvent::EVENTS, true)) {
            UpdateSlackChannelFromEvent::run($event, $request->input('authorizations.0.user_id'));
            if (in_array(Arr::get($event, 'type'), ['member_joined_channel', 'member_left_channel'], true)) {
                UpdateSlackChannelMember::dispatch($event);
            }

            return response()->json(['ok' => true]);
        }
        if ($isDirectMessage) {
            $this->directMessage($event, (array) $request->input('authorizations.0', []), $workspace);

            return response()->json(['ok' => true]);
        }
        if (Arr::get($event, 'type') === 'message') {
            if (Arr::get($event, 'subtype') === 'channel_convert_to_private' || Arr::get($event, 'channel_type') === 'group') {
                UpdateSlackChannelFromEvent::make()->markPrivate((string) Arr::get($event, 'channel'));
            }
            $this->storeTicketComment($event);
            if (Arr::get($event, 'channel_type') === 'group') {
                rescue(fn () => StoreSlackPrivateMessage::run($event), fn (Throwable $exception) => Log::warning('Slack private message not stored', ['channel' => Arr::get($event, 'channel'), 'ts' => Arr::get($event, 'ts'), 'error' => $exception::class]), false);
            } elseif (Arr::get($event, 'subtype') !== 'channel_convert_to_private') {
                StoreSlackMessage::dispatch($event);
            }

            return response()->json(['ok' => true]);
        }
        if (in_array(Arr::get($event, 'type'), ['reaction_added', 'reaction_removed'], true)) {
            $this->reaction($event, (array) $request->input('authorizations.0', []), $workspace);
        }
        if (
            Arr::get($event, 'type') !== 'reaction_added'
            || Arr::get($event, 'reaction') !== config('services.slack.ticket_reaction')
            || Arr::get($event, 'item.type') !== 'message'
        ) {
            return response()->json(['ok' => true]);
        }

        $group = Group::firstOrFail();
        dispatch(fn () => $this->handle($group, Arr::get($event, 'item.channel'), Arr::get($event, 'item.ts'), Arr::get($event, 'user')));

        return response()->json(['ok' => true]);
    }

    /**
     * A private channel's words never sit in a queue payload or failed_jobs, so its event is handled inline (INI-636).
     *
     * @param  array<string, mixed>  $event
     */
    private function storeTicketComment(array $event): void
    {
        if (Arr::get($event, 'channel_type') === 'group') {
            rescue(fn () => StoreTicketCommentFromSlackThread::run($event), fn (Throwable $exception) => Log::warning('Slack ticket comment not stored', ['channel' => Arr::get($event, 'channel'), 'ts' => Arr::get($event, 'ts'), 'error' => $exception::class]), false);

            return;
        }
        dispatch(fn () => StoreTicketCommentFromSlackThread::run($event));
    }

    /**
     * Removing a reaction rewrites the message, and a database error carries the words it was saving: inline and unreported.
     *
     * @param  array<string, mixed>  $event
     */
    private function storeReaction(array $event): void
    {
        if (SlackChannel::keptPrivate()->where('slack_id', Arr::get($event, 'item.channel'))->exists()) {
            rescue(fn () => StoreSlackMessageReaction::run($event), report: false);

            return;
        }
        StoreSlackMessageReaction::dispatch($event);
    }

    /**
     * @param  array<string, mixed>  $event
     */
    public static function eventChannelId(array $event): ?string
    {
        $channel = Arr::get($event, 'channel') ?? Arr::get($event, 'item.channel') ?? Arr::get($event, 'channel_id');

        return is_array($channel) ? Arr::get($channel, 'id') : $channel;
    }

    /**
     * A main-app event in a channel another workspace keeps for Verba (a shared channel): Verba skips it, tickets still
     * hear it, since tickets live in the main workspace only.
     *
     * @param  array<string, mixed>  $event
     */
    private function ticketsOnly(array $event): JsonResponse
    {
        if (Arr::get($event, 'type') === 'message') {
            $this->storeTicketComment($event);
        }
        if (Arr::get($event, 'type') === 'reaction_added' && Arr::get($event, 'reaction') === config('services.slack.ticket_reaction') && Arr::get($event, 'item.type') === 'message') {
            $group = Group::firstOrFail();
            dispatch(fn () => $this->handle($group, Arr::get($event, 'item.channel'), Arr::get($event, 'item.ts'), Arr::get($event, 'user')));
        }

        return response()->json(['ok' => true]);
    }

    /**
     * Another workspace (INI-540) brings its people, channels, public and private channel messages, reactions and pins.
     * Tickets, custom emoji and direct messages stay with the main workspace. A public channel it tells about for the first
     * time is created as its own before the usual handlers store anything in it.
     *
     * @param  array<string, mixed>  $event
     */
    private function fromOtherWorkspace(SlackWorkspace $workspace, array $event, ?string $channelId, array $authorization): JsonResponse
    {
        $type      = Arr::get($event, 'type');
        $botUserId = Arr::get($authorization, 'user_id');
        if ($channelId && ($type === 'channel_created' || ($type === 'message' && Arr::get($event, 'channel_type') === 'channel'))) {
            SlackChannel::firstOrCreate(['slack_id' => $channelId], ['group_id' => Group::firstOrFail()->id, 'slack_team_id' => $workspace->teamId, 'is_member' => true]);
        }

        match (true) {
            in_array($type, ['user_change', 'team_join'], true)          => Arr::get($event, 'user.team_id') === $workspace->teamId ? StoreSlackUser::dispatch((array) Arr::get($event, 'user', [])) : null,
            in_array($type, ['pin_added', 'pin_removed'], true)          => $this->pin($event, $authorization, $workspace),
            in_array($type, ['reaction_added', 'reaction_removed'], true) => $this->reaction($event, $authorization, $workspace),
            in_array($type, UpdateSlackChannelFromEvent::EVENTS, true)    => $this->channelEvent($event, $botUserId, $workspace),
            $type === 'message' && in_array(Arr::get($event, 'channel_type'), StoreSlackDirectMessage::TYPES, true) => $this->directMessage($event, $authorization, $workspace),
            $type === 'message'                                           => $this->otherWorkspaceMessage($event),
            default                                                       => null,
        };

        return response()->json(['ok' => true]);
    }

    /**
     * Stored inline, never queued, so its text never sits in a queue payload. Only a person's own token delivers it, never a bot.
     *
     * @param  array<string, mixed>  $event
     * @param  array<string, mixed>  $authorization
     */
    private function directMessage(array $event, array $authorization, SlackWorkspace $workspace): void
    {
        if (Arr::get($authorization, 'is_bot') === false) {
            rescue(fn () => StoreSlackDirectMessage::run($event, $authorization, $workspace), fn (Throwable $exception) => Log::warning('Slack direct message not stored', ['channel' => Arr::get($event, 'channel'), 'ts' => Arr::get($event, 'ts'), 'error' => $exception::class]), false);
        }
    }

    /**
     * A pin in a public channel is queued as before. A pin event of a DM or private channel carries the message's words, so
     * it is stored inline, never queued (HELP-5214); in a DM only when an opted-in person's own token delivers it, as reactions.
     *
     * @param  array<string, mixed>  $event
     * @param  array<string, mixed>  $authorization
     */
    private function pin(array $event, array $authorization, SlackWorkspace $workspace): void
    {
        $channel = SlackChannel::where('slack_id', (string) Arr::get($event, 'channel_id'))->first(['id', 'is_public', 'direct_type']);
        if (!$channel || $channel->is_public) {
            dispatch(fn () => StoreSlackPin::make()->fromEvent($event));

            return;
        }
        $deliveredBy = Arr::get($authorization, 'user_id');
        if ($channel->direct_type && !(Arr::get($authorization, 'is_bot') === false && is_string($deliveredBy) && StoreSlackDirectMessage::hasOptedIn($deliveredBy, $workspace))) {
            return;
        }
        rescue(fn () => StoreSlackPin::make()->fromEvent($event), report: false);
    }

    /**
     * @param  array<string, mixed>  $event
     * @param  array<string, mixed>  $authorization
     */
    private function reaction(array $event, array $authorization, SlackWorkspace $workspace): void
    {
        if (!SlackChannel::keptDirect()->where('slack_id', Arr::get($event, 'item.channel'))->exists()) {
            $this->storeReaction($event);

            return;
        }
        $deliveredBy = Arr::get($authorization, 'user_id');
        if (Arr::get($authorization, 'is_bot') === false && is_string($deliveredBy) && StoreSlackDirectMessage::hasOptedIn($deliveredBy, $workspace)) {
            rescue(fn () => StoreSlackMessageReaction::make()->inDirect($event), report: false);
        }
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function channelEvent(array $event, ?string $botUserId, SlackWorkspace $workspace): void
    {
        UpdateSlackChannelFromEvent::run($event, $botUserId, $workspace->teamId);
        if (in_array(Arr::get($event, 'type'), ['member_joined_channel', 'member_left_channel'], true)) {
            UpdateSlackChannelMember::dispatch($event);
        }
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function otherWorkspaceMessage(array $event): void
    {
        $channelType = Arr::get($event, 'channel_type');
        if (Arr::get($event, 'subtype') === 'channel_convert_to_private' || $channelType === 'group') {
            UpdateSlackChannelFromEvent::make()->markPrivate((string) Arr::get($event, 'channel'));
        }
        if ($channelType === 'group') {
            rescue(fn () => StoreSlackPrivateMessage::run($event), fn (Throwable $exception) => Log::warning('Slack private message not stored', ['channel' => Arr::get($event, 'channel'), 'ts' => Arr::get($event, 'ts'), 'error' => $exception::class]), false);
        } elseif ($channelType === 'channel' && Arr::get($event, 'subtype') !== 'channel_convert_to_private') {
            StoreSlackMessage::dispatch($event);
        }
    }
}
