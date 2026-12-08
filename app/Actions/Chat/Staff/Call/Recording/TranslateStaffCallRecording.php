<?php

/*
 * Author Louis Perez
 * Created on 08-12-2026-10h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

namespace App\Actions\Chat\Staff\Call\Recording;

use App\Actions\Helpers\AI\AskToAi;
use App\Models\Chat\StaffCallRecording;
use App\Models\Helpers\Language;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class TranslateStaffCallRecording
{
    use AsAction;

    public const array PARTS = ['summary', 'decisions', 'action_items', 'transcript'];

    private const int TIMEOUT_SECONDS = 90;
    private const int CACHE_DAYS = 30;

    /**
     * Translates one part of a finished recording into the reader's language when they ask. The summary is stored in
     * English and the transcript as spoken; neither is ever changed, the translation is only shown.
     *
     * @return array{part: string, language: string, content: string|array<int, mixed>}
     */
    public function handle(StaffCallRecording $recording, string $part, string $languageCode): array
    {
        $original = $this->original($recording, $part);
        $key      = 'staff-call-recording-translation:'.$recording->id.':'.$part.':'.$languageCode.':'.sha1(json_encode($original));

        $content = Cache::get($key);
        if ($content === null) {
            $content = $this->translate($original, $part, $languageCode);
            Cache::put($key, $content, now()->addDays(self::CACHE_DAYS));
        }

        return ['part' => $part, 'language' => $languageCode, 'content' => $content];
    }

    /**
     * @return string|array<int, mixed>
     */
    private function original(StaffCallRecording $recording, string $part): string|array
    {
        $summary = $recording->summary ?? [];

        return match ($part) {
            'summary'      => (string) ($summary['summary'] ?? ''),
            'decisions'    => array_values((array) ($summary['decisions'] ?? [])),
            'action_items' => array_values((array) ($summary['action_items'] ?? [])),
            default        => array_values($recording->transcript ?? []),
        };
    }

    /**
     * @param string|array<int, mixed> $original
     * @return string|array<int, mixed>
     */
    private function translate(string|array $original, string $part, string $languageCode): string|array
    {
        $texts = match (true) {
            is_string($original)  => [$original],
            $part === 'transcript' => array_map(fn (array $line) => (string) ($line['text'] ?? ''), $original),
            default               => array_map('strval', $original),
        };
        if (array_filter($texts) === []) {
            return $original;
        }

        $languageName = Language::where('code', $languageCode)->value('name') ?? $languageCode;
        $prompt       = "Translate every string in the JSON list below into {$languageName} (language code {$languageCode}).\n"
            ."They come from a work call between colleagues. Keep people's names, product names and numbers as they are, "
            ."and keep any text already in {$languageName} unchanged. Keep the same number of items in the same order.\n"
            ."Reply with JSON only, no other text: {\"items\": [\"...\"]}\n\nList:\n".json_encode($texts, JSON_UNESCAPED_UNICODE);

        $answer  = (string) AskToAi::run($prompt, (string) config('chat.call_summary_model'), [], self::TIMEOUT_SECONDS);
        $decoded = json_decode((string) Str::of($answer)->after('{')->beforeLast('}')->prepend('{')->append('}'), true);
        $items   = is_array($decoded) ? array_values(array_map('strval', (array) ($decoded['items'] ?? []))) : [];
        abort_if(count($items) !== count($texts), 503, __('The translation could not be made. Try again.'));

        return match (true) {
            is_string($original)  => $items[0],
            $part === 'transcript' => array_map(fn (array $line, string $text) => array_merge($line, ['text' => $text]), $original, $items),
            default               => $items,
        };
    }

    public function authorize(ActionRequest $request): bool
    {
        $recording = $request->route('staffCallRecording');

        return $recording->status === StaffCallRecording::STATUS_DONE && $recording->isVisibleTo($request->user());
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'part'     => ['required', Rule::in(self::PARTS)],
            'language' => ['required', 'string', 'max:12', 'regex:/^[A-Za-z]{2,3}(-[A-Za-z0-9]{2,8})?$/'],
        ];
    }

    /**
     * @return array{part: string, language: string, content: string|array<int, mixed>}
     */
    public function asController(StaffCallRecording $staffCallRecording, ActionRequest $request): array
    {
        return $this->handle($staffCallRecording, $request->validated('part'), $request->validated('language'));
    }
}
