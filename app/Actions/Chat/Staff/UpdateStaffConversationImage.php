<?php

/*
 * Author: Eka Yudianta <ekayudinatha@gmail.com>
 * Created: Fri, 18 Dec 2026 10:30:00 Central Indonesia Time, Bali, Indonesia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff;

use App\Actions\Helpers\Media\SaveModelImage;
use App\Events\StaffConversationMembersChanged;
use App\Http\Resources\Chat\StaffConversationResource;
use App\Models\Chat\StaffConversation;
use App\Models\Chat\StaffConversationEvent;
use App\Models\SysAdmin\User;
use Illuminate\Http\UploadedFile;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The photo of an aiku V·Desk (INI-761), shown beside its name in the chat list and at the top of the chat. Only its
 * creator sets it, by sending one, or removes it, by sending none.
 */
class UpdateStaffConversationImage
{
    use AsAction;

    public function handle(StaffConversation $conversation, User $creator, ?UploadedFile $image): StaffConversation
    {
        if ($image) {
            SaveModelImage::run($conversation, [
                'path'         => $image->getPathname(),
                'originalName' => $image->getClientOriginalName(),
                'extension'    => $image->getClientOriginalExtension(),
            ]);
        } elseif ($conversation->image_id !== null) {
            $conversation->update(['image_id' => null]);
        } else {
            return $conversation;
        }

        StaffConversationEvent::record($conversation, $image ? 'photo_changed' : 'photo_removed', $creator);
        StaffConversationMembersChanged::dispatch($conversation->refresh(), $creator);

        return $conversation;
    }

    public function authorize(ActionRequest $request): bool
    {
        return $request->route('staffConversation')->isManagedBy($request->user());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:2048']];
    }

    public function asController(StaffConversation $staffConversation, ActionRequest $request): StaffConversationResource
    {
        $conversation = $this->handle($staffConversation, $request->user(), $request->method() === 'DELETE' ? null : $request->file('image'));
        $conversation->load('participants');

        return new StaffConversationResource($conversation);
    }
}
