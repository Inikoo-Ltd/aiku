<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 09 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff;

use App\Events\StaffMessageSent;
use App\Http\Resources\Chat\StaffMessageResource;
use App\Actions\Chat\Staff\Home\QuickEditStaffMessageStory;
use App\Models\Chat\StaffMessage;
use App\Models\Chat\StaffMessageStory;
use App\Models\SysAdmin\User;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * HELP-5179: the author corrects their own message. Messages are work records (INI-427), so the earlier text is kept
 * on the row in previous_bodies, read only through the access route like the rest of it.
 */
class EditStaffMessage
{
    use AsAction;

    public function handle(StaffMessage $message, User $user, string $body): StaffMessage
    {
        $body = trim($body);
        if (!self::isEditableBy($message, $user)) {
            throw ValidationException::withMessages(['body' => __('This message cannot be edited')]);
        }
        if ($body === '') {
            throw ValidationException::withMessages(['body' => __('Write something before saving')]);
        }
        $written = \App\Actions\Chat\Staff\Text\WriteVerbaText::fromTyped($message->conversation, $body);
        if ($written['body'] === $message->body) {
            return $message;
        }

        $message->update([
            'previous_bodies' => [...($message->previous_bodies ?? []), ['body' => $message->body, 'until' => now()->toIso8601String()]],
            'body'            => $written['body'],
            'format'          => \App\Actions\Chat\Staff\Text\WriteVerbaText::FORMAT,
            'mentions'        => $written['mentions'],
            'edited_at'       => now(),
        ]);
        $message->translations()->delete();
        StaffMessageStory::where('staff_message_id', $message->id)->delete();

        StaffMessageSent::dispatch($message->refresh(), 'staff-message-updated');
        TranslateStaffMessage::dispatch($message->id);
        if (QuickEditStaffMessageStory::isCandidate($message)) {
            QuickEditStaffMessageStory::dispatch($message);
        }

        return $message;
    }

    /**
     * A forwarded message is someone else's words, so it can be deleted but not rewritten.
     */
    public static function isEditableBy(StaffMessage $message, User $user): bool
    {
        return !$message->is_forwarded && $message->isChangeableBy($user);
    }

    public function authorize(ActionRequest $request): bool
    {
        return self::isEditableBy($request->route('staffMessage'), $request->user());
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return ['body' => ['required', 'string', 'max:5000']];
    }

    public function asController(StaffMessage $staffMessage, ActionRequest $request): StaffMessageResource
    {
        $message = $this->handle($staffMessage, $request->user(), (string) $request->validated('body'));
        $message->load(StaffMessageResource::RELATIONS);

        return new StaffMessageResource($message);
    }
}
