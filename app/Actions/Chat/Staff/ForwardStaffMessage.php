<?php

/*
 * Author Louis Perez
 * Created on 03-12-2026-22h-10m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

namespace App\Actions\Chat\Staff;

use App\Http\Resources\Chat\StaffMessageResource;
use App\Models\Chat\StaffConversation;
use App\Models\Chat\StaffMessage;
use App\Models\SysAdmin\User;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class ForwardStaffMessage
{
    use AsAction;

    /**
     * A copy of the words and files, marked Forwarded; who wrote it and where it was are never carried over.
     */
    public function handle(StaffMessage $source, StaffConversation $target, User $sender): StaffMessage
    {
        return SendStaffMessage::make()->handle($target, $sender, [
            'body'        => (string) $source->body,
            'language_id' => $source->language_id,
            'forward_of'  => $source,
        ]);
    }

    public static function canBeForwarded(StaffMessage $message): bool
    {
        return !$message->trashed()
            && !$message->isVoice()
            && $message->staff_call_id === null
            && $message->verba_question_id === null
            && (trim((string) $message->body) !== '' || $message->hasImage() || $message->isFile() || !empty($message->attachments));
    }

    public function authorize(ActionRequest $request): bool
    {
        $source = $request->route('staffMessage');
        $target = $this->target($request);

        return $source->isReadableBy($request->user())
            && self::canBeForwarded($source)
            && $target !== null
            && !$target->isWriteClosedTo($request->user())
            && $target->canBeWrittenToBy($request->user());
    }

    public function rules(): array
    {
        return [
            'conversation' => ['required', 'string', 'max:32'],
        ];
    }

    public function asController(StaffMessage $staffMessage, ActionRequest $request): StaffMessageResource
    {
        $message = $this->handle($staffMessage, $this->target($request), $request->user());
        $message->load(StaffMessageResource::RELATIONS);

        return new StaffMessageResource($message);
    }

    private function target(ActionRequest $request): ?StaffConversation
    {
        $ulid = $request->input('conversation');

        return is_string($ulid) ? StaffConversation::where('ulid', $ulid)->where('group_id', $request->user()->group_id)->first() : null;
    }
}
