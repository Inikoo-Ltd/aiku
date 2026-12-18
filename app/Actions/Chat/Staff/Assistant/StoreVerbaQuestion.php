<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 16:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Assistant;

use App\Models\Chat\StaffMessage;
use App\Models\Chat\VerbaAgent;
use App\Models\Chat\VerbaQuestion;
use App\Models\SysAdmin\User;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Turns a message a person sent to @Aiku into a question (INI-460). Called only where a person sends with their own
 * hands (the Verba box and the mobile app), never from SendStaffMessage::handle(): task lines, forwarded customer text,
 * MCP sends and the assistant's own answers go through that and must never raise a question.
 */
class StoreVerbaQuestion
{
    use AsAction;

    public const string MENTION = '/(?<![\pL\pN._@-])@aiku(?![\pL\pN_-]|\.[\pL\pN])/iu';

    public function handle(StaffMessage $message, User $asker): ?VerbaQuestion
    {
        if ($message->user_id !== $asker->id || $message->isVoice() || trim($message->body) === '') {
            return null;
        }
        $agent = $asker->status && !$asker->is_bot ? VerbaAgent::mentionedIn($message->body, $asker->group_id, $message->staff_conversation_id) : null;
        if (!$agent && !$message->conversation->isBotDirect() && !preg_match(self::MENTION, $message->body)) {
            return null;
        }

        $route = match (true) {
            $agent !== null                       => VerbaQuestion::ROUTE_AGENT,
            $message->conversation->isBotDirect() => VerbaQuestion::routeInAikuChat($asker),
            default                               => VerbaQuestion::routeFor($asker),
        };
        if ($route === null) {
            return null;
        }

        $question = VerbaQuestion::createOrFirst(
            ['staff_message_id' => $message->id],
            [
                'group_id'       => $asker->group_id,
                'user_id'        => $asker->id,
                'route'          => $route,
                'status'         => VerbaQuestion::STATUS_WAITING,
                'verba_agent_id' => $agent?->id,
            ]
        );

        if ($question->wasRecentlyCreated) {
            $message->setRelation('question', $question);
            if ($route === VerbaQuestion::ROUTE_API) {
                AnswerVerbaQuestionWithApi::dispatch($question);
            } elseif ($route === VerbaQuestion::ROUTE_AGENT) {
                AnswerVerbaQuestion::announce($question);
                ExpireVerbaAgentQuestion::dispatch($question)->delay(now()->addMinutes(VerbaQuestion::AGENT_WAIT_MINUTES));
            } else {
                AnswerVerbaQuestion::announce($question);
                if (StartVerbaRoutine::isFor($asker)) {
                    StartVerbaRoutine::dispatch($question);
                }
            }
        }

        return $question;
    }
}
