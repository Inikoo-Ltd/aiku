<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 21 Nov 2026 21:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Slack\Write;

use App\Actions\Chat\Staff\Slack\BringSlackDirectHistory;
use App\Actions\Chat\Staff\Slack\FillSlackDirectGaps;
use App\Actions\Chat\Staff\Slack\PurgeSlackDirectWords;
use App\Actions\Chat\Staff\Slack\SyncSlackPrivateChannels;
use App\Actions\Chat\Staff\Slack\SlackWorkspace;
use App\Models\Chat\SlackConnection;
use App\Models\Chat\SlackUser;
use App\Models\SysAdmin\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Http;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class StoreSlackConnection
{
    use AsAction;

    public function authorize(ActionRequest $request): bool
    {
        return SlackWriteAccess::allows($request->user());
    }

    public function asController(ActionRequest $request): RedirectResponse
    {
        $state = $request->session()->pull(StartSlackConnection::STATE_KEY);
        $error = $this->handle($request->user(), $state, $request->query('state'), $request->query('code'), $request->query('error'));
        if ($state['back_to_verba'] ?? false) {
            RecordVerbaJoinEvent::run($request->user()->id, $error ? ($request->query('error') ? 'slack_declined' : 'failed') : 'connected');
        }
        if ($error && !$request->query('error')) {
            $request->user()->update(['settings' => [...($request->user()->settings ?? []), 'slack_connect_failure' => ['at' => now()->toIso8601String(), 'reason' => $error]]]);
        }
        if (!$error) {
            if ($chatRoute = StartSlackConnection::chatRoute($request->user(), $state['chat'] ?? null)) {
                return redirect($chatRoute);
            }
            if ($state['back_to_verba'] ?? false) {
                return redirect()->route('grp.chat.staff.index');
            }
        }

        return StartSlackConnection::backToSettings(
            $error ? StartSlackConnection::ERROR_KEY : StartSlackConnection::NOTICE_KEY,
            $error ?? $state['notice'] ?? (isset($state['private']) ? __('Your private conversations will now come to Verba') : __('Your Slack account is connected'))
        );
    }

    /**
     * @param  array{value: string, user_id: int, expires_at: int, private?: array{consent_version: string, terms_version: string}|null, notice?: string|null}|null  $state
     */
    public function handle(User $user, ?array $state, mixed $returnedState, mixed $code, mixed $slackError): ?string
    {
        if (!is_array($state) || !is_string($returnedState) || !hash_equals((string) ($state['value'] ?? ''), $returnedState)
            || ($state['user_id'] ?? null) !== $user->id || ($state['expires_at'] ?? 0) < now()->timestamp) {
            return __('The connection request was not valid or had expired. Nothing was connected; please try again');
        }
        $private   = $state['private'] ?? null;
        $workspace = SlackWorkspace::forTeam($state['team_id'] ?? null);
        if (!$workspace) {
            return __('The connection request was not valid or had expired. Nothing was connected; please try again');
        }
        if ($slackError || !is_string($code) || $code === '') {
            return $private
                ? __('You did not give permission in Slack, so nothing changed: your private conversations stay where they are')
                : __('You did not give permission in Slack, so nothing was connected');
        }
        if ($private && (!SlackWriteAccess::privateOptInOpen() || $private['consent_version'] !== SlackWriteAccess::PRIVATE_CONSENT_VERSION || $private['terms_version'] !== SlackWriteAccess::PRIVATE_TERMS_VERSION)) {
            return __('The texts you agreed to have changed. Nothing changed; please read them again and try once more');
        }
        $required = $private ? [...SlackWriteAccess::USER_SCOPES, ...SlackWriteAccess::PRIVATE_SCOPES] : SlackWriteAccess::USER_SCOPES;
        $slackPerson = $workspace->personOf($user);
        if ($reason = StartSlackConnection::unavailableReason($user, $workspace)) {
            return $reason;
        }

        try {
            $answer = Http::asForm()->timeout(8)
                ->withBasicAuth((string) $workspace->clientId, (string) $workspace->clientSecret)
                ->post('https://slack.com/api/oauth.v2.access', ['code' => $code, 'redirect_uri' => StartSlackConnection::redirectUri()])
                ->json();
        } catch (ConnectionException) {
            $answer = null;
        }
        $token = data_get($answer, 'authed_user.access_token');
        if (!data_get($answer, 'ok') || !is_string($token) || $token === '' || data_get($answer, 'authed_user.token_type') !== 'user') {
            return __('Slack did not confirm the connection, so nothing was connected. Please try again');
        }

        $granted = array_map('trim', explode(',', (string) data_get($answer, 'authed_user.scope')));
        $refusal = match (true) {
            data_get($answer, 'team.id') !== $workspace->slackTeamId()                                               => __('That Slack account belongs to another workspace, so nothing was connected'),
            data_get($answer, 'authed_user.id') !== $slackPerson->slack_id                                          => $this->wrongPersonReason((string) data_get($answer, 'authed_user.id'), $slackPerson),
            data_get($answer, 'authed_user.refresh_token') !== null || data_get($answer, 'authed_user.expires_in') !== null => __('Slack returned a kind of permission aiku cannot keep, so nothing was connected'),
            array_diff($required, $granted) !== []                       => __('Slack did not give every permission aiku needs, so nothing was connected. Please try again and allow them all'),
            default                                                                                                 => null,
        };
        if ($refusal) {
            if (!SlackConnection::forWorkspace($workspace)->where('slack_user_id', data_get($answer, 'authed_user.id'))->live()->get()->contains(fn (SlackConnection $kept) => $kept->missingScopes() === [])) {
                DisconnectSlackAccount::make()->revokeAtSlack($token);
            }

            return $refusal;
        }

        $connection = SlackConnection::updateOrCreate(['user_id' => $user->id, 'team_id' => data_get($answer, 'team.id')], [
            'slack_user_id'   => $slackPerson->slack_id,
            'token'           => $token,
            'scopes'          => implode(',', $granted),
            'connected_at'    => now(),
            'revoked_at'      => null,
            'needs_reconnect' => false,
        ]);
        if ($private) {
            $connection->grantPrivateConsent($private['consent_version'], $private['terms_version']);
            SyncSlackPrivateChannels::dispatch($user->group, true, null, $user->id);
            BringSlackDirectHistory::dispatch($user->id, $workspace->teamId);
        } elseif (array_diff(SlackWriteAccess::PRIVATE_SCOPES, $granted) !== []) {
            if ($connection->private_consented_at !== null) {
                PurgeSlackDirectWords::run($connection->slack_user_id);
            }
            $connection->endPrivateConsent('lapsed');
        } elseif ($connection->hasPrivateConsent()) {
            FillSlackDirectGaps::dispatch($user->id, $workspace->teamId);
        }

        return null;
    }

    /**
     * Name the Slack account the browser signed in with (HELP-5222): it is usually a colleague's Slack session left in a shared
     * browser, and without the name the person cannot see why their own account was refused.
     */
    private function wrongPersonReason(string $signedInSlackId, SlackUser $slackPerson): string
    {
        $signedIn = SlackUser::where('slack_id', $signedInSlackId)->first();
        $name     = fn (?SlackUser $person) => $person ? (trim(($person->real_name ?: $person->name).($person->email ? ' ('.$person->email.')' : '')) ?: null) : null;

        return __('Slack signed you in as :signed_in, but your aiku user is linked to :linked, so nothing was connected. Sign out of Slack in this browser, sign in as :linked and try again', [
            'signed_in' => $name($signedIn) ?? __('another Slack account'),
            'linked'    => $name($slackPerson) ?? $slackPerson->slack_id,
        ]);
    }
}
