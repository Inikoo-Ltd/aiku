<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 13:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Records;

use App\Actions\Helpers\Ticket\StoreTicket;
use App\Enums\CRM\Livechat\ChatPriorityEnum;
use App\Enums\Helpers\Ticket\TicketKindEnum;
use App\Enums\Helpers\Ticket\TicketModuleEnum;
use App\Enums\Helpers\Ticket\TicketTypeEnum;
use App\Models\Chat\SlackMessage;
use App\Models\Chat\StaffMessage;
use App\Models\Chat\StaffMessageLink;
use App\Models\Helpers\Ticket;
use App\Models\SysAdmin\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Raises a ticket from a message. Its reporter is who wrote the message, chosen here and never by the browser.
 * StoreTicket::action skips the web rules, so the ones about type and kind are repeated in asController.
 */
class RaiseTicketFromStaffMessage
{
    use AsAction;

    public function handle(User $user, SlackMessage|StaffMessage $message, array $modelData): Ticket
    {
        $author   = StaffMessageSource::author($message);
        $reporter = $author && $author->status && $author->group_id === $user->group_id ? $author : $user;

        if ($reporter->id !== $user->id) {
            unset($modelData['reporter_muted']);
        }

        return DB::transaction(function () use ($user, $message, $modelData, $reporter) {
            $ticket = StoreTicket::make()->action($user->group, [
                ...Arr::whereNotNull($modelData),
                'type'          => $modelData['type'] ?? TicketTypeEnum::HELP->value,
                'reporter_type' => 'User',
                'reporter_id'   => $reporter->id,
            ]);
            StaffMessageLink::connect($message, $ticket, StaffMessageLink::RAISED, $user);

            return $ticket;
        });
    }

    public function asController(string $source, int $id, Request $request): RedirectResponse|JsonResponse
    {
        $user    = $request->user();
        $message = StaffMessageSource::find($source, $id);
        abort_unless(StaffMessageSource::mayCopy($user, $message) && Ticket::canBeRaisedBy($user), 404);

        $data = $request->validate([
            'subject'      => ['required', 'string', 'max:255'],
            'description'  => ['nullable', 'string'],
            'priority'     => ['sometimes', Rule::enum(ChatPriorityEnum::class)],
            'module'       => ['nullable', Rule::enum(TicketModuleEnum::class)],
            'kind'         => ['nullable', Rule::in(array_column(TicketKindEnum::raisableBy($user), 'value'))],
            'type'         => ['nullable', Ticket::canChooseType($user) ? Rule::enum(TicketTypeEnum::class) : Rule::in([TicketTypeEnum::HELP->value])],
            'reference_url' => ['nullable', 'url', 'max:2048'],
            'reporter_muted' => ['sometimes', 'boolean'],
            'images'       => ['sometimes', 'array', 'max:5'],
            'images.*'     => Ticket::ticketFileRules(),
            'confirm_copy' => StaffMessageSource::isPrivate($message) ? ['accepted'] : ['sometimes'],
        ]);

        $ticket = $this->handle($user, $message, Arr::except($data, 'confirm_copy'));

        if ($request->routeIs('grp.api.mobile.*')) {
            return response()->json(['reference' => $ticket->reference], 201);
        }

        return back();
    }
}
