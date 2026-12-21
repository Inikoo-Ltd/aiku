<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Whatsapp;

use App\Actions\Chat\ChatSession\IsChatStaffed;
use App\Actions\Chat\ChatSession\SendOutOfHoursReply;
use App\Actions\Chat\MetaChatSession\SendMetaChatGreeting;
use App\Actions\CRM\ShoppingAssistant\AskShoppingAssistant;
use App\Actions\CRM\ShoppingAssistant\GetShoppingAssistantSettings;
use App\Actions\CRM\ShoppingAssistant\StartShoppingAssistantConversation;
use App\Enums\CRM\Livechat\ChatSenderTypeEnum;
use App\Enums\CRM\Livechat\ChatSessionStatusEnum;
use App\Enums\CRM\ShoppingAssistant\ShoppingAssistantAnswerKindEnum;
use App\Enums\CRM\ShoppingAssistant\ShoppingAssistantConversationStatusEnum;
use App\Enums\CRM\ShoppingAssistant\ShoppingAssistantEntryPointEnum;
use App\Models\Chat\MetaChatMessage;
use App\Models\Chat\MetaChatSession;
use App\Models\CRM\Customer;
use App\Models\CRM\ShoppingAssistant\ShoppingAssistantConversation;
use App\Models\CRM\ShoppingAssistant\ShoppingAssistantMessage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

/**
 * Out of hours, a wholesale customer's WhatsApp question that Merlin can answer for sure from what
 * aiku holds (their own order and its tracking, stock, product documents, dispatch times) is
 * answered at once; everything else gets the fixed closed message as before, and INI-610 keeps
 * the window open for the team. Merlin runs with the WhatsApp tools only (look-ups, nothing that
 * acts), and only for a number that belongs to exactly one customer of the shop.
 *
 * Sent only when the answer is a tool answer or a cited shop answer with no offer of a person and
 * no flag we do not know is harmless: a not-sure Merlin is the closed message, never an offer of a
 * person nobody can take up at night. Two answers and three model runs a wait at most; a thanks
 * after a Merlin answer gets nothing back; a customer who asked Merlin on
 * the website in the last day gets the closed message. A burst of messages is answered once, after
 * the last one: a job that finds a newer message, or another job still at work, comes back
 * later instead of answering. Only a customer still waiting on us is asked (the turn reading
 * INI-610 reads: never thanks, information or another business's auto-reply). Any failure falls
 * back to the closed message, so nobody is left with nothing.
 */
class AnswerWhatsappWithMerlin
{
    use AsAction;

    public string $jobQueue = 'urgent';

    public int $jobTimeout = 150;

    public int $jobTries = 1;

    public const string SETTING = 'chat.whatsapp_merlin';

    public const string SENT_KEY = 'merlin_answered_at';

    public const string ANSWERS_KEY = 'merlin_answers';

    public const string CONVERSATION_KEY = 'merlin_conversation_id';

    public const string READ_UP_TO_KEY = 'merlin_read_up_to';

    public const string ATTEMPTS_KEY = 'merlin_attempts';

    public const int DELAY_SECONDS = 20;

    private const int MAX_ANSWERS = 2;

    private const int MAX_ATTEMPTS = 3;

    /**
     * Merlin does not see what staff wrote, so a chat they took part in this recently is left to
     * them: the replay of 30 Nov got both of its wrong answers in such chats.
     */
    public const int STAFF_CONVERSATION_DAYS = 7;

    private const array SENDABLE_KINDS = [ShoppingAssistantAnswerKindEnum::TOOL, ShoppingAssistantAnswerKindEnum::SHOP_ANSWER];

    private const array HARMLESS_FLAGS = ['numbers_rewritten'];

