<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 13:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Records;

use App\Enums\Helpers\Ticket\TicketStatusEnum;
use App\Enums\Tasks\StaffTaskStatusEnum;
use App\Models\Chat\SlackMessage;
use App\Models\Chat\StaffMessage;
use App\Models\Chat\StaffMessageLink;
use App\Models\Helpers\Ticket;
use App\Models\SysAdmin\User;
use App\Models\Tasks\StaffTask;
use App\Actions\Chat\Staff\Scheduled\StoreStaffMessageReminder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The chips under messages, and where a ticket or task came from. Always worked out for one viewer and never
 * broadcast: everyone who reads the message sees reference and status, only who may open the record gets its
 * subject and address, and only who may read the message gets a link to it.
 */
class GetStaffMessageLinks
{
    use AsAction;

    /**
     * @param  iterable<int>  $ids
     * @return array<int, list<array<string, mixed>>>
     */
    public function handle(User $viewer, string $source, iterable $ids): array
    {
        $column   = $source === 'slack' ? 'slack_message_id' : 'staff_message_id';
        $relation = $source === 'slack' ? 'slackMessage.channel' : 'staffMessage.conversation';

        $readable = [];

        return StaffMessageLink::with(['model', $relation])->whereIn($column, collect($ids)->all())->orderBy('id')->get()
            ->filter(function (StaffMessageLink $link) use ($viewer, $column, &$readable) {
                return $link->model && ($readable[$link->{$column}] ??= StoreStaffMessageReminder::mayRemind($viewer, $link->slackMessage ?? $link->staffMessage));
            })
            ->groupBy($column)
            ->map(fn ($links) => $links->map(fn (StaffMessageLink $link) => $this->chip($viewer, $link->model))->values()->all())
            ->all();
    }

    /**
     * @return list<array{url: string|null, type: string}>
     */
    public function cameFrom(User $viewer, Model $record): array
    {
        return StaffMessageLink::with(['slackMessage.channel', 'staffMessage.conversation'])
            ->where('model_type', $record->getMorphClass())->where('model_id', $record->getKey())
            ->orderBy('id')->get()
            ->map(function (StaffMessageLink $link) use ($viewer) {
                /** @var SlackMessage|StaffMessage|null $message */
                $message = $link->slackMessage ?? $link->staffMessage;

                return [
                    'type' => $link->type,
                    'url'  => StoreStaffMessageReminder::mayRemind($viewer, $message) ? StaffMessageSource::url($message) : null,
                ];
            })->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function chip(User $viewer, Ticket|StaffTask $record): array
    {
        $isTicket = $record instanceof Ticket;
        $status   = $record->status->value;
        $mayOpen  = $record->isVisibleTo($viewer);

        return [
            'reference'    => $record->reference,
            'status_label' => ($isTicket ? TicketStatusEnum::labels() : StaffTaskStatusEnum::labels())[$status],
            'status_icon'  => ($isTicket ? TicketStatusEnum::stateIcon() : StaffTaskStatusEnum::stateIcon())[$status],
            'subject'      => $mayOpen ? $record->subject : null,
            'url'          => $mayOpen ? route($isTicket ? 'grp.tickets.show' : 'grp.tasks.show', $record->reference) : null,
            'is_ticket'    => $isTicket,
        ];
    }

    public function asController(string $source, Request $request): array
    {
        $data = $request->validate(['ids' => ['required', 'array', 'max:200'], 'ids.*' => ['integer']]);

        return ['links' => (object) $this->handle($request->user(), $source, $data['ids'])];
    }
}
