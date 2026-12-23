<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 22 Aug 2026 14:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff;

use App\Actions\Chat\Staff\Assistant\StoreVerbaQuestion;
use App\Actions\Chat\Staff\Home\QuickEditStaffMessageStory;
use App\Actions\Chat\Staff\Voice\TranscribeStaffVoiceMessage;
use App\Actions\Helpers\Media\StoreMediaFromFile;
use App\Actions\Tasks\GetAikuAssistant;
use App\Events\StaffMessageSent;
use App\Http\Resources\Chat\StaffMessageResource;
use App\Models\Chat\StaffConversation;
use App\Models\Chat\StaffMessage;
use App\Models\Helpers\Media;
use App\Models\SysAdmin\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use App\Actions\Chat\Staff\Json\GetStaffConversationSlackMessages;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class SendStaffMessage
{
    use AsAction;

    /**
     * @param array{body?: string, forwarded_text?: string, parent_id?: int, image?: UploadedFile, file?: UploadedFile, attachments?: array<int, UploadedFile>, voice?: UploadedFile, voice_duration?: float, verba_question_id?: int, language_id?: int|null, forward_of?: StaffMessage} $modelData
     */
    public function handle(StaffConversation $conversation, User $sender, array $modelData): StaffMessage
    {
        self::ensureMayStart($conversation, $sender, $modelData['parent_id'] ?? null);

        $forwardOf     = ($modelData['forward_of'] ?? null) instanceof StaffMessage ? $modelData['forward_of'] : null;
        $forwardedText = isset($modelData['forwarded_text']) ? (string) $modelData['forwarded_text'] : null;
        $written       = match (true) {
            $forwardOf !== null     => ['body' => (string) $forwardOf->body, 'mentions' => [], 'format' => $forwardOf->format],
            $forwardedText !== null => ['body' => $forwardedText, 'mentions' => [], 'format' => \App\Actions\Chat\Staff\Text\WriteVerbaText::FORMAT],
            default                 => [...\App\Actions\Chat\Staff\Text\WriteVerbaText::fromTyped($conversation, trim((string) ($modelData['body'] ?? ''))), 'format' => \App\Actions\Chat\Staff\Text\WriteVerbaText::FORMAT],
        };

        $message = $conversation->messages()->create([
            'user_id'     => $sender->id,
            'parent_id'   => $modelData['parent_id'] ?? null,
            'body'        => $written['body'],
            'format'      => $written['format'],
            'language_id' => $modelData['language_id'] ?? $sender->language_id,
            'mentions'    => isset($modelData['verba_question_id']) || $forwardOf || $forwardedText !== null || ($conversation->isAlertsFeed() && $sender->username === GetAikuAssistant::USERNAME) ? [] : $written['mentions'],
            'verba_question_id' => $modelData['verba_question_id'] ?? null,
            'is_important'      => (bool) ($modelData['is_important'] ?? false),
            'is_forwarded'      => $forwardOf !== null || $forwardedText !== null,
        ]);

        if ($forwardOf) {
            $this->copyFilesOf($forwardOf, $message);
        }

        if (($modelData['image'] ?? null) instanceof UploadedFile) {
            $media = StoreMediaFromFile::run($message, [
                'path'         => $modelData['image']->getPathName(),
                'originalName' => $modelData['image']->getClientOriginalName(),
                'extension'    => $modelData['image']->getClientOriginalExtension(),
                'checksum'     => md5_file($modelData['image']->getPathName()),
            ], 'staff_chat_images');
            $message->updateQuietly(['media_id' => $media->id]);
        }

        $file = ($modelData['file'] ?? null) instanceof UploadedFile ? $modelData['file'] : null;
        if ($file) {
            $media = $this->allowingVideoSize(fn () => StoreMediaFromFile::run($message, [
                'path'         => $file->getPathName(),
                'originalName' => $file->getClientOriginalName(),
                'extension'    => strtolower($file->getClientOriginalExtension()),
                'checksum'     => md5_file($file->getPathName()),
            ], StaffMessage::FILE_COLLECTION, 'file'));
            $message->updateQuietly([
                'media_id' => $media->id,
                'file'     => ['name' => Str::limit($file->getClientOriginalName(), 200, ''), 'size' => (int) $file->getSize(), 'mime' => (string) $media->mime_type],
            ]);
        }

        $uploads = array_values(array_filter($modelData['attachments'] ?? [], fn ($upload) => $upload instanceof UploadedFile));
        if ($uploads) {
            $attachments = [];
            foreach (array_slice($uploads, 0, StaffMessage::MAX_ATTACHMENTS) as $upload) {
                $extension = strtolower($upload->getClientOriginalExtension());
                $isImage   = in_array($extension, StaffMessage::IMAGE_EXTENSIONS, true) && str_starts_with((string) $upload->getMimeType(), 'image/');
                $media     = $this->allowingVideoSize(fn () => StoreMediaFromFile::run($message, [
                    'path'         => $upload->getPathName(),
                    'originalName' => $upload->getClientOriginalName(),
                    'extension'    => $extension,
                    'checksum'     => md5_file($upload->getPathName()),
                ], StaffMessage::ATTACHMENTS_COLLECTION, $isImage ? 'image' : 'file'));
                $attachments[] = ['media_id' => $media->id, 'name' => Str::limit($upload->getClientOriginalName(), 200, ''), 'size' => (int) $upload->getSize(), 'mime' => (string) $media->mime_type, 'is_image' => $isImage, 'is_video' => StaffMessage::isVideo($extension, $upload->getMimeType())];
            }
            $message->updateQuietly(['attachments' => $attachments]);
        }

        $voice = ($modelData['voice'] ?? null) instanceof UploadedFile ? $modelData['voice'] : null;
        if ($voice) {
            $media = StoreMediaFromFile::run($message, [
                'path'         => $voice->getPathName(),
                'originalName' => $voice->getClientOriginalName(),
                'extension'    => $voice->getClientOriginalExtension() ?: 'webm',
                'checksum'     => md5_file($voice->getPathName()),
            ], StaffMessage::VOICE_COLLECTION, 'voice');
            $message->updateQuietly([
                'media_id' => $media->id,
                'voice'    => ['duration' => round((float) ($modelData['voice_duration'] ?? 0), 1), 'status' => StaffMessage::VOICE_TRANSCRIBING],
            ]);
        }

        $conversation->update(['last_message_at' => $message->created_at]);
        $conversation->participants()->newPivotStatement()->where('staff_conversation_id', $conversation->id)->whereNull('left_at')->update(['archived_at' => null]);
        $conversation->participants()->updateExistingPivot($sender->id, ['last_read_at' => $message->created_at->format(StaffConversation::PRECISE_DATE_FORMAT)]);

        StaffMessageSent::dispatch($message);
        PushStaffMessage::dispatch($message->id)->afterCommit()->delay(PushStaffMessage::WAIT_SECONDS);
        if (QuickEditStaffMessageStory::isCandidate($message)) {
            QuickEditStaffMessageStory::dispatch($message);
        }
        if ($voice) {
            TranscribeStaffVoiceMessage::dispatch($message->id);
        } else {
            TranslateStaffMessage::dispatch($message->id);
        }

        return $message;
    }

    private function copyFilesOf(StaffMessage $source, StaffMessage $message): void
    {
        if (($source->hasImage() || $source->isFile()) && $media = Media::find($source->media_id)) {
            $copy = $this->copyMedia($media, $message);
            $message->updateQuietly(['media_id' => $copy->id, 'file' => $source->file]);
        }

        $attachments = [];
        foreach ($source->attachments ?? [] as $attachment) {
            $media = Media::find($attachment['media_id'] ?? null);
            if ($media && $media->model_type === $source->getMorphClass() && (int) $media->model_id === $source->id) {
                $attachments[] = ['media_id' => $this->copyMedia($media, $message)->id] + $attachment;
            }
        }
        if ($attachments) {
            $message->updateQuietly(['attachments' => $attachments]);
        }
    }

    private function copyMedia(Media $media, StaffMessage $message): Media
    {
        $properties = array_filter(Arr::only($media->getAttributes(), ['checksum', 'type', 'media_scope', 'is_animated', 'width', 'height']), fn ($value) => $value !== null);

        return $this->allowingVideoSize(fn () => $media->copy($message, $media->collection_name, $media->disk, $media->file_name, fn ($adder) => $adder->withProperties($properties + ['group_id' => $message->conversation->group_id, 'ulid' => (string) Str::ulid()])));
    }

    /**
     * @param  \Closure(): Media  $store
     */
    private function allowingVideoSize(\Closure $store): Media
    {
        $mediaLimit = config('media-library.max_file_size');
        config(['media-library.max_file_size' => max((int) $mediaLimit, UploadStaffVideoChunk::MAX_KILOBYTES * 1024)]);

        try {
            return $store();
        } finally {
            config(['media-library.max_file_size' => $mediaLimit]);
        }
    }

    /**
     * In the Alerts feed only Aiku starts a message; people talk about an alert by replying to it (INI-665).
     */
    public static function ensureMayStart(StaffConversation $conversation, User $sender, ?int $parentId): void
    {
        if ($conversation->isAlertsFeed() && $sender->username !== GetAikuAssistant::USERNAME && (!$parentId || !$conversation->messages()->whereKey($parentId)->exists())) {
            throw ValidationException::withMessages(['body' => __('Only Aiku starts a message in Alerts. Reply to an alert to talk about it.')]);
        }
    }

    public function authorize(ActionRequest $request): bool
    {
        $conversation = $request->route('staffConversation');
        if ($conversation->isWriteClosedTo($request->user())) {
            return false;
        }

        return $conversation->canBeWrittenToBy($request->user());
    }

    /**
     * A video may be any video type up to VIDEO_MAX_KILOBYTES; every other file must really be one of $extensions and stay
     * under FILE_MAX_KILOBYTES.
     *
     * @param list<string> $extensions
     */
    private function fileKindRule(array $extensions): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($extensions): void {
            if (!$value instanceof UploadedFile) {
                return;
            }
            if (in_array(strtolower($value->getClientOriginalExtension()), StaffMessage::VIDEO_EXTENSIONS, true)) {
                if (!StaffMessage::isVideo($value->getClientOriginalExtension(), $value->getMimeType())) {
                    $fail(__('The :attribute is named like a video but is not one.', ['attribute' => $attribute]));
                }

                return;
            }
            $check = Validator::make(['file' => $value], ['file' => ['mimes:'.implode(',', $extensions), 'max:'.StaffMessage::FILE_MAX_KILOBYTES]]);
            if ($check->fails()) {
                $fail($check->errors()->first('file'));
            }
        };
    }

    public function rules(ActionRequest $request): array
    {
        return [
            'idempotency_key' => StaffWriteOnce::RULES,
            'body'           => ['required_without_all:image,voice,file,attachments,uploaded_videos', 'nullable', 'string', 'max:5000'],
            'image'          => ['required_without_all:body,voice,file,attachments,uploaded_videos', 'nullable', 'prohibits:file,attachments,uploaded_videos', 'image', 'max:10240'],
            'attachments'    => ['required_without_all:body,voice,image,file,uploaded_videos', 'nullable', 'array', 'max:'.StaffMessage::MAX_ATTACHMENTS, 'prohibits:file'],
            'attachments.*'  => ['file', 'extensions:'.implode(',', [...StaffMessage::IMAGE_EXTENSIONS, ...StaffMessage::FILE_EXTENSIONS, ...StaffMessage::VIDEO_EXTENSIONS]), 'max:'.StaffMessage::VIDEO_MAX_KILOBYTES, $this->fileKindRule([...StaffMessage::IMAGE_EXTENSIONS, ...StaffMessage::FILE_EXTENSIONS])],
            'file'           => ['required_without_all:body,voice,image,attachments,uploaded_videos', 'nullable', 'file', 'extensions:'.implode(',', [...StaffMessage::FILE_EXTENSIONS, ...StaffMessage::VIDEO_EXTENSIONS]), 'max:'.StaffMessage::VIDEO_MAX_KILOBYTES, $this->fileKindRule(StaffMessage::FILE_EXTENSIONS)],
            'voice'          => ['nullable', 'prohibits:image,body,file,attachments,uploaded_videos', 'file', 'mimetypes:'.implode(',', TranscribeStaffVoiceMessage::MIME_TYPES), 'max:'.TranscribeStaffVoiceMessage::MAX_KILOBYTES],
            'uploaded_videos'             => ['required_without_all:body,voice,image,file,attachments', 'nullable', 'array', 'max:'.max(0, StaffMessage::MAX_ATTACHMENTS - count($request->file('attachments', []))), 'prohibits:file'],
            'uploaded_videos.*'           => ['array', $this->uploadedVideoRule($request)],
            'uploaded_videos.*.upload_id' => ['required', 'uuid'],
            'uploaded_videos.*.name'      => ['required', 'string', 'max:200', 'regex:/\.('.implode('|', StaffMessage::VIDEO_EXTENSIONS).')$/i'],
            'voice_duration' => ['required_with:voice', 'nullable', 'numeric', 'min:0', 'max:'.(TranscribeStaffVoiceMessage::MAX_SECONDS + 5)],
            'parent_id'      => ['sometimes', 'nullable', 'integer', Rule::exists('staff_messages', 'id')->where('staff_conversation_id', $request->route('staffConversation')?->id)],
        ];
    }

    /**
     * A video sent in pieces (UploadStaffVideoChunk) must be finished, of its sender, and really a video.
     */
    private function uploadedVideoRule(ActionRequest $request): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($request): void {
            if (!is_array($value) || !is_string($value['upload_id'] ?? null) || !Str::isUuid($value['upload_id']) || !is_string($value['name'] ?? null)) {
                return;
            }
            $path = UploadStaffVideoChunk::partPath($request->user(), $value['upload_id']);
            if (!is_file($path)) {
                $fail(__('The video did not finish uploading. Send it again.'));
            } elseif (!StaffMessage::isVideo(pathinfo($value['name'], PATHINFO_EXTENSION), mime_content_type($path) ?: null)) {
                $fail(__('The :attribute is named like a video but is not one.', ['attribute' => $value['name']]));
            }
        };
    }

    /**
     * @return array<int, UploadedFile>
     */
    private function uploadedVideosOf(ActionRequest $request): array
    {
        return array_map(
            fn (array $video) => new UploadedFile(UploadStaffVideoChunk::partPath($request->user(), $video['upload_id']), $video['name'], null, null, true),
            array_values($request->validated('uploaded_videos') ?? [])
        );
    }

    /**
     * aiku decides where a new message goes: in a direct chat whose messages go to Slack, a new message (not a reply) sent
     * here is refused with the reason instead of being kept in Verba without a word, whatever app sent it.
     */
    public static function ensureStaysInVerba(StaffConversation $conversation, User $user, ?int $parentId): void
    {
        if ($parentId || !GetStaffConversationSlackMessages::mayRead($conversation, $user)) {
            return;
        }
        if (GetStaffConversationSlackMessages::make()->routeOf($conversation, $user)[0] === GetStaffDirectRoute::SLACK) {
            throw ValidationException::withMessages(['slack' => __('Messages in this chat now go to Slack. Send it again.')]);
        }
    }

    /**
     * @param  array<string, mixed>  $modelData
     */
    public function handleInVerba(StaffConversation $conversation, User $sender, array $modelData): StaffMessage
    {
        self::ensureStaysInVerba($conversation, $sender, isset($modelData['parent_id']) ? (int) $modelData['parent_id'] : null);

        return $this->handle($conversation, $sender, $modelData);
    }

    public function asController(StaffConversation $staffConversation, ActionRequest $request): StaffMessageResource
    {
        $uploadedVideos = $this->uploadedVideosOf($request);
        $message        = StaffWriteOnce::run(
            $request->user(),
            $staffConversation,
            'message',
            $request->validated('idempotency_key'),
            fn () => $this->handleInVerba($staffConversation, $request->user(), Arr::except($request->validated(), ['uploaded_videos', 'idempotency_key']) + ['image' => $request->file('image'), 'file' => $request->file('file'), 'attachments' => [...$request->file('attachments', []), ...$uploadedVideos], 'voice' => $request->file('voice')]),
            fn (int $messageId) => StaffMessage::withTrashed()->find($messageId)
        );
        foreach ($uploadedVideos as $video) {
            @unlink($video->getPathname());
        }
        if ($staffConversation->context_type && $staffConversation->isActiveParticipant($request->user())) {
            $staffConversation->participants()->updateExistingPivot($request->user()->id, ['is_watching' => true]);
        }
        if ($message->wasRecentlyCreated) {
            StoreVerbaQuestion::run($message, $request->user());
        }
        $message->load(StaffMessageResource::RELATIONS);

        return new StaffMessageResource($message);
    }
}
