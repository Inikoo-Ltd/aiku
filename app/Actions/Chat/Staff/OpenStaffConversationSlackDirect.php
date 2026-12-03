<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 02 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff;

use App\Actions\Chat\Staff\Json\GetStaffConversationSlackMessages;
use App\Actions\Chat\Staff\Slack\Write\SlackWriteAccess;
use App\Models\Chat\StaffConversation;
use App\Models\SysAdmin\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Opens the Slack DM of a direct chat that has none yet, before its first message (INI-635). Only when that chat goes to
 * Slack; a refusal leaves the box closed with the reason and nothing is sent anywhere.
 */
class OpenStaffConversationSlackDirect
{
    use AsAction;

    public function authorize(ActionRequest $request): bool
    {
        return GetStaffConversationSlackMessages::mayRead($request->route('staffConversation'), $request->user());
    }

    public function asController(StaffConversation $staffConversation, ActionRequest $request): JsonResponse
    {
        $user        = $request->user();
        $slackDirect = GetStaffConversationSlackMessages::slackDirectOf($staffConversation, $user);
        abort_unless(GetStaffDirectRoute::run($staffConversation, $user, $slackDirect) === GetStaffDirectRoute::SLACK, 403);

        if (!$slackDirect) {
            $otherId = $staffConversation->activeParticipants()->where('users.id', '!=', $user->id)->value('users.id');
            if (!StoreStaffConversation::slackDirectInstead($user, ['user_ids' => [$otherId]])) {
                throw ValidationException::withMessages([
                    'slack' => SlackWriteAccess::directReasonUnavailable($user, GetStaffDirectRoute::workspaceFor($user, User::find($otherId))) ?? __('Slack could not open this conversation. Try again in a moment.'),
                ]);
            }
        }

        return response()
            ->json(GetStaffConversationSlackMessages::make()->handle($staffConversation, $user))
            ->header('Cache-Control', 'no-store, private');
    }
}
