<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 13:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Records;

use App\Enums\CRM\Livechat\ChatPriorityEnum;
use App\Enums\Helpers\Ticket\TicketKindEnum;
use App\Enums\Helpers\Ticket\TicketModuleEnum;
use App\Enums\Helpers\Ticket\TicketTypeEnum;
use App\Models\Chat\SlackMessage;
use App\Models\Chat\StaffMessage;
use App\Models\Helpers\Ticket;
use App\Models\SysAdmin\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * What the Raise a ticket and Create a task forms start with. A private message never fills the subject: every
 * ticket's subject is posted in the Slack tickets channel (SyncTicketSlackAlert).
 */
class GetStaffMessageDraft
{
    use AsAction;

    /**
     * @return array<string, mixed>
     */
    public function handle(User $user, SlackMessage|StaffMessage $message): array
    {
        $text      = StaffMessageSource::text($message);
        $isPrivate = StaffMessageSource::isPrivate($message);
        $isAlert   = $message instanceof StaffMessage && $message->alert()->exists();
        $options   = fn (array $labels) => collect($labels)->map(fn ($label, $value) => ['label' => $label, 'value' => $value])->values();

        return [
            'subject'     => $isPrivate && !$isAlert ? '' : Str::limit(trim(str_replace('**', '', Str::before($text, "\n"))), 250),
            'description' => $text,
            'author'      => StaffMessageSource::authorName($message),
            'is_private'  => $isPrivate,
            'has_thread'  => StaffMessageSource::thread($user, $message)->count() > 1,
            'priorities'  => $options(ChatPriorityEnum::labels()),
            'modules'     => $options(TicketModuleEnum::labels()),
            'kinds'       => TicketKindEnum::raisableBy($user),
            'types'       => Ticket::canChooseType($user) ? $options(TicketTypeEnum::labels()) : [],
        ];
    }

    public function asController(string $source, int $id, Request $request): array
    {
        $message = StaffMessageSource::find($source, $id);
        abort_unless(StaffMessageSource::mayCopy($request->user(), $message), 404);

        return $this->handle($request->user(), $message);
    }
}
