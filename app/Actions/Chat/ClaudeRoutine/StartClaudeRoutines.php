<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Dec 2026 00:10:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\ClaudeRoutine;

use App\Actions\Chat\Staff\Assistant\ClaimVerbaAgentQuestion;
use App\Enums\CRM\Livechat\ChatAiRunKindEnum;
use App\Enums\CRM\Livechat\ClaudeRoutineJobEnum;
use App\Models\Chat\ChatAiRun;
use App\Models\Chat\ClaudeRoutine;
use App\Models\Chat\VerbaQuestion;
use App\Models\SysAdmin\Group;
use Illuminate\Console\Command;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Nightwatch\Facades\Nightwatch;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Starts the Claude routine of each customer service job that is on, within its hours, when it has a
 * chat to work (INI-621). With nothing to work, or the job off, Claude is never called and no account
 * usage is spent. When several accounts share a job, the one started longest ago goes next;
 * accounts that help on Mondays join normal CS then, unless it is off on every account.
 *
 * Claude has no idempotency key, so a start that may have happened (a timeout, 408, 5xx) is never sent
 * again: it counts as started and the job waits out its gap. A start Claude refused did not happen,
 * so the next account may go at once; the refused one waits (429, or 400 when it is paused on
 * claude.ai) or stops until it is switched on again or gets a new key.
 *
 * A Verba agents run works one question: the start takes it and sends the run its one-time code as
 * the fire text, and gives it back when every account refused.
 */
class StartClaudeRoutines
{
    use AsAction;

    public string $commandSignature = 'chat:start-claude-routines';

    public const string URL = 'https://api.anthropic.com/v1/claude_code/routines/%s/fire';

    public const string API_VERSION = '2023-06-01';

    public const int DEFAULT_RETRY_SECONDS = 300;

    public const int MAX_RETRY_SECONDS = 3600;

    public const int PAUSED_RETRY_SECONDS = 1800;

    /**
     * Answers that mean nothing started, besides 400 and 429. Any other, a 408 too, may have started.
     */
    public const array REFUSED = [401, 403, 404];

    /**
     * The command runs at about the same second each minute, so a gap is due a little early.
     */
    public const int SLACK_SECONDS = 30;

