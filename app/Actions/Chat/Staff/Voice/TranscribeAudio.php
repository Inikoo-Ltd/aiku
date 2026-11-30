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
        $response = Http::timeout($timeoutSeconds)
            ->withToken((string) config('services.openai.api_key'))
            ->attach('file', $audio, $fileName)
            ->post('https://api.openai.com/v1/audio/transcriptions', ['model' => 'whisper-1', 'response_format' => 'verbose_json']);

        if (!$response->successful()) {
            throw new RuntimeException('Transcription failed with HTTP '.$response->status());
        }

        return $response->json('segments') ?? [];
    }

    /**
     * @param array{no_speech_prob?: float, avg_logprob?: float} $segment
     */
    public static function isSilence(array $segment): bool
    {
        return ($segment['no_speech_prob'] ?? 0) > 0.6 && ($segment['avg_logprob'] ?? 0) < -1;
    }
}
