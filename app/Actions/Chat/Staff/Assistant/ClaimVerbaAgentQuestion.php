<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 17 Dec 2026 17:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Assistant;

use App\Models\Chat\VerbaQuestion;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Gives the next Verba agents run its one question (INI-460) and returns the one-time code that run gets as its fire
 * text. Runs share one account and cannot be told apart, so the code is the only thing that ties a run to a question:
 * verba-agent-tool works with nothing else, and a run never learns the code of another. What was looked up as one
 * person can then never be in the model's context while another person is answered. Only its hash is kept.
 */
class ClaimVerbaAgentQuestion
{
    use AsObject;

    public const int CODE_LENGTH = 48;

    private const int TRIES = 20;

    public function handle(int $groupId): ?string
    {
        for ($try = 0; $try < self::TRIES; $try++) {
            $question = VerbaQuestion::waitingForAgents($groupId)->notClaimedByAgentRun()->whereHas('agent')
                ->with(['user', 'message.conversation.participants'])->oldest('id')->first();
            if (!$question) {
                return null;
            }

            if (!self::canBeWorked($question)) {
                VerbaQuestion::whereKey($question->id)->where('status', VerbaQuestion::STATUS_WAITING)
                    ->update(['status' => VerbaQuestion::STATUS_FAILED, 'failure' => 'unreadable']);
                AnswerVerbaQuestion::announce($question->refresh());

                continue;
            }

            $code = Str::random(self::CODE_LENGTH);
            if (VerbaQuestion::whereKey($question->id)->where('status', VerbaQuestion::STATUS_WAITING)->notClaimedByAgentRun()
                ->update(['opened_at' => now(), 'agent_run_hash' => self::hash($code)])) {
                return $code;
            }
        }

        return null;
    }

    /**
     * No run started for this code, so its question goes back to wait for the next start.
     */
    public function release(string $code): void
    {
        VerbaQuestion::where('agent_run_hash', self::hash($code))->where('status', VerbaQuestion::STATUS_WAITING)
            ->update(['opened_at' => null, 'agent_run_hash' => null, 'chat_ai_run_id' => null, 'routine_started_at' => null]);
    }

    /**
     * The asker left, lost the chat or deleted the message: nobody is there to read an answer.
     */
    public static function canBeWorked(VerbaQuestion $question): bool
    {
        $message = $question->message;

        return $question->user->status && $message !== null && $message->isReadableBy($question->user) && $message->conversation->isActiveParticipant($question->user);
    }

    public static function hash(string $code): string
    {
        return hash('sha256', $code);
    }
}
