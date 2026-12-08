<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 27 Nov 2026 21:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Call\Recording;

use App\Actions\Chat\Staff\Voice\TranscribeAudio;
use App\Actions\Helpers\AI\AskToAi;
use App\Events\BroadcastCallSummariesUpdate;
use App\Models\Chat\StaffCallRecording;
use App\Models\Chat\StaffCallRecordingTrack;
use App\Models\SysAdmin\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;
use RuntimeException;
use Throwable;

class ProcessStaffCallRecording
{
    use AsAction;

    public string $jobQueue = 'default';

    public int $jobTimeout = 1800;

    /** Each speaker's file is cut into pieces this long so every piece stays far below OpenAI's 25 MB upload limit. */
    public const int CHUNK_SECONDS = 1200;

    /** Kept when processing failed, so it can be retried; the purge removes it afterwards like any kept audio. */
    public const int FAILED_AUDIO_DAYS = 30;

    private const int SUMMARY_INPUT_CHARS = 300_000;

    private const int SUMMARY_TIMEOUT_SECONDS = 180;

    /** A job still processing after this long was killed; the sweep sets it to run again, keeping any saved transcript. */
    public const int STALE_PROCESSING_MINUTES = 90;

    /**
     * Queues the work once every track of a stopped recording has reported its file, so a call is never summarised from
     * half its speakers. The sweep calls it again with $force after the grace period for egresses that never reported.
     */
    public function whenTracksAreIn(StaffCallRecording $recording, bool $force = false): void
    {
        $waiting = $recording->tracks()->whereIn('status', [StaffCallRecordingTrack::STATUS_STARTING, StaffCallRecordingTrack::STATUS_ACTIVE, StaffCallRecordingTrack::STATUS_STOPPING])->exists();
        if ($recording->status === StaffCallRecording::STATUS_STOPPED && ($force || !$waiting)) {
            self::dispatch($recording);
        }
    }

    /**
     * Transcribes each speaker on their own (so who said what is known, never guessed), merges the pieces by time,
     * writes the summary, then deletes the audio unless it was chosen to be kept, and tells everyone who was in the
     * call. Runs once: the claim from stopped to processing is atomic.
     */
    public function handle(StaffCallRecording $recording): void
    {
        $claimed = StaffCallRecording::whereKey($recording->id)
            ->where('status', StaffCallRecording::STATUS_STOPPED)
            ->update(['status' => StaffCallRecording::STATUS_PROCESSING, 'attempts' => DB::raw('attempts + 1'), 'updated_at' => now()]);
        if (!$claimed) {
            return;
        }
        $recording->refresh();

        try {
            if ($recording->transcript === null) {
                $transcript = $this->transcribe($recording);
                if ($transcript === []) {
                    throw new RuntimeException('Nothing was said in the recording.');
                }
                $recording->update(['transcript' => $transcript]);
            }

            $recording->update([
                'summary'         => $this->summarise($recording->transcript),
                'status'          => StaffCallRecording::STATUS_DONE,
                'processed_at'    => now(),
                'error'           => null,
                'delete_audio_at' => $recording->keep_audio_months > 0 ? now()->addMonths($recording->keep_audio_months) : now(),
            ]);
        } catch (Throwable $exception) {
            report($exception);
            self::markFailed($recording, $exception->getMessage());

            return;
        }

        $this->tellEveryoneRecorded($recording);

        if ($recording->keep_audio_months === 0) {
            self::deleteAudio($recording);
        } else {
            rescue(fn () => MixStaffCallRecordingAudio::run($recording));
        }
    }

    /**
     * The audio is kept for FAILED_AUDIO_DAYS so it can be retried, and the people in the call are told no summary is
     * coming rather than left waiting.
     */
    public static function markFailed(StaffCallRecording $recording, string $error): void
    {
        $recording->update([
            'status'          => StaffCallRecording::STATUS_FAILED,
            'error'           => Str::limit($error, 250),
            'delete_audio_at' => now()->addDays(max(self::FAILED_AUDIO_DAYS, $recording->keep_audio_months * 31)),
        ]);

        self::make()->tellEveryoneRecorded($recording);
    }

