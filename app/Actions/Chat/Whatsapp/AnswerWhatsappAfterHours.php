<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Whatsapp;

use App\Actions\Chat\ChatSession\ClassifyChatTurn;
use App\Actions\Chat\ChatSession\GetChatClaimDetails;
use App\Actions\Chat\ChatSession\IsChatStaffed;
use App\Actions\Chat\ChatSession\SendOutOfHoursReply;
use App\Actions\Chat\MetaChatSession\SendMetaChatGreeting;
use App\Actions\CRM\ShoppingAssistant\GetShoppingAssistantTools;
use App\Actions\CRM\ShoppingAssistant\GetOrderDispatchOutlook;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\CRM\Livechat\ChatSenderTypeEnum;
use App\Enums\CRM\Livechat\ChatSessionStatusEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Models\Chat\MetaChatMessage;
use App\Models\Chat\MetaChatSession;
use App\Models\Ordering\Order;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\LazyCollection;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

/**
 * WhatsApp answers sent to wholesale customers while the shop is closed (INI-614), by aiku's code
 * or by the Claude Code after-hours routines through customer-service-chat-write-tool
 * send_after_hours. Every send goes through send(), which refuses unless the shop switched it on,
 * nobody is on chat, the window has at least MIN_LEFT_MINUTES left, the customer wrote since our
 * last answer, no staff member wrote in the chat for STAFF_CONVERSATION_DAYS, and fewer than
 * MAX_ANSWERS went out this wait. The first answer of a wait opens with the line saying it is an
 * automated assistant.
 *
 * "Where is my order" is answered here without a model: when the customer's latest message reads
 * as asking where an order they placed is (the turn reading every WhatsApp message gets) and
 * carries the number of one of their own orders, and the phone belongs to that one customer of the
 * shop. Only a dispatched order or one waiting in the warehouse on this week's estimate is answered;
 * anything else (unpaid, on hold, stuck, cancelled) gets the closed message and waits for the team.
 */
class AnswerWhatsappAfterHours
{
    use AsAction;

    public string $jobQueue = 'urgent';

    public int $jobTimeout = 60;

    public int $jobTries = 1;

    public const string SETTING = 'chat.whatsapp_after_hours';

    public const string SENT_KEY = 'after_hours_answered_at';

    public const string ANSWERS_KEY = 'after_hours_answers';

    public const string LEFT_KEY = 'after_hours_left_up_to';

    public const string READ_UP_TO_KEY = 'after_hours_read_up_to';

    public const int MAX_ANSWERS = 2;

    public const int MIN_LEFT_MINUTES = 10;

    public const int STAFF_CONVERSATION_DAYS = 7;

    public const int DELAY_SECONDS = 20;

    /**
     * Why an after-hours answer may not go to this chat now, null when it may.
     */
    public static function refused(MetaChatSession $metaChatSession): ?string
    {
        $shop   = $metaChatSession->shop;
        $latest = self::latestCustomerMessage($metaChatSession);
        $closes = $metaChatSession->whatsapp_window_closes_at;

        return match (true) {
            !config('chat.out_of_hours_reply')                                                         => 'Automatic out-of-hours answers are off.',
            !$shop || !data_get($shop->settings, self::SETTING)                                        => 'This shop does not answer WhatsApp after hours.',
            $shop->type !== ShopTypeEnum::B2B                                                          => 'Only wholesale shops answer WhatsApp after hours.',
            $metaChatSession->is_spam || $metaChatSession->is_rubbish                                  => 'This chat is spam or rubbish.',
            $metaChatSession->status === ChatSessionStatusEnum::CLOSED                                 => 'This chat is closed.',
            !$closes || $closes->lt(now()->addMinutes(self::MIN_LEFT_MINUTES))                         => 'The WhatsApp window is closed or about to close.',
            $metaChatSession->last_agent_message_at?->gt(now()->subDays(self::STAFF_CONVERSATION_DAYS)) => 'Staff wrote in this chat in the last '.self::STAFF_CONVERSATION_DAYS.' days: it is theirs.',
            !$latest                                                                                   => 'The customer has not written.',
            KeepWhatsappWindowOpen::tappedButton($latest->metadata) === KeepWhatsappWindowOpen::NO     => 'The customer said they do not need a reply.',
            self::answeredSince($metaChatSession, $latest)                                             => 'The customer has not written since the last after-hours answer.',
            count(self::answersThisWait($metaChatSession)) >= self::MAX_ANSWERS                        => 'Two after-hours answers were already sent in this wait.',
            IsChatStaffed::run($shop)                                                                  => 'The shop is open or someone is on chat: leave it to staff.',
            SendOutOfHoursReply::holidayMessage($shop) !== null                                        => 'The shop is on holiday: customers get its holiday reply.',
            default                                                                                    => null,
        };
    }

