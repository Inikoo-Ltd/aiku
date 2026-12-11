<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 30 Jun 2026 21:08:17 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\ChatSession;

use App\Actions\Fulfilment\PalletReturn\ImportPalletReturnFromAiOrderEmail;
use App\Actions\Helpers\Translations\DetectLanguageWithJev;
use App\Actions\Helpers\Translations\Translate;
use App\Enums\CRM\Livechat\ChatAssignmentStatusEnum;
use App\Enums\CRM\Livechat\ChatChannelEnum;
use App\Events\BroadcastRealtimeChat;
use App\Models\Chat\ChatMessage;
use App\Models\Chat\ChatMessageTranslation;
use App\Models\Chat\ChatSession;
use App\Models\Helpers\Language;
use Illuminate\Support\Facades\Log;
use Lorisleiva\Actions\Concerns\AsAction;
use Sentry\Laravel\Facade as Sentry;
use Throwable;

class TranslateChatMessage
{
    use AsAction;

    public int $jobTimeout = 300;
    public int $jobTries = 1;
    public string $jobQueue = 'translate-chat';

    public function handle(
        int $messageId,
        ?int $targetLanguageId = null,
        ?string $requestFrom = null
    ): void {
        $message = ChatMessage::find($messageId);

        if (!$message) {
            Log::warning('Message not found', ['id' => $messageId]);

            return;
        }

        if (empty($message->original_text) && empty($message->message_text)) {
            return;
        }

        $textToProcess = (string)($message->original_text ?? $message->message_text ?? '');
        if (trim($textToProcess) === '') {
            return;
        }
        $session = $message->chatSession;

        $writtenNow = $this->writtenNow($message, $session, $textToProcess);

        $this->detectOriginalLanguage($message, $writtenNow !== '' ? $writtenNow : $textToProcess);

        if ($this->isUserMessage($message) && $message->original_language_id && $this->mayMoveSessionLanguage($session, $writtenNow, $textToProcess)) {
            $this->updateSessionLanguage($session, $message->original_language_id);
        }

        $targetLangId = $this->determineTargetLanguage(
            $message,
            $session,
            $targetLanguageId
        );


        if (!$targetLangId) {
            return;
        }

        if ($message->original_language_id === $targetLangId) {
            return;
        }

        if ($message->isFromAgent() && !$message->original_language_id) {
            return;
        }

        $this->performTranslation($message, $textToProcess, $targetLangId, $requestFrom);
    }

    /**
     *
     */
    protected function isUserMessage(ChatMessage $message): bool
    {
        return $message->isFromUser() || $message->isFromGuest();
    }

    /**
     * A tax number, an order reference or "ok" says nothing about the customer's language, and
     * whatever a mail client left around it decided instead: "Nip:7011323360" plus a Turkish
     * reply header turned a Polish conversation Turkish, and the agent's next email went out
     * in Turkish. Such a message is still translated; it only no longer moves the conversation.
     */
    protected function hasEnoughWordsToSetLanguage(string $text): bool
    {
        // ponytail: 12 letters ~ two short words; raise it if one-word replies still flip conversations
        return preg_match_all('/\p{L}/u', $text) >= 12;
    }

    /**
     * An email reply carries the thread under it, and the quote decides the language as much as the
     * reply does: a carrier's Slovak reply quoting our request with a Romanian delivery address was
     * read as Romanian on a Romanian shop (HELP-5251), and the agent's Slovak answer went out in
     * Romanian. A reply with nothing above the quote does not move the conversation.
     */
    protected function writtenNow(ChatMessage $message, ChatSession $session, string $text): string
    {
        if ($session->channel !== ChatChannelEnum::EMAIL || !$this->isUserMessage($message)) {
            return $text;
        }

        if (preg_match(self::QUOTE_START, $text, $match, PREG_OFFSET_CAPTURE)) {
            $text = substr($text, 0, $match[0][1]);
        }

        return ImportPalletReturnFromAiOrderEmail::withoutQuotedText($text);
    }

    /**
     * Quote starts the shared order-email cut does not know: a forward banner ("---------- Forwarded
     * message ---------", which left alone is read as English), and the Czech, Slovak and Romanian
     * headers ("Od: / Komu:", "De la: / Trimis:") our carriers and customers reply under.
     */
    private const string QUOTE_START = '/^[ \t]*(-{2,}[^\n]{3,60}?-{2,}[ \t]*$|\**[ \t]*(Od|De la)[ \t]*:\**[^\n]*\n[ \t]*\**[ \t]*(Komu|Odoslan\S*|Odeslán\S*|Dátum|Datum|Trimis|Către|Catre|Data)[ \t]*:)/imu';

