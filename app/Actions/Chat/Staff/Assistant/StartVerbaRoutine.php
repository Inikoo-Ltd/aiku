<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 16:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Assistant;

use App\Models\Chat\VerbaQuestion;
use App\Models\SysAdmin\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

/**
 * Trial for one person only (INI-460): starts their own Claude routine, which reads the question and answers it through
 * verba-questions-tool. It stays with the one person set on the server until Anthropic confirms that keys of staff
 * routines may be kept. Only the id of the question is sent, never what was written. When the routine does not start the
 * question simply waits in the inbox; our API is never used instead. Tried once: every call starts another session.
 */
class StartVerbaRoutine
{
    use AsAction;

    public string $jobQueue = 'urgent';
    public int $jobTimeout = 40;
    public int $jobTries = 1;

    public static function isFor(User $user): bool
    {
        $trial = config('services.verba_assistant.routine');

        return filled($trial['username']) && filled($trial['id']) && filled($trial['token']) && $user->username === $trial['username'];
    }

    public function handle(VerbaQuestion $question): bool
    {
        if ($question->route !== VerbaQuestion::ROUTE_OWN_ASSISTANT || !self::isFor($question->user)
            || !VerbaQuestion::whereKey($question->id)->where('status', VerbaQuestion::STATUS_WAITING)->whereNull('routine_started_at')->update(['routine_started_at' => now()])) {
            return false;
        }

        try {
            $response = Http::withToken(config('services.verba_assistant.routine.token'))
                ->withHeaders(['anthropic-version' => '2026-10-21'])
                ->connectTimeout(10)
                ->timeout(30)
                ->post('https://api.anthropic.com/v1/claude_code/routines/'.config('services.verba_assistant.routine.id').'/fire', [
                    'text' => 'Verba question '.$question->ulid,
                ]);
            $failure = $response->successful() ? null : (string) $response->status();
        } catch (Throwable $exception) {
            $failure = class_basename($exception);
        }

        if ($failure !== null) {
            Log::warning('Verba routine not started for question '.$question->id.': '.$failure);
            VerbaQuestion::whereKey($question->id)->update(['routine_started_at' => null]);
        }

        return $failure === null;
    }
}
