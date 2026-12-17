<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 13 Sep 2026 18:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Helpers\Ticket;

use App\Events\BroadcastRetinaTicketBadgeUpdate;
use App\Models\CRM\WebUser;
use App\Actions\SysAdmin\User\SendUserPushNotification;
use App\Enums\Helpers\Ticket\TicketQaStatusEnum;
use App\Actions\Chat\WithChatAgentAuthorisation;
use App\Enums\CRM\Livechat\ChatAssignmentStatusEnum;
use App\Enums\Helpers\Ticket\TicketStatusEnum;
use App\Enums\Helpers\Ticket\TicketTypeEnum;
use App\Models\Chat\ChatAiDraft;
use App\Models\Chat\ChatSession;
use App\Models\Chat\MetaChatSession;
use App\Enums\SysAdmin\User\UserNotificationEnum;
use App\Events\BroadcastTicketChanged;
use App\Models\Helpers\Ticket;
use App\Models\SysAdmin\User;
use App\Notifications\TicketNotification;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;

class NotifyTicketUsers
{
    use AsAction;
    use WithChatAgentAuthorisation;

    public function asked(Ticket $ticket, User $asker, string $question): void
    {
        $askedBy = $asker->contact_name ?: $asker->username;

        $this->handle(
            $ticket,
            $asker,
            $ticket->reporter,
            __(':reference needs your reply', ['reference' => $ticket->reference]),
            [
                __(':asker needs more information to continue with :reference (:subject):', ['asker' => $askedBy, 'reference' => $ticket->reference, 'subject' => $ticket->subject]),
                Str::limit($question, 2000),
                __('If there is no reply by :deadline the ticket will be cancelled.', ['deadline' => $ticket->waiting_until?->format('d M Y H:i')]),
            ],
            __('Reply on the ticket'),
            UserNotificationEnum::TICKET_NEEDS_REPLY,
            reason: 'needs_reply'
        );
    }

    public function done(Ticket $ticket, ?User $actor): void
    {
        $this->handle(
            $ticket,
            $actor,
            $ticket->reporter,
            __(':reference is done', ['reference' => $ticket->reference]),
            [
                $actor
                    ? __(':actor marked :reference (:subject) as done.', ['actor' => $actor->contact_name ?: $actor->username, 'reference' => $ticket->reference, 'subject' => $ticket->subject])
                    : __(':reference (:subject) is done.', ['reference' => $ticket->reference, 'subject' => $ticket->subject]),
                __('If something is still wrong, use the Reopen button on the ticket.'),
            ],
            __('Open the ticket'),
            UserNotificationEnum::TICKET_RESOLVED,
            reason: 'resolved'
        );
    }

