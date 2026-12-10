<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 23 Sep 2026 12:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Mcp\Tools;

use App\Actions\Chat\Staff\Slack\Write\SlackWriteAccess;
use App\Actions\Tasks\RunStaffTaskRowAction;
use App\Actions\Tasks\StoreStaffTask;
use App\Actions\Tasks\StoreStaffTaskTicketLink;
use App\Actions\Tasks\UpdateStaffTask;
use App\Enums\CRM\Livechat\ChatPriorityEnum;
use App\Enums\Tasks\StaffTaskStatusEnum;
use App\Models\Fulfilment\PalletReturn;
use App\Models\Helpers\Ticket;
use App\Models\Inventory\Location;
use App\Models\Inventory\OrgStock;
use App\Models\SysAdmin\Organisation;
use App\Models\Tasks\StaffTask;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Ask a colleague or a department to do something: creates a staff task (TASK-n) with its own chat thread, requested by the authenticated user. Use it for work people do, e.g. ask the warehouse to count a location, ask buying to chase a supplier. Give either an assignee (aiku username, or "me" for a task on the user\'s own to-do list) or a department slug (e.g. warehouse); an unknown department lists the valid ones. With a reference and a status (todo, in_progress, done, cancelled with a note) it moves a task the user asked for or is assigned to instead, e.g. ticks off an item of their own to-do list. Optionally link the task to a location or SKO in an organisation so it shows where the work is, and to the tickets it serves (tickets: HELP-n, CUS-n, INI-n, PRE-n, MER-n), so the ticket shows the task waiting on it. When the task asks for the same action on several records, give row_action and records: the task then shows one line per record with a button the assignee presses inside the task, instead of opening each page. With a reference and tickets (status optional) it links an existing task to those tickets. Tickets are different: bugs and requests to engineers go through tickets, and engineers and QA cannot be given tasks. Returns the task reference and its URL.')]
class StaffTaskWriteTool extends Tool
{
    public function handle(Request $request): Response
    {
        if (SlackWriteAccess::opsClosedFor($request->user())) {
            return Response::error('You have not connected your Slack to Verba, so V·Ops is closed to you. Connect it in Profile > Slack, then try again.');
        }
        if ($request->filled('reference')) {
            return $this->changeStatus($request);
        }

        $request->validate([
            'subject'      => ['required', 'string'],
            'description'  => ['sometimes', 'nullable', 'string'],
            'assignee'     => ['sometimes', 'nullable', 'string'],
            'department'   => ['sometimes', 'nullable', 'string'],
            'priority'     => ['sometimes', 'nullable', 'string'],
            'due_date'     => ['sometimes', 'nullable', 'string'],
            'organisation' => ['required_with:location,sko', 'nullable', 'string'],
            'location'     => ['sometimes', 'nullable', 'string'],
            'sko'          => ['sometimes', 'nullable', 'string'],
            'tickets'      => ['sometimes', 'nullable', 'string'],
            'row_action'   => ['required_with:records', 'nullable', 'in:'.implode(',', array_keys(RunStaffTaskRowAction::ACTIONS))],
            'records'      => ['required_with:row_action', 'nullable', 'string'],
        ]);

        $user     = $request->user();
        $linkedTo = null;

        $tickets = $this->ticketsFrom($request);
        if ($tickets instanceof Response) {
            return $tickets;
        }
        $modelData = ['ticket_ids' => $tickets->pluck('id')->all(), ...array_filter([
            'subject'     => $request->get('subject'),
            'description' => $request->get('description'),
            'department'  => $request->get('department'),
            'priority'    => $request->get('priority'),
            'due_at'      => $request->get('due_date'),
        ], fn ($value) => $value !== null && $value !== '')];

        if ($request->filled('row_action')) {
            $rows = $this->rowActions($request);
            if ($rows instanceof Response) {
                return $rows;
            }
            $modelData['data'] = [RunStaffTaskRowAction::DATA_KEY => $rows];
        }

        if ($request->filled('assignee')) {
            $username = $request->string('assignee')->lower()->toString();
            $assignee = $username === 'me' ? $user : $user->group->users()->where('username', $username)->first();
            if (!$assignee) {
                return Response::error('No aiku user with username "'.$request->string('assignee').'".');
            }
            $modelData['assignee_id'] = $assignee->id;
        }

        if ($request->filled('location') || $request->filled('sko')) {
            $identifier   = $request->string('organisation')->lower()->toString();
            $organisation = Organisation::where('group_id', $user->group_id)
                ->where(fn ($query) => $query->whereRaw('lower(code) = ?', [$identifier])->orWhereRaw('lower(slug) = ?', [$identifier]))
                ->first();
            if (!$organisation) {
                return Response::error("'{$request->string('organisation')}' is not an organisation. Use one of: ".Organisation::where('group_id', $user->group_id)->orderBy('id')->pluck('code')->implode(', ').'.');
            }

            [$modelType, $code, $models] = $request->filled('location')
                ? ['Location', $request->string('location')->toString(), Location::where('organisation_id', $organisation->id)->where('code', $request->string('location')->toString())->get(['id'])]
                : ['OrgStock', $request->string('sko')->toString(), OrgStock::where('organisation_id', $organisation->id)->where('code', $request->string('sko')->toString())->get(['id'])];

            if ($models->count() !== 1) {
                return Response::error($models->isEmpty() ? "No {$modelType} {$code} in {$organisation->code}." : "{$code} matches {$models->count()} {$modelType} records in {$organisation->code}; describe it in the description instead.");
            }
            $modelData['model_type'] = $modelType;
            $modelData['model_id']   = $models->first()->id;
            $linkedTo                = "{$modelType} {$code} ({$organisation->code})";
        }

        try {
            $task = StoreStaffTask::make()->action($user, $modelData);
        } catch (ValidationException $exception) {
            $message = implode(' ', $exception->validator->errors()->all());
            if ($exception->validator->errors()->hasAny(['department', 'assignee_id'])) {
                $message .= ' Departments: '.implode(', ', array_column(StaffTask::departments($user->group_id), 'value')).'.';
            }

            return Response::error($message);
        }

        return Response::json([
            'created'    => $task->reference,
            'url'        => route('grp.tasks.index', ['task' => $task->reference]),
            'assignee'   => $task->assignee?->username,
            'department' => $task->department,
            'priority'   => $task->priority->value,
            'due_date'   => $task->due_at?->toDateString(),
            'linked_to'  => $linkedTo,
            'tickets'    => $tickets->pluck('reference')->all(),
        ]);
    }

