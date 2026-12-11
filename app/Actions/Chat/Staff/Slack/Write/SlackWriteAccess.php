<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 21 Nov 2026 21:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Slack\Write;

use App\Models\Chat\SlackChannel;
use App\Models\Chat\SlackConnection;
use App\Models\Chat\StaffMessage;
use App\Actions\Chat\Staff\Slack\SlackWorkspace;
use App\Models\SysAdmin\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

class SlackWriteAccess
{
    public const array USER_SCOPES = [
        'chat:write',
        'reactions:write',
        'files:write',
        'channels:write',
        'pins:write',
        'bookmarks:write',
        'reminders:write',
        'users.profile:write',
        'users:write',
        'dnd:write',
        'dnd:read',
        'channels:read',
        'channels:history',
        'users:read',
        'usergroups:read',
        'emoji:read',
        'reminders:read',
    ];

    /**
     * Asked only by the private conversations opt-in (INI-429), never by the public connection: two separate yeses.
     * Reads DMs, group DMs and private channels the person is in and their files, opens and writes DMs and group DMs, and creates private channels (INI-431/433/441/564).
     */
    public const array PRIVATE_SCOPES = [
        'im:history',
        'im:read',
        'mpim:history',
        'mpim:read',
        'groups:history',
        'groups:read',
        'groups:write',
        'files:read',
        'im:write',
        'mpim:write',
    ];

    /**
     * Versions of the consent text and small print (INI-427 v5.5, comments 36856 and the part 2 after it).
     * Change them together with the texts in SlackConsentDetails.vue.
     */
    public const string PRIVATE_CONSENT_VERSION = 'v5.5';

    public const string PRIVATE_TERMS_VERSION = 'v5.8';

    /**
     * Launch gate (INI-429): opened by Raul on 26 Nov 2026, managers were already asked to join.
     */
    public const bool PRIVATE_OPT_IN_LAUNCHED = true;

    public const array WRITE_ENVIRONMENTS = ['production', 'testing'];

    /**
     * The moment after which people who have not opted in can no longer write in V·Ops and task chats or start Ask chats (INI-635).
     * Set by Raul by hand, e.g. '2026-12-17 00:00:00 Asia/Kuala_Lumpur'; null means the grace period is still running.
     */
    public const ?string OPS_DEADLINE = '2026-12-14 12:00:00 Europe/London';

    public static ?string $opsDeadlineOverride = null;

    public const ?string OPS_REHEARSAL_DATE = '2026-12-11';

    public static ?string $opsRehearsalOverride = null;

    public static function opsDeadline(): ?string
    {
        return self::$opsDeadlineOverride ?? self::OPS_DEADLINE;
    }

    public static function isOpsRehearsalDayFor(User $user): bool
    {
        $day = self::$opsRehearsalOverride ?? self::OPS_REHEARSAL_DATE;

        return $day !== null && !self::opsDeadlinePassed() && now($user->timezone_name)->toDateString() >= $day;
    }

    public static function opsClosedFor(User $user): bool
    {
        return self::opsDeadlinePassed() && self::opsJoinPending($user) !== null;
    }

    public static function opsDeadlinePassed(): bool
    {
        $deadline = self::opsDeadline();

        return $deadline !== null && now()->gte(Carbon::parse($deadline));
    }

    /**
     * Like joinPending, but "join later" does not count and a person who opted in once stays in for work chats even when their connection has since died.
     *
     * @return array{linked: bool, private: bool, returning: bool, company: string, consent_version: string, terms_version: string, start_route: array{name: string, parameters?: array{team_id: string, back_to_verba: int}}}|null
     */
    public static function opsJoinPending(User $user): ?array
    {
        if (self::hasOpsConsent($user)) {
            return null;
        }

        return self::joinPending($user, ignoreJoinLater: true);
    }

    /**
     * @param array<string, mixed>|null $dmJoin what joinPending($user, ignoreJoinLater: true) gave
     *
     * @return array<string, mixed>|null
     */
    public static function opsJoinPendingFrom(User $user, ?array $dmJoin): ?array
    {
        return $dmJoin === null || self::hasOpsConsent($user) ? null : $dmJoin;
    }

    private static function hasOpsConsent(User $user): bool
    {
        $connection = SlackConnection::main()->where('user_id', $user->id)->first();

        return $connection?->private_consented_at !== null && $connection->revoked_at === null;
    }

    public static function joinsLater(User $user): bool
    {
        return !self::opsDeadlinePassed() && Arr::get($user->settings, 'verba_join_later_until', '') > now()->toDateString();
    }

    public static function privateOptInOpen(): bool
    {
        return self::PRIVATE_OPT_IN_LAUNCHED || !app()->environment('production');
    }

    public static function allows(User $user): bool
    {
        return $user->status && (SlackChannel::userMayReadPublicChannels($user) || SlackChannel::readsOnlyMemberChannels($user));
    }

