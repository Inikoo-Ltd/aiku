<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 21 Mar 2023 21:10:46 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\SysAdmin\User\UI;

use App\Actions\Chat\Staff\SetStaffNickname;
use App\Actions\UI\Profile\GetDefaultHiddenRailBadges;
use App\Actions\Chat\Staff\PushStaffMessage;
use App\Actions\Chat\Staff\StaffChatWallpaper;
use App\Actions\Chat\Staff\Slack\Write\SlackWriteAccess;
use App\Actions\Chat\ChatSession\GetChatLanguagesRead;
use App\Models\Helpers\Language;
use App\Actions\SysAdmin\User\BorrowUserPermissions;
use App\Actions\Chat\WithChatAgentAuthorisation;
use App\Actions\DevOps\MonitorDatabaseReplicas;
use App\Actions\Helpers\TimeZone\Json\IndexTimeZones;
use App\Models\DevOps\DisasterRecoveryRehearsal;
use App\Models\DevOps\StaffAppDevice;
use App\Models\Helpers\Ticket;
use App\Models\Chat\StaffHelpGrant;
use App\Models\SysAdmin\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Lorisleiva\Actions\Concerns\AsObject;

class GetLoggedUser
{
    use AsObject;
    use WithChatAgentAuthorisation;

    public function handle(User $user): array
    {

        // Being an agent comes from the customer service position, not from the shop assignment
        // table being retired: somebody made an agent by their position was shown no chat in the
        // menu and given no live updates, because the table knew nothing about them.
        $agentShops = $this->workableShopIdsFor($user);
        $isAgent    = $agentShops !== [];
        $isEngineer = Ticket::canBeManagedBy($user) && $user->hasGroupAccess();
        $helping    = request()->attributes->get(StaffHelpGrant::REQUEST_ATTRIBUTE) !== null;
        $agentsOnly = $user->worksOnlyForAgents();
        $dmJoin     = SlackWriteAccess::joinPending($user, ignoreJoinLater: true);

        return [
            'id'           => $user->id,
            'username'     => $user->username,
            'contact_name' => (string) $user->contact_name,
            'nickname'     => $user->nickname,
            'language_id'  => $user->language_id,
            'chat_language_id' => $user->chatAgent?->language_id ?? $user->language_id,
            'chat_language_code' => Language::find($user->chatAgent?->language_id ?? $user->language_id)?->code,
            'email'        => $user->email,
            'is_agent'     => $isAgent,
            'works_only_for_agents' => $agentsOnly,
            'is_engineer'     => $isEngineer,
            'devops_problems' => $isEngineer ? array_values(array_filter([...Cache::get(MonitorDatabaseReplicas::PROBLEMS_CACHE_KEY, []), DisasterRecoveryRehearsal::issue()])) : [],
            'borrowed_permissions_from' => $helping ? null : $user->permissionsLender()?->only(['id', 'username', 'contact_name']),
            'can_borrow_permissions'    => !$helping && BorrowUserPermissions::canBorrowSomebody($user),
            'help'                      => $this->help($user, $helping),
            'verba_slack_join'          => SlackWriteAccess::joinsLater($user) ? null : $dmJoin,
            'verba_dm_join'             => $dmJoin,
            'verba_ops_join'            => $this->opsJoin($user, $dmJoin),
            'verba_desktop_open'        => $this->hasVerbaDesktopOpen($user),
            'agent_id'     => $user->chatAgent?->id,
            'agent_shops'  => $agentShops,
            'chat_alert_shops' => $isAgent ? $this->chatAlertShopIdsFor($user, $agentShops) : [],
            'customer_service_shops' => $this->customerServiceShopIdsFor($user),
            'webpush_public_key' => config('services.webpush.public_key'),
            'timezone'       => $user->timezone_name,
            'timezone_place' => IndexTimeZones::make()->clockNameFor($user->timezone_name),
            'settings' => [
                'app_theme' => Arr::get($user->settings, 'app_theme'),
                'hide_logo' => Arr::get($user->settings, 'hide_logo', false),
                'appearance' => $user->appearance(),
                'focus_until' => Arr::get($user->settings, 'focus_until'),
                'quiet_hours' => Arr::get($user->settings, 'quiet_hours'),
                'staff_status' => Arr::get($user->settings, 'staff_status'),
                'alert_sounds' => Arr::get($user->settings, 'alert_sounds'),
                'alert_events' => Arr::get($user->settings, 'alert_events'),
                'chat_push' => PushStaffMessage::choicesOf($user),
                'alert_preview_seconds' => Arr::get($user->settings, 'alert_preview_seconds'),
                'rail_hidden_badges' => GetDefaultHiddenRailBadges::hiddenFor($user),
                'sales_quarters' => (int) Arr::get($user->settings, 'sales_quarters', 5),
                'chat_auto_translate' => (bool) Arr::get($user->settings, 'chat_auto_translate', true),
                'verba_welcome_seen' => (bool) Arr::get($user->settings, 'verba_welcome_seen', false),
                'verba_team_welcome_seen' => (bool) Arr::get($user->settings, 'verba_team_welcome_seen', false),
                'chat_nicknames' => (object) SetStaffNickname::of($user),
                'verba_more_room' => (bool) (Arr::get($user->settings, 'verba_more_room') ?? true),
                'verba_sidebar' => Arr::get($user->settings, 'verba_sidebar') ?? 'verba',
                'rail_people_filter' => Arr::get($user->settings, 'rail_people_filter') ?? 'all',
                'verba_send_on_drop' => (bool) Arr::get($user->settings, 'verba_send_on_drop', false),
                'update_popup' => (bool) Arr::get($user->settings, 'update_popup', false),
                'verba_polish_button' => Arr::get($user->settings, 'verba_polish_button') ?? 'polish_and_send',
                'chat_wallpapers' => StaffChatWallpaper::catalogue($user),
                'chat_languages' => GetChatLanguagesRead::run($user),
            ]
        ];
    }