    /**
     * @return list<string> what was started, as "job on account"
     */
    public function handle(): array
    {
        return ClaudeRoutine::all()
            ->groupBy(fn (ClaudeRoutine $routine) => $routine->group_id.':'.$routine->job->value)
            ->map(fn (Collection $routines) => rescue(fn () => $this->startJob($routines->first()->job, $routines)))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, ClaudeRoutine>  $routines
     */
    private function startJob(ClaudeRoutineJobEnum $job, Collection $routines): ?string
    {
        $gap  = $job->gapMinutes(now());
        $last = $routines->max('last_started_at');

        if ($gap === null || $last?->gt(now()->subMinutes($gap)->addSeconds(self::SLACK_SECONDS))) {
            return null;
        }

        $mondayHelp = $job === ClaudeRoutineJobEnum::NORMAL && ClaudeRoutineJobEnum::isMondayBacklog(now()) && $routines->contains('is_on', true);

        $ready = $routines
            ->filter(fn (ClaudeRoutine $routine) => ($routine->is_on || ($mondayHelp && $routine->helps_on_mondays)) && !$routine->stopped_at && !$routine->retry_after_at?->isFuture())
            ->sortBy(fn (ClaudeRoutine $routine) => $routine->last_started_at?->getTimestamp() ?? 0);

        if ($ready->isEmpty() || !HasClaudeRoutineWork::run(Group::findOrFail($routines->first()->group_id), $job)) {
            return null;
        }

        $runCode = null;
        if ($job === ClaudeRoutineJobEnum::VERBA_AGENTS) {
            $runCode = ClaimVerbaAgentQuestion::run($routines->first()->group_id);
            if ($runCode === null) {
                return null;
            }
        }

        $kind = ChatAiRunKindEnum::startedByAiku($job);

        foreach ($ready as $routine) {
            if (!$this->claim($routine)) {
                break;
            }

            $run = $kind ? $this->openRun($routine, $kind, $runCode) : null;

            if ($this->start($routine, $run && $runCode === null ? $this->finishText($run) : $runCode)) {
                return $job->value.' on '.$routine->account;
            }

            $run?->delete();
        }

        if ($runCode !== null) {
            ClaimVerbaAgentQuestion::make()->release($runCode);
        }

        return null;
    }

    /**
     * The run of a job without start_run, saved before the start so the routine is told its id; a Verba
     * agents run is found through its question instead, as its fire text is only the question's code.
     */
    private function openRun(ClaudeRoutine $routine, ChatAiRunKindEnum $kind, ?string $runCode): ChatAiRun
    {
        $run = ChatAiRun::create([
            'group_id'         => $routine->group_id,
            'kind'             => $kind,
            'account'          => $routine->account,
            'started_at'       => now(),
            'last_activity_at' => now(),
        ]);

        if ($runCode !== null) {
            VerbaQuestion::where('agent_run_hash', ClaimVerbaAgentQuestion::hash($runCode))
                ->update(['chat_ai_run_id' => $run->id, 'routine_started_at' => now()]);
        }

        return $run;
    }

    private function finishText(ChatAiRun $run): string
    {
        [$tool, $what] = $run->kind === ChatAiRunKindEnum::AIKU_CHAT
            ? ['verba-questions-tool', 'questions you answered']
            : ['fulfilment-order-email-tool', 'emails you sent a reading of'];
        return "aiku saved this run as run $run->id. Do your work as your instructions say. As your very last step, also when there was nothing to do, "
            ."count this run's tokens: ".ChatAiRun::countTokensGuide()
            ."\n\nThen call $tool once with finish_run=$run->id, results = how many $what (0 if none), and tokens (leave tokens out if counting failed).";
    }

    /**
     * @return bool whether the routine started, or may have
     */
    private function start(ClaudeRoutine $routine, ?string $text = null): bool
    {
        $before = $routine->last_started_at;

        try {
            $response = Http::withToken($routine->api_key)
                ->withHeaders(['anthropic-version' => self::API_VERSION])
                ->withoutRedirecting()
                ->connectTimeout(10)
                ->timeout(30)
                ->send('POST', sprintf(self::URL, $routine->trigger_id), $text === null ? [] : ['json' => ['text' => $text]]);
        } catch (DecryptException) {
            return $this->refused($routine, $before, __('The saved key cannot be read. Enter it again.'), ['stopped_at' => now()]);
        } catch (ConnectionException) {
            return $this->unclear($routine, __('Claude did not answer. It may have started, so it was not tried again.'));
        }

        return match (true) {
            $response->successful()            => $this->started($routine, $response),
            $response->tooManyRequests() => $this->refused($routine, $before, __('Claude refused: too many starts, or the account has no usage left.'), [
                'retry_after_at' => now()->addSeconds($this->retrySeconds($response)),
            ]),
            $response->badRequest() => $this->refused($routine, $before, __('Claude refused: the routine is paused, or Claude changed how routines are started.'), [
                'retry_after_at' => now()->addSeconds(self::PAUSED_RETRY_SECONDS),
            ]),
            in_array($response->status(), self::REFUSED, true) => $this->refused($routine, $before, $this->reason($response->status()), ['stopped_at' => now()]),
            default                  => $this->unclear($routine, __('Claude answered with error :status. It may have started, so it was not tried again.', ['status' => $response->status()])),
        };
    }

    /**
     * Takes the start before calling Claude, unless the routine changed since it was read: somebody
     * saved it, or another run of this command got there first. Then the job starts nothing at all,
     * not even on another account, or both runs would start one.
     */
    private function claim(ClaudeRoutine $routine): bool
    {
        return ClaudeRoutine::whereKey($routine->id)
            ->where('is_on', $routine->is_on)
            ->where('helps_on_mondays', $routine->helps_on_mondays)
            ->whereNull('stopped_at')
            ->where('last_started_at', $routine->getRawOriginal('last_started_at'))
            ->where(fn ($query) => $query->whereNull('retry_after_at')->orWhere('retry_after_at', '<=', now()))
            ->where('trigger_id', $routine->trigger_id)
            ->where('api_key_set_at', $routine->getRawOriginal('api_key_set_at'))
            ->toBase()
            ->update(['last_started_at' => now()]) === 1;
    }

    private function started(ClaudeRoutine $routine, Response $response): bool
    {
        $url = (string) $response->json('claude_code_session_url');

        $this->record($routine, [
            'last_session_url' => Str::startsWith($url, 'https://claude.ai/') ? Str::limit($url, 255, '') : null,
            'last_error'       => null,
            'last_error_at'    => null,
            'retry_after_at'   => null,
        ]);

        return true;
    }

    private function unclear(ClaudeRoutine $routine, string $error): bool
    {
        $this->record($routine, ['last_session_url' => null, 'last_error' => $error, 'last_error_at' => now()]);

        return true;
    }

    /**
     * @param  array<string, mixed>  $until
     */
    private function refused(ClaudeRoutine $routine, mixed $before, string $error, array $until): bool
    {
        $this->record($routine, ['last_started_at' => $before, 'last_error' => $error, 'last_error_at' => now(), ...$until]);

        return false;
    }

    /**
     * Straight to the row, so starts leave no history; skipped when a new key was saved meanwhile.
     *
     * @param  array<string, mixed>  $values
     */
    private function record(ClaudeRoutine $routine, array $values): void
    {
        ClaudeRoutine::whereKey($routine->id)
            ->where('api_key_set_at', $routine->getRawOriginal('api_key_set_at'))
            ->toBase()
            ->update($values);
    }

    private function retrySeconds(Response $response): int
    {
        $seconds = (int) $response->header('Retry-After');

        return $seconds > 0 ? min($seconds, self::MAX_RETRY_SECONDS) : self::DEFAULT_RETRY_SECONDS;
    }

    private function reason(int $status): string
    {
        return match ($status) {
            401, 403 => __('Claude refused the key. Make a new one on claude.ai and enter it here.'),
            404      => __('Claude cannot find this routine. Check its ID.'),
            default  => __('Claude refused with error :status.', ['status' => $status]),
        };
    }

    public function asCommand(Command $command): int
    {
        Nightwatch::dontSample();

        $started = $this->handle();

        $command->info($started ? 'Started '.implode(', ', $started) : 'Nothing to start');

        return 0;
    }
}