    /**
     * A PRE ticket was resolved: the staff on each chat whose Aura draft named it (who holds the
     * chat, or held it last, and who used the draft) hear it is fixed, with a link to the chat,
     * as telling the customer is theirs to do (CUS-1856). Only those who can still open the chat.
     */
    public function premonitionFixed(Ticket $ticket, ?User $actor): void
    {
        if ($ticket->type !== TicketTypeEnum::PREMONITION) {
            return;
        }

        $drafts = ChatAiDraft::where('group_id', $ticket->group_id)
            ->whereRaw("jsonb_exists(facts->'premonitions', ?)", [$ticket->reference])
            ->with(['chatSession.shop.organisation', 'chatSession.webUser.customer', 'metaChatSession.shop.organisation', 'metaChatSession.customer'])
            ->get();

        $sent = [];
        foreach ($drafts->groupBy(fn (ChatAiDraft $draft) => $draft->chat_session_id ? 'c'.$draft->chat_session_id : 'm'.$draft->meta_chat_session_id) as $chatDrafts) {
            $session = $chatDrafts->first()->chatSession ?? $chatDrafts->first()->metaChatSession;
            if (!$session) {
                continue;
            }

            $assignments = $session->assignments()->with('chatAgent.user')->orderByDesc('id')->get();
            $holder      = $assignments->firstWhere('status', ChatAssignmentStatusEnum::ACTIVE) ?? $assignments->first();

            $recipients = collect([$holder?->chatAgent?->user])
                ->merge(User::whereIn('id', $chatDrafts->pluck('decided_by_user_id')->filter())->get())
                ->filter(fn ($user) => $user instanceof User && $this->userCanViewChatSession($user, $session))
                ->unique('id');

            $url      = $this->chatUrl($session);
            $customerModel = $session instanceof MetaChatSession ? $session->customer : $session->webUser?->customer;
            $customer      = $customerModel ? trim(($customerModel->name ?: $customerModel->contact_name).' ('.$customerModel->reference.')') : null;

            foreach ($recipients as $recipient) {
                $key = $recipient->id.'|'.$url;
                if (isset($sent[$key])) {
                    continue;
                }
                $sent[$key] = true;

                $this->handle(
                    $ticket,
                    $actor,
                    $recipient,
                    __(':reference is fixed: you can tell the customer', ['reference' => $ticket->reference]),
                    [
                        $customer
                            ? __(':reference (:subject) is fixed. It was found in your chat with :customer.', ['reference' => $ticket->reference, 'subject' => $ticket->subject, 'customer' => $customer])
                            : __(':reference (:subject) is fixed. It was found in a chat you handled.', ['reference' => $ticket->reference, 'subject' => $ticket->subject]),
                        __('Let the customer know it works now.'),
                    ],
                    __('Open the chat'),
                    UserNotificationEnum::PREMONITION_FIXED,
                    reason: 'premonition_fixed',
                    url: $url
                );
            }
        }
    }

    private function chatUrl(ChatSession|MetaChatSession $session): ?string
    {
        $organisationSlug = $session->shop?->organisation?->slug;
        if (!$organisationSlug) {
            return null;
        }

        if ($session instanceof MetaChatSession) {
            return route('grp.org.chat.inbox', ['organisation' => $organisationSlug]).'?channel=whatsapp&session='.$session->ulid;
        }

        return route('grp.org.chat.inbox.conversation', ['organisation' => $organisationSlug, 'chatSession' => $session->ulid]);
    }

    public function commented(Ticket $ticket, User $author, string $body): void
    {
        $authorName = $author->contact_name ?: $author->username;
        $mentioned  = $this->mentioned($ticket, $author, $body);

        if ($this->mentionsCustomer($ticket, $body)) {
            $this->notifyCustomer(
                $ticket,
                __(':author mentioned you on :reference', ['author' => $authorName, 'reference' => $ticket->reference]),
                [
                    __(':author mentioned you on :reference (:subject):', ['author' => $authorName, 'reference' => $ticket->reference, 'subject' => $ticket->subject]),
                    Str::limit($body, 2000),
                ],
                __('Open the ticket')
            );

            return;
        }

        $recipient = $ticket->isReportedBy($author) ? $ticket->assignee()->first() : $ticket->reporter;
        if ($recipient instanceof User && $mentioned->contains('id', $recipient->id)) {
            return;
        }

        $answersWaiting = $ticket->status === TicketStatusEnum::ANSWERED && $ticket->wasChanged('status');

        $this->handle(
            $ticket,
            $author,
            $recipient,
            $answersWaiting
                ? __(':author answered :reference', ['author' => $authorName, 'reference' => $ticket->reference])
                : __(':reference has a new comment', ['reference' => $ticket->reference]),
            [
                __(':author commented on :reference (:subject):', ['author' => $authorName, 'reference' => $ticket->reference, 'subject' => $ticket->subject]),
                Str::limit($body, 2000),
            ],
            __('Open the ticket'),
            UserNotificationEnum::TICKET_COMMENT,
            reason: $answersWaiting ? 'answered' : 'comment'
        );
    }

