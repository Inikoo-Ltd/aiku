<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Whatsapp;

use App\Actions\Chat\ChatSession\ClassifyChatTurn;
use App\Actions\Chat\ChatSession\GetChatClaimDetails;
use App\Actions\Chat\ChatSession\SendOutOfHoursReply;
use App\Actions\Chat\MetaChatSession\SendMetaChatGreeting;
use App\Actions\Chat\Reports\IsWithinWorkingHours;
use App\Enums\CRM\Livechat\ChatSenderTypeEnum;
use App\Enums\CRM\Livechat\ChatSessionStatusEnum;
use App\Models\Chat\MetaChatSession;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Laravel\Nightwatch\Facades\Nightwatch;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

/**
 * WhatsApp takes free text only within 24 hours of the customer's last message, and only the
 * customer can restart that: by writing again or tapping a reply button we sent. A chat still
 * waiting for us whose window closes before the shop is open again gets, shortly before it
 * closes, one short question with Yes / No buttons, so a tap keeps the window open and staff
 * answer with a normal message when they are back instead of a paid template.
 *
 * Never at night: when the last two hours fall between 21:00 and 08:00 shop time it goes at
 * about 20:30, as a tap any time later still reopens the window. Twice at most in three days,
 * and the second only after the customer answered the first. Off unless the shop switched it
 * on (Chat settings › Out of hours). Fixed words, naming the order the customer wrote about when
 * aiku recognises it, sent as the system.
 */
class KeepWhatsappWindowOpen
{
    use AsAction;

    public string $commandSignature = 'chat:keep-whatsapp-window-open {--r|dry-run : List the chats that would get the question, send nothing}';

    public string $commandDescription = 'Ask waiting WhatsApp customers a Yes/No question before their 24 h window closes out of hours';

    public const string SETTING = 'chat.whatsapp_keep_window_open';

    public const string SENT_KEY = 'window_nudged_at';

    public const string NUDGES_KEY = 'window_nudges';

    public const string YES = 'keep_window_yes';

    public const string NO = 'keep_window_no';

    private const int SEND_BEFORE_CLOSE_MINUTES = 120;

    private const int MIN_LEFT_MINUTES = 10;

    private const int OPENING_MARGIN_MINUTES = 120;

    private const int MAX_NUDGES = 2;

    private const int NUDGE_PERIOD_DAYS = 3;

    private const int QUIET_FROM_HOUR = 21;

    private const int QUIET_TO_HOUR = 8;

    private const string EVENING_SEND_AT = '20:30';

    /**
     * @return array<int, int> ids of the chats asked (or that would be, on a dry run)
     */
    public function handle(bool $dryRun = false): array
    {
        $asked = [];

        MetaChatSession::query()
            ->whereHas('shop', fn ($shop) => $shop->where('settings->chat->whatsapp_keep_window_open', true))
            ->whereBetween('last_visitor_message_at', [now()->subDay()->addMinutes(self::MIN_LEFT_MINUTES), now()->subHours(10)])
            ->where(fn ($unanswered) => $unanswered->whereNull('last_agent_message_at')->orWhereColumn('last_visitor_message_at', '>', 'last_agent_message_at'))
            ->with('shop')
            ->each(function (MetaChatSession $metaChatSession) use ($dryRun, &$asked) {
                if (!self::isDue($metaChatSession) || !self::qualifies($metaChatSession)) {
                    return;
                }

                try {
                    if ($dryRun || $this->ask($metaChatSession)) {
                        $asked[] = $metaChatSession->id;
                    }
                } catch (Throwable $exception) {
                    report($exception);
                }
            });

        return $asked;
    }

    /**
     * A chat that waits for staff outside chat hours, and whose window closes before the shop is
     * open again. A colleague online out of hours does not stop the question: it only goes to
     * customers nobody answered for at least ten hours.
     */
    public static function qualifies(MetaChatSession $metaChatSession, ?Carbon $at = null): bool
    {
        $at   ??= now();
        $shop   = $metaChatSession->shop;
        $closes = $metaChatSession->whatsapp_window_closes_at;

        if (!config('chat.out_of_hours_reply')
            || !$shop
            || !data_get($shop->settings, self::SETTING)
            || $metaChatSession->is_spam
            || $metaChatSession->is_rubbish
            || $metaChatSession->status === ChatSessionStatusEnum::CLOSED
            || !$closes
            || $closes->lt($at->copy()->addMinutes(self::MIN_LEFT_MINUTES))
            || ($metaChatSession->last_agent_message_at && $metaChatSession->last_agent_message_at->gte($metaChatSession->last_visitor_message_at))
            || IsWithinWorkingHours::make()->chatHours()->handle($shop, $at)
            || SendOutOfHoursReply::holidayMessage($shop, $at) !== null) {
            return false;
        }

        $next = IsWithinWorkingHours::make()->nextOpening($shop, $at);

        if (!$next || $closes->gte($next['opens']->copy()->addMinutes(self::OPENING_MARGIN_MINUTES))) {
            return false;
        }

        return !self::customerIsDone($metaChatSession) && !self::nothingToAnswer($metaChatSession);
    }