    /**
     * The chats an after-hours answer may go to now, longest waiting first, without the ones a run
     * already left for the team or, when asked, another run is still working.
     *
     * @param  iterable<int>  $shopIds
     * @return LazyCollection<int, MetaChatSession>
     */
    public static function answerable(iterable $shopIds, ?int $runId = null, bool $leaveOutClaimed = true): LazyCollection
    {
        return MetaChatSession::with(['shop', 'customer:id,shop_id,name'])
            ->whereIn('shop_id', $shopIds)
            ->where('is_spam', false)
            ->where('last_visitor_message_at', '>=', now()->subDay())
            ->when($leaveOutClaimed, fn ($query) => $query->notClaimedByAnotherAiRun($runId))
            ->orderBy('last_visitor_message_at')
            ->orderBy('id')
            ->lazy(50)
            ->filter(fn (MetaChatSession $chatSession) => self::refused($chatSession) === null && !self::isLeft($chatSession));
    }

    /**
     * Sends one after-hours answer, the automated-assistant line above the first of a wait.
     */
    public static function send(MetaChatSession $metaChatSession, string $text, ?string $locale = null): bool
    {
        if (self::refused($metaChatSession) !== null) {
            return false;
        }

        $answers = self::answersThisWait($metaChatSession);
        $locale ??= $metaChatSession->shop->language?->code;
        $text    = ($answers ? '' : __("Our office is closed, but I will help you as much as I can. I'm an automated assistant.", [], $locale)."\n\n").trim($text);

        if (!SendMetaChatGreeting::run($metaChatSession, $text, self::SENT_KEY, false)) {
            return false;
        }

        self::remember($metaChatSession, [self::ANSWERS_KEY => [...$answers, now()->toISOString()]]);

        return true;
    }

    /**
     * Marks the customer's latest message as left for the team, so the routines do not read it again.
     */
    public static function leave(MetaChatSession $metaChatSession): void
    {
        $latest = self::latestCustomerMessage($metaChatSession);

        if ($latest) {
            self::remember($metaChatSession, [self::LEFT_KEY => $latest->id]);
        }
    }

    public static function isLeft(MetaChatSession $metaChatSession): bool
    {
        $latest = self::latestCustomerMessage($metaChatSession);

        return $latest && $latest->id <= (int) data_get($metaChatSession->metadata, self::LEFT_KEY);
    }

    /**
     * Worth the order-status job: may answer and the customer wrote one of their own order numbers.
     */
    public static function shouldTryOrder(MetaChatSession $metaChatSession): bool
    {
        return self::refused($metaChatSession) === null && self::ownOrder($metaChatSession) !== null;
    }

    public function handle(MetaChatSession $metaChatSession): bool
    {
        $lock = Cache::lock('whatsapp-after-hours:'.$metaChatSession->id, $this->jobTimeout);

        if (!$lock->get()) {
            self::later($metaChatSession);

            return false;
        }

        try {
            return $this->answerOrder($metaChatSession->refresh());
        } finally {
            $lock->release();
        }
    }

    private function answerOrder(MetaChatSession $metaChatSession): bool
    {
        $latest = self::latestCustomerMessage($metaChatSession);

        if (!$latest || $latest->id <= (int) data_get($metaChatSession->metadata, self::READ_UP_TO_KEY)) {
            return false;
        }

        if ($latest->created_at->gt(now()->subSeconds(self::DELAY_SECONDS - 2))) {
            self::later($metaChatSession);

            return false;
        }

        self::remember($metaChatSession, [self::READ_UP_TO_KEY => $latest->id]);

        try {
            $text = self::orderAnswer($metaChatSession);

            if ($text !== null && self::send($metaChatSession, $text)) {
                return true;
            }

            if (self::answersThisWait($metaChatSession) && KeepWhatsappWindowOpen::customerIsDone($metaChatSession)) {
                return false;
            }
        } catch (Throwable $exception) {
            report($exception);
        }

        return $this->closedMessage($metaChatSession);
    }

    /**
     * The words for "where is my order", or null when this message is not that or the order is not
     * one code may speak for.
     */
    public static function orderAnswer(MetaChatSession $metaChatSession): ?string
    {
        $order = self::ownOrder($metaChatSession);

        if (!$order || !self::asksWhereTheOrderIs($metaChatSession)) {
            return null;
        }

        $locale = $metaChatSession->shop->language?->code;
        $tools  = GetShoppingAssistantTools::make();

        if ($order->state === OrderStateEnum::DISPATCHED && $order->dispatched_at) {
            $tracking = $tools->trackingOf($order->deliveryNotes()->with('shipments.shipper')->get()->flatMap->shipments->unique('id'));

            return implode("\n", [
                __('Your order :reference was dispatched on :date.', ['reference' => $order->reference, 'date' => $order->dispatched_at->copy()->locale($locale ?? 'en')->isoFormat('LL')], $locale),
                ...$tracking->all(),
            ]);
        }

        $waiting = $order->state === OrderStateEnum::IN_WAREHOUSE
            || ($order->state === OrderStateEnum::SUBMITTED && in_array($order->pay_status, Order::PAY_SETTLED_STATUSES, true))
            || in_array($order->state, [OrderStateEnum::HANDLING, OrderStateEnum::PICKED, OrderStateEnum::PACKING, OrderStateEnum::PACKED, OrderStateEnum::FINALISED], true);
        $outlook = $waiting ? GetOrderDispatchOutlook::run($order) : null;

        if (!$outlook || $outlook['kind'] !== 'estimate') {
            return null;
        }

        $day = fn (Carbon $date) => $date->copy()->locale($locale ?? 'en')->isoFormat('dddd D MMMM');

        return __('Your order :reference is in our warehouse and has not been dispatched yet.', ['reference' => $order->reference], $locale)."\n".($outlook['from']->isSameDay($outlook['to'])
            ? __('Based on how our warehouse is running this week, we estimate your order will go out on :day. This is an estimate, not a guaranteed date.', ['day' => $day($outlook['from'])], $locale)
            : __('Based on how our warehouse is running this week, we estimate your order will go out between :from and :to. This is an estimate, not a guaranteed date.', ['from' => $day($outlook['from']), 'to' => $day($outlook['to'])], $locale));
    }

