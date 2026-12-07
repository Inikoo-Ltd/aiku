<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 04 Dec 2026 12:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Tasks;

use App\Actions\OrgAction;
use App\Models\Helpers\Ticket;
use App\Models\Tasks\StaffTask;
use Illuminate\Http\RedirectResponse;
use Lorisleiva\Actions\ActionRequest;

class DeleteStaffTaskTicketLink extends OrgAction
{
    use WithStaffTaskTicketLinkHistory;

    private ?Ticket $unlinkingTicket = null;

    private ?StaffTask $unlinkingTask = null;

    public function handle(Ticket $ticket, StaffTask $task): void
    {
        if ($task->tickets()->detach($ticket->id)) {
            $this->recordTaskLinkChange($ticket, $task, false);
        }
    }

    public function authorize(ActionRequest $request): bool
    {
        return $this->asAction || (($this->unlinkingTicket?->canLinkBy($request->user()) ?? false) && $this->unlinkingTask?->isVisibleTo($request->user()));
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }

    public function asController(Ticket $ticket, StaffTask $staffTask, ActionRequest $request): void
    {
        $this->unlinkingTicket = $ticket;
        $this->unlinkingTask   = $staffTask;
        $this->initialisationFromGroup($ticket->group, $request);

        $this->handle($ticket, $staffTask);
    }
}
