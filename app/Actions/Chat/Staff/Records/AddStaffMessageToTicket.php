<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 13:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Records;

use App\Actions\Helpers\Ticket\StoreTicketComment;
use App\Models\Chat\SlackMessage;
use App\Models\Chat\StaffMessage;
use App\Models\Chat\StaffMessageLink;
use App\Models\Helpers\Ticket;
use App\Models\SysAdmin\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Adds a message, or its whole thread, to a ticket as one comment, only when someone asks. Messages the ticket
 * already has are left out, so asking again for the thread sends only the follow-ups.
 */
class AddStaffMessageToTicket
{
    use AsAction;

    private const int MAX_LENGTH = 10000;

    public function handle(User $user, SlackMessage|StaffMessage $message, Ticket $ticket, bool $wholeThread = false): int
    {
        $column   = StaffMessageLink::messageColumn($message);
        $messages = $wholeThread ? StaffMessageSource::thread($user, $message) : collect([$message]);

        return DB::transaction(function () use ($user, $message, $messages, $ticket, $column) {
            Ticket::whereKey($ticket->id)->lockForUpdate()->first();
            $alreadyThere = StaffMessageLink::where('model_type', $ticket->getMorphClass())->where('model_id', $ticket->id)
                ->whereIn($column, $messages->pluck('id'))->pluck($column);
            $new = $messages->whereNotIn('id', $alreadyThere)->values();
            if ($new->isEmpty()) {
                throw ValidationException::withMessages(['ticket' => __('This ticket already has these messages.')]);
            }

            $body = $this->body($new);
            if (mb_strlen($body) > self::MAX_LENGTH) {
                throw ValidationException::withMessages(['ticket' => __('That is too long for one comment. Add the messages one by one.')]);
            }

            StoreTicketComment::make()->action($ticket, $user, ['body' => $body], mirrorToSlack: !StaffMessageSource::isPrivate($message));
            $new->each(fn (SlackMessage|StaffMessage $added) => StaffMessageLink::connect($added, $ticket, StaffMessageLink::ADDED, $user));

            return $new->count();
        });
    }

    /**
     * @param  Collection<int, SlackMessage|StaffMessage>  $messages
     */
    private function body(Collection $messages): string
    {
        return $messages->map(function (SlackMessage|StaffMessage $message) {
            $text = StaffMessageSource::text($message) ?: __('(a file or picture, open the chat to see it)');

            return '**'.StaffMessageSource::authorName($message)."**\n> ".str_replace("\n", "\n> ", $text);
        })->implode("\n\n");
    }

    public function asController(string $source, int $id, Request $request): array
    {
        $user    = $request->user();
        $message = StaffMessageSource::find($source, $id);
        abort_unless(StaffMessageSource::mayCopy($user, $message), 404);

        $data = $request->validate([
            'ticket'       => ['required', 'string', 'max:32'],
            'whole_thread' => ['sometimes', 'boolean'],
            'confirm_copy' => StaffMessageSource::isPrivate($message) ? ['accepted'] : ['sometimes'],
        ]);

        $ticket = Ticket::where('group_id', $user->group_id)->where('reference', $data['ticket'])->visibleTo($user)->first();
        if (!$ticket) {
            throw ValidationException::withMessages(['ticket' => __('Ticket not found')]);
        }

        return ['reference' => $ticket->reference, 'added' => $this->handle($user, $message, $ticket, (bool) ($data['whole_thread'] ?? false))];
    }
}
