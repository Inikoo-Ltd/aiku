<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Json;

use App\Models\Chat\StaffConversation;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The panel beside a private V·Desk: what happened there this week. Loaded only when a member opens it, so the
 * conversation list stays light.
 */
class GetStaffDeskRoom
{
    use AsAction;

    /**
     * @return array{week: array{messages: int, people: int}, creator_id: int|null}
     */
    public function handle(StaffConversation $desk): array
    {
        $week = DB::table('staff_messages')->where('staff_conversation_id', $desk->id)->whereNull('deleted_at')->where('created_at', '>=', now()->subWeek())
            ->selectRaw('count(*)::int as messages, count(distinct user_id)::int as people')->first();

        return [
            'week'       => ['messages' => (int) $week->messages, 'people' => (int) $week->people],
            'creator_id' => $desk->created_by_user_id,
        ];
    }

    public function authorize(ActionRequest $request): bool
    {
        $desk = $request->route('staffConversation');

        return $desk->isVerbration() && !$desk->isTeam() && $desk->isActiveParticipant($request->user());
    }

    /**
     * @return array{week: array{messages: int, people: int}, creator_id: int|null}
     */
    public function asController(StaffConversation $staffConversation): array
    {
        return $this->handle($staffConversation);
    }
}