    /**
     * For the window question only: someone selling to us (UK 4301, 6 Dec), or a polite reply
     * that asks nothing and is not about an order (PT 4281, 5 Dec: "I don't need anything right
     * now"), unless it answers our own question in words. Kept strict on purpose: prod, 28 days,
     * 33 latest readings were answering with wants_something under 0.2, and about a third (an
     * EORI number, an email address, which items) were answers staff had asked for; under 0.1
     * and not about an order keeps the six real no-thanks and drops all but one of those.
     * A wrong skip costs a paid template, a wrong question costs one message.
     */
    private static function nothingToAnswer(MetaChatSession $metaChatSession): bool
    {
        $answers = (array) data_get($metaChatSession->metadata, ClassifyChatTurn::KEY.'.answers', []);

        if ((float) data_get($answers, 'selling_to_us', 0) >= 0.7) {
            return true;
        }

        return data_get($answers, 'act.choice') === 'answering'
            && (float) data_get($answers, 'wants_something', 1) < 0.1
            && (float) data_get($answers, 'about_existing_order', 1) < 0.5
            && (float) data_get($answers, 'problem', 1) < 0.5
            && in_array(data_get($answers, 'request.choice'), [null, 'none'], true)
            && !self::askedSinceAnswered($metaChatSession);
    }

    /**
     * In the last two hours of the window, or at about 20:30 when those hours fall at night.
     */
    public static function isDue(MetaChatSession $metaChatSession, ?Carbon $at = null): bool
    {
        $at     ??= now();
        $closes   = $metaChatSession->whatsapp_window_closes_at;
        $timezone = $metaChatSession->shop->timezoneName();

        if (!$closes) {
            return false;
        }

        $local = $at->copy()->setTimezone($timezone);

        if ($local->hour >= self::QUIET_FROM_HOUR || $local->hour < self::QUIET_TO_HOUR) {
            return false;
        }

        $sendFrom = $closes->copy()->subMinutes(self::SEND_BEFORE_CLOSE_MINUTES)->setTimezone($timezone);

        if ($sendFrom->lte($at)) {
            return true;
        }

        $quietStarts = $local->copy()->setTime(self::QUIET_FROM_HOUR, 0);

        return $local->format('H:i') >= self::EVENING_SEND_AT
            && $sendFrom->lt($quietStarts->copy()->addDay()->setTime(self::QUIET_TO_HOUR, 0));
    }

    /**
     * The customer's latest message wants nothing more from us: our No button, an automatic
     * reply, a message staff already answered (a reaction since moves last_visitor_message_at
     * without a message), or not read as asking, answering or waiting on us when it came in
     * (only thanks, information, another business's auto-reply, a link). Never read again here.
     * A Yes tap is still waiting.
     *
     * ponytail: read from the turn reading kept when the message came in; prod, 28 days, 134
     * windows lost out of hours: 53 thanks, 9 informing (spam links, auto-replies) and 8 never
     * read (mostly auto-replies) are left alone, 64 are asked.
     */
    public static function customerIsDone(MetaChatSession $metaChatSession): bool
    {
        $latest = $metaChatSession->messages()
            ->whereIn('sender_type', [ChatSenderTypeEnum::GUEST->value, ChatSenderTypeEnum::USER->value])
            ->latest('id')
            ->first(['id', 'metadata', 'created_at']);

        if (!$latest || data_get($latest->metadata, 'auto_reply') || $metaChatSession->last_agent_message_at?->gte($latest->created_at)) {
            return true;
        }

        $tapped = self::tappedButton($latest->metadata);

        if ($tapped) {
            return $tapped === self::NO;
        }

        $turn = data_get($metaChatSession->metadata, ClassifyChatTurn::KEY);

        return !data_get($turn, 'message_at')
            || !Carbon::parse(data_get($turn, 'message_at'))->equalTo($latest->created_at)
            || !in_array(data_get($turn, 'answers.act.choice'), ['asking', 'answering', 'pending'], true);
    }

    private static function askedSinceAnswered(MetaChatSession $metaChatSession): bool
    {
        $answeredAt = $metaChatSession->last_agent_message_at;

        return collect((array) data_get($metaChatSession->metadata, self::NUDGES_KEY, []))
            ->contains(fn ($at) => !$answeredAt || Carbon::parse($at)->gt($answeredAt));
    }

