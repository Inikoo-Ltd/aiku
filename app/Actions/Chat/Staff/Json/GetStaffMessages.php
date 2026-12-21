<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 22 Aug 2026 14:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Json;

use App\Actions\Chat\Staff\MarkStaffConversationRead;
use App\Http\Resources\Chat\StaffMessageResource;
use App\Models\Chat\StaffConversation;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class GetStaffMessages
{
    use AsAction;

    /**
     * How many newer messages one catch-up returns. An app that gets this many asks again from the last one, or
     * reloads the newest page when it was away too long.
     */
    public const int AFTER_LIMIT = 100;

    public function authorize(ActionRequest $request): bool
    {
        $conversation = $request->route('staffConversation');

        return $conversation->canBeAccessedBy($request->user()) && !$conversation->isOpsClosedTo($request->user());
    }

    public function rules(): array
    {
        return [
            'before_id' => ['sometimes', 'integer'],
            'after_id'  => ['sometimes', 'integer', 'min:0'],
            'mark_read' => ['sometimes', 'boolean'],
        ];
    }

    public function asController(StaffConversation $staffConversation, ActionRequest $request): AnonymousResourceCollection
    {
        $leftAt = $staffConversation->leftAtFor($request->user());

        if ($request->has('after_id')) {
            return StaffMessageResource::collection($staffConversation->messages()
                ->with(StaffMessageResource::RELATIONS)
                ->when($leftAt, fn ($query) => $query->where('created_at', '<=', $leftAt))
                ->where('id', '>', (int) $request->validated('after_id'))
                ->orderBy('id')
                ->limit(self::AFTER_LIMIT)
                ->get());
        }

        $messages = $staffConversation->messages()
            ->with(StaffMessageResource::RELATIONS)
            ->when($leftAt, fn ($query) => $query->where('created_at', '<=', $leftAt))
            ->when($request->validated('before_id'), fn ($query, $beforeId) => $query->where('id', '<', $beforeId))
            ->latest('id')
            ->limit(50)
            ->get()
            ->reverse()
            ->values();

        if ($request->boolean('mark_read', true)) {
            MarkStaffConversationRead::run($staffConversation, $request->user());
        }

        return StaffMessageResource::collection($messages);
    }
}
