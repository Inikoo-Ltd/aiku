<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 16:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Assistant;

use App\Actions\Chat\Staff\SendStaffMessage;
use App\Actions\Chat\Staff\StoreStaffConversation;
use App\Actions\Tasks\GetAikuAssistant;
use App\Events\StaffMessageSent;
use App\Models\Chat\StaffConversation;
use App\Models\Chat\StaffMessage;
use App\Models\Chat\VerbaQuestion;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Posts the one answer of a question, as the Aiku account. A private answer goes to the asker's own direct message with
 * Aiku, where only they read it. The row is locked, so two answers arriving together post once.
 */
class AnswerVerbaQuestion
{
    use AsAction;

    public const int MAX_LENGTH = 5000;

    public function handle(VerbaQuestion $question, string $text, bool $isPrivate, string $status = VerbaQuestion::STATUS_ANSWERED, ?string $failure = null): ?StaffMessage
    {
        $answer = DB::transaction(function () use ($question, $text, $isPrivate, $status, $failure) {
            $locked = VerbaQuestion::lockForUpdate()->find($question->id);
            if (!$locked || !in_array($locked->status, [VerbaQuestion::STATUS_WAITING, VerbaQuestion::STATUS_WORKING], true) || !$locked->message) {
                return null;
            }

            $asked     = $locked->message;
            $isDirect  = $asked->conversation->isBotDirect();
            $isPrivate = $isPrivate && !$isDirect;

            $answer = self::post(
                $locked,
                $isPrivate ? $this->directWith($locked) : $asked->conversation,
                $text,
                $isPrivate ? null : $asked->id
            );

            $locked->update([
                'status'            => $status,
                'failure'           => $failure,
                'is_private_answer' => $isPrivate,
                'answer_message_id' => $answer->id,
                'answered_at'       => $status === VerbaQuestion::STATUS_ANSWERED ? now() : null,
            ]);

            return $answer;
        });

        if ($answer) {
            self::announce($question->refresh());
        }

        return $answer;
    }

    /**
     * SendStaffMessage strips tags, so a typed < would take the rest of the message with it.
     */
    public static function post(VerbaQuestion $question, StaffConversation $conversation, string $text, ?int $parentId): StaffMessage
    {
        return SendStaffMessage::make()->handle($conversation, GetAikuAssistant::run($question->group_id), [
            'body'              => mb_substr(preg_replace('/<(?=\S)/', '< ', trim($text)), 0, self::MAX_LENGTH),
            'parent_id'         => $parentId,
            'verba_question_id' => $question->id,
            'language_id'       => $question->user->language_id,
        ]);
    }

    /**
     * Sends the asked message again, so its waiting line changes on every open screen.
     */
    public static function announce(VerbaQuestion $question): void
    {
        $messages = array_filter([$question->message, $question->is_private_answer ? $question->answer : null]);
        foreach ($messages as $message) {
            StaffMessageSent::dispatch($message->unsetRelation('question')->unsetRelation('verbaQuestion'), 'staff-message-updated');
        }
    }

    private function directWith(VerbaQuestion $question): StaffConversation
    {
        return StoreStaffConversation::run(GetAikuAssistant::run($question->group_id), ['user_ids' => [$question->user_id]]);
    }
}