    /**
     * Verba opens only after a staff member has agreed and connected all their Slack in one go. Someone with no Slack person
     * linked to them is in automatically (Raul, 2 Dec 2026, INI-635): there is nothing of theirs to bring in. Someone whose only
     * account is in another workspace (AWA) connects that one, with that workspace's own private consent (INI-629). Null when they may go in.
     * "Join later" lets them into Verba for a day but never opens 1:1 messages: the DM check passes $ignoreJoinLater.
     *
     * @return array{linked: bool, returning: bool, company: string, workspace: string|null, consent_version: string, terms_version: string, start_route: array{name: string, parameters: array<string, string>}}|null
     */
    public static function joinPending(User $user, bool $ignoreJoinLater = false): ?array
    {
        if (!$user->status || !self::privateOptInOpen() || (!$ignoreJoinLater && self::joinsLater($user))
            || !app()->environment(self::WRITE_ENVIRONMENTS) || $user->isVerbaGuest()) {
            return null;
        }
        $person    = SlackChannel::linkedSlackPerson($user);
        $teamId    = $person?->data['team_id'] ?? null;
        $workspace = SlackWorkspace::isOtherTeam($teamId) ? SlackWorkspace::forTeam($teamId) : SlackWorkspace::main();
        if (!StartSlackConnection::isConfigured($workspace)) {
            return null;
        }
        $linked     = $person !== null;
        $connection = $linked ? SlackConnection::forWorkspace($workspace)->where('user_id', $user->id)->first() : null;
        if (!$linked || $connection?->hasPrivateConsent()) {
            return null;
        }

        return [
            'linked'          => $linked,
            'returning'       => Arr::get($user->settings, 'verba_welcome_seen') || SlackConnection::where('user_id', $user->id)->exists() || StaffMessage::where('user_id', $user->id)->exists(),
            'company'         => $workspace->displayName() ?? (string) $user->group?->name,
            ...self::privateStart($workspace),
        ];
    }

    /**
     * What a screen needs to ask for the private opt-in of one workspace. The workspace is named only when it is not the main one.
     *
     * @return array{workspace: string|null, consent_version: string, terms_version: string, start_route: array{name: string, parameters: array<string, string>}}
     */
    public static function privateStart(SlackWorkspace $workspace): array
    {
        return [
            'workspace'       => $workspace->name,
            'consent_version' => self::PRIVATE_CONSENT_VERSION,
            'terms_version'   => self::PRIVATE_TERMS_VERSION,
            'start_route'     => ['name' => 'grp.chat.staff.slack.connect.private.start', 'parameters' => $workspace->isMain() ? [] : ['team_id' => $workspace->teamId]],
        ];
    }

    public static function reasonUnavailable(User $user, ?\App\Actions\Chat\Staff\Slack\SlackWorkspace $workspace = null): ?string
    {
        $workspace ??= \App\Actions\Chat\Staff\Slack\SlackWorkspace::main();
        if (!self::allows($user)) {
            return __('Writing to Slack from here is not available to you');
        }
        if (!app()->environment(self::WRITE_ENVIRONMENTS)) {
            return __('Writing to Slack is switched off on this machine');
        }
        if (!$workspace->personOf($user) && (!$workspace->isMain() || SlackChannel::linkedSlackPerson($user))) {
            return __('You have no account in this Slack workspace, so only messages can be sent here');
        }
        $connection = SlackConnection::forWorkspace($workspace)->where('user_id', $user->id)->first();
        if ($connection?->isLive() && $connection->missingScopes() === []) {
            return null;
        }

        return $connection?->needsReconnection()
            ? __('Reconnect your Slack account to write here')
            : __('Connect your Slack account to write here');
    }

    /**
     * Why this person cannot write in a Slack DM or group DM from Verba (INI-593), or null when they can: only with their own
     * token and the private opt-in of the conversation's own workspace (INI-629), never through the stand-in bot. No workspace
     * (one no longer set up) is always a refusal, never read as the main one.
     */
    public static function directReasonUnavailable(User $user, ?SlackWorkspace $workspace): ?string
    {
        if (!$workspace) {
            return __('This Slack workspace is not set up on this server');
        }
        if (!self::allows($user)) {
            return __('Writing to Slack from here is not available to you');
        }
        if (!app()->environment(self::WRITE_ENVIRONMENTS)) {
            return __('Writing to Slack is switched off on this machine');
        }
        $person = $workspace->personOf($user);
        if (!$workspace->isMain() && !$person) {
            return __('You have no account in this Slack workspace, so you cannot reply here');
        }
        $connection = SlackConnection::forWorkspace($workspace)->where('user_id', $user->id)->first();
        if ($connection && ($connection->needsReconnection() || ($connection->private_consented_at !== null && !$connection->isLive()))) {
            return __('Reconnect your Slack account to reply here');
        }
        if (!$connection?->hasPrivateConsent()) {
            return __('Turn on private conversations in your Slack settings to reply here');
        }
        if (!$workspace->isMain() && $connection->slack_user_id !== $person->slack_id) {
            return __('Reconnect your Slack account to reply here');
        }

        return null;
    }
}
