<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 18 Dec 2026 23:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Whatsapp;

use App\Actions\Helpers\Translations\DetectLanguageWithJev;
use App\Models\Chat\MetaChatMessage;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The WhatsApp side of what TranslateChatMessage does for website chats: the customer's
 * language is kept on the conversation, as WhatsApp messages are only translated when staff ask
 * and every WhatsApp chat was otherwise read as the shop's (before INI-766, English) language.
 */
class RecordWhatsappCustomerLanguage
{
    use AsAction;

    public int $jobTries = 1;

    public string $jobQueue = 'translate-chat';

    private const int MIN_LETTERS = 12;

    /**
     * Only what the customer typed: buttons, polls, shared contacts, places and our own
     * "Unsupported message" also fill message_text, and none of them is in the customer's language.
     * Every such message is read, as on website chats, so a customer who switches language is followed.
     */
    public static function isCandidate(MetaChatMessage $metaChatMessage): bool
    {
        return Arr::get($metaChatMessage->metadata, 'wa_type') === 'text'
            && preg_match_all('/\p{L}/u', (string) $metaChatMessage->message_text) >= self::MIN_LETTERS;
    }

    public function handle(int $metaChatMessageId): void
    {
        $message = MetaChatMessage::find($metaChatMessageId);
        $session = $message?->metaChatSession;

        if (!$session || !self::isCandidate($message)) {
            return;
        }

        $text     = trim((string) ($message->original_text ?? $message->message_text));
        $language = DetectLanguageWithJev::inConversation($text, $session);

        if (!$language) {
            return;
        }

        $message->updateQuietly([
            'original_language_id' => $message->original_language_id ?? $language->id,
            'original_text'        => $message->original_text ?: $text,
        ]);

        if ($session->active_user_language_id !== $language->id) {
            $session->update([
                'user_language_id'        => $language->id,
                'active_user_language_id' => $language->id,
            ]);
        }
    }
}