    public static function deleteAudio(StaffCallRecording $recording): void
    {
        Storage::disk(StaffCallRecording::DISK)->deleteDirectory($recording->audioDirectory());
        $recording->update(['audio_deleted_at' => now(), 'delete_audio_at' => null]);
    }

    /**
     * @return array<int, array{at: int, speaker: string, text: string}>
     */
    private function transcribe(StaffCallRecording $recording): array
    {
        $heard  = [];
        $tracks = $recording->tracks()->whereIn('status', [StaffCallRecordingTrack::STATUS_ENDED, StaffCallRecordingTrack::STATUS_STOPPING, StaffCallRecordingTrack::STATUS_ACTIVE])->get();
        foreach ($tracks as $track) {
            if (!Storage::disk(StaffCallRecording::DISK)->exists($track->path)) {
                continue;
            }
            $offset = max(0, (int) $recording->started_at->diffInSeconds($track->started_at, false));
            $cut = $this->pieces($track);
            foreach ($cut['pieces'] as $index => $piece) {
                $heard[] = ['speaker' => $track->speaker, 'offset' => $offset, 'start' => $index * self::CHUNK_SECONDS, 'map' => $cut['map'], 'track' => $track, 'index' => $index] + TranscribeAudio::make()->transcription($piece, 'piece.ogg');
            }
        }

        $callLanguage = TranscribeAudio::languageCode($this->mainLanguage($heard));
        $lines        = [];
        $recut        = [];
        foreach ($heard as $piece) {
            $segments = $piece['segments'];
            if ($callLanguage && $piece['language'] && TranscribeAudio::languageCode($piece['language']) !== $callLanguage && $this->spoken($segments) !== []) {
                $recut[$piece['track']->id] ??= $this->pieces($piece['track'])['pieces'];
                $again = TranscribeAudio::make()->transcription($recut[$piece['track']->id][$piece['index']] ?? '', 'piece.ogg', 300, $callLanguage)['segments'];
                if ($this->confidence($again) > $this->confidence($segments)) {
                    $segments = $again;
                }
            }
            foreach ($this->spoken($segments) as $segment) {
                $lines[] = ['at' => $piece['offset'] + (int) self::originalTime($piece['start'] + (float) ($segment['start'] ?? 0), $piece['map']), 'speaker' => $piece['speaker'], 'text' => trim((string) $segment['text'])];
            }
        }

        usort($lines, fn (array $a, array $b) => $a['at'] <=> $b['at']);

        return $lines;
    }

    /**
     * Whisper picks one language per piece from its first seconds, so a speaker with an accent or a quiet start can come
     * out translated into another language. The call's language is the one most of the talking was heard in.
     *
     * @param array<int, array{language: string|null, segments: array<int, array<string, mixed>>}> $heard
     */
    private function mainLanguage(array $heard): ?string
    {
        $seconds = [];
        foreach ($heard as $piece) {
            if (!$piece['language']) {
                continue;
            }
            foreach ($this->spoken($piece['segments']) as $segment) {
                $seconds[$piece['language']] = ($seconds[$piece['language']] ?? 0) + max(0.5, (float) ($segment['end'] ?? 0) - (float) ($segment['start'] ?? 0));
            }
        }
        arsort($seconds);

        return array_key_first($seconds);
    }

    /**
     * @param array<int, array<string, mixed>> $segments
     * @return array<int, array<string, mixed>>
     */
    private function spoken(array $segments): array
    {
        return array_values(array_filter($segments, fn (array $segment) => trim((string) ($segment['text'] ?? '')) !== '' && !TranscribeAudio::isSilence($segment)));
    }

    /**
     * @param array<int, array<string, mixed>> $segments
     */
    private function confidence(array $segments): float
    {
        $spoken = $this->spoken($segments);

        return $spoken === [] ? -INF : array_sum(array_map(fn (array $segment) => (float) ($segment['avg_logprob'] ?? -5), $spoken)) / count($spoken);
    }

