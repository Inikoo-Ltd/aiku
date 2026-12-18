<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 17 Dec 2026 17:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Assistant;

use App\Models\Chat\ChatAiRun;
use App\Models\Chat\VerbaQuestion;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Tells the asker when no agent answered in time (INI-460), so nobody waits on a routine that is paused or out of usage.
 * An answer that arrives first wins: AnswerVerbaQuestion posts only while the question still waits.
 */
class ExpireVerbaAgentQuestion
{
    use AsAction;

    public function handle(VerbaQuestion $question): void
    {
        if ($question->route !== VerbaQuestion::ROUTE_AGENT) {
            return;
        }

        AnswerVerbaQuestion::run($question, __('Sorry, I could not answer this. Please ask me again.'), true, VerbaQuestion::STATUS_FAILED, 'timeout');
        VerbaQuestion::whereKey($question->id)->where('status', VerbaQuestion::STATUS_WAITING)->update(['status' => VerbaQuestion::STATUS_FAILED, 'failure' => 'timeout']);

        if ($question->chat_ai_run_id) {
            ChatAiRun::find($question->chat_ai_run_id)?->finishWith('answered', 'verba', 0, null);
        }
    }
}