    public static function shouldTry(MetaChatSession $metaChatSession): bool
    {
        $shop     = $metaChatSession->shop;
        $customer = $metaChatSession->customer;
        $website  = $shop?->website;

        if (!config('chat.out_of_hours_reply')
            || !$shop
            || !data_get($shop->settings, self::SETTING)
            || !$customer
            || !$website
            || $customer->shop_id !== $shop->id
            || $metaChatSession->is_spam
            || $metaChatSession->is_rubbish
            || $metaChatSession->status === ChatSessionStatusEnum::CLOSED
            || $metaChatSession->last_agent_message_at?->gt(now()->subDays(self::STAFF_CONVERSATION_DAYS))
            || IsChatStaffed::run($shop)
            || SendOutOfHoursReply::holidayMessage($shop) !== null) {
            return false;
        }

        $latest = self::latestCustomerMessage($metaChatSession);

        return $latest
            && !data_get($latest->metadata, 'auto_reply')
            && KeepWhatsappWindowOpen::tappedButton($latest->metadata) === null
            && count(self::answersThisWait($metaChatSession)) < self::MAX_ANSWERS
            && count(self::answersThisWait($metaChatSession, self::ATTEMPTS_KEY)) < self::MAX_ATTEMPTS
            && self::ownsThePhone($metaChatSession, $customer)
            && !self::askedMerlinOnTheWebsite($customer)
            && GetShoppingAssistantSettings::run($website, $customer, true) !== null;
    }

    public function handle(MetaChatSession $metaChatSession): bool
    {
        $lock = Cache::lock('whatsapp-merlin:'.$metaChatSession->id, $this->jobTimeout);

        if (!$lock->get()) {
            self::later($metaChatSession);

            return false;
        }

        try {
            return $this->answer($metaChatSession->refresh());
        } finally {
            $lock->release();
        }
    }

    private function answer(MetaChatSession $metaChatSession): bool
    {
        $latest = self::latestCustomerMessage($metaChatSession);

        if (!$latest
            || $latest->id <= (int) data_get($metaChatSession->metadata, self::READ_UP_TO_KEY)
            || ($metaChatSession->last_agent_message_at && $metaChatSession->last_agent_message_at->gte($latest->created_at))) {
            return false;
        }

        if ($latest->created_at->gt(now()->subSeconds(self::DELAY_SECONDS - 2))) {
            self::later($metaChatSession);

            return false;
        }

        $this->remember($metaChatSession, [self::READ_UP_TO_KEY => $latest->id]);

        try {
            if (KeepWhatsappWindowOpen::customerIsDone($metaChatSession) && self::answersThisWait($metaChatSession)) {
                return false;
            }

            if (!self::shouldTry($metaChatSession) || KeepWhatsappWindowOpen::customerIsDone($metaChatSession)) {
                return $this->closedMessage($metaChatSession);
            }

            $conversation = $this->conversation($metaChatSession);
            $this->remember($metaChatSession, [
                self::CONVERSATION_KEY => $conversation->id,
                self::ATTEMPTS_KEY     => [...self::answersThisWait($metaChatSession, self::ATTEMPTS_KEY), now()->toISOString()],
            ]);
            $result       = AskShoppingAssistant::make()->handle($conversation, $this->customerWrote($metaChatSession));
            $metaChatSession->refresh();

            if ($metaChatSession->last_agent_message_at && $metaChatSession->last_agent_message_at->gte($latest->created_at)) {
                return false;
            }

            if (self::latestCustomerMessage($metaChatSession)?->id !== $latest->id) {
                self::later($metaChatSession);

                return false;
            }

            if (!self::isSendable($result['message'], $result['reply'], self::showedProducts($result['groups']))) {
                return $this->closedMessage($metaChatSession);
            }

            $answers = self::answersThisWait($metaChatSession);
            $text    = ($answers ? '' : __("Our office is closed, but I will help you as much as I can. I'm an automated assistant.", [], $conversation->fresh()->language_code)."\n\n").trim($result['reply']);

            if (!SendMetaChatGreeting::run($metaChatSession, $text, self::SENT_KEY, false)) {
                return $this->closedMessage($metaChatSession);
            }

            $this->remember($metaChatSession, [self::ANSWERS_KEY => [...$answers, now()->toISOString()]]);

            return true;
        } catch (Throwable $exception) {
            report($exception);

            return $this->closedMessage($metaChatSession);
        }
    }

    /**
     * A job that ran out of time or crashed still leaves the customer the closed message.
     */
    public function jobFailed(Throwable $exception, MetaChatSession $metaChatSession): void
    {
        $this->closedMessage($metaChatSession->refresh());
    }