    /**
     * The speaker's file as mono 16 kHz Opus pieces of CHUNK_SECONDS (a 20 minute piece is about 4 MB), with the long
     * silences left out: Whisper invents words ("you", "thank you") for silence, and a muted guest's track is mostly that.
     * map says where each kept stretch sat in the original file, so times are put back; null when nothing was left out.
     *
     * @return array{pieces: array<int, string>, map: array<int, array{0: float, 1: float, 2: float}>|null}
     */
    private function pieces(StaffCallRecordingTrack $track): array
    {
        $directory = storage_path('app/tmp/call-recording-'.Str::random(16));
        File::ensureDirectoryExists($directory);

        try {
            file_put_contents($directory.'/source.ogg', Storage::disk(StaffCallRecording::DISK)->get($track->path));

            $speech = rescue(fn () => $this->speechStretches($directory), null, false);
            $filter = 'aresample=async=1:first_pts=0';
            if ($speech !== null) {
                $filter .= ",aselect='".implode('+', array_map(fn (array $stretch) => sprintf('between(t,%.2F,%.2F)', $stretch[0], $stretch[1]), $speech))."',asetpts=N/SR/TB";
            }

            $result = Process::timeout(600)->path($directory)->run([
                'ffmpeg', '-nostdin', '-loglevel', 'error', '-i', 'source.ogg',
                '-af', $filter, '-ac', '1', '-ar', '16000', '-c:a', 'libopus', '-b:a', '24k',
                '-f', 'segment', '-segment_time', (string) self::CHUNK_SECONDS, '-reset_timestamps', '1', 'piece-%03d.ogg',
            ]);
            if ($result->failed()) {
                throw new RuntimeException('ffmpeg could not read a recorded track: '.Str::limit($result->errorOutput(), 150));
            }

            $paths = glob($directory.'/piece-*.ogg') ?: [];
            sort($paths);

            return ['pieces' => array_map(fn (string $path) => file_get_contents($path), $paths), 'map' => $speech === null ? null : self::condensedMap($speech)];
        } finally {
            File::deleteDirectory($directory);
        }
    }

    /** Quiet for at least this long counts as silence; pauses inside speech are far shorter. */
    public const float SILENCE_SECONDS = 2.0;

    /** Kept around every stretch of speech, so its first and last syllables are never clipped. */
    public const float SPEECH_PADDING_SECONDS = 0.5;

    /**
     * Where the speaker talked, measured against their own microphone: silence is anything within 12 dB of the track's
     * noise floor, so a quiet speaker on a quiet phone still counts as speech. null (send the whole track) when the
     * analysis fails, finds no silence, or would keep under a second of a track.
     *
     * @return array<int, array{0: float, 1: float}>|null
     */
    private function speechStretches(string $directory): ?array
    {
        $levels = Process::timeout(300)->path($directory)->run(['ffmpeg', '-nostdin', '-hide_banner', '-i', 'source.ogg', '-af', 'aresample=async=1:first_pts=0,astats=metadata=0:reset=0', '-f', 'null', '-']);
        if ($levels->failed()) {
            return null;
        }
        $floors    = preg_match_all('/Noise floor dB:\s*(-?[\d.]+)/', $levels->errorOutput(), $found) ? array_map('floatval', $found[1]) : [];
        $threshold = $floors === [] ? -50.0 : max(-60.0, min(-35.0, end($floors) + 12));

        $silences = Process::timeout(300)->path($directory)->run(['ffmpeg', '-nostdin', '-hide_banner', '-i', 'source.ogg', '-af', sprintf('aresample=async=1:first_pts=0,silencedetect=noise=%.1FdB:d=%.1F', $threshold, self::SILENCE_SECONDS), '-f', 'null', '-']);
        if ($silences->failed() || !preg_match_all('/silence_(start|end):\s*(-?[\d.]+)/', $silences->errorOutput(), $marks, PREG_SET_ORDER)) {
            return null;
        }

        $speech = [];
        $from   = 0.0;
        foreach ($marks as [, $kind, $time]) {
            if ($kind === 'start') {
                if ($from !== null && (float) $time > $from) {
                    $speech[] = [max(0.0, $from - self::SPEECH_PADDING_SECONDS), (float) $time + self::SPEECH_PADDING_SECONDS];
                }
                $from = null;
            } else {
                $from = (float) $time;
            }
        }
        if ($from !== null) {
            $speech[] = [max(0.0, $from - self::SPEECH_PADDING_SECONDS), 1_000_000.0];
        }

        $merged = [];
        foreach ($speech as $stretch) {
            $last = count($merged) - 1;
            if ($last >= 0 && $stretch[0] <= $merged[$last][1]) {
                $merged[$last][1] = max($merged[$last][1], $stretch[1]);
            } else {
                $merged[] = $stretch;
            }
        }

        $kept = array_sum(array_map(fn (array $stretch) => min($stretch[1], 86_400.0) - $stretch[0], $merged));

        return $merged === [] || $kept < 1.0 ? null : $merged;
    }

