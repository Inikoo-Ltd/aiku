<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 12:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Help;

use App\Models\Chat\StaffHelpGrant;
use App\Models\SysAdmin\User;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class PulseStaffHelp
{
    use AsAction;

    /**
     * Both sides ask how the help stands every StaffHelpGrant::PULSE_SECONDS. Only the granter can add whether they see
     * the helper's screen: yes lends the access for a few seconds more, no takes it away now, and saying nothing lets it
     * run out. It never touches the time limit and never brings back help that has ended.
     */
    public function handle(StaffHelpGrant $grant, User $user, ?bool $seeing = null): StaffHelpGrant
    {
        return DB::transaction(function () use ($grant, $user, $seeing) {
            $grant = StaffHelpGrant::whereKey($grant->id)->lockForUpdate()->firstOrFail()->settle();

            if ($seeing === null || $user->id !== $grant->granter_user_id || $grant->ended_at !== null
                || $grant->started_at === null || $grant->mode !== StaffHelpGrant::MODE_SEEN) {
                return $grant;
            }

            if ($seeing) {
                $grant->update(['sight_until' => now()->addSeconds(StaffHelpGrant::SIGHT_SECONDS)]);
            } elseif ($grant->sight_until?->isFuture()) {
                $grant->update(['sight_until' => now()]);
            }

            return $grant;
        });
    }

    public function authorize(ActionRequest $request): bool
    {
        $grant = $request->route('staffHelpGrant');

        return in_array($request->user()->id, [$grant->granter_user_id, $grant->helper_user_id], true);
    }

    public function rules(): array
    {
        return ['seeing' => ['sometimes', 'nullable', 'boolean']];
    }

    /**
     * @return array<string, mixed>
     */
    public function asController(StaffHelpGrant $staffHelpGrant, ActionRequest $request): array
    {
        $seeing = $request->validated('seeing');

        return $this->handle($staffHelpGrant, $request->user(), $seeing === null ? null : (bool) $seeing)->toBanner();
    }
}
