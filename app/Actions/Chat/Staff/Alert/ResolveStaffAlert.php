<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 06 Dec 2026 14:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Alert;

use App\Actions\Chat\Staff\SendStaffMessage;
use App\Actions\Helpers\Ticket\UpdateTicket;
use App\Actions\Tasks\GetAikuAssistant;
use App\Enums\Helpers\Ticket\TicketStatusEnum;
use App\Models\Chat\StaffAlert;
use App\Models\Chat\StaffMessageLink;
use App\Models\Helpers\Ticket;
use App\Models\SysAdmin\User;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Closes an alert, by a member's hand or on its own when the problem clears (no user: shown as resolved by Aiku). The
 * note (what fixed it, the recovery words) is a reply by whoever resolved it, kept as the alert's resolution message so
 * the alert shows it in its own bubble. Resolving twice changes nothing. A person resolving it also resolves the open
 * tickets raised from it, and closing such a ticket resolves the alert (INI-701); a recovery leaves the tickets alone.
 */
class ResolveStaffAlert
{
    use AsAction;
    use WithStaffAlertMember;

    public const int MAX_NOTE_LENGTH = 2000;

    public function handle(StaffAlert $alert, ?User $user = null, string $note = ''): StaffAlert
    {
        $wasOpen = !$alert->isResolved();
        $alert   = $this->resolve($alert, $user, $note);

        if ($wasOpen && $user && $alert->resolved_by_user_id === $user->id) {
            $this->resolveRaisedTickets($alert, $note);
        }

        return $alert;
    }

    public function forTicket(Ticket $ticket, ?User $user): void
    {
        $messageIds = StaffMessageLink::where('model_type', $ticket->getMorphClass())
            ->where('model_id', $ticket->id)
            ->where('type', StaffMessageLink::RAISED)
            ->whereNotNull('staff_message_id')
            ->select('staff_message_id');

        StaffAlert::whereIn('staff_message_id', $messageIds)
            ->where('status', '<>', StaffAlert::STATUS_RESOLVED)
            ->get()
            ->each(fn (StaffAlert $alert) => $this->resolve($alert, $user && self::isFeedMember($alert, $user) ? $user : null, $ticket->reference.' '.TicketStatusEnum::labels()[$ticket->status->value]));
    }

    private function resolveRaisedTickets(StaffAlert $alert, string $note): void
    {
        $ticketIds = StaffMessageLink::where('staff_message_id', $alert->staff_message_id)
            ->where('model_type', (new Ticket())->getMorphClass())
            ->where('type', StaffMessageLink::RAISED)
            ->select('model_id');

        Ticket::whereIn('id', $ticketIds)
            ->whereNotIn('status', [TicketStatusEnum::PENDING_DEPLOY, TicketStatusEnum::RESOLVED, TicketStatusEnum::CANCELLED])
            ->get()
            ->each(fn (Ticket $ticket) => UpdateTicket::make()->action($ticket, [
                'status'         => TicketStatusEnum::RESOLVED->value,
                'status_comment' => $note !== '' ? $note : __('Resolved from its alert in Verba'),
            ]));
    }

    private function resolve(StaffAlert $alert, ?User $user, string $note): StaffAlert
    {
        return DB::transaction(function () use ($alert, $user, $note) {
            $changed = StaffAlert::whereKey($alert->id)
                ->where('status', '<>', StaffAlert::STATUS_RESOLVED)
                ->update([
                    'status'              => StaffAlert::STATUS_RESOLVED,
                    'resolved_by_user_id' => $user?->id,
                    'resolved_at'         => now(),
                ]);

            $alert->refresh();
            if (!$changed) {
                return $alert;
            }

            if ($note !== '') {
                $message = $alert->message;
                $reply   = SendStaffMessage::run($message->conversation, $user ?? GetAikuAssistant::run($alert->group_id), ['body' => $note, 'parent_id' => $message->id]);
                $alert->update(['resolution_message_id' => $reply->id]);
            }
            RaiseStaffAlert::announce($alert);

            return $alert;
        });
    }

    /**
     * A recovery for a problem that has no open alert (never raised, or already resolved by hand) is dropped.
     */
    public static function byKey(int $groupId, string $key, string $note = ''): ?StaffAlert
    {
        $alert = StaffAlert::where('group_id', $groupId)
            ->where('key', $key)
            ->where('status', '<>', StaffAlert::STATUS_RESOLVED)
            ->first();

        return $alert ? self::run($alert, null, $note) : null;
    }

    public function authorize(ActionRequest $request): bool
    {
        return self::isFeedMember($request->route('staffAlert'), $request->user());
    }

    public function rules(): array
    {
        return [
            'note' => ['sometimes', 'nullable', 'string', 'max:'.self::MAX_NOTE_LENGTH],
        ];
    }

    public function asController(StaffAlert $staffAlert, ActionRequest $request): array
    {
        return $this->handle($staffAlert, $request->user(), trim((string) $request->validated('note')))->load('acknowledgedBy', 'resolvedBy', 'resolutionMessage')->summary();
    }
}