    /**
     * @return array<int, array{action: string, model_id: int, label: string}>|Response
     */
    protected function rowActions(Request $request): array|Response
    {
        $user         = $request->user();
        $references   = collect(preg_split('/[\s,]+/', (string) $request->get('records'), -1, PREG_SPLIT_NO_EMPTY))->unique()->values();
        $organisation = Organisation::where('group_id', $user->group_id)
            ->where(fn ($query) => $query->whereRaw('lower(code) = ?', [$request->string('organisation')->lower()->toString()])->orWhereRaw('lower(slug) = ?', [$request->string('organisation')->lower()->toString()]))
            ->first();
        if (!$organisation) {
            return Response::error('Give the organisation of the records, one of: '.Organisation::where('group_id', $user->group_id)->orderBy('id')->pluck('code')->implode(', ').'.');
        }
        if ($references->isEmpty() || $references->count() > 50) {
            return Response::error('Give between 1 and 50 records.');
        }

        $records = PalletReturn::where('organisation_id', $organisation->id)->whereIn('reference', $references)->get()->keyBy('reference');
        $missing = $references->diff($records->keys());
        if ($missing->isNotEmpty()) {
            return Response::error("No return {$missing->implode(', ')} in {$organisation->code}.");
        }
        $hidden = $records->reject(fn (PalletReturn $record) => RunStaffTaskRowAction::canSee($record, $user));
        if ($hidden->isNotEmpty()) {
            return Response::error("You cannot see return {$hidden->keys()->implode(', ')}.");
        }

        return $references->map(fn (string $reference) => [
            'action'   => $request->string('row_action')->toString(),
            'model_id' => $records[$reference]->id,
            'label'    => $reference,
        ])->all();
    }

