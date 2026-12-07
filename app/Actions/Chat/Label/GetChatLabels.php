<?php

/*
 * Author: Yudhistira <artha@aw-advantage.com>
 * Copyright (c) 2026, Inikoo Ltd
 */

namespace App\Actions\Chat\Label;

use App\Actions\Chat\WithChatAgentAuthorisation;
use App\Models\Chat\ChatLabel;
use App\Models\SysAdmin\Organisation;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class GetChatLabels
{
    use AsAction;
    use WithChatAgentAuthorisation;

    public function authorize(ActionRequest $request): bool
    {
        return $this->userCanViewChatOnOrganisation($request->user(), $request->route('organisation'));
    }

    /**
     * shop_ids are the shops the label has been used on: the inbox menu lists a label only where
     * it is used, so a fulfilment team does not scroll past the wholesale team's labels.
     *
     * @return Collection<int, ChatLabel>
     */
    public function handle(Organisation $organisation): Collection
    {
        $labels = ChatLabel::where('organisation_id', $organisation->id)->orderBy('name')->get(['id', 'name', 'colour']);

        $shopIdsByLabel = DB::table('chat_label_chat_session')
            ->join('chat_sessions', 'chat_sessions.id', '=', 'chat_label_chat_session.chat_session_id')
            ->whereIn('chat_label_chat_session.chat_label_id', $labels->pluck('id'))
            ->whereNull('chat_sessions.deleted_at')
            ->distinct()
            ->get(['chat_label_chat_session.chat_label_id', 'chat_sessions.shop_id'])
            ->groupBy('chat_label_id');

        return $labels->each(fn (ChatLabel $label) => $label->setAttribute(
            'shop_ids',
            ($shopIdsByLabel[$label->id] ?? collect())->pluck('shop_id')->map(fn ($id) => (int) $id)->values()->all()
        ));
    }

    public function asController(Organisation $organisation): Collection
    {
        return $this->handle($organisation);
    }

    /**
     * can_manage says whether this person may rename, recolour or remove labels, which
     * UpdateChatLabel and DeleteChatLabel allow to chat supervisors only.
     */
    public function jsonResponse(Collection $labels, ActionRequest $request): JsonResponse
    {
        return response()->json([
            'data'       => $labels,
            'can_manage' => $this->userSupervisesChatOnOrganisation($request->user(), $request->route('organisation')),
        ]);
    }
}
