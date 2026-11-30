<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 28 Nov 2026 01:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Help;

use App\Actions\SysAdmin\User\BorrowUserPermissions;
use App\Models\Chat\StaffHelpGrant;
use App\Models\SysAdmin\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class StartStaffHelp
{
    use AsAction;

    /**
     * Starts on hold when the granter wants to see: the access begins with their first "I can see it". Once started
     * like that it stays in this browser. In full trust it may be picked up again in another one.
     */
    public function handle(StaffHelpGrant $grant, User $helper, string $sessionId): StaffHelpGrant
    {
        $grant = DB::transaction(function () use ($grant, $helper, $sessionId) {
            DB::select('SELECT pg_advisory_xact_lock(?, ?)', [497, $helper->id]);
            $grant = StaffHelpGrant::whereKey($grant->id)->lockForUpdate()->firstOrFail();
            abort_if($grant->refusalFor($helper) !== null, 403);

            $alreadyHelping = StaffHelpGrant::onWriteConnection()->where('helper_user_id', $helper->id)
                ->whereKeyNot($grant->id)->whereNotNull('started_at')->whereNull('ended_at')->where('expires_at', '>', now())
                ->get()->contains(fn (StaffHelpGrant $other) => $other->refusalFor($helper) === null);
            abort_if($alreadyHelping, 403);

            $session = StaffHelpGrant::sessionHash($sessionId);
            if ($grant->started_at !== null) {
                abort_if($grant->mode === StaffHelpGrant::MODE_SEEN && $grant->helper_session !== $session, 403);
                $grant->update(['helper_session' => $session]);

                return $grant;
            }

            $call = $grant->sharedCall($session);
            if ($grant->mode === StaffHelpGrant::MODE_SEEN && !$call) {
                throw ValidationException::withMessages(['call' => __('Call each other first, in this browser, so they can see your screen')]);
            }

            $grant->update([
                'started_at'     => now(),
                'helper_session' => $session,
                'staff_call_id'  => $call?->id,
                'sight_until'    => now(),
            ]);

            return $grant;
        });

        session()->forget(BorrowUserPermissions::SESSION_KEY);

        return $grant;
    }

    /**
     * No chains: nobody already working with someone else's access (helping, or an admin borrowing) starts helping.
     */
    public function authorize(ActionRequest $request): bool
    {
        return $request->user()->permissionsLender() === null;
    }

    /**
     * JSON, never a page load: the call and the shared screen live in the page.
     *
     * @return array<string, mixed>
     */
    public function asController(StaffHelpGrant $staffHelpGrant, ActionRequest $request): array
    {
        return $this->handle($staffHelpGrant, $request->user(), $request->session()->getId())->toBanner();
    }
}
