<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 12:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Help;

use App\Models\Chat\StaffHelpGrant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class UpdateStaffHelpMode
{
    use AsAction;

    /**
     * Only the person being helped chooses, at any time, and every choice is kept. Going back to "only while I can see"
     * puts help on hold until they see the screen, in the call they are both in now.
     */
    public function handle(StaffHelpGrant $grant, string $mode): StaffHelpGrant
    {
        return DB::transaction(function () use ($grant, $mode) {
            $grant = StaffHelpGrant::whereKey($grant->id)->lockForUpdate()->firstOrFail()->settle();
            abort_if($grant->ended_at !== null, 403);
            if ($grant->mode === $mode) {
                return $grant;
            }

            $update = ['mode' => $mode, 'mode_log' => $grant->modeLogWith($mode)];
            if ($mode === StaffHelpGrant::MODE_SEEN && $grant->started_at !== null) {
                $call = $grant->sharedCall($grant->helper_session);
                if (!$call) {
                    throw ValidationException::withMessages(['mode' => __('Call each other first, from the browser they help in, or end the help')]);
                }
                $update += ['staff_call_id' => $call->id, 'sight_until' => now()];
            }
            $grant->update($update);

            return $grant;
        });
    }

    public function authorize(ActionRequest $request): bool
    {
        return $request->user()->id === $request->route('staffHelpGrant')->granter_user_id;
    }

    public function rules(): array
    {
        return ['mode' => ['required', 'string', 'in:'.implode(',', StaffHelpGrant::MODES)]];
    }

    /**
     * @return array<string, mixed>
     */
    public function asController(StaffHelpGrant $staffHelpGrant, ActionRequest $request): array
    {
        return $this->handle($staffHelpGrant, $request->validated('mode'))->toBanner();
    }
}
