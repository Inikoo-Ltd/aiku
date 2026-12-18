<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 16:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Assistant;

use App\Models\Chat\StaffMessage;
use App\Models\Chat\VerbaQuestion;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The asker's own choice to show a private answer to everyone where they asked. Once, and only while they may still
 * write there. Never an API answer: it is private because the others may not be able to look the same things up.
 */
class ShareVerbaAnswer
{
    use AsAction;

    public function handle(VerbaQuestion $question): ?StaffMessage
    {
        $shared = DB::transaction(function () use ($question) {
            $locked = VerbaQuestion::lockForUpdate()->find($question->id);
            if (!$locked || !in_array($locked->route, [VerbaQuestion::ROUTE_OWN_ASSISTANT, VerbaQuestion::ROUTE_AGENT], true) || $locked->status !== VerbaQuestion::STATUS_ANSWERED || !$locked->is_private_answer || $locked->shared_message_id || !$locked->answer || !$locked->message) {
                return null;
            }

            $shared = AnswerVerbaQuestion::post($locked, $locked->message->conversation, $locked->answer->body, $locked->staff_message_id);
            $locked->update(['shared_message_id' => $shared->id, 'shared_at' => now()]);

            return $shared;
        });

        if ($shared) {
            AnswerVerbaQuestion::announce($question->refresh());
        }

        return $shared;
    }

    public function authorize(ActionRequest $request): bool
    {
        /** @var VerbaQuestion $question */
        $question = $request->route('verbaQuestion');

        return $question->user_id === $request->user()->id
            && (bool) $question->message?->conversation->canBeWrittenToBy($request->user());
    }

    /**
     * @return array{shared: bool}
     */
    public function asController(VerbaQuestion $verbaQuestion, ActionRequest $request): array
    {
        return ['shared' => $this->handle($verbaQuestion) !== null];
    }
}