    /**
     * INI-496 amber bars: what the helper is doing now, a grant waiting for them to press Start, and the granter's own
     * open grant with End now.
     *
     * @return array{helping: array|null, offered: array|null, granted: array|null}
     */
    private function help(User $user, bool $helping): array
    {
        $open = fn () => StaffHelpGrant::onWriteConnection()->with(['granter', 'helper', 'conversation'])->whereNull('ended_at')->where('expires_at', '>', now());

        $mine = $open()
            ->where(fn ($query) => $query->where('granter_user_id', $user->id)->when(!$helping, fn ($query) => $query->orWhere('helper_user_id', $user->id)))
            ->latest('id')
            ->get();

        return [
            'helping' => $helping ? $open()->find(request()->attributes->get(StaffHelpGrant::REQUEST_ATTRIBUTE))?->toBanner() : null,
            'offered' => $helping ? null : $mine->first(fn (StaffHelpGrant $grant) => $grant->helper_user_id === $user->id && ($grant->started_at === null || $grant->mode === StaffHelpGrant::MODE_TRUST))?->toBanner(),
            'granted' => $mine->firstWhere('granter_user_id', $user->id)?->toBanner(),
        ];
    }

    /**
     * Verba Desktop reports itself at most every ten minutes while it runs, so a desktop device seen in the last
     * twenty means the app is open and Aiku leaves incoming Verbs to it (HELP-5335).
     */
    private function hasVerbaDesktopOpen(User $user): bool
    {
        return StaffAppDevice::query()
            ->where('user_id', $user->id)
            ->where('app', 'verba')
            ->whereIn('platform', ['windows', 'macos', 'linux'])
            ->where('last_seen_at', '>=', now()->subMinutes(20))
            ->exists();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function opsJoin(User $user, ?array $dmJoin): ?array
    {
        $pending = SlackWriteAccess::opsJoinPendingFrom($user, $dmJoin);
        if ($pending === null) {
            return null;
        }
        $closed = SlackWriteAccess::opsDeadlinePassed();

        return [
            ...$pending,
            'closed'    => $closed,
            'deadline'  => $closed || !SlackWriteAccess::opsDeadline() ? null : \Illuminate\Support\Carbon::parse(SlackWriteAccess::opsDeadline())->toIso8601String(),
            'failure'   => Arr::get($user->settings, 'slack_connect_failure'),
            'rehearsal' => !$closed && SlackWriteAccess::isOpsRehearsalDayFor($user),
            'ask_today' => !$closed && Arr::get($user->settings, 'verba_ops_not_now_until', '') <= now($user->timezone_name)->toDateString(),
        ];
    }
}