    private static function later(MetaChatSession $metaChatSession): void
    {
        self::dispatch($metaChatSession)->delay(now()->addSeconds(self::DELAY_SECONDS));
    }

    /**
     * @param  array<string, iterable<mixed>>  $groups
     */
    public static function showedProducts(array $groups): bool
    {
        return collect($groups)->contains(fn ($products) => collect($products)->isNotEmpty());
    }

    public static function isSendable(ShoppingAssistantMessage $message, string $reply, bool $showedProducts = false): bool
    {
        return trim($reply) !== ''
            && !$showedProducts
            && $message->hand_over_offer === null
            && in_array($message->answer_kind, self::SENDABLE_KINDS, true)
            && array_diff((array) $message->flags, self::HARMLESS_FLAGS) === [];
    }

    private function closedMessage(MetaChatSession $metaChatSession): bool
    {
        return SendOutOfHoursReply::make()->handle($metaChatSession, null, true);
    }

    private function conversation(MetaChatSession $metaChatSession): ShoppingAssistantConversation
    {
        $conversation = ShoppingAssistantConversation::where('id', data_get($metaChatSession->metadata, self::CONVERSATION_KEY))
            ->where('customer_id', $metaChatSession->customer_id)
            ->where('entry_point', ShoppingAssistantEntryPointEnum::WHATSAPP)
            ->where('status', ShoppingAssistantConversationStatusEnum::OPEN)
            ->whereNull('wiped_at')
            ->first();

        return $conversation ?? StartShoppingAssistantConversation::run($metaChatSession->customer, ShoppingAssistantEntryPointEnum::WHATSAPP);
    }

    /**
     * What the customer wrote since our last reply, by a person or by Merlin.
     */
    private function customerWrote(MetaChatSession $metaChatSession): string
    {
        $since = collect([$metaChatSession->last_agent_message_at, ...array_map(fn ($at) => Carbon::parse($at), self::answersThisWait($metaChatSession))])->filter()->max();

        return $metaChatSession->messages()
            ->whereIn('sender_type', [ChatSenderTypeEnum::GUEST->value, ChatSenderTypeEnum::USER->value])
            ->when($since, fn ($query) => $query->where('created_at', '>', $since))
            ->orderBy('id')
            ->pluck('message_text')
            ->map(fn ($text) => trim((string) $text))
            ->filter()
            ->join("\n\n");
    }

    /**
     * @return array<int, string>
     */
    private static function answersThisWait(MetaChatSession $metaChatSession, string $key = self::ANSWERS_KEY): array
    {
        $answered = $metaChatSession->last_agent_message_at;

        return array_values(array_filter(
            (array) data_get($metaChatSession->metadata, $key, []),
            fn ($at) => !$answered || Carbon::parse($at)->gt($answered)
        ));
    }

    private static function latestCustomerMessage(MetaChatSession $metaChatSession): ?MetaChatMessage
    {
        return $metaChatSession->messages()
            ->whereIn('sender_type', [ChatSenderTypeEnum::GUEST->value, ChatSenderTypeEnum::USER->value])
            ->latest('id')
            ->first(['id', 'metadata', 'created_at']);
    }

    /**
     * Merlin shows order data only to its owner: a number two customers of the shop share could be
     * either of them, so it is not answered.
     */
    public static function ownsThePhone(MetaChatSession $metaChatSession, Customer $customer): bool
    {
        $digits = preg_replace('/\D/', '', (string) $metaChatSession->phone_number);

        return $digits !== ''
            && preg_replace('/\D/', '', (string) $customer->phone) === $digits
            && Customer::where('shop_id', $customer->shop_id)->whereRaw("regexp_replace(phone, '\\D', '', 'g') = ?", [$digits])->count() === 1;
    }

    private static function askedMerlinOnTheWebsite(Customer $customer): bool
    {
        return ShoppingAssistantConversation::where('customer_id', $customer->id)
            ->where('entry_point', '!=', ShoppingAssistantEntryPointEnum::WHATSAPP)
            ->where('last_message_at', '>=', now()->subDay())
            ->exists();
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function remember(MetaChatSession $metaChatSession, array $values): void
    {
        $metaChatSession->refresh();
        $metaChatSession->update(['metadata' => array_merge($metaChatSession->metadata ?? [], $values)]);
    }
}