    /**
     * Tells each staff member @mentioned in a comment. Notes written with a status change or a
     * QA verdict get only this, as the change itself already has its own notification.
     *
     * @return \Illuminate\Support\Collection<int, User>
     */
    public function mentioned(Ticket $ticket, User $author, string $body): \Illuminate\Support\Collection
    {
        $authorName = $author->contact_name ?: $author->username;
        $mentioned  = $this->mentionedUsers($ticket, $body);

        foreach ($mentioned as $user) {
            $this->handle(
                $ticket,
                $author,
                $user,
                __(':author mentioned you on :reference', ['author' => $authorName, 'reference' => $ticket->reference]),
                [
                    __(':author mentioned you on :reference (:subject):', ['author' => $authorName, 'reference' => $ticket->reference, 'subject' => $ticket->subject]),
                    Str::limit($body, 2000),
                ],
                __('Open the ticket'),
                UserNotificationEnum::TICKET_MENTION,
                reason: 'mention'
            );
        }

        return $mentioned;
    }

    public function mentionsCustomer(Ticket $ticket, string $body): bool
    {
        $customerHandle = $ticket->reporter_type === 'WebUser' ? $ticket->customer?->slug : null;
        if (!$customerHandle) {
            return false;
        }

        preg_match_all('/(?<![\pL\pN._-])@([\pL\pN._-]{2,})/u', $body, $matches);

        return collect($matches[1])->map(fn (string $handle) => mb_strtolower(rtrim($handle, '.')))->contains(mb_strtolower($customerHandle));
    }

    /**
     * @param array<int, string> $lines
     */
    private function notifyCustomer(Ticket $ticket, string $subject, array $lines, string $actionLabel): void
    {
        // ponytail: customer-facing ticket notifications stay off in production until the team is ready to answer AD tickets in retina;
        // drop this guard together with the app()->isLocal() guards in GetRetinaDropshippingNavigation and GetRetinaLayout to launch it
        if (!app()->environment(['local', 'testing'])) {
            return;
        }

        if ($ticket->reporter_type !== 'WebUser' || !$ticket->customer_id) {
            return;
        }

        foreach (WebUser::where('customer_id', $ticket->customer_id)->where('status', true)->get() as $webUser) {
            $webUser->notify(new TicketNotification($ticket, $subject, $lines, $actionLabel, false));
            BroadcastRetinaTicketBadgeUpdate::dispatch($webUser->id, GetRetinaTicketBadgeData::run($webUser));
        }
    }

    public function mentionedInEngineeringNote(Ticket $ticket, User $author, string $body): void
    {
        $authorName = $author->contact_name ?: $author->username;

        foreach ($this->mentionedUsers($ticket, $body) as $user) {
            $this->handle(
                $ticket,
                $author,
                $user,
                __(':author mentioned you in an engineering note on :reference', ['author' => $authorName, 'reference' => $ticket->reference]),
                [
                    __(':author mentioned you in an engineering note on :reference (:subject):', ['author' => $authorName, 'reference' => $ticket->reference, 'subject' => $ticket->subject]),
                    Str::limit($body, 2000),
                ],
                __('Open the ticket'),
                UserNotificationEnum::TICKET_MENTION,
                reason: 'mention'
            );
        }
    }

    /**
     * @return \Illuminate\Support\Collection<int, User>
     */
    public function mentionedUsers(Ticket $ticket, string $body): \Illuminate\Support\Collection
    {
        preg_match_all('/(?<![\pL\pN._-])@([\pL\pN._-]{2,})/u', $body, $matches);
        $handles = collect($matches[1])->map(fn (string $handle) => mb_strtolower(rtrim($handle, '.')))->unique()->values();

        if ($handles->isEmpty()) {
            return collect();
        }

        return User::where('group_id', $ticket->group_id)
            ->where('status', true)
            ->where(fn ($query) => $query->whereIn(\DB::raw('lower(username)'), $handles)->orWhereIn(\DB::raw('lower(nickname)'), $handles))
            ->get()
            ->filter(fn (User $user) => $ticket->isVisibleTo($user))
            ->values();
    }

