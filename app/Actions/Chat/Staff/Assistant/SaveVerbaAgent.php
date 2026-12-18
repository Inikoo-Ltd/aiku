<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 17 Dec 2026 22:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Assistant;

use App\Models\Chat\ClaudeRoutine;
use App\Models\Chat\StaffConversation;
use App\Models\Chat\VerbaAgent;
use App\Models\SysAdmin\Group;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Adds a Verba agent or changes one: its handle, name, instructions, the look-ups it may run as the asker and the
 * V·Desks it answers in (none chosen: every chat). Only who manages the Claude routines.
 */
class SaveVerbaAgent
{
    use AsAction;

    public function authorize(ActionRequest $request): bool
    {
        return ClaudeRoutine::canBeManagedBy($request->user());
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'handle'                   => ['required', 'string', 'max:31'],
            'name'                     => ['required', 'string', 'max:60'],
            'instructions'             => ['nullable', 'string', 'max:5000'],
            'is_on'                    => ['required', 'boolean'],
            'lookups'                  => ['present', 'array'],
            'lookups.*'                => ['string', Rule::in(RunVerbaLookup::names())],
            'staff_conversation_ids'   => ['present', 'array'],
            'staff_conversation_ids.*' => ['integer'],
        ];
    }

    /**
     * @param  array{handle: string, name: string, instructions?: string|null, is_on: bool, lookups: array<int, string>, staff_conversation_ids: array<int, int>}  $modelData
     */
    public function handle(Group $group, ?VerbaAgent $agent, array $modelData): VerbaAgent
    {
        $agent ??= new VerbaAgent(['group_id' => $group->id]);

        $deskIds = array_values(array_unique(array_map('intval', $modelData['staff_conversation_ids'])));
        if (count($deskIds) !== self::desks($group)->whereIn('id', $deskIds)->count()) {
            throw ValidationException::withMessages(['staff_conversation_ids' => __('Choose V·Desks from the list')]);
        }

        $handle = mb_strtolower(trim($modelData['handle']));
        if (VerbaAgent::where('group_id', $group->id)->where('handle', $handle)->whereKeyNot($agent->id ?? 0)->exists()) {
            throw ValidationException::withMessages(['handle' => __('Another agent already has this handle')]);
        }

        $agent->fill([
            'handle'                 => $handle,
            'name'                   => trim($modelData['name']),
            'instructions'           => filled($modelData['instructions'] ?? null) ? trim($modelData['instructions']) : null,
            'is_on'                  => $modelData['is_on'],
            'lookups'                => array_values(array_intersect(RunVerbaLookup::names(), $modelData['lookups'])),
            'staff_conversation_ids' => $deskIds ?: null,
        ]);

        try {
            $agent->save();
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['handle' => __('3 to 31 letters and digits, starting with a letter; never Aiku or a colleague\'s username')]);
        }

        return $agent;
    }

    /**
     * The V·Desks and V·Teams an agent can be limited to: named group chats of people, never a task, order or alerts feed.
     *
     * @return \Illuminate\Database\Eloquent\Builder<StaffConversation>
     */
    public static function desks(Group $group): \Illuminate\Database\Eloquent\Builder
    {
        return StaffConversation::where('group_id', $group->id)->where('type', 'group')->whereNull('context_type')
            ->whereNotNull('name')->where('name', '<>', '')->where('is_alerts_feed', false)->whereNull('team_archived_at');
    }

    public function asController(ActionRequest $request, ?VerbaAgent $verbaAgent = null): RedirectResponse
    {
        abort_if($verbaAgent && $verbaAgent->group_id !== $request->user()->group_id, 404);

        $this->handle($request->user()->group, $verbaAgent, $request->validated());

        return back();
    }
}