    /**
     * The order whose number the customer wrote since our last reply or after-hours answer, only when
     * it is theirs and the phone belongs to them alone in the shop.
     */
    private static function ownOrder(MetaChatSession $metaChatSession): ?Order
    {
        if (!self::ownsThePhone($metaChatSession)) {
            return null;
        }

        $since = collect([$metaChatSession->last_agent_message_at, ...array_map(fn ($at) => Carbon::parse($at), self::answersThisWait($metaChatSession))])->filter()->max();
        $text  = $metaChatSession->messages()
            ->whereIn('sender_type', [ChatSenderTypeEnum::GUEST->value, ChatSenderTypeEnum::USER->value])
            ->when($since, fn ($query) => $query->where('created_at', '>', $since))
            ->pluck('message_text')
            ->join("\n");

        $customer  = $metaChatSession->customer;
        $reference = GetChatClaimDetails::orderReference($metaChatSession->shop, $text, $customer);

        return $reference ? Order::where('customer_id', $customer->id)->where('reference', $reference)->first() : null;
    }

    /**
     * The turn reading of the latest message: about an order they placed, nothing reported wrong,
     * no change asked, asking or waiting on us.
     */
    private static function asksWhereTheOrderIs(MetaChatSession $metaChatSession): bool
    {
        $latest  = self::latestCustomerMessage($metaChatSession);
        $turn    = data_get($metaChatSession->metadata, ClassifyChatTurn::KEY);
        $answers = (array) data_get($turn, 'answers', []);

        return $latest
            && data_get($turn, 'message_at')
            && Carbon::parse(data_get($turn, 'message_at'))->equalTo($latest->created_at)
            && (float) data_get($answers, 'about_existing_order', 0) >= 0.7
            && (float) data_get($answers, 'problem', 1) < 0.3
            && data_get($answers, 'request.choice') === 'none'
            && in_array(data_get($answers, 'act.choice'), ['asking', 'pending'], true);
    }

    /**
     * Linked to a customer of the shop whose phone is this number and nobody else's there: the only
     * chats whose order and account data may be given after hours.
     */
    public static function ownsThePhone(MetaChatSession $metaChatSession): bool
    {
        $customer = $metaChatSession->customer;

        return $customer && $customer->shop_id === $metaChatSession->shop_id && AnswerWhatsappWithMerlin::ownsThePhone($metaChatSession, $customer);
    }

    public function jobFailed(Throwable $exception, MetaChatSession $metaChatSession): void
    {
        $this->closedMessage($metaChatSession->refresh());
    }

    private function closedMessage(MetaChatSession $metaChatSession): bool
    {
        return SendOutOfHoursReply::make()->handle($metaChatSession, null, true);
    }

    private static function later(MetaChatSession $metaChatSession): void
    {
        self::dispatch($metaChatSession)->delay(now()->addSeconds(self::DELAY_SECONDS));
    }

    /**
     * @return array<int, string>
     */
    public static function answersThisWait(MetaChatSession $metaChatSession): array
    {
        $answered = $metaChatSession->last_agent_message_at;

        return array_values(array_filter(
            (array) data_get($metaChatSession->metadata, self::ANSWERS_KEY, []),
            fn ($at) => !$answered || Carbon::parse($at)->gt($answered)
        ));
    }

    private static function answeredSince(MetaChatSession $metaChatSession, MetaChatMessage $latest): bool
    {
        $lastAnswer = collect(self::answersThisWait($metaChatSession))->map(fn ($at) => Carbon::parse($at))->max();

        return ($lastAnswer && $lastAnswer->gte($latest->created_at))
            || ($metaChatSession->last_agent_message_at && $metaChatSession->last_agent_message_at->gte($latest->created_at));
    }

    public static function latestCustomerMessage(MetaChatSession $metaChatSession): ?MetaChatMessage
    {
        return $metaChatSession->messages()
            ->whereIn('sender_type', [ChatSenderTypeEnum::GUEST->value, ChatSenderTypeEnum::USER->value])
            ->latest('id')
            ->first(['id', 'metadata', 'created_at']);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private static function remember(MetaChatSession $metaChatSession, array $values): void
    {
        $metaChatSession->refresh();
        $metaChatSession->update(['metadata' => array_merge($metaChatSession->metadata ?? [], $values)]);
    }
}
