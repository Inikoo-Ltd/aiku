<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 04 Dec 2026 12:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Tasks;

use App\Actions\OrgAction;
use App\Models\Helpers\Ticket;
use App\Models\SysAdmin\User;
use App\Models\Tasks\StaffTask;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

class StoreStaffTaskTicketLink extends OrgAction
{
    use WithStaffTaskTicketLinkHistory;

    private ?Ticket $linkingTicket = null;

    /**
     * Links a task to a ticket; the actor, when there is one, must see both.
     */
    public function handle(Ticket $ticket, StaffTask $task, ?User $actor = null): void
    {
        if ($task->group_id !== $ticket->group_id || ($actor && (!$task->isVisibleTo($actor) || !$ticket->isVisibleTo($actor)))) {
            throw ValidationException::withMessages(['staff_task' => __('This task can not be linked')]);
        }

        if ($task->tickets()->whereKey($ticket->id)->exists()) {
            throw ValidationException::withMessages(['staff_task' => __(':task is already linked to :ticket', ['task' => $task->reference, 'ticket' => $ticket->reference])]);
        }

        $task->tickets()->attach($ticket->id, ['created_by_id' => $actor?->id]);

        $this->recordTaskLinkChange($ticket, $task, true);
    }

    public function rules(): array
    {
        return [
            'staff_task' => ['required', 'string', 'max:32'],
        ];
    }

    public function authorize(ActionRequest $request): bool
    {
        return $this->asAction || ($this->linkingTicket?->canLinkBy($request->user()) ?? false);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }

    public static function findTask(int $groupId, string $reference): ?StaffTask
    {
        $reference = strtoupper(trim($reference));

        return StaffTask::where('group_id', $groupId)->where('reference', ctype_digit($reference) ? 'TASK-'.$reference : $reference)->first();
    }

    public function asController(Ticket $ticket, ActionRequest $request): void
    {
        $this->linkingTicket = $ticket;
        $this->initialisationFromGroup($ticket->group, $request);

        $task = self::findTask($ticket->group_id, $this->validatedData['staff_task']);
        if (!$task) {
            throw ValidationException::withMessages(['staff_task' => __('No task :reference', ['reference' => $this->validatedData['staff_task']])]);
        }

        $this->handle($ticket, $task, $request->user());
    }
}
