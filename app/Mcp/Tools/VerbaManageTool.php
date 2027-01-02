<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 16:20:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Mcp\Tools;

use App\Actions\Chat\Staff\Alert\ResolveStaffAlert;
use App\Actions\Chat\Staff\DeleteStaffMessage;
use App\Actions\Chat\Staff\MarkStaffConversationRead;
use App\Actions\Chat\Staff\Scheduled\ScheduleStaffMessage;
use App\Actions\Chat\Staff\Scheduled\StoreStaffMessageReminder;
use App\Actions\Chat\Staff\Scheduled\UpdateStaffMessageSchedule;
use App\Actions\Chat\Staff\Slack\Write\AddSlackChannelBookmark;
use App\Actions\Chat\Staff\Slack\Write\DeleteSlackMessage;
use App\Actions\Chat\Staff\Slack\Write\SendSlackMessage;
use App\Actions\Chat\Staff\Slack\Write\StoreSlackPublicChannel;
use App\Actions\Chat\Staff\Slack\Write\ToggleSlackMessagePin;
use App\Actions\Chat\Staff\Slack\Write\ToggleSlackMessageReaction;
use App\Actions\Chat\Staff\StoreStaffConversation;
use App\Actions\Chat\Staff\Team\ToggleStaffConversationMute;
use App\Actions\Chat\Staff\ToggleStaffConversationWatch;
use App\Actions\Chat\Staff\ToggleStaffMessageReaction;
use App\Actions\Tasks\GetAikuAssistant;
use App\Enums\SysAdmin\Authorisation\GroupPermissionsEnum;
use App\Models\Chat\SlackChannel;
use App\Models\Chat\SlackMessage;
use App\Models\Chat\StaffConversation;
use App\Models\Chat\StaffMessage;
use App\Models\Chat\StaffMessageAccessRequest;
use App\Models\Chat\StaffMessageSchedule;
use App\Models\SysAdmin\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

/**
 * Manages Verba as its user (INI-460) through the actions behind the Verba screens. The Slack ones check access in
 * handle(); Verba's own mostly check it only for a web request, so plan() asks the same before the preview and again
 * before the change. V·Team members, names and votes are left out: positions and votes decide them. Nothing is written to the AI
 * changes log, and LogMcpRequest keeps no text, names or links, because what staff write stays out of every log.
 */
#[Description('Manages Verba in the user\'s name, with their own rights. Reads: action=members lists who is in a conversation (conversation), action=scheduled lists the user\'s own scheduled messages. Changes: create_private_v_desk (Verba admins only: name, people = aiku usernames), create_public_v_desk (Verba admins only: a public Slack channel, name in Slack style, text = description), schedule (conversation, text, send_at, optional reply_to or thread_ts), reschedule (schedule, send_at, optional text), cancel_scheduled (schedule), remind (conversation, message, send_at), react and unreact (conversation, message, emoji), pin and unpin (public V·Desks: conversation, message), bookmark (public V·Desks: conversation, name, link), for Verba conversations mute, unmute, follow, unfollow and mark_read (conversation), delete_message (conversation, message: takes a message this user sent away for everyone, e.g. one sent by mistake; the aiku and wayan accounts also delete what they sent with aiku_to, with the conversation and message_id that verba-send-tool returned), and resolve_alert (the Alerts feed: conversation, message = the alert\'s message id, optional text = what was found or done, shown inside the alert). message is a message id in Verba or a ts in a V·Desk, both from verba-tool. send_at is YYYY-MM-DD HH:MM in the user\'s own time zone. Every change first returns a preview and a confirm_token and changes nothing: show it to the user and, only after they say yes in their own words, call again with the same arguments, confirm=true, that confirm_token and their request text. A token works once, only for what it previewed. Slack changes need the user\'s own Slack connection. It never changes who is in a V·Team, its name or its votes.')]
class VerbaManageTool extends Tool
{
    use WithVerbaConversation;

    private const array READS = ['members', 'scheduled'];

    private const array CHANGES = [
        'create_private_v_desk', 'create_public_v_desk', 'schedule', 'reschedule', 'cancel_scheduled', 'remind',
        'react', 'unreact', 'pin', 'unpin', 'bookmark', 'mute', 'unmute', 'follow', 'unfollow', 'mark_read', 'resolve_alert', 'delete_message',
    ];

