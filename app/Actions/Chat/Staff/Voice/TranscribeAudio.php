<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Voice;

use Illuminate\Support\Facades\Http;
use Lorisleiva\Actions\Concerns\AsObject;
use RuntimeException;

/**
 * Whisper, shared by call recordings and voice messages. Whisper fills silence with invented words, so segments it
 * marks as likely silence are dropped.
 */
class TranscribeAudio
{
    use AsObject;

    public function handle(string $audio, string $fileName, int $timeoutSeconds = 60): string
    {
        $words = [];
        foreach ($this->segments($audio, $fileName, $timeoutSeconds) as $segment) {
            $text = trim((string) ($segment['text'] ?? ''));
            if ($text !== '' && !self::isSilence($segment)) {
                $words[] = $text;
            }
        }

        $text = trim(implode(' ', $words));

        return in_array(mb_strtolower(trim($text, " .!")), self::INVENTED_ALONE, true) ? '' : $text;
    }

    /** What Whisper says for noise or a tone with no speech; dropped only when it is the whole transcript. */
    public const array INVENTED_ALONE = ['you', 'thank you', 'thanks for watching', 'thank you for watching', 'bye'];

    /**
     * @return array<int, array{start?: float, text?: string, no_speech_prob?: float, avg_logprob?: float}>
     */
    public function segments(string $audio, string $fileName, int $timeoutSeconds = 300): array
    {
        return $this->transcription($audio, $fileName, $timeoutSeconds)['segments'];
    }

    /**
     * @return array{language: string|null, segments: array<int, array{start?: float, end?: float, text?: string, no_speech_prob?: float, avg_logprob?: float}>}
     */
    public function transcription(string $audio, string $fileName, int $timeoutSeconds = 300, ?string $language = null): array
    {
        $response = Http::timeout($timeoutSeconds)
            ->withToken((string) config('services.openai.api_key'))
            ->attach('file', $audio, $fileName)
            ->post('https://api.openai.com/v1/audio/transcriptions', array_filter(['model' => 'whisper-1', 'response_format' => 'verbose_json', 'language' => $language]));

        if (!$response->successful()) {
            throw new RuntimeException('Transcription failed with HTTP '.$response->status());
        }

        $detected = $response->json('language');

        return ['language' => is_string($detected) ? mb_strtolower($detected) : null, 'segments' => $response->json('segments') ?? []];
    }

    /** Whisper reports the language it heard by name but takes it back as an ISO-639-1 code. */
    public const array LANGUAGE_CODES = [
        'english' => 'en', 'indonesian' => 'id', 'malay' => 'ms', 'slovak' => 'sk', 'czech' => 'cs', 'spanish' => 'es', 'german' => 'de',
        'french' => 'fr', 'italian' => 'it', 'polish' => 'pl', 'hungarian' => 'hu', 'portuguese' => 'pt', 'dutch' => 'nl', 'romanian' => 'ro',
        'bulgarian' => 'bg', 'croatian' => 'hr', 'slovenian' => 'sl', 'greek' => 'el', 'swedish' => 'sv', 'danish' => 'da', 'finnish' => 'fi',
        'norwegian' => 'no', 'lithuanian' => 'lt', 'latvian' => 'lv', 'estonian' => 'et', 'ukrainian' => 'uk', 'russian' => 'ru', 'chinese' => 'zh',
        'japanese' => 'ja', 'korean' => 'ko', 'thai' => 'th', 'vietnamese' => 'vi', 'tagalog' => 'tl', 'hindi' => 'hi', 'arabic' => 'ar', 'turkish' => 'tr',
    ];

    public static function languageCode(?string $language): ?string
    {
        if ($language === null) {
            return null;
        }

        return strlen($language) === 2 ? $language : (self::LANGUAGE_CODES[$language] ?? null);
    }

    /**
     * @param array{no_speech_prob?: float, avg_logprob?: float} $segment
     */
    public static function isSilence(array $segment): bool
    {
        return ($segment['no_speech_prob'] ?? 0) > 0.6 && ($segment['avg_logprob'] ?? 0) < -1;
    }
}
