<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 04 Dec 2026 12:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Tasks;

use App\Events\BroadcastStaffTaskChanged;
use App\Models\Helpers\Ticket;
use App\Models\Tasks\StaffTask;
use OwenIt\Auditing\Facades\Auditor;

trait WithStaffTaskTicketLinkHistory
{
    /**
     * Written to the ticket's history under a link_ key, so it reads "Linked: TASK-n" like a ticket link.
     */
    private function recordTaskLinkChange(Ticket $ticket, StaffTask $task, bool $linked): void
    {
        $ticket->auditEvent     = 'updated';
        $ticket->isCustomEvent  = true;
        $ticket->auditCustomOld = ['link_task_'.$task->id => $linked ? null : $task->reference];
        $ticket->auditCustomNew = ['link_task_'.$task->id => $linked ? $task->reference : null];
        Auditor::execute($ticket);
        $ticket->isCustomEvent = false;

        $ticket->broadcastUpdated();
        BroadcastStaffTaskChanged::dispatch($task);
    }
}
