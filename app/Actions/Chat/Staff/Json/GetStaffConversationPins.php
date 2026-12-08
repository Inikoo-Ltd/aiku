<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Json;

use App\Http\Resources\Chat\StaffMessageResource;
use App\Models\Chat\StaffConversation;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The pinned messages of a conversation, newest pin first, cut at the time someone left as every read path is.
 */
class GetStaffConversationPins
{
    use AsAction;

    public function authorize(ActionRequest $request): bool
    {
        return $request->route('staffConversation')->canBeAccessedBy($request->user());
    }

    public function asController(StaffConversation $staffConversation, ActionRequest $request): AnonymousResourceCollection
    {
        $leftAt = $staffConversation->leftAtFor($request->user());

        return StaffMessageResource::collection($staffConversation->messages()
            ->whereNotNull('pinned_at')
            ->when($leftAt, fn ($query) => $query->where('created_at', '<=', $leftAt))
            ->with(StaffMessageResource::RELATIONS)
            ->latest('pinned_at')
            ->limit(100)
            ->get());
    }
}