    /**
     * A conversation with no language yet takes the whole email's when nothing was written above
     * the quote (a bare forward), or the agent's replies would go out untranslated.
     */
    protected function mayMoveSessionLanguage(ChatSession $session, string $writtenNow, string $text): bool
    {
        if ($this->hasEnoughWordsToSetLanguage($writtenNow)) {
            return true;
        }

        return !$session->active_user_language_id && !$session->user_language_id && $this->hasEnoughWordsToSetLanguage($text);
    }

    protected function detectOriginalLanguage(ChatMessage $message, string $text): void
    {
        if ($message->original_language_id) {
            return;
        }

        $language = $this->detectLanguageCode($text, $message->chatSession);

        if ($language) {
            $message->update(['original_language_id' => $language->id]);
        }
    }

    /**
     *
     */
    protected function updateSessionLanguage(ChatSession $session, int $languageId): void
    {
        if ($session->active_user_language_id !== $languageId) {
            $session->update([
                'user_language_id'        => $languageId,
                'active_user_language_id' => $languageId
            ]);
        }
    }

    /**
     *
     */
    protected function determineTargetLanguage(ChatMessage $message, ChatSession $session, ?int $explicitTargetId): ?int
    {
        if ($explicitTargetId) {
            return $explicitTargetId;
        }

        if ($this->isUserMessage($message)) {
            $activeAgent = $session->assignments()
                ->where('status', ChatAssignmentStatusEnum::ACTIVE)
                ->latest()
                ->first()
                ?->chatAgent;

            if ($activeAgent && $activeAgent->language_id) {
                return $activeAgent->language_id;
            }

            if ($session->agent_language_id) {
                return $session->agent_language_id;
            }

            return Language::where('code', 'en')->value('id');
        }


        if ($message->isFromAgent()) {
            return $session->active_user_language_id
                ?? $session->user_language_id;
        }

        return null;
    }

    /**
     *
     */
    protected function performTranslation(ChatMessage $message, string $text, int $targetLangId, ?string $requestFrom = null): void
    {
        $targetLang   = Language::find($targetLangId);
        $originalLang = Language::find($message->original_language_id);

        if (!$targetLang) {
            return;
        }

        $targetCode = (string)($targetLang->code ?? '');
        $sourceCode = (string)($originalLang?->code ?? DetectLanguageWithJev::translationSourceWhenUnknown($message->chatSession, $targetCode)?->code ?? 'en');

        if ($targetCode === '') {
            return;
        }

        $translatedText = $this->performTranslationHelper($text, $sourceCode, $targetCode, $this->translationDriver($message));

        if ($translatedText && $translatedText !== $text) {
            ChatMessageTranslation::updateOrCreate(
                [
                    'chat_message_id'    => $message->id,
                    'target_language_id' => $targetLang->id,
                ],
                [
                    'translated_text' => $translatedText
                ]
            );

            if (!in_array($requestFrom, ['translate-session', 'translate-single'])) {
                $message->update(['message_text' => $translatedText]);
            }

            if ($requestFrom !== 'translate-session') {
                BroadcastRealtimeChat::dispatch($message);
            }
        }
    }


    private function detectLanguageCode(string $text, ChatSession $session): ?Language
    {
        if (mb_strlen(trim($text)) <= 3) {
            return null;
        }

        try {
            /** @var \App\Models\Helpers\Language|null $language */
            return DetectLanguageWithJev::inConversation($text, $session);
        } catch (Throwable $e) {
            Log::error($e->getMessage());
            Sentry::captureException($e);

            return null;
        }
    }


    /**
     * Nobody waits on an email, so it can take the cheap model checked by Jev; live website chat
     * goes straight to the default driver.
     */
    public function translationDriver(ChatMessage $message): ?string
    {
        return $message->chatSession?->channel === ChatChannelEnum::EMAIL ? 'email' : null;
    }

    private function performTranslationHelper(string $text, string $sourceCode, string $targetCode, ?string $translationDriver = null): ?string
    {
        try {
            $sourceCode = strtolower(trim($sourceCode));
            $targetCode = strtolower(trim($targetCode));

            if (trim($text) === '' || $sourceCode === $targetCode) {
                return $text;
            }

            if ($sourceCode === '' || $targetCode === '') {
                return $text;
            }

            $languageFrom = Language::where('code', $sourceCode)->first();
            $languageTo   = Language::where('code', $targetCode)->first();

            if (!$languageFrom || !$languageTo) {
                Log::warning('Language not found', [
                    'from' => $sourceCode,
                    'to'   => $targetCode,
                ]);

                return $text;
            }

            return Translate::run($text, $languageFrom, $languageTo, $translationDriver);
        } catch (Throwable $e) {
            Sentry::captureException($e);

            return $text;
        }
    }
}
