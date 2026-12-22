<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 19:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Presence;

use App\Actions\Chat\Staff\Slack\SlackWorkspace;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Laravel\Nightwatch\Facades\Nightwatch;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Slack tells presence only over RTM or one person at a time (users.getPresence, 50 a minute, scope users:read), so each
 * run asks about the next people of the main workspace who are not active in aiku and did not sign out of it.
 */
class RefreshSlackPresence
{
    use AsAction;

    public const int PEOPLE_PER_RUN = 40;

    public const int REMEMBER_MINUTES = 8;

    private const string CURSOR_KEY = 'staff-slack-presence-cursor';

    public string $commandSignature = 'slack:refresh-presence';

    public string $commandDescription = 'Ask Slack which linked people are active there, kept in the cache for a few minutes only';

    public function handle(): int
    {
        $workspace = SlackWorkspace::main();
        $client    = $workspace->client();
        if (!$client) {
            return 0;
        }

        $otherTeams = array_map(fn (SlackWorkspace $other) => $other->teamId, SlackWorkspace::others());
        $people     = StaffPresence::linkedSlackPeople()
            ->when($otherTeams !== [], fn (Builder $query) => $query->whereRaw("coalesce(slack_users.data->>'team_id', '') not in (".implode(',', array_fill(0, count($otherTeams), '?')).')', $otherTeams))
            ->orderBy('slack_users.id')
            ->get(['slack_users.id', 'slack_users.slack_id', 'slack_users.user_id']);

        $cursor  = (int) Cache::get(self::CURSOR_KEY, 0);
        $waiting = $people->where('id', '>', $cursor)->concat($people->where('id', '<=', $cursor))
            ->reject(fn (object $person) => now()->timestamp - (int) Cache::get('staff-last-active:'.$person->user_id, 0) < StaffPresence::ACTIVE_SECONDS)
            ->reject(fn (object $person) => Cache::has(StaffPresence::signedOutKey($person->user_id)))
            ->take(self::PEOPLE_PER_RUN);

        $asked = 0;
        foreach ($waiting as $person) {
            $response = rescue(fn () => $client->timeout(5)->get('users.getPresence', ['user' => $person->slack_id]), report: false);
            if (!$response || $response->status() === 429 || in_array($response->json('error'), ['missing_scope', 'invalid_auth', 'token_revoked', 'account_inactive'], true)) {
                break;
            }

            Cache::put(self::CURSOR_KEY, $person->id, now()->addDay());
            $asked++;
            if ($response->json('presence') === 'active') {
                Cache::put(StaffPresence::slackActiveKey($person->user_id), true, now()->addMinutes(self::REMEMBER_MINUTES));
            } else {
                Cache::forget(StaffPresence::slackActiveKey($person->user_id));
            }
        }

        return $asked;
    }

    public function asCommand(Command $command): int
    {
        Nightwatch::dontSample();

        $command->info('Asked Slack about '.$this->handle().' people');

        return 0;
    }
}
