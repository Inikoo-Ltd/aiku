<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 25 Sept 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Http\Middleware;

use App\Actions\SysAdmin\User\BorrowUserPermissions;
use App\Models\Chat\StaffHelpGrant;
use App\Models\SysAdmin\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Symfony\Component\HttpFoundation\Response;

class ApplyBorrowedPermissions
{
    public const string AUDIT_CONTEXT_KEY = 'audit_on_behalf_of';

    private const array ALLOWED_ON_HOLD = [
        'grp.chat.staff.calls.live',
        'grp.chat.staff.calls.ping',
        'grp.chat.staff.calls.leave',
        'grp.chat.staff.conversations.messages.index',
        'grp.chat.staff.conversations.messages.store',
        'grp.chat.staff.conversations.read',
        'grp.chat.staff.help.pulse',
        'grp.chat.staff.help.destroy',
        'grp.json.layout.badges',
        'grp.logout',
    ];

    /**
     * Checked on every request, so a borrower who loses their admin role, a lender who moves out of the organisations
     * the borrower administers, or a help grant that ended or ran out (INI-496) ends the borrowing at once. Whoever
     * the access comes from is put in the hidden context, so every audit written (queued jobs included) keeps both names.
     */
    public function handle(Request $request, Closure $next): Response
    {
        Context::forgetHidden(self::AUDIT_CONTEXT_KEY);

        /** @var User|null $user */
        $user = $request->user();

        if (!$user instanceof User) {
            return $next($request);
        }

        $grant = $this->helpGrant($request, $user);
        if ($grant) {
            $request->attributes->set(StaffHelpGrant::REQUEST_ATTRIBUTE, $grant->id);
        }

        if ($grant?->isOnHold()) {
            $user->borrowPermissionsFrom(null);
            abort_unless($this->isAllowedOnHold($request), 423, __('On hold: :name cannot see your screen', ['name' => $grant->granter->chatName()]));

            return $next($request);
        }

        $lender = $grant ? $grant->granter : $this->adminLender($request, $user);

        if ($grant && $this->outlivesTheGrant($request, $grant)) {
            abort(403, __('Not while helping: this would last after the help ends'));
        }

        if ($lender?->is_bot) {
            $lender->keepOutOfFinancialsAndSysadmin();
        }

        $user->borrowPermissionsFrom($lender);

        if ($lender) {
            Context::addHidden(self::AUDIT_CONTEXT_KEY, array_filter([
                'on_behalf_of_user_id' => $lender->id,
                'help_grant_id'        => $grant?->id,
            ]));
        }

        return $next($request);
    }

    /**
     * Handing over the keyboard lends the granter's access for a few minutes, never beyond: no access token (it keeps
     * working after the help ends) and no editing the user of the granter or the helper. Sign-in, permissions and job
     * positions also change through employees, guests, agent staff and leave covers, so the actions that write them
     * ask StaffHelpGrant::refuseLastingChange() themselves, whichever route they are reached by.
     */
    private function outlivesTheGrant(Request $request, StaffHelpGrant $grant): bool
    {
        $routeName = (string) $request->route()?->getName();

        if (in_array($routeName, ['grp.models.user.access-token.create', 'grp.profile.api-tokens.store'], true)) {
            return true;
        }

        return str_starts_with($routeName, 'grp.models.user.')
            && in_array((int) $request->route('user'), [$grant->granter_user_id, $grant->helper_user_id], true);
    }

    /**
     * On hold nothing is lent. What is left is the helper's own call and chat (the way back to being seen), ending the
     * help or logging out, and opening a page afresh with their own access. Nothing that could start other help.
     */
    private function isAllowedOnHold(Request $request): bool
    {
        if ($request->routeIs(self::ALLOWED_ON_HOLD)) {
            return true;
        }

        return $request->isMethod('GET') && !$request->header('X-Inertia') && !$request->expectsJson() && !$request->ajax();
    }

    /**
     * Read from the grant, never from the session: a request already running when Start is pressed saves its own older
     * copy of the session afterwards and would lose it. Only the browser that pressed Start has the access, known by
     * its session id, which no such save can change: the granter watches that one screen.
     */
    private function helpGrant(Request $request, User $user): ?StaffHelpGrant
    {
        $grants = StaffHelpGrant::onWriteConnection()
            ->with(['granter' => fn ($query) => $query->useWritePdo()])
            ->where('helper_user_id', $user->id)
            ->whereNotNull('started_at')
            ->whereNull('ended_at')
            ->latest('started_at')
            ->get();

        $usable = null;
        foreach ($grants as $grant) {
            $refusal = $grant->refusalFor($user);
            if ($refusal !== null) {
                $grant->end($refusal);
            } elseif ($grant->helper_session === StaffHelpGrant::sessionHash($request->session()->getId())) {
                $usable ??= $grant;
            }
        }

        return $usable;
    }

    private function adminLender(Request $request, User $user): ?User
    {
        $lenderId = $request->session()->get(BorrowUserPermissions::SESSION_KEY);
        $lender   = $lenderId ? User::find($lenderId) : null;

        if ($lender && !BorrowUserPermissions::canBorrow($user, $lender)) {
            $request->session()->forget(BorrowUserPermissions::SESSION_KEY);

            return null;
        }

        return $lender;
    }
}
