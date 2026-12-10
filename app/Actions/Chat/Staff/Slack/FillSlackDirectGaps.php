<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 26 Nov 2026 23:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Slack;

use App\Actions\Chat\Staff\Slack\Write\SlackWriteClient;
use App\Actions\Chat\Staff\Slack\Write\SlackWriteException;
use App\Models\Chat\SlackChannel;
use App\Models\Chat\SlackMessage;
use App\Models\SysAdmin\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

/**
 * When a person opts in, their own token fills the gaps already left for them in the DMs others brought (INI-431), and completes
 * those conversations' member lists. Only this person's messages are kept: the others' text in Slack's answer is dropped in memory.
 * With the person's token in that workspace, over the DMs of that workspace and the ones another workspace hosts with that account in them
 * (Raul, 3 Dec 2026): a failure on one hosted elsewhere is logged and never holds up the walk. The job carries the user id and the workspace's team id only.
 * BringSlackDirectHistory runs it at the start of each slice of a person's walk (INI-433).
 */
class FillSlackDirectGaps
{
    use AsAction;

    public int $jobTries = 1;

    private const int RATE_LIMIT_ATTEMPTS = 5;

    private const int LONGEST_WAIT_SECONDS = 60;

    /**
     * @return array{channels: int, filled: int, complete: bool}
     */
    public function handle(User $user, ?SlackWorkspace $workspace = null): array
    {
        $totals      = ['channels' => 0, 'filled' => 0, 'complete' => false];
        $workspace ??= SlackWorkspace::main();
        $slackPerson = SlackChannel::privateReader($user) ? $workspace->personOf($user) : null;
        $client      = $slackPerson ? SlackWriteClient::for($user, $workspace) : null;
        if (!$client || $client->slackUserId() !== $slackPerson->slack_id || !StoreSlackDirectMessage::hasOptedIn($slackPerson->slack_id, $workspace)) {
            return $totals;
        }

        $totals['complete'] = true;
        $channels = SlackChannel::directVisibleTo($user)
            ->whereHas('members', fn ($query) => $query->where('slack_user_id', $slackPerson->slack_id));
        foreach ($channels->get() as $channel) {
            try {
                $members = Arr::get(self::patiently($client, 'conversations.members', ['channel' => $channel->slack_id, 'limit' => 100]), 'members', []);
                StoreSlackDirectMessage::make()->addMembers($channel, array_filter((array) $members, 'is_string'));

                $gaps = SlackMessage::where('slack_channel_id', $channel->id)->where('slack_user_id', $slackPerson->slack_id)->whereNull('data')->get(['ts', 'thread_ts']);
                if ($gaps->isEmpty()) {
                    continue;
                }
                $totals['channels']++;
                $wanted = $gaps->pluck('ts')->flip()->all();
                $pages  = [['conversations.history', ['oldest' => $gaps->min('ts'), 'latest' => $gaps->max('ts')]]];
                foreach ($gaps->pluck('thread_ts')->filter()->unique() as $threadTs) {
                    $pages[] = ['conversations.replies', ['ts' => $threadTs]];
                }
                foreach ($pages as [$method, $range]) {
                    $cursor = null;
                    do {
                        $page = self::patiently($client, $method, array_filter([...$range, 'channel' => $channel->slack_id, 'inclusive' => true, 'limit' => 200, 'cursor' => $cursor]));
                        foreach ((array) Arr::get($page, 'messages', []) as $message) {
                            $ts = (string) Arr::get(is_array($message) ? $message : [], 'ts');
                            if (isset($wanted[$ts]) && Arr::get($message, 'user') === $slackPerson->slack_id && StoreSlackDirectMessage::make()->store($channel, $message)) {
                                unset($wanted[$ts]);
                                $totals['filled']++;
                            }
                        }
                        $cursor = Arr::get($page, 'response_metadata.next_cursor') ?: null;
                    } while ($cursor);
                }
            } catch (SlackWriteException $exception) {
                $totals['complete'] = $totals['complete'] && !$workspace->owns($channel);
                Log::warning('Slack DM gaps not filled', ['user_id' => $user->id, 'channel' => $channel->slack_id, 'error' => $exception->slackError]);
                if ($exception->slackError === 'ratelimited' || !SlackWriteClient::for($user, $workspace)) {
                    break;
                }
            } catch (Throwable $exception) {
                $totals['complete'] = $totals['complete'] && !$workspace->owns($channel);
                Log::warning('Slack DM gaps not filled', ['user_id' => $user->id, 'channel' => $channel->slack_id, 'error' => $exception::class]);
            }
        }

        return $totals;
    }

    /**
     * A Slack call that waits out Slack's rate limit a few times, as long as Slack asks, before giving up: the walk this runs in
     * is a background job, and giving up at the first limit left the same gaps unfilled on every run.
     *
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     */
    public static function patiently(SlackWriteClient $client, string $method, array $parameters): array
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return $client->call($method, $parameters);
            } catch (SlackWriteException $exception) {
                if ($exception->slackError !== 'ratelimited' || $attempt >= self::RATE_LIMIT_ATTEMPTS) {
                    throw $exception;
                }
                Sleep::for(min(self::LONGEST_WAIT_SECONDS, max(1, $exception->retryAfterSeconds ?: self::LONGEST_WAIT_SECONDS)))->seconds();
            }
        }
    }

    public function asJob(int $userId, ?string $teamId = null): void
    {
        $workspace = SlackWorkspace::forTeam($teamId);
        if ($workspace && $user = User::find($userId)) {
            $this->handle($user, $workspace);
        }
    }
}