    /**
     * @return \Illuminate\Support\Collection<int, Ticket>|Response
     */
    protected function ticketsFrom(Request $request): Collection|Response
    {
        $references = collect(preg_split('/[\s,]+/', strtoupper((string) $request->get('tickets')), -1, PREG_SPLIT_NO_EMPTY))->unique()->values();
        $user       = $request->user();
        $tickets    = Ticket::where('group_id', $user->group_id)->visibleTo($user)->whereIn('reference', $references)->get();
        $missing    = $references->diff($tickets->pluck('reference'));

        return $missing->isEmpty() ? $tickets : Response::error('No ticket '.$missing->implode(', ').' that you can see.');
    }

    protected function changeStatus(Request $request): Response
    {
        $request->validate([
            'status'  => ['required_without:tickets', 'nullable', 'in:'.implode(',', array_column(StaffTaskStatusEnum::cases(), 'value'))],
            'note'    => ['required_if:status,cancelled', 'nullable', 'string', 'max:1000'],
            'tickets' => ['sometimes', 'nullable', 'string'],
        ]);

        $user = $request->user();
        $task = StaffTask::where('group_id', $user->group_id)
            ->where('reference', $request->string('reference')->upper()->toString())
            ->where(fn ($query) => $query->where('requester_id', $user->id)->orWhere('assignee_id', $user->id))
            ->first();
        if (!$task) {
            return Response::error('No task '.$request->string('reference').' that you asked for or are assigned to.');
        }

        if ($request->get('note') && $request->get('status') === $task->status->value) {
            return Response::error('A note goes with a change of status: '.$task->reference.' is already '.$task->status->value.'.');
        }

        $tickets = $this->ticketsFrom($request);
        if ($tickets instanceof Response) {
            return $tickets;
        }

        $linkedTickets = $task->tickets()->pluck('tickets.id');
        $tickets->reject(fn (Ticket $ticket) => $linkedTickets->contains($ticket->id))
            ->each(fn (Ticket $ticket) => StoreStaffTaskTicketLink::make()->handle($ticket, $task, $user));

        if ($request->filled('status')) {
            UpdateStaffTask::make()->handle($task, $user, array_filter(['status' => $request->get('status'), 'note' => $request->get('note')]));
        }

        return Response::json(['updated' => $task->reference, 'status' => $task->status->value, 'tickets' => $task->tickets()->visibleTo($user)->orderBy('tickets.id')->pluck('reference')->all()]);
    }

    /**
     * @return array<string, JsonSchema>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'subject'      => $schema->string()->description('What needs doing, e.g. "Count location 45W24". Required when creating'),
            'description'  => $schema->string()->description('Details and why, posted as the first message in the task thread (max 5000 characters)'),
            'assignee'     => $schema->string()->description('aiku username of the colleague to do it, or "me" for the user\'s own to-do list. Give this or department'),
            'department'   => $schema->string()->description('Department slug to do it, e.g. warehouse; its members pick it up from their queue. Give this or assignee'),
            'priority'     => $schema->string()->description(implode(', ', array_column(ChatPriorityEnum::cases(), 'value')).'; defaults to normal'),
            'due_date'     => $schema->string()->description('Due date, YYYY-MM-DD'),
            'organisation' => $schema->string()->description('Organisation code of the linked location or SKO, or of the records, e.g. aw'),
            'location'     => $schema->string()->description('Location code to link the task to, e.g. 45W24'),
            'sko'          => $schema->string()->description('SKO (organisation stock) code to link the task to, e.g. SRBL-45'),
            'row_action'   => $schema->string()->description('A button on each record, pressed inside the task: '.collect(RunStaffTaskRowAction::ACTIONS)->map(fn (string $description, string $action) => "$action ($description)")->implode('; ').'. Give records and organisation with it'),
            'records'      => $schema->string()->description('With row_action: the records, comma separated, e.g. return references 412170-awf-r037, 453909-awf-r029 (at most 50)'),
            'tickets'      => $schema->string()->description('Ticket references the task serves, comma separated, e.g. HELP-5057. On create they are linked to the new task; with reference they are added to that task'),
            'reference'    => $schema->string()->description('TASK-n to change instead of creating one; give status or tickets with it'),
            'status'       => $schema->string()->description('With reference: '.implode(', ', array_column(StaffTaskStatusEnum::cases(), 'value'))),
            'note'         => $schema->string()->description('With reference and a status change: posted in the task thread; required when cancelling'),
        ];
    }
}
