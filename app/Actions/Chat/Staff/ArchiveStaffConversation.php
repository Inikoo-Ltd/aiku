<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 22 Aug 2026 20:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff;

use App\Actions\Chat\Staff\Slack\ArchiveSlackDirect;
use App\Events\StaffConversationArchived;
use App\Http\Resources\Chat\StaffConversationResource;
use App\Models\Chat\SlackChannel;
use App\Models\Chat\StaffConversation;
use App\Models\SysAdmin\User;
use App\Models\Tasks\StaffTask;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class ArchiveStaffConversation
{
    use AsAction;

    public function handle(StaffConversation $conversation, User $user): void
    {
        $conversation->participants()->updateExistingPivot($user->id, ['archived_at' => now(), 'last_read_at' => now()->format(StaffConversation::PRECISE_DATE_FORMAT)]);
        StaffConversationArchived::dispatch($conversation, $user);
        $this->archiveSlackHalf($conversation, $user);
    }

    /**
     * The Verba chat and the Slack direct chat with one person are one row, so both leave the list together.
     */
    private function archiveSlackHalf(StaffConversation $conversation, User $user): void
    {
        $otherId   = $conversation->type === 'dm' ? $conversation->participants()->where('users.id', '<>', $user->id)->value('users.id') : null;
        $channelId = $otherId ? StaffConversationResource::slackDirectMap($user)[$otherId] ?? null : null;
        if ($channelId && $slackChannel = SlackChannel::find($channelId)) {
            ArchiveSlackDirect::run($user, $slackChannel);
        }
    }

    public function authorize(ActionRequest $request): bool
    {
        return $request->route('staffConversation')->hasParticipant($request->user());
    }

    public function asController(StaffConversation $staffConversation, ActionRequest $request): array
    {
        if ($staffConversation->context instanceof StaffTask && $staffConversation->context->isOpen()) {
            throw ValidationException::withMessages(['conversation' => __('Finish or close :reference before archiving its chat', ['reference' => $staffConversation->context->reference])]);
        }

        if ($staffConversation->isTeam() || $staffConversation->isAlertsFeed()) {
            throw ValidationException::withMessages(['conversation' => __('This chat stays in your list. Mute it instead.')]);
        }

        $this->handle($staffConversation, $request->user());

        return ['ok' => true];
    }
}
