<?php

/*
 * Author Louis Perez
 * Created on 22-12-2026-10h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

namespace App\Actions\Chat\Staff\Slack\Write;

use App\Actions\Chat\Staff\GetStaffDirectRoute;
use App\Actions\Chat\Staff\OpenStaffConversationSlackDirect;
use App\Actions\Chat\Staff\SendStaffMessage;
use App\Actions\Chat\Staff\Slack\CopySlackMessageFile;
use App\Actions\Chat\Staff\Slack\GetSlackChannelMessages;
use App\Actions\Chat\Staff\Slack\GetSlackMessageFiles;
use App\Enums\CRM\Livechat\SlackFileStateEnum;
use App\Http\Resources\Chat\StaffMessageResource;
use App\Models\Chat\SlackChannel;
use App\Models\Chat\SlackFile;
use App\Models\Chat\SlackMessage;
use App\Models\Chat\SlackUser;
use App\Models\Chat\StaffConversation;
use App\Models\Chat\StaffMessage;
use App\Models\SysAdmin\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class ForwardSlackMessage
{
    use AsAction;

    /**
     * A copy of a Slack message's words and files into a Verba chat, marked Forwarded like a forwarded Verba message: who wrote it
     * and where it was are never carried over, and nobody named in it is told.
     */
    public function handle(SlackMessage $source, StaffConversation $target, User $sender): StaffMessage
    {
        $this->ensureFitsVerba($source);
        $files = $this->uploadsOf($source);
        try {
            return SendStaffMessage::make()->handle($target, $sender, [
                'forwarded_text' => $this->verbaTextOf($source),
                'attachments'    => array_column($files, 0),
            ]);
        } finally {
            foreach ($files as [, $path]) {
                @unlink($path);
            }
        }
    }

    /**
     * The same copy into Slack, when that is where a new message of the target chat goes. People named in it become their names,
     * so Slack tells nobody, and the first line says Forwarded, as Slack has no such mark.
     */
    public function toSlack(SlackMessage $source, SlackChannel $channel, User $sender, ?string $idempotencyKey = null): void
    {
        $text  = trim('_'.__('Forwarded')."_\n".$this->slackTextOf($source));
        $files = $this->uploadsOf($source, UploadSlackFile::MAX_BYTES);
        try {
            if ($files === []) {
                SendSlackMessage::make()->handle($sender, $channel, $text, null, $idempotencyKey ?? (string) Str::uuid());

                return;
            }
            $fileIds = array_map(fn (array $file) => UploadSlackFile::make()->handle($sender, $channel, $file[0])['file_id'], $files);
            SendSlackFiles::make()->handle($sender, $channel, $fileIds, $text, null, $idempotencyKey ?? (string) Str::uuid());
        } finally {
            foreach ($files as [, $path]) {
                @unlink($path);
            }
        }
    }

    public static function canBeForwarded(SlackMessage $message): bool
    {
        $channel = $message->channel;

        return !$message->trashed()
            && $channel !== null
            && !($channel->direct_type !== null && $message->data === null)
            && !in_array($message->subtype, GetSlackChannelMessages::SYSTEM_SUBTYPES, true)
            && !$message->isVoice()
            && (trim((string) $message->text) !== '' || self::listedFiles($message) !== []);
    }

    public function authorize(ActionRequest $request): bool
    {
        $channel = $request->route('slackChannel');
        $source  = $this->source($channel, $request);
        $target  = $this->target($request);

        return $channel->isReadableBy($request->user())
            && $source !== null
            && self::canBeForwarded($source)
            && $target !== null
            && !$target->isWriteClosedTo($request->user())
            && $target->canBeWrittenToBy($request->user());
    }

    public function rules(): array
    {
        return [
            'ts'           => ['required', 'string', 'regex:/^\d{1,12}\.\d{1,8}$/'],
            'conversation'    => ['required', 'string', 'max:32'],
            'idempotency_key' => \App\Actions\Chat\Staff\StaffWriteOnce::RULES,
        ];
    }

    /**
     * @return array{message: StaffMessageResource|null, sends_to: string}
     */
    public function asController(SlackChannel $slackChannel, ActionRequest $request): array
    {
        $source  = $this->source($slackChannel, $request);
        $target  = $this->target($request);
        $channel = OpenStaffConversationSlackDirect::channelForSending($target, $request->user());
        $key     = $request->validated('idempotency_key');
        if ($channel) {
            $this->toSlack($source, $channel, $request->user(), $key);

            return ['message' => null, 'sends_to' => GetStaffDirectRoute::SLACK];
        }

        $message = \App\Actions\Chat\Staff\StaffWriteOnce::run($request->user(), $target, 'forward-slack-'.$source->id, $key, fn () => $this->handle($source, $target, $request->user()), fn (int $id) => StaffMessage::find($id));
        $message->load(StaffMessageResource::RELATIONS);

        return ['message' => new StaffMessageResource($message), 'sends_to' => GetStaffDirectRoute::AIKU];
    }

    public function verbaTextOf(SlackMessage $message): string
    {
        $people = $this->peopleIn((string) $message->text);

        return trim($this->withoutTokens((string) $message->text, fn (string $id) => isset($people[$id]) && $people[$id]->user_id ? '<@'.$people[$id]->user_id.'>' : '@'.$this->nameOf($people[$id] ?? null, $id), true));
    }

    /**
     * Plain words, as a forwarded Verba message goes to Slack: aiku's Slack send keeps every typed sign as typed.
     */
    public function slackTextOf(SlackMessage $message): string
    {
        $people = $this->peopleIn((string) $message->text);

        return trim($this->withoutTokens((string) $message->text, fn (string $id) => '@'.$this->nameOf($people[$id] ?? null, $id), false));
    }

    /**
     * Slack's tokens and entities become Verba's text: links as [words](address), channels as #name and everyone as @here.
     */
    private function withoutTokens(string $text, callable $person, bool $isVerba): string
    {
        $text = (string) preg_replace_callback('/<@([UW][A-Z0-9]+)(?:\|[^>]*)?>/', fn (array $match) => $person($match[1]), $text);
        $text = (string) preg_replace('/<#[CG][A-Z0-9]+\|([^>]+)>/', '#$1', $text);
        $text = (string) preg_replace('/<#[CG][A-Z0-9]+>/', '#'.__('channel'), $text);
        $text = (string) preg_replace('/<!(here|channel|everyone)(?:\|[^>]*)?>/', '@$1', $text);
        $text = (string) preg_replace('/<!subteam\^[A-Z0-9]+(?:\|([^>]*))?>/', '$1', $text);
        $text = (string) preg_replace('/<!date\^[^|>]*\|([^>]*)>/', '$1', $text);
        $text = (string) preg_replace_callback('/<((?:https?:\/\/|mailto:)[^|>\s]+)\|([^>]+)>/', fn (array $match) => $isVerba ? '['.$match[2].']('.$match[1].')' : $match[2].' ('.$match[1].')', $text);
        $text = (string) preg_replace('/<mailto:([^|>\s]+)>/', '$1', $text);
        $text = (string) preg_replace('/<((?:https?:\/\/)[^|>\s]+)>/', '$1', $text);

        return html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * A Verba message takes at most five files of the kinds and sizes Verba allows; a Slack message with more or other
     * files is refused with the reason, never forwarded without some of them.
     */
    private function ensureFitsVerba(SlackMessage $message): void
    {
        $listed = self::listedFiles($message);
        if (count($listed) > StaffMessage::MAX_ATTACHMENTS) {
            throw ValidationException::withMessages(['files' => __('This message has more than :count files, so it cannot be forwarded to a Verba chat.', ['count' => StaffMessage::MAX_ATTACHMENTS])]);
        }
        foreach ($listed as $file) {
            $extension = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
            $isVideo   = in_array($extension, StaffMessage::VIDEO_EXTENSIONS, true);
            if (!in_array($extension, [...StaffMessage::IMAGE_EXTENSIONS, ...StaffMessage::FILE_EXTENSIONS, ...StaffMessage::VIDEO_EXTENSIONS], true)) {
                throw ValidationException::withMessages(['files' => __('A file of this message is a kind Verba does not take, so it cannot be forwarded to a Verba chat.')]);
            }
            $maxKilobytes = $isVideo ? StaffMessage::VIDEO_MAX_KILOBYTES : StaffMessage::FILE_MAX_KILOBYTES;
            if ((int) ($file['size'] ?? 0) > $maxKilobytes * 1024) {
                throw ValidationException::withMessages(['files' => __('A file of this message is over :size MB, so it cannot be forwarded to a Verba chat.', ['size' => (int) ($maxKilobytes / 1024)])]);
            }
        }
    }

    /**
     * @return array<string, SlackUser>
     */
    private function peopleIn(string $text): array
    {
        preg_match_all('/<@([UW][A-Z0-9]+)/', $text, $found);

        return $found[1] === [] ? [] : SlackUser::whereIn('slack_id', array_unique($found[1]))->get()->keyBy('slack_id')->all();
    }

    private function nameOf(?SlackUser $person, string $id): string
    {
        return $person?->display_name ?: $person?->real_name ?: $person?->name ?: $id;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function listedFiles(SlackMessage $message): array
    {
        return array_values(array_filter((array) Arr::get($message->data, 'files', []), fn ($file) => is_array($file) && is_string($file['id'] ?? null)));
    }

    /**
     * Every file of the message from aiku's own copy, copied from Slack first when aiku has none yet. A file that cannot be had
     * stops the forward with the reason, so nothing goes out without it.
     *
     * @return list<array{0: UploadedFile, 1: string}>
     */
    private function uploadsOf(SlackMessage $message, ?int $maxBytes = null): array
    {
        $uploads = [];
        try {
            foreach (self::listedFiles($message) as $listed) {
                $copy = $this->copyOf($message, $listed);
                if (!$copy) {
                    throw ValidationException::withMessages(['files' => __('A file of this message is not in aiku yet. Try again in a few minutes.')]);
                }
                $size = (int) ($copy->size ?? $listed['size'] ?? 0);
                if ($maxBytes !== null && $size > $maxBytes) {
                    throw ValidationException::withMessages(['files' => __('A file of this message is over :size MB, so it cannot be forwarded to Slack.', ['size' => (int) ($maxBytes / 1024 / 1024)])]);
                }
                $stream = $copy->media_id && $copy->copy
                    ? Storage::disk($copy->copy->disk)->readStream($copy->copy->getPathRelativeToRoot())
                    : Storage::disk((string) $copy->disk)->readStream((string) $copy->path);
                if (!$stream) {
                    throw ValidationException::withMessages(['files' => __('Could not forward the message. Try again.')]);
                }
                $path    = (string) tempnam(sys_get_temp_dir(), 'verba-forward-');
                $written = file_put_contents($path, $stream);
                fclose($stream);
                if (!$written) {
                    @unlink($path);
                    throw ValidationException::withMessages(['files' => __('Could not forward the message. Try again.')]);
                }
                $name      = (string) ($copy->name ?: ($listed['name'] ?? 'file'));
                $uploads[] = [new UploadedFile($path, $name, $copy->mime_type ?: ($listed['mimetype'] ?? null), null, true), $path];
            }
        } catch (\Throwable $problem) {
            foreach ($uploads as [, $path]) {
                @unlink($path);
            }
            throw $problem;
        }

        return $uploads;
    }

    /**
     * @param  array<string, mixed>  $listed
     */
    private function copyOf(SlackMessage $message, array $listed): ?SlackFile
    {
        $isPrivate = !$message->channel->is_public;
        $find      = fn () => SlackFile::where('slack_id', $listed['id'])->where('is_private', $isPrivate)->first();
        $copy      = $find();
        if (!$copy || $copy->state !== SlackFileStateEnum::COPIED || !GetSlackMessageFiles::hasCopy($copy)) {
            rescue(fn () => CopySlackMessageFile::make()->handle($message, $listed), report: false);
            $copy = $find();
        }

        return $copy && $copy->state === SlackFileStateEnum::COPIED && GetSlackMessageFiles::hasCopy($copy) ? $copy : null;
    }

    private function source(SlackChannel $channel, ActionRequest $request): ?SlackMessage
    {
        $ts = $request->input('ts');

        return is_string($ts) ? $channel->messages()->where('ts', $ts)->first() : null;
    }

    private function target(ActionRequest $request): ?StaffConversation
    {
        $ulid = $request->input('conversation');

        return is_string($ulid) ? StaffConversation::where('ulid', $ulid)->where('group_id', $request->user()->group_id)->first() : null;
    }
}
