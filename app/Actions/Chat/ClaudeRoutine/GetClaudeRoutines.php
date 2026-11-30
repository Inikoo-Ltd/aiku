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
use App\Models\SysAdmin\User;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Which account does each customer service job, for the DevOps dashboard. Never includes the keys.
 */
class GetClaudeRoutines
{
    use AsAction;

    /**
     * @param  iterable<string>  $usageAccounts
     * @return array{can_edit: bool, accounts: list<string>, jobs: array<string, string>, routines: array<int, array<string, mixed>>}
     */
    public function handle(Group $group, User $user, iterable $usageAccounts): array
    {
        $routines = ClaudeRoutine::where('group_id', $group->id)->get();

        return [
            'can_edit' => $canEdit = ClaudeRoutine::canBeManagedBy($user),
            'accounts' => collect($usageAccounts)->concat($routines->pluck('account'))->unique()->sort()->values()->all(),
            'jobs'     => ClaudeRoutineJobEnum::labels(),
            'routines' => $routines->map(fn (ClaudeRoutine $routine) => [
                'job'              => $routine->job->value,
                'account'          => $routine->account,
                'is_on'            => $routine->is_on,
                'helps_on_mondays' => $routine->helps_on_mondays,
                'is_stopped'       => (bool) $routine->stopped_at,
                'retry_after_at'   => $routine->retry_after_at?->isFuture() ? $routine->retry_after_at->toIso8601String() : null,
                'last_started_at'  => $routine->last_started_at?->toIso8601String(),
                'last_error'       => $routine->last_error,
                'last_session_url' => $canEdit ? $routine->last_session_url : null,
                'trigger_id'       => $canEdit ? $routine->trigger_id : null,
            ])->values()->all(),
        ];
    }
}
