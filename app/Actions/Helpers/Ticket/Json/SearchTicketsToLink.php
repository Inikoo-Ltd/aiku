<?php

/*
 * Author Louis Perez
 * Created on 07-10-2026-13h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Helpers\Ticket\Json;

use App\Actions\Helpers\Ticket\ApplyTicketSearch;
use App\Actions\OrgAction;
use App\Enums\Helpers\Ticket\TicketStatusEnum;
use App\Models\Helpers\Ticket;
use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Builder;
use Lorisleiva\Actions\ActionRequest;

class SearchTicketsToLink extends OrgAction
{
    private const int LIMIT = 10;

    public function authorize(ActionRequest $request): bool
    {
        return $request->user() !== null;
    }

    /**
     * Tickets the viewer can see matching a reference or words, without this ticket and those already linked to it.
     *
     * @return array<int, array<string, mixed>>
     */
    public function handle(Ticket $ticket, User $viewer, string $search): array
    {
        $search = trim($search);
        if ($search === '') {
            return [];
        }

        $linkedIds = $ticket->outgoingLinks()->pluck('linked_ticket_id')
            ->merge($ticket->incomingLinks()->pluck('ticket_id'))
            ->push($ticket->id)
            ->all();

        return $this->found(Ticket::query()->where('tickets.group_id', $ticket->group_id)->whereNotIn('tickets.id', $linkedIds), $viewer, $search);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function found(Builder $query, User $viewer, string $search): array
    {
        if ($search === '') {
            return [];
        }

        $query->visibleTo($viewer)->select('tickets.*');

        ApplyTicketSearch::run($query, $search, $viewer);

        return $query->limit(self::LIMIT)->get()
            ->map(fn (Ticket $found) => [
                'id'           => $found->id,
                'reference'    => $found->reference,
                'subject'      => $found->subject,
                'status_label' => TicketStatusEnum::labels()[$found->status->value],
                'status_icon'  => TicketStatusEnum::stateIcon()[$found->status->value],
                'type_icon'    => $found->type?->icon(),
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function inGroup(ActionRequest $request): array
    {
        $this->initialisationFromGroup(group(), $request);

        return $this->found(Ticket::query()->where('tickets.group_id', $this->group->id), $request->user(), trim((string) $request->query('search', '')));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function asController(Ticket $ticket, ActionRequest $request): array
    {
        abort_unless($ticket->isVisibleTo($request->user()), 403);
        $this->initialisationFromGroup($ticket->group, $request);

        return $this->handle($ticket, $request->user(), (string) $request->query('search', ''));
    }
}