    private const array WITHOUT_CONVERSATION = ['scheduled', 'create_private_v_desk', 'create_public_v_desk', 'reschedule', 'cancel_scheduled'];

    private const string TOKEN_PREFIX = 'mcp-verba-manage-token:';

    private const int TOKEN_MINUTES = 30;

    private const int CHANGES_PER_MINUTE = 20;

    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'action'        => ['required', 'string', 'in:'.implode(',', [...self::READS, ...self::CHANGES])],
            'conversation'  => ['sometimes', 'nullable', 'string', 'max:40'],
            'message'       => ['sometimes', 'nullable', 'string', 'regex:/^\d{1,18}(\.\d{1,8})?$/'],
            'name'          => ['sometimes', 'nullable', 'string', 'max:255'],
            'people'        => ['sometimes', 'array', 'max:50'],
            'people.*'      => ['string', 'max:255'],
            'text'          => ['sometimes', 'nullable', 'string', 'max:'.ScheduleStaffMessage::MAX_STAFF_LENGTH],
            'link'          => ['sometimes', 'nullable', 'string', 'max:2000'],
            'emoji'         => ['sometimes', 'nullable', 'string', 'max:16'],
            'send_at'       => ['sometimes', 'nullable', 'string', 'max:16'],
            'reply_to'      => ['sometimes', 'nullable', 'integer'],
            'thread_ts'     => ['sometimes', 'nullable', 'string', 'regex:/^\d{1,12}\.\d{1,8}$/'],
            'schedule'      => ['sometimes', 'nullable', 'integer'],
            'confirm'       => ['sometimes', 'boolean'],
            'confirm_token' => ['required_if:confirm,true', 'nullable', 'string', 'max:64'],
            'request_text'  => ['required_if:confirm,true', 'nullable', 'string', 'max:4000'],
        ]);
        foreach (['text', 'name'] as $field) {
            $data[$field] = trim(str_replace("\u{E000}", '', (string) ($data[$field] ?? '')));
        }

        /** @var User $user */
        $user         = $request->user();
        $action       = $data['action'];
        $conversation = null;

        if (!in_array($action, self::WITHOUT_CONVERSATION, true)) {
            $conversation = $this->verbaConversation($user, (string) ($data['conversation'] ?? ''))
                ?? ($action === 'delete_message' ? $this->sentAsAiku($user, $data)?->conversation : null);
            if (!$conversation) {
                return Response::error(self::NOT_FOUND);
            }
        }

        if ($action === 'members') {
            return Response::json(['conversation' => self::verbaId($conversation), 'members' => $this->members($conversation)]);
        }
        if ($action === 'scheduled') {
            return Response::json(['scheduled' => $this->scheduled($user)]);
        }

        try {
            [$preview, $change] = $this->plan($user, $action, $conversation, $data);

            $fingerprint = hash('sha256', (string) json_encode([$user->id, collect($data)->except(['confirm', 'confirm_token', 'request_text'])->sortKeys()->all()]));
            if (!$request->boolean('confirm')) {
                $token = Str::random(40);
                Cache::put(self::TOKEN_PREFIX.$token, $fingerprint, now()->addMinutes(self::TOKEN_MINUTES));

                return Response::json([
                    'preview'       => ['action' => $action, ...array_filter($preview, fn ($value) => $value !== null && $value !== '')],
                    'confirm_token' => $token,
                    'next'          => 'Nothing was changed. Show this to the user; only after they say yes, call again with the same arguments, confirm=true, this confirm_token and their request text. The token works once, for '.self::TOKEN_MINUTES.' minutes.',
                ]);
            }

            $rateKey = 'mcp-verba-manage:'.$user->id;
            if (RateLimiter::tooManyAttempts($rateKey, self::CHANGES_PER_MINUTE)) {
                return Response::error('Too many changes in a minute; wait a little. Nothing was changed.');
            }
            $expected = Cache::pull(self::TOKEN_PREFIX.$data['confirm_token']);
            if (!$expected || !hash_equals($expected, $fingerprint)) {
                return Response::error('That confirm_token is unknown, used or for another change. Preview again (without confirm), show the user, and confirm with the new token. Nothing was changed.');
            }
            RateLimiter::hit($rateKey);

            return Response::json(['done' => true, 'action' => $action, ...($change() ?? [])]);
        } catch (ValidationException $exception) {
            return Response::error(implode(' ', $exception->validator->errors()->all()).' Nothing was changed.');
        }
    }

    /**
     * Checks everything and returns what to show and what to run, without changing anything.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: array<string, mixed>, 1: callable(): (array<string, mixed>|null)}
     */
    private function plan(User $user, string $action, StaffConversation|SlackChannel|null $conversation, array $data): array
    {
        $isSlack = $conversation instanceof SlackChannel;
        $where   = $conversation ? ['conversation' => self::verbaId($conversation), 'in' => $isSlack ? ($conversation->direct_type ? 'Slack direct message' : '#'.$conversation->name) : $this->nameOf($conversation, $user)] : [];

        switch ($action) {
            case 'create_private_v_desk':
                $this->refuseUnlessVerbaAdmin($user);
                $this->need($data, 'name');
                $people = $this->people($user, $data['people'] ?? []);
                \App\Actions\Chat\Staff\AddStaffConversationMembers::ensureInvitable($people);

                return [
                    ['name' => $data['name'], 'people' => $people->map(fn (User $person) => $person->chatName())->values()->all()],
                    fn () => ['conversation' => StoreStaffConversation::run($user, ['name' => $data['name'], 'user_ids' => $people->pluck('id')->all()])->ulid],
                ];

            case 'create_public_v_desk':
                $this->refuseUnlessVerbaAdmin($user);
                $store  = StoreSlackPublicChannel::make();
                $values = Validator::validate(['name' => $data['name'], 'description' => $data['text'] ?: null], $store->rules());

                return [
                    ['name' => '#'.$values['name'], 'description' => $values['description'] ?? null, 'where' => 'a public channel in Slack, which everyone there can see'],
                    fn () => ['conversation' => self::verbaId($store->handle($user, $values['name'], $values['description'] ?? null))],
                ];

            case 'schedule':
                $this->need($data, 'text', 'send_at');
                $sendAt = ScheduleStaffMessage::sendAt($user, $data['send_at']);
                ScheduleStaffMessage::ensureSendable($user, $isSlack ? $conversation : null, $isSlack ? null : $conversation, $data['text'], false, $data['thread_ts'] ?? null, $data['reply_to'] ?? null);
                if (!$isSlack && !$conversation->isActiveParticipant($user)) {
                    $this->refuse('This user is no longer in that conversation.');
                }
                if (!$isSlack && $conversation->isBotDirect()) {
                    $this->refuse('Messages to Aiku cannot be scheduled.');
                }

                return [
                    [...$where, 'text' => $data['text'], 'answers' => $this->answered($conversation, $data), 'send_at' => $sendAt->setTimezone($user->timezone_name)->format('Y-m-d H:i T'), 'via' => $isSlack ? 'Slack, as the user' : 'Verba'],
                    fn () => ['schedule' => ScheduleStaffMessage::make()->handle($user, $conversation, [
                        'text'      => $data['text'],
                        'send_at'   => $data['send_at'],
                        'thread_ts' => $data['thread_ts'] ?? null,
                        'parent_id' => $data['reply_to'] ?? null,
                    ])->id],
                ];

            case 'reschedule':
            case 'cancel_scheduled':
                $schedule = StaffMessageSchedule::where('user_id', $user->id)->whereKey($data['schedule'] ?? 0)->first();
                if (!$schedule || !in_array($schedule->state, [StaffMessageSchedule::PENDING, StaffMessageSchedule::FAILED], true)) {
                    $this->refuse('No scheduled message of this user with that id is waiting; list them with action=scheduled.');
                }
                if ($action === 'cancel_scheduled') {
                    return [['schedule' => $schedule->id, 'text' => $schedule->text], fn () => tap(null, fn () => UpdateStaffMessageSchedule::make()->cancel($schedule))];
                }
                $this->need($data, 'send_at');
                if ($schedule->state !== StaffMessageSchedule::PENDING) {
                    $this->refuse('That message failed and cannot be rescheduled; cancel it and schedule a new one.');
                }
                if ($data['text'] !== '' && preg_match(SendSlackMessage::MENTION, $schedule->text)) {
                    $this->refuse('The text of a message with Slack mentions cannot be changed, only its time. Leave text out.');
                }

                return [
                    ['schedule' => $schedule->id, 'text' => $data['text'] ?: $schedule->text, 'send_at' => ScheduleStaffMessage::sendAt($user, $data['send_at'])->setTimezone($user->timezone_name)->format('Y-m-d H:i T')],
                    fn () => tap(null, fn () => UpdateStaffMessageSchedule::make()->handle($schedule, ['send_at' => $data['send_at'], 'text' => $data['text'] ?: null])),
                ];

            case 'remind':
                $this->need($data, 'send_at');
                $message = $this->message($conversation, $user, $data);

                return [
                    [...$where, 'message' => $data['message'], 'message_text' => $this->excerpt($message), 'remind_at' => ScheduleStaffMessage::sendAt($user, $data['send_at'])->setTimezone($user->timezone_name)->format('Y-m-d H:i T')],
                    fn () => tap(null, fn () => StoreStaffMessageReminder::make()->handle($user, $message, $data['send_at'])),
                ];

            case 'react':
            case 'unreact':
                $this->need($data, 'emoji');
                $message = $this->message($conversation, $user, $data);
                $adds    = $action === 'react';
                $name    = $isSlack ? ToggleSlackMessageReaction::nameOf($data['emoji']) : null;
                if ($isSlack && !$name) {
                    $this->refuse('Slack does not know this emoji.');
                }
                if (!$isSlack) {
                    $this->needActive($conversation, $user);
                } elseif ($conversation->is_private && !$conversation->direct_type) {
                    $this->refuse('Private V·Desks from Slack can only be read here; react in Verba.');
                }

                return [
                    [...$where, 'message' => $data['message'], 'message_text' => $this->excerpt($message), 'emoji' => $data['emoji']],
                    function () use ($isSlack, $user, $conversation, $message, $name, $adds, $data) {
                        if ($isSlack) {
                            ToggleSlackMessageReaction::make()->handle($user, $conversation, $message->ts, $name, $adds);
                        } elseif ($message->reactions()->where('user_id', $user->id)->where('emoji', $data['emoji'])->exists() !== $adds) {
                            ToggleStaffMessageReaction::run($message, $user, $data['emoji']);
                        }

                        return null;
                    },
                ];

            case 'pin':
            case 'unpin':
                $this->needPublicSlack($conversation, $user);
                $message = $this->message($conversation, $user, $data);

                return [
                    [...$where, 'message' => $data['message'], 'message_text' => $this->excerpt($message), 'shown_to' => 'everyone in the Slack channel'],
                    fn () => tap(null, fn () => ToggleSlackMessagePin::make()->handle($user, $conversation, $message->ts, $action === 'pin')),
                ];

            case 'bookmark':
                $this->needPublicSlack($conversation, $user);
                $bookmark = AddSlackChannelBookmark::make();
                $values   = Validator::validate(['title' => $data['name'], 'link' => $data['link'] ?? null], $bookmark->rules());

                return [
                    [...$where, 'name' => $values['title'], 'link' => $values['link'], 'shown_to' => 'everyone in the Slack channel'],
                    fn () => tap(null, fn () => $bookmark->handle($user, $conversation, $values)),
                ];

            case 'resolve_alert':
                $message = $isSlack ? null : $this->message($conversation, $user, $data);
                $alert   = $message?->alert;
                if (!$alert || !ResolveStaffAlert::isFeedMember($alert, $user)) {
                    $this->refuse('That message is not an alert this user may resolve.');
                }
                if ($alert->isResolved()) {
                    $this->refuse('That alert is already resolved.');
                }
                if (mb_strlen($data['text']) > ResolveStaffAlert::MAX_NOTE_LENGTH) {
                    $this->refuse('The note is longer than '.ResolveStaffAlert::MAX_NOTE_LENGTH.' characters.');
                }

                return [
                    [...$where, 'message' => $data['message'], 'message_text' => $this->excerpt($message), 'note' => $data['text']],
                    fn () => ResolveStaffAlert::run($alert, $user, $data['text'])->summary(),
                ];

            case 'delete_message':
                $asAiku  = $this->sentAsAiku($user, $data);
                $message = $asAiku ?? $this->message($conversation, $user, $data);
                $author  = $asAiku?->user ?? $user;
                if ($message instanceof StaffMessage && !$message->isChangeableBy($author)) {
                    $this->refuse('That message cannot be deleted: only the user\'s own, and never a voice message, a call, a question to Aiku, an alert note or a message in a task.');
                }

                return [
                    [...$where, 'message' => $data['message'], 'message_text' => $this->excerpt($message), 'deleted_for' => $isSlack ? 'everyone in the Slack conversation' : 'everyone in the conversation'],
                    fn () => tap(null, fn () => $isSlack
                        ? DeleteSlackMessage::make()->handle($user, $conversation, $message->ts)
                        : DeleteStaffMessage::run($message, $author)),
                ];

            default:
                if ($isSlack) {
                    $this->refuse('That works only in Verba conversations, not in Slack V·Desks or Slack DMs.');
                }
                if (in_array($action, ['mute', 'unmute'], true)) {
                    $this->needActive($conversation, $user);
                }

                return [$where, fn () => tap(null, fn () => match ($action) {
                    'mute', 'unmute'     => ToggleStaffConversationMute::run($conversation, $user, $action === 'mute'),
                    'follow', 'unfollow' => ToggleStaffConversationWatch::run($conversation, $user, $action === 'follow'),
                    'mark_read'          => MarkStaffConversationRead::run($conversation, $user),
                })];
        }
    }

    /**
     * @param  array<int, string>  $usernames
     * @return Collection<int, User>
     */
    private function people(User $user, array $usernames): Collection
    {
        $wanted = collect($usernames)->map(fn (string $username) => mb_strtolower(ltrim(trim($username), '@')))->filter()->unique()->values();
        $people = User::where('group_id', $user->group_id)->where('status', true)->where('is_bot', false)->where('id', '!=', $user->id)
            ->whereIn(DB::raw('lower(username)'), $wanted->all())->get();
        $missing = $wanted->diff($people->map(fn (User $person) => mb_strtolower($person->username)));

        if ($people->isEmpty() || $missing->isNotEmpty()) {
            $this->refuse($missing->isEmpty() ? 'Give the aiku usernames of the people to add.' : 'No active colleague with these usernames: '.$missing->implode(', ').'.');
        }

        return $people;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function message(StaffConversation|SlackChannel $conversation, User $user, array $data): StaffMessage|SlackMessage
    {
        $this->need($data, 'message');
        $message = $conversation instanceof SlackChannel
            ? SlackMessage::where('slack_channel_id', $conversation->id)->where('ts', $data['message'])->first()
            : (ctype_digit($data['message']) ? $conversation->messages()->whereKey($data['message'])->first() : null);

        if (!StoreStaffMessageReminder::mayRemind($user, $message)) {
            $this->refuse('That message is not in this conversation.');
        }

        return $message;
    }

    /**
     * A message the aiku or wayan account wrote as Aiku with aiku_to. Only that path marks a message important, so
     * automatic notices, answers to questions and what the person wrote in that chat stay out of reach.
     *
     * @param  array<string, mixed>  $data
     */
    private function sentAsAiku(User $user, array $data): ?StaffMessage
    {
        if (!$user->is_bot || !in_array($user->username, StaffMessageAccessRequest::TOOL_ACCOUNTS, true) || !ctype_digit((string) ($data['message'] ?? ''))) {
            return null;
        }

        return StaffMessage::whereKey($data['message'])
            ->where('is_important', true)
            ->whereRelation('user', 'username', GetAikuAssistant::USERNAME)
            ->whereHas('conversation', fn ($conversation) => $conversation->where('group_id', $user->group_id)->where('ulid', (string) ($data['conversation'] ?? '')))
            ->first();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function answered(StaffConversation|SlackChannel $conversation, array $data): ?string
    {
        if ($conversation instanceof SlackChannel) {
            return blank($data['thread_ts'] ?? null) ? null : $this->excerpt(SlackMessage::where('slack_channel_id', $conversation->id)->where('ts', $data['thread_ts'])->first());
        }

        return blank($data['reply_to'] ?? null) ? null : $this->excerpt($conversation->messages()->whereKey($data['reply_to'])->first());
    }

    private function excerpt(StaffMessage|SlackMessage|null $message): string
    {
        return Str::limit((string) ($message instanceof SlackMessage ? $message->text : $message?->body), 200);
    }

    private function needActive(StaffConversation $conversation, User $user): void
    {
        if (!$conversation->isActiveParticipant($user)) {
            $this->refuse('This user is no longer in that conversation.');
        }
    }

    private function needPublicSlack(StaffConversation|SlackChannel $conversation, User $user): void
    {
        if (!$conversation instanceof SlackChannel || $conversation->direct_type || $conversation->is_private) {
            $this->refuse('That works only in public V·Desks (Slack channels).');
        }
        if (!SendSlackMessage::mayWrite($user, $conversation)) {
            $this->refuse('This user cannot write in that V·Desk.');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function need(array $data, string ...$fields): void
    {
        foreach ($fields as $field) {
            if (blank($data[$field] ?? null)) {
                $this->refuse($field.' is required for this action.');
            }
        }
    }

    private function refuseUnlessVerbaAdmin(User $user): void
    {
        if (!$user->authTo(GroupPermissionsEnum::VERBA_ADMIN->value)) {
            $this->refuse('Only Verba admins create V·Desks (HELP-4934). Offer a group chat instead, or ask a Verba admin.');
        }
    }

    private function refuse(string $reason): never
    {
        throw ValidationException::withMessages(['action' => $reason]);
    }

    private function nameOf(StaffConversation $conversation, User $user): string
    {
        return $conversation->name ?: $conversation->participants->where('id', '!=', $user->id)->map(fn (User $person) => $person->chatName())->implode(', ');
    }

    /**
     * @return array<int, array{name: string, username: string|null}>
     */
    private function members(StaffConversation|SlackChannel $conversation): array
    {
        if ($conversation instanceof StaffConversation) {
            return $conversation->activeParticipants()->get()->map(fn (User $person) => ['name' => $person->chatName(), 'username' => $person->username])->values()->all();
        }

        return DB::table('slack_channel_members')
            ->join('slack_users', 'slack_users.slack_id', '=', 'slack_channel_members.slack_user_id')
            ->leftJoin('users', 'users.id', '=', 'slack_users.user_id')
            ->where('slack_channel_members.slack_channel_id', $conversation->id)
            ->where('slack_users.is_deleted', false)
            ->orderBy('slack_users.id')
            ->limit(500)
            ->get(['users.username', 'users.contact_name', 'slack_users.display_name', 'slack_users.real_name', 'slack_users.name as slack_name'])
            ->map(fn (object $person) => ['name' => $person->contact_name ?: ($person->display_name ?: ($person->real_name ?: $person->slack_name)), 'username' => $person->username])
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function scheduled(User $user): array
    {
        return StaffMessageSchedule::where('user_id', $user->id)
            ->whereIn('state', [StaffMessageSchedule::PENDING, StaffMessageSchedule::SENDING, StaffMessageSchedule::FAILED])
            ->with('staffConversation:id,ulid')
            ->orderBy('send_at')->limit(ScheduleStaffMessage::MAX_PENDING_PER_PERSON)->get()
            ->map(fn (StaffMessageSchedule $schedule) => [
                'schedule'     => $schedule->id,
                'state'        => $schedule->state,
                'conversation' => $schedule->slack_channel_id ? 'slack-'.$schedule->slack_channel_id : $schedule->staffConversation?->ulid,
                'text'         => str_replace("\u{E000}", '', $schedule->text),
                'send_at'      => $schedule->send_at->copy()->setTimezone($user->timezone_name)->format('Y-m-d H:i T'),
            ])->all();
    }

    /**
     * @return array<string, JsonSchema>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'action'        => $schema->string()->enum([...self::READS, ...self::CHANGES])->description('What to do')->required(),
            'conversation'  => $schema->string()->description('Id from verba-tool: a Verba conversation id or slack-<number>'),
            'message'       => $schema->string()->description('Message id (Verba) or ts (V·Desks and Slack DMs), from verba-tool'),
            'name'          => $schema->string()->description('Name of the new V·Desk, or of the bookmark'),
            'people'        => $schema->array()->items($schema->string())->description('aiku usernames to add to the new private V·Desk'),
            'text'          => $schema->string()->description('The message to schedule, plain text, or the description of the public V·Desk'),
            'link'          => $schema->string()->description('Address of the bookmark'),
            'emoji'         => $schema->string()->description('One emoji character'),
            'send_at'       => $schema->string()->description('YYYY-MM-DD HH:MM in the user\'s own time zone'),
            'reply_to'      => $schema->integer()->description('schedule, Verba only: id of the message to answer'),
            'thread_ts'     => $schema->string()->description('schedule, Slack only: ts of the thread to reply in'),
            'schedule'      => $schema->integer()->description('Id of a scheduled message, from action=scheduled'),
            'confirm'       => $schema->boolean()->description('true only after the user has seen the preview and said yes'),
            'confirm_token' => $schema->string()->description('The confirm_token of the preview of this exact change; required with confirm=true'),
            'request_text'  => $schema->string()->description('The user\'s request, verbatim; required with confirm=true. Never logged'),
        ];
    }
}