    /**
     * @param array<int, array{0: float, 1: float}> $speech
     * @return array<int, array{0: float, 1: float, 2: float}> original start, start in the shortened file, length
     */
    private static function condensedMap(array $speech): array
    {
        $map      = [];
        $position = 0.0;
        foreach ($speech as [$from, $to]) {
            $length = $to - $from;
            $map[]  = [$from, $position, $length];
            $position += $length;
        }

        return $map;
    }

    /**
     * @param array<int, array{0: float, 1: float, 2: float}>|null $map
     */
    public static function originalTime(float $seconds, ?array $map): float
    {
        if ($map === null) {
            return $seconds;
        }
        foreach ($map as [$from, $position, $length]) {
            if ($seconds < $position + $length) {
                return $from + max(0.0, $seconds - $position);
            }
        }
        $last = end($map);

        return $last ? $last[0] + $last[2] : $seconds;
    }

    /**
     * @param array<int, array{at: int, speaker: string, text: string}> $transcript
     * @return array{summary: string, decisions: array<int, string>, action_items: array<int, string>}
     */
    private function summarise(array $transcript): array
    {
        $text = mb_substr(implode("\n", array_map(fn (array $line) => sprintf('[%02d:%02d] %s: %s', intdiv($line['at'], 60), $line['at'] % 60, $line['speaker'], $line['text']), $transcript)), 0, self::SUMMARY_INPUT_CHARS);

        $prompt = "Below is the transcript of a work call between colleagues, one line per speaker turn.\n"
            ."Always write the summary, the decisions and the action items in English, whatever language was spoken. Reply with JSON only, no other text:\n"
            .'{"summary": "3 to 6 sentences: what the call was about and what came out of it", "decisions": ["each decision taken"], "action_items": ["Name: what they will do, and by when if said, or Not assigned: what needs doing when nobody took it"]}'."\n"
            ."Use empty lists when there were none. Never invent names, dates or numbers that were not said.\n\nTranscript:\n".$text;

        $answer  = (string) AskToAi::run($prompt, (string) config('chat.call_summary_model'), [], self::SUMMARY_TIMEOUT_SECONDS);
        $decoded = json_decode((string) Str::of($answer)->after('{')->beforeLast('}')->prepend('{')->append('}'), true);
        if (!is_array($decoded) || !filled($decoded['summary'] ?? null)) {
            throw new RuntimeException('The summary could not be written.');
        }

        return [
            'summary'      => (string) $decoded['summary'],
            'decisions'    => array_values(array_filter(array_map('strval', (array) ($decoded['decisions'] ?? [])))),
            'action_items' => array_values(array_filter(array_map('strval', (array) ($decoded['action_items'] ?? [])))),
        ];
    }

    /**
     * Only the staff who were in the call while it was recorded, never someone who left before Record or came after Stop.
     * They find it on the call in Verba Calls, unread until they open it; nothing is sent to a chat.
     */
    public function tellEveryoneRecorded(StaffCallRecording $recording): void
    {
        $userIds = $recording->peopleRecorded()->where('users.status', true)->pluck('users.id')->map(fn ($id) => (int) $id)->all();
        if ($userIds === []) {
            return;
        }

        $recording->markUnreadFor($userIds);
        User::whereIn('id', $userIds)->get()->each(fn (User $user) => BroadcastCallSummariesUpdate::dispatchFor($user, $recording));
    }
}
