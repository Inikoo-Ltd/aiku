<?php

/*
 * Author Louis Perez
 * Created on 10-12-2026-16h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

namespace App\Actions\Chat\Staff\Slack\Write;

use App\Actions\Chat\Staff\Slack\BringSlackDirectHistory;
use App\Actions\Chat\Staff\Slack\SlackWorkspace;
use App\Models\Chat\SlackConnection;
use App\Models\SysAdmin\User;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use Symfony\Component\HttpFoundation\Response;

/**
 * Try again now, from the person's settings: queues their walk over their earlier Slack DMs at once instead of waiting for the
 * daily run. Only while the walk has not finished, private conversations are on and the token works; one waiting walk per person.
 */
class RetrySlackDirectHistory
{
    use AsAction;

    public function handle(User $user, SlackWorkspace $workspace): bool
    {
        $connection = SlackConnection::forWorkspace($workspace)->where('user_id', $user->id)->first();
        if (!$connection?->hasPrivateConsent() || $connection->needs_reconnect || $connection->direct_history_finished_at !== null) {
            return false;
        }
        BringSlackDirectHistory::queueFor($user->id, $workspace->teamId);

        return true;
    }

    public function authorize(ActionRequest $request): bool
    {
        return SlackWriteAccess::allows($request->user());
    }

    public function asController(ActionRequest $request): Response
    {
        $teamId    = $request->input('team_id');
        $workspace = $teamId === null || is_string($teamId) ? SlackWorkspace::forTeam($teamId) : null;
        if (!$workspace || !$this->handle($request->user(), $workspace)) {
            return StartSlackConnection::backToSettings(StartSlackConnection::NOTICE_KEY, __('There is nothing to bring again right now'));
        }

        return StartSlackConnection::backToSettings(StartSlackConnection::NOTICE_KEY, __('Trying again now. The count goes up as your conversations come in'));
    }
}
