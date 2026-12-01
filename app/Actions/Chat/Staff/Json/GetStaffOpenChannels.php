<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Dec 2026 17:10:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Json;

use App\Models\Chat\StaffConversation;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class GetStaffOpenChannels
{
    use AsAction;

    /**
     * Name, purpose and member count only: the messages stay members-only until the person joins.
     *
     * @return array{data: list<array{ulid: string, name: string, purpose: ?string, member_count: int}>}
     */
    public function asController(ActionRequest $request): array
    {
        $user = $request->user();
        if (!StaffConversation::mayJoinOpenChannels($user)) {
            return ['data' => []];
        }

        return ['data' => StaffConversation::openChannelsJoinableBy($user)
            ->withCount('activeParticipants')
            ->orderBy('name')
            ->limit(200)
            ->get()
            ->map(fn (StaffConversation $channel) => [
                'ulid'         => $channel->ulid,
                'name'         => $channel->name,
                'purpose'      => $channel->purpose,
                'member_count' => $channel->active_participants_count,
            ])
            ->all()];
    }
}