    /**
     * @param  array<string, mixed>|null  $metadata
     */
    public static function tappedButton(?array $metadata): ?string
    {
        $id = data_get($metadata, 'wa_payload.button_reply.id');

        return in_array($id, [self::YES, self::NO], true) ? $id : null;
    }

    public static function latestIsTap(MetaChatSession $metaChatSession): bool
    {
        $latest = $metaChatSession->messages()
            ->whereIn('sender_type', [ChatSenderTypeEnum::GUEST->value, ChatSenderTypeEnum::USER->value])
            ->latest('id')
            ->value('metadata');

        return self::tappedButton(is_string($latest) ? json_decode($latest, true) : $latest) !== null;
    }

    public function ask(MetaChatSession $metaChatSession): bool
    {
        $nudges = $this->nudgesThisPeriod($metaChatSession);

        if (count($nudges) >= self::MAX_NUDGES || ($nudges && Carbon::parse(end($nudges))->gte($metaChatSession->last_visitor_message_at))) {
            return false;
        }

        $sent = SendMetaChatGreeting::run($metaChatSession, $this->text($metaChatSession, count($nudges) + 1), self::SENT_KEY, false, $this->buttons($metaChatSession));

        if ($sent) {
            $metaChatSession->refresh();
            $metaChatSession->update(['metadata' => array_merge($metaChatSession->metadata ?? [], [
                self::NUDGES_KEY => [...$nudges, now()->toISOString()],
            ])]);
        }

        return $sent;
    }

    /**
     * @return array<int, string>
     */
    private function nudgesThisPeriod(MetaChatSession $metaChatSession): array
    {
        $since = collect([now()->subDays(self::NUDGE_PERIOD_DAYS), $metaChatSession->last_agent_message_at])->filter()->max();

        return array_values(array_filter(
            (array) data_get($metaChatSession->metadata, self::NUDGES_KEY, []),
            fn ($at) => Carbon::parse($at)->gt($since)
        ));
    }

    /**
     * The words of the question, in the shop's language: what an automatic out of hours answer
     * ends with when it wants to keep the window open.
     */
    public function text(MetaChatSession $metaChatSession, int $nudge = 1): string
    {
        $shop   = $metaChatSession->shop;
        $locale = $shop->language?->code;
        $next   = IsWithinWorkingHours::make()->nextOpening($shop, now());
        $when   = [
            'when' => SendOutOfHoursReply::make()->whenWeOpen($next['opens'], $shop->timezoneName(), $locale),
            'zone' => $next['opens']->copy()->setTimezone($shop->timezoneName())->format('T'),
        ];

        if ($nudge > 1) {
            return __('Thank you. Our team is back :when (:zone). Do you still need us to reply then?', $when, $locale);
        }

        $text    = __("We're closed now and open again :when (:zone). Would you like our team to reply to you then?", $when, $locale);
        $details = GetChatClaimDetails::run($metaChatSession, self::waitStarted($metaChatSession));

        if ($details['order_reference']) {
            return __("We've seen your message about order :order.", ['order' => $details['order_reference']], $locale).' '.$text;
        }

        if (!$details['photos'] && !$this->closedMessageAskedForDetails($metaChatSession)) {
            $text .= "\n\n".__('If you have an order number or a photo, send it here: it will help our team answer you faster.', [], $locale);
        }

        return $text;
    }

    /**
     * @return array<string, string>
     */
    public function buttons(MetaChatSession $metaChatSession): array
    {
        $locale = $metaChatSession->shop->language?->code;

        return [
            self::YES => __('Yes, please', [], $locale),
            self::NO  => __('No, thanks', [], $locale),
        ];
    }

    /**
     * What the customer wrote in this wait: since staff last answered, and never more than a day
     * before their latest message, so an order from an old conversation is not named to them.
     */
    private static function waitStarted(MetaChatSession $metaChatSession): ?Carbon
    {
        return collect([$metaChatSession->last_agent_message_at, $metaChatSession->last_visitor_message_at?->copy()->subDay()])->filter()->max();
    }

    /**
     * The order number or photo line is left out when the closed message already asked for them in this wait.
     */
    private function closedMessageAskedForDetails(MetaChatSession $metaChatSession): bool
    {
        $repliedAt = data_get($metaChatSession->metadata, SendOutOfHoursReply::SENT_KEY);
        $answered  = $metaChatSession->last_agent_message_at;

        return $repliedAt && (!$answered || Carbon::parse($repliedAt)->gt($answered));
    }

    public function asCommand(Command $command): int
    {
        Nightwatch::dontSample();

        $dryRun = (bool) $command->option('dry-run');
        $asked  = $this->handle($dryRun);

        $command->info(($dryRun ? 'Would ask' : 'Asked').' '.count($asked).' chat(s)'.($asked ? ': '.implode(', ', $asked) : ''));

        return 0;
    }
}