    public function raised(Ticket $ticket): void
    {
        foreach (GetTicketBadgeData::engineers($ticket->group_id) as $engineer) {
            $this->handle(
                $ticket,
                $ticket->reporter instanceof User ? $ticket->reporter : null,
                $engineer,
                __('New ticket :reference', ['reference' => $ticket->reference]),
                [$ticket->subject],
                __('Open the ticket'),
                reason: 'raised'
            );
        }
    }

    public function qaChanged(Ticket $ticket, User $actor): void
    {
        if ($ticket->qa_status === TicketQaStatusEnum::REQUESTED) {
            $qaUsers = GetTicketBadgeData::qaUsers($ticket->group_id);
            foreach (empty($ticket->qa_user_ids) ? $qaUsers : $qaUsers->whereIn('id', $ticket->qa_user_ids) as $qaUser) {
                $this->handle($ticket, $actor, $qaUser, __(':reference is ready for QA', ['reference' => $ticket->reference]), [$ticket->subject], __('Check the ticket'), reason: 'qa');
            }

            return;
        }

        if ($ticket->qa_status === TicketQaStatusEnum::CHECKING) {
            return;
        }

        if ($ticket->qa_status) {
            $verdict  = TicketQaStatusEnum::labels()[$ticket->qa_status->value];
            $assignee = $ticket->assignee()->first();
            foreach ($ticket->collaborators()->get()->reject(fn (User $collaborator) => $collaborator->id === $assignee?->id) as $collaborator) {
                $this->handle($ticket, $actor, $collaborator, __(':reference: QA :verdict', ['reference' => $ticket->reference, 'verdict' => strtolower($verdict)]), [$ticket->subject], __('Open the ticket'), reason: 'qa');
            }
            $this->handle($ticket, $actor, $ticket->assignee()->first(), __(':reference: QA :verdict', ['reference' => $ticket->reference, 'verdict' => strtolower($verdict)]), [$ticket->subject], __('Open the ticket'), reason: 'qa');
        }
    }

    public function statusChanged(Ticket $ticket, ?User $actor): void
    {
        $statusLabel = TicketStatusEnum::labels()[$ticket->status->value];

        $this->handle(
            $ticket,
            $actor,
            $ticket->reporter,
            __(':reference is now :status', ['reference' => $ticket->reference, 'status' => $statusLabel]),
            [
                $actor
                    ? __(':actor moved :reference (:subject) to :status.', ['actor' => $actor->contact_name ?: $actor->username, 'reference' => $ticket->reference, 'subject' => $ticket->subject, 'status' => $statusLabel])
                    : __(':reference (:subject) is now :status.', ['reference' => $ticket->reference, 'subject' => $ticket->subject, 'status' => $statusLabel]),
            ],
            __('Open the ticket'),
            reason: 'status'
        );
    }

    public function statusChangedForCollaborators(Ticket $ticket, ?User $actor): void
    {
        $statusLabel = TicketStatusEnum::labels()[$ticket->status->value];
        $reporterId  = $ticket->reporter instanceof User ? $ticket->reporter->id : null;

        foreach ($ticket->collaborators()->get()->reject(fn (User $collaborator) => $collaborator->id === $reporterId) as $collaborator) {
            $this->handle(
                $ticket,
                $actor,
                $collaborator,
                __(':reference is now :status', ['reference' => $ticket->reference, 'status' => $statusLabel]),
                [
                    $actor
                        ? __(':actor moved :reference (:subject) to :status.', ['actor' => $actor->contact_name ?: $actor->username, 'reference' => $ticket->reference, 'subject' => $ticket->subject, 'status' => $statusLabel])
                        : __(':reference (:subject) is now :status.', ['reference' => $ticket->reference, 'subject' => $ticket->subject, 'status' => $statusLabel]),
                ],
                __('Open the ticket'),
                reason: 'status'
            );
        }
    }

