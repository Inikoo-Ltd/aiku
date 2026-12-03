<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 26 Nov 2026 21:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Slack\Write;

use App\Actions\Chat\Staff\Slack\SlackWorkspace;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use Symfony\Component\HttpFoundation\Response;

/**
 * The second, separate yes (INI-429): asks Slack for the private scopes on top of the public ones, never inside the public connection.
 */
class StartSlackPrivateConnection
{
    use AsAction;

    public function authorize(ActionRequest $request): bool
    {
        return SlackWriteAccess::allows($request->user()) && SlackWriteAccess::privateOptInOpen();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'understood'      => ['required', 'accepted'],
            'consent_version' => ['required', 'string', Rule::in([SlackWriteAccess::PRIVATE_CONSENT_VERSION])],
            'terms_version'   => ['required', 'string', Rule::in([SlackWriteAccess::PRIVATE_TERMS_VERSION])],
            'back_to_verba'   => ['sometimes', 'boolean'],
            'team_id'         => ['sometimes', 'string'],
            'chat'            => ['sometimes', 'nullable', 'string', 'max:40'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function getValidationMessages(): array
    {
        return [
            'understood.accepted' => __('Tick "I understand" first'),
            'consent_version.in'  => __('The texts have changed since you opened them. Reload the page and read them again'),
            'terms_version.in'    => __('The texts have changed since you opened them. Reload the page and read them again'),
        ];
    }

    public function asController(ActionRequest $request): Response
    {
        $workspace = SlackWorkspace::forTeam($request->validated('team_id'));
        if (!$workspace) {
            return StartSlackConnection::backToSettings(StartSlackConnection::ERROR_KEY, __('Connecting a Slack account is not set up on this server'));
        }
        if ($reason = StartSlackConnection::unavailableReason($request->user(), $workspace)) {
            return StartSlackConnection::backToSettings(StartSlackConnection::ERROR_KEY, $reason);
        }

        if ($request->boolean('back_to_verba')) {
            RecordVerbaJoinEvent::run($request->user()->id, 'agreed');
        }

        return Inertia::location(StartSlackConnection::authorizeUrl(
            $request->user(),
            [...SlackWriteAccess::USER_SCOPES, ...SlackWriteAccess::PRIVATE_SCOPES],
            ['consent_version' => SlackWriteAccess::PRIVATE_CONSENT_VERSION, 'terms_version' => SlackWriteAccess::PRIVATE_TERMS_VERSION],
            workspace: $workspace,
            backToVerba: $request->boolean('back_to_verba'),
            chat: StartSlackConnection::readableChatUlid($request->user(), $request->input('chat'))
        ));
    }
}
