<?php

/*
 * Author: YudhistiraA <dev@aw-advantage.com>
 * Created: Wed, 02 Dec 2026 Central Indonesia Time, Bali, Indonesia
 * Copyright (c) 2026, Inikoo Ltd
 */

namespace App\Actions\Chat\Staff\UI;

use App\Models\Chat\StaffCall;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * A browser tab holding only the call, opened from the full screen button of the call window: it joins the same call,
 * which takes it over from the tab it came from.
 */
class ShowStaffCallWindow
{
    use AsAction;

    public function authorize(ActionRequest $request): bool
    {
        abort_unless(StaffCall::isEnabled(), 404);

        $call = $request->route('staffCall');

        return $call->ended_at !== null || $call->mayBeJoinedBy($request->user());
    }

    private function title(StaffCall $call, ActionRequest $request): string
    {
        $conversation = $call->conversation;
        if ($conversation?->name) {
            return $conversation->name;
        }

        $others = $conversation?->participants->where('id', '!=', $request->user()->id);

        return $others && $others->isNotEmpty() ? $others->map->chatName()->join(', ') : ($call->meeting?->title ?? __('Call'));
    }

    public function asController(StaffCall $staffCall, ActionRequest $request): Response
    {
        return Inertia::render('Chat/StaffCallWindow', [
            'title'      => $this->title($staffCall, $request),
            'call_ulid'  => $staffCall->ulid,
            'is_live'    => $staffCall->ended_at === null,
            'camera'     => $request->boolean('camera'),
            'join_route' => route('grp.chat.staff.calls.join', $staffCall->ulid),
        ]);
    }
}