    /**
     * @param array<int, string> $fields
     */
    public function edited(Ticket $ticket, ?User $actor, array $fields): void
    {
        $fieldLabels = collect($fields)->map(fn (string $field) => match ($field) {
            'priority'    => __('urgency'),
            'module'      => __('module'),
            'kind'        => __('kind'),
            'description' => __('description'),
            default       => $field,
        })->implode(', ');

        $this->handle(
            $ticket,
            $actor,
            $ticket->assignee()->first(),
            __(':reference was edited', ['reference' => $ticket->reference]),
            [
                $actor
                    ? __(':actor changed the :fields of :reference (:subject).', ['actor' => $actor->contact_name ?: $actor->username, 'fields' => $fieldLabels, 'reference' => $ticket->reference, 'subject' => $ticket->subject])
                    : __('The :fields of :reference (:subject) changed.', ['fields' => $fieldLabels, 'reference' => $ticket->reference, 'subject' => $ticket->subject]),
            ],
            __('Open the ticket'),
            reason: 'edited'
        );
    }

    public function collaboratorAdded(Ticket $ticket, User $collaborator, ?User $actor): void
    {
        $this->handle(
            $ticket,
            $actor,
            $collaborator,
            __('You were added to :reference', ['reference' => $ticket->reference]),
            [$ticket->subject],
            __('Open the ticket'),
            reason: 'collaborator'
        );
    }

    public function pushBadges(Ticket $ticket, ?User $actor = null): void
    {
        BroadcastTicketChanged::dispatch($ticket);

        $previousAssigneeId  = $ticket->wasChanged('assignee_id') ? ($ticket->getPrevious()['assignee_id'] ?? null) : null;
        $changesQueueCounts  = $ticket->wasRecentlyCreated || $ticket->wasChanged(['status', 'assignee_id', 'qa_status', 'kind', 'is_confidential']);

        $users = collect([$ticket->reporter, $ticket->assignee()->first(), $previousAssigneeId ? User::find($previousAssigneeId) : null, $actor])
            ->merge($ticket->collaborators()->get())
            ->when($changesQueueCounts, fn ($users) => $users
                ->merge(GetTicketBadgeData::engineers($ticket->group_id))
                ->merge(GetTicketBadgeData::qaUsers($ticket->group_id)))
            ->filter(fn ($user) => $user instanceof User)
            ->unique('id');

        SendTicketBadgeUpdateToUsers::run($users->pluck('id')->values()->all());
    }

    /**
     * @param array<int, string> $lines
     */
    public function handle(Ticket $ticket, ?User $actor, mixed $recipient, string $subject, array $lines, string $actionLabel, ?UserNotificationEnum $event = null, string $reason = 'update', ?string $url = null): void
    {
        if ($recipient instanceof WebUser) {
            $this->notifyCustomer($ticket, $subject, $lines, $actionLabel);

            return;
        }

        if (!$recipient instanceof User || $recipient->id === $actor?->id) {
            return;
        }

        if ($ticket->reporter_muted && $ticket->isReportedBy($recipient)) {
            return;
        }

        $channels = $event?->deliverTo($recipient) ?? [];

        $recipient->notify(new TicketNotification($ticket, $subject, $lines, $actionLabel, in_array('email', $channels, true) && (bool) $recipient->notificationEmail(), $reason, $url));

        SendTicketBadgeUpdateToUsers::run([$recipient->id], [
            'title'  => $subject,
            'body'   => $lines[0] ?? '',
            'route'  => $url ?? route('grp.tickets.show', $ticket->reference),
            'reason' => $reason,
        ]);

        if (in_array('browser', $channels, true) && $recipient->pushSubscriptions()->exists()) {
            SendUserPushNotification::dispatch($recipient, [
                'title' => $subject,
                'body'  => Str::limit($lines[0] ?? '', 200),
                'url'   => $url ?? route('grp.tickets.show', $ticket->reference),
                'tag'   => $ticket->reference,
            ]);
        }
    }
}
