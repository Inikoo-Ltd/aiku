<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Dec 2026 00:10:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\ClaudeRoutine;

use App\Enums\CRM\Livechat\ClaudeRoutineJobEnum;
use App\Models\Chat\ClaudeRoutine;
use App\Models\SysAdmin\Group;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Sets up the routine of one job on one account (always off at first), gives it a new key, or
 * switches it on or off. Only group admins themselves, never with permissions somebody lent them.
 */
class SaveClaudeRoutine
{
    use AsAction;

    public function authorize(ActionRequest $request): bool
    {
        return $request->user()->isGroupAdminThemselves();
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'job'        => ['required', Rule::enum(ClaudeRoutineJobEnum::class)],
            'account'    => ['required', 'string', 'max:64'],
            'trigger_id' => ['sometimes', 'required', 'string', 'max:100', 'regex:/\Atrig_[A-Za-z0-9]+\z/'],
            'api_key'    => ['sometimes', 'required', 'string', 'max:500', 'regex:/\Ask-ant-[A-Za-z0-9_-]+\z/'],
            'is_on'      => ['sometimes', 'required', 'boolean'],
            'helps_on_mondays' => ['sometimes', 'required', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function getValidationMessages(): array
    {
        return [
            'trigger_id.regex' => __('The routine ID starts with trig_'),
            'api_key.regex'    => __('The key starts with sk-ant-'),
        ];
    }

    /**
     * @param  array{job: string, account: string, trigger_id?: string, api_key?: string, is_on?: bool, helps_on_mondays?: bool}  $modelData
     */
    public function handle(Group $group, array $modelData): ClaudeRoutine
    {
        $routine = ClaudeRoutine::firstOrNew([
            'group_id' => $group->id,
            'job'      => $modelData['job'],
            'account'  => $modelData['account'],
        ]);

        if (($modelData['helps_on_mondays'] ?? false) && $routine->job !== ClaudeRoutineJobEnum::NORMAL) {
            throw ValidationException::withMessages(['helps_on_mondays' => __('Only Aura CS is shared on Mondays')]);
        }

        $triggerId = $modelData['trigger_id'] ?? $routine->trigger_id;
        $hasNewKey = isset($modelData['api_key']);

        if (!$triggerId) {
            throw ValidationException::withMessages(['trigger_id' => __('Set this routine up first')]);
        }

        if (!$hasNewKey && $triggerId !== $routine->trigger_id) {
            throw ValidationException::withMessages(['api_key' => __('A key starts one routine only: enter the key of this one')]);
        }

        if (ClaudeRoutine::where('trigger_id', $triggerId)->whereKeyNot($routine->id ?? 0)->exists()) {
            throw ValidationException::withMessages(['trigger_id' => __('This routine is already used for another job or account')]);
        }

        $routine->trigger_id = $triggerId;
        $routine->is_on      = $modelData['is_on'] ?? $routine->is_on ?? false;

        $routine->helps_on_mondays = $modelData['helps_on_mondays'] ?? $routine->helps_on_mondays ?? false;

        if ($hasNewKey) {
            $routine->api_key        = $modelData['api_key'];
            $routine->api_key_set_at = now();
        }

        $isSwitchedOn = ($routine->is_on && $routine->isDirty('is_on')) || ($routine->helps_on_mondays && $routine->isDirty('helps_on_mondays'));

        if ($hasNewKey || $isSwitchedOn) {
            $routine->fill(['stopped_at' => null, 'retry_after_at' => null, 'last_error' => null, 'last_error_at' => null]);
        }

        $routine->save();

        return $routine;
    }

    public function asController(ActionRequest $request): RedirectResponse
    {
        $this->handle($request->user()->group, $request->validated());

        return back();
    }
}
