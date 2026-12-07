<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 04 Dec 2026 23:10:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Tasks;

use App\Actions\Chat\Staff\SendStaffMessage;
use App\Actions\Fulfilment\PalletReturn\CancelPalletReturn;
use App\Enums\Fulfilment\PalletReturn\PalletReturnStateEnum;
use App\Events\BroadcastStaffTaskChanged;
use App\Http\Resources\Tasks\StaffTaskResource;
use App\Models\Fulfilment\PalletReturn;
use App\Models\SysAdmin\User;
use App\Models\Tasks\StaffTask;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * A task can carry rows of records with one button each (data.row_actions), pressed inside the task by
 * whoever works on it (INI-662). Only actions listed in ACTIONS exist, each runs the record's own action
 * with the presser's own permission, and each press is written on the row and in the task thread.
 */
class RunStaffTaskRowAction
{
    use AsAction;

    public const string DATA_KEY = 'row_actions';

    public const array ACTIONS = [
        'cancel_pallet_return' => 'Cancel a fulfilment return that never went out: the stock it holds goes back to the customer',
    ];

    public function handle(StaffTask $task, User $user, int $index): StaffTask
    {
        $task = DB::transaction(function () use ($task, $user, $index) {
            $lockedTask = StaffTask::query()->whereKey($task->id)->lockForUpdate()->firstOrFail();
            $row        = $lockedTask->data[self::DATA_KEY][$index] ?? null;

            if (!$row) {
                throw ValidationException::withMessages(['row' => __('This line is not on the task.')]);
            }
            if (!$lockedTask->isOpen() || !$lockedTask->isWorkedOnBy($user)) {
                throw ValidationException::withMessages(['row' => __('Only the people working on the task can press it')]);
            }
            if (!empty($row['done'])) {
                throw ValidationException::withMessages(['row' => __('Already done by :name.', ['name' => $row['done']['by_name']])]);
            }

            $record  = self::record($lockedTask, $row);
            $refusal = $record ? self::refusal($record, $user) : __('This record no longer exists.');
            if ($refusal) {
                throw ValidationException::withMessages(['row' => $refusal]);
            }

            $result = $this->cancelPalletReturn($record);

            $rows         = $lockedTask->data[self::DATA_KEY];
            $rows[$index] = [...$row, 'done' => ['by_id' => $user->id, 'by_name' => $user->chatName(), 'at' => now()->toIso8601String(), 'result' => $result]];
            $lockedTask->update(['data' => [...$lockedTask->data, self::DATA_KEY => $rows]]);

            return $lockedTask;
        });

        if ($task->conversation) {
            rescue(fn () => SendStaffMessage::run($task->conversation, $user, ['body' => $task->data[self::DATA_KEY][$index]['done']['result']]));
        }

        BroadcastStaffTaskChanged::dispatch($task);

        return $task;
    }

    private function cancelPalletReturn(PalletReturn $palletReturn): string
    {
        CancelPalletReturn::make()->action($palletReturn->fulfilmentCustomer, $palletReturn);

        return __('Cancelled return :reference', ['reference' => $palletReturn->reference]);
    }

    /**
     * The row's record in the task's group, or null when the action is not (or no longer) offered or the record or its customer is gone.
     *
     * @param array{action?: string, model_id?: int} $row
     */
    public static function record(StaffTask $task, array $row): ?PalletReturn
    {
        if (($row['action'] ?? null) !== 'cancel_pallet_return') {
            return null;
        }

        $record = PalletReturn::where('group_id', $task->group_id)->with(['fulfilmentCustomer.customer', 'warehouse', 'organisation'])->find($row['model_id'] ?? null);

        return $record?->fulfilmentCustomer?->customer && $record->warehouse && $record->organisation ? $record : null;
    }

    /**
     * Why this person cannot press the button now, read from the record's live state, or null when they can.
     */
    public static function refusal(PalletReturn $record, User $user): ?string
    {
        return match (true) {
            in_array($record->state, [PalletReturnStateEnum::CANCEL, PalletReturnStateEnum::DISPATCHED], true) => __('Already :state', ['state' => strtolower(PalletReturnStateEnum::labels()[$record->state->value])]),
            !$user->authTo("fulfilment-shop.$record->fulfilment_id.edit")                                     => __('You cannot cancel returns of this customer'),
            default                                                                                            => null,
        };
    }

    public static function canSee(PalletReturn $record, ?User $viewer): bool
    {
        return (bool) $viewer?->authTo(["fulfilment-shop.$record->fulfilment_id.view", "fulfilment-shop.$record->fulfilment_id.edit"]);
    }

    /**
     * The rows as the viewer sees them: the record, its live state, and the button, the result, or why not.
     * Someone who may not open the record sees only its reference, like any record linked from a chat.
     *
     * @return array<int, array{action: string, button: string, label: string, description: ?string, url: ?string, done: ?array, refusal: ?string}>
     */
    public static function rowsFor(StaffTask $task, ?User $viewer): array
    {
        if (empty($task->data[self::DATA_KEY])) {
            return [];
        }

        $canPress = $viewer && $task->isWorkedOnBy($viewer) && $task->isOpen();

        return collect($task->data[self::DATA_KEY])->map(function (array $row) use ($task, $viewer, $canPress) {
            $found  = self::record($task, $row);
            $record = $found && self::canSee($found, $viewer) ? $found : null;

            return [
                'action'      => (string) ($row['action'] ?? ''),
                'button'      => __('Cancel return'),
                'label'       => $record?->reference ?? (string) ($row['label'] ?? ''),
                'description' => $record ? $record->fulfilmentCustomer->customer->name.' · '.PalletReturnStateEnum::labels()[$record->state->value] : null,
                'url'         => $record ? route('grp.org.warehouses.show.dispatching.pallet-returns.show', [$record->organisation->slug, $record->warehouse->slug, $record->slug]) : null,
                'done'        => isset($row['done']) ? ['by_name' => $row['done']['by_name'], 'at' => $row['done']['at']] : null,
                'refusal'     => match (true) {
                    isset($row['done'])  => null,
                    !$found              => __('This record no longer exists.'),
                    !$record             => __('You cannot see this return'),
                    !$canPress           => __('Only the people working on the task can press it'),
                    default              => self::refusal($record, $viewer),
                },
            ];
        })->all();
    }

    public function authorize(ActionRequest $request): bool
    {
        $task = $request->route('staffTask');

        return $task->isWorkedOnBy($request->user()) && $task->isOpen();
    }

    public function asController(StaffTask $staffTask, int $index, ActionRequest $request): StaffTaskResource
    {
        $task = $this->handle($staffTask, $request->user(), $index);

        return new StaffTaskResource($task->load(['requester', 'assignee', 'collaborators.image', 'conversation.participants', 'model']));
    }
}
