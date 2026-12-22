<?php

/*
 * Author Louis Perez
 * Created on 03-12-2026-22h-10m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

namespace App\Actions\Chat\Staff;

use App\Actions\Chat\Staff\Slack\Write\SendSlackFiles;
use App\Actions\Chat\Staff\Slack\Write\SendSlackMessage;
use App\Actions\Chat\Staff\Slack\Write\UploadSlackFile;
use App\Actions\Chat\Staff\Text\StaffMessageText;
use App\Http\Resources\Chat\StaffMessageResource;
use App\Models\Chat\SlackChannel;
use App\Models\Chat\StaffConversation;
use App\Models\Chat\StaffMessage;
use App\Models\Helpers\Media;
use App\Models\SysAdmin\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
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

    /**
     * The same copy into Slack, when that is where a new message of the target chat goes. Slack has no Forwarded mark, so
     * the first line says it; people named in it are not told, as in aiku.
     */
    public function toSlack(StaffMessage $source, SlackChannel $channel, User $sender, ?string $idempotencyKey = null): void
    {
        $words = preg_replace('/\[([^[\]\n]+)\]\((https?:\/\/[^\s()<>"]+)\)/u', '$1 ($2)', trim(StaffMessageText::forOldApps($source))) ?? '';
        $text  = trim('_'.__('Forwarded')."_\n".$words);
        $media = $this->filesOf($source);

        if ($media === []) {
            SendSlackMessage::make()->handle($sender, $channel, $text, null, $idempotencyKey ?? (string) Str::uuid());

            return;
        }

        $fileIds = [];
        foreach ($media as [$file, $name, $mime]) {
            $path = tempnam(sys_get_temp_dir(), 'verba-forward-');
            try {
                $stream = Storage::disk($file->disk)->readStream($file->getPathRelativeToRoot());
                if (!$stream) {
                    throw ValidationException::withMessages(['slack' => __('Could not forward the message. Try again.')]);
                }
                file_put_contents($path, $stream);
                $fileIds[] = UploadSlackFile::make()->handle($sender, $channel, new UploadedFile($path, $name, $mime, null, true))['file_id'];
            } finally {
                @unlink($path);
            }
        }
        SendSlackFiles::make()->handle($sender, $channel, $fileIds, $text, null, $idempotencyKey ?? (string) Str::uuid());
    }

    /**
     * @return list<array{0: Media, 1: string, 2: string}>
     */
    private function filesOf(StaffMessage $source): array
    {
        $files = [];
        if (($source->hasImage() || $source->isFile()) && $media = Media::find($source->media_id)) {
            $files[] = [$media, $source->file['name'] ?? $media->file_name, (string) $media->mime_type];
        }
        foreach ($source->attachments ?? [] as $attachment) {
            $media = Media::find($attachment['media_id'] ?? null);
            if ($media && $media->model_type === $source->getMorphClass() && (int) $media->model_id === $source->id) {
                $files[] = [$media, $attachment['name'] ?? $media->file_name, (string) $media->mime_type];
            }
        }

        return $files;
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
            'conversation'    => ['required', 'string', 'max:32'],
            'idempotency_key' => StaffWriteOnce::RULES,
        ];
    }

    /**
     * A copy that went to Slack has no aiku message to answer with, so the answer is the forwarded message itself, which an
     * app installed before this reads without harm, and sends_to says where the copy is.
     */
    public function asController(StaffMessage $staffMessage, ActionRequest $request): StaffMessageResource
    {
        $target  = $this->target($request);
        $channel = OpenStaffConversationSlackDirect::channelForSending($target, $request->user());
        $key     = $request->validated('idempotency_key');
        if ($channel) {
            $this->toSlack($staffMessage, $channel, $request->user(), $key);
        }
        $message = $channel ? $staffMessage : StaffWriteOnce::run($request->user(), $target, 'forward-'.$staffMessage->id, $key, fn () => $this->handle($staffMessage, $target, $request->user()), fn (int $id) => StaffMessage::find($id));
        $message->load(StaffMessageResource::RELATIONS);

        return (new StaffMessageResource($message))->additional(['sends_to' => $channel ? GetStaffDirectRoute::SLACK : GetStaffDirectRoute::AIKU]);
    }

    private function target(ActionRequest $request): ?StaffConversation
    {
        $ulid = $request->input('conversation');

        return is_string($ulid) ? StaffConversation::where('ulid', $ulid)->where('group_id', $request->user()->group_id)->first() : null;
    }
}
