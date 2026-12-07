<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 16 Sep 2026 10:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Tasks;

use App\Enums\Helpers\Ticket\TicketProjectStatusEnum;
use App\Actions\Chat\Staff\SendStaffMessage;
use App\Enums\CRM\Livechat\ChatPriorityEnum;
use App\Events\BroadcastStaffTaskChanged;
use App\Notifications\StaffTaskNotification;
use Illuminate\Support\Facades\Notification;
use App\Http\Resources\Tasks\StaffTaskResource;
use App\Models\Chat\StaffConversation;
use App\Models\Chat\SlackMessage;
use App\Models\Chat\StaffMessage;
use App\Models\Chat\StaffMessageLink;
use App\Actions\Chat\Staff\Records\StaffMessageSource;
use App\Models\Helpers\Ticket;
use App\Models\Tasks\StaffTask;
use App\Models\SysAdmin\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Fluent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class StoreStaffTask
{
    use AsAction;

    private ?User $requester = null;

    public function handle(User $requester, array $modelData): StaffTask
    {
        $images           = Arr::pull($modelData, 'images', []);
        $extraData        = Arr::pull($modelData, 'data', []);
        $notify           = Arr::pull($modelData, 'notify', true);
        $sourceMessage = isset($modelData['source_message_id']) ? StaffMessage::with('conversation')->find($modelData['source_message_id']) : null;
        $slackMessage  = isset($modelData['source_slack_message_id']) ? SlackMessage::find($modelData['source_slack_message_id']) : null;

        return DB::transaction(function () use ($requester, $modelData, $sourceMessage, $slackMessage, $images, $extraData, $notify) {
            $number = DB::selectOne('SELECT nextval(?) AS number', ['staff_task_number_seq'])->number;

            $task = StaffTask::create([
                'group_id'     => $requester->group_id,
                'number'       => $number,
                'reference'    => 'TASK-'.$number,
                'subject'      => $modelData['subject'],
                'description'  => $modelData['description'] ?? null,
                'requester_id' => $requester->id,
                'department'   => $modelData['department'] ?? null,
                'assignee_id'  => $modelData['assignee_id'] ?? null,
                'priority'     => $modelData['priority'] ?? ChatPriorityEnum::NORMAL->value,
                'due_at'       => $modelData['due_at'] ?? null,
                'model_type'   => $modelData['model_type'] ?? $sourceMessage?->conversation->context_type,
                'model_id'     => $modelData['model_id'] ?? $sourceMessage?->conversation->context_id,
                'assigned_at'  => isset($modelData['assignee_id']) ? now() : null,
                'ticket_project_id'           => $modelData['ticket_project_id'] ?? null,
                'ticket_project_milestone_id' => $modelData['ticket_project_milestone_id'] ?? null,
                'data'         => [
                    ...$extraData,
                    'subtasks' => collect($modelData['subtasks'] ?? [])->map(fn (array $subtask) => [
                        'title'  => trim($subtask['title']),
                        'status' => $subtask['status'] ?? 'todo',
                    ])->values()->all(),
                ],
            ]);

            // ponytail: a department task starts with the requester alone in the thread, members see it in their queue and join when they claim it; a department has 10 to 30 supervisors in prod, attaching them all would flood the chat
            $participantIds = collect([$requester->id, $task->assignee_id])->filter()->unique()->values()->all();

            $conversation = StaffConversation::create([
                'group_id'           => $requester->group_id,
                'type'               => 'group',
                'name'               => $task->reference.' · '.Str::limit($task->subject, 60),
                'context_type'       => 'StaffTask',
                'context_id'         => $task->id,
                'created_by_user_id' => $requester->id,
            ]);
            $conversation->participants()->attach($participantIds);
            $task->update(['staff_conversation_id' => $conversation->id]);
            $task->attachTicketImages($images);

            SendStaffMessage::run($conversation, $requester, ['body' => $task->description ?: $task->subject]);

            if ($linkedMessage = $sourceMessage ?? $slackMessage) {
                StaffMessageLink::connect($linkedMessage, $task, StaffMessageLink::RAISED, $requester);
            }

            if ($sourceMessage && !$sourceMessage->conversation->isWriteClosedTo($requester)) {
                SendStaffMessage::run($sourceMessage->conversation, $requester, ['body' => __('Raised :reference: :subject', ['reference' => $task->reference, 'subject' => $task->subject]), 'parent_id' => $sourceMessage->id]);
            }

            Ticket::whereIn('id', $modelData['ticket_ids'] ?? [])->get()
                ->each(fn (Ticket $ticket) => StoreStaffTaskTicketLink::make()->handle($ticket, $task, $requester));

            if (!empty($modelData['collaborator_ids'])) {
                SyncStaffTaskCollaborators::run($task, $modelData['collaborator_ids'], $requester);
            }

            if ($notify && $task->assignee_id && $task->assignee_id !== $requester->id) {
                Notification::send($task->assignee, new StaffTaskNotification($task, __(':reference is for you', ['reference' => $task->reference]), $task->subject));
            }

            if ($notify) {
                NotifyStaffTaskDepartment::run($task, $requester);
            }

            BroadcastStaffTaskChanged::dispatch($task);
            SendStaffTaskBadgeUpdateToUsers::run($task->involvedUserIds());

            return $task;
        });
    }

    public function rules(): array
    {
        $groupId = ($this->requester ?? request()->user())->group_id;

        return [
            'subject'           => ['required', 'string', 'max:255'],
            'description'       => ['sometimes', 'nullable', 'string', 'max:5000'],
            'assignee_id'       => ['required_without:department', 'nullable', 'integer', Rule::exists('users', 'id')->where('group_id', $groupId)->where('status', true), fn ($attribute, $value, $fail) => $value && !StaffTask::canBeAssigned(User::find($value)) ? $fail(__('Engineers and QA get tickets, not tasks')) : null],
            'department'        => ['required_without:assignee_id', 'nullable', 'string', Rule::in(array_column(StaffTask::departments($groupId), 'value'))],
            'collaborator_ids'   => ['sometimes', 'array', 'max:20'],
            'collaborator_ids.*' => ['integer', Rule::exists('users', 'id')->where('group_id', $groupId)],
            'priority'          => ['sometimes', Rule::enum(ChatPriorityEnum::class)],
            'due_at'            => ['sometimes', 'nullable', 'date'],
            'model_type'        => ['sometimes', 'nullable', Rule::in(StaffTask::LINKABLE_MODELS)],
            'model_id'          => ['required_with:model_type', 'nullable', 'integer'],
            'source_message_id' => ['sometimes', 'nullable', 'integer', fn ($attribute, $value, $fail) => $value && !$this->canRaiseFromMessage('verba', (int) $value) ? $fail(__('You cannot raise a task from this message')) : null],
            'source_slack_message_id' => ['sometimes', 'nullable', 'integer', 'prohibits:source_message_id', fn ($attribute, $value, $fail) => $value && !$this->canRaiseFromMessage('slack', (int) $value) ? $fail(__('You cannot raise a task from this message')) : null],
            'confirm_copy'      => Rule::when(fn ($input) => $this->isFromPrivateMessage($input), ['accepted'], ['sometimes']),
            'subtasks'          => ['sometimes', 'array'],
            'subtasks.*.title'  => ['required', 'string', 'max:255'],
            'subtasks.*.status' => ['sometimes', Rule::in(StaffTask::SUBTASK_STATUSES)],
            'images'            => ['sometimes', 'array', 'max:5'],
            'images.*'          => StaffTask::ticketFileRules(),
            'ticket_project_id' => ['sometimes', 'nullable', Rule::exists('ticket_projects', 'id')->where('group_id', $groupId)->whereNull('deleted_at')->whereNotIn('status', TicketProjectStatusEnum::closedValues())],
            'ticket_project_milestone_id' => ['sometimes', 'nullable', 'integer'],
            'ticket_ids'        => ['sometimes', 'array', 'max:10'],
            'ticket_ids.*'      => ['integer', fn ($attribute, $value, $fail) => Ticket::where('group_id', $groupId)->whereKey($value)->visibleTo($this->requester ?? request()->user())->exists() ? null : $fail(__('This ticket can not be linked'))],
        ];
    }

    /**
     * The requester must be able to read the message and, in a Verba chat, still write there: the task replies under it.
     */
    private function canRaiseFromMessage(string $source, int $messageId): bool
    {
        return StaffMessageSource::mayCopy($this->requester ?? request()->user(), StaffMessageSource::find($source, $messageId));
    }

    private function isFromPrivateMessage(Fluent $input): bool
    {
        $message = match (true) {
            is_numeric($input->source_message_id)       => StaffMessageSource::find('verba', (int) $input->source_message_id),
            is_numeric($input->source_slack_message_id) => StaffMessageSource::find('slack', (int) $input->source_slack_message_id),
            default                                     => null,
        };

        return $message !== null && StaffMessageSource::isPrivate($message);
    }

    public function getValidationMessages(): array
    {
        return StaffTask::ticketFileValidationMessages();
    }

    public function getValidationAttributes(): array
    {
        return StaffTask::ticketFileValidationAttributes(request()->file('images', []));
    }

    public function action(User $requester, array $modelData): StaffTask
    {
        $this->requester = $requester;

        $internal = Arr::only($modelData, ['data', 'notify']);

        return $this->handle($requester, [...Validator::make($modelData, $this->rules(), $this->getValidationMessages(), StaffTask::ticketFileValidationAttributes($modelData['images'] ?? []))->validate(), ...$internal]);
    }

    public function asController(ActionRequest $request): StaffTaskResource
    {
        $task = $this->handle($request->user(), $request->validated());

        return new StaffTaskResource($task->load(['requester', 'assignee', 'collaborators.image', 'conversation.participants', 'model']));
    }
}
