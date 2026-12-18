<?php

/*
 * Author: Eka Yudinata <ekayudinata@gmail.com>
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Whatsapp;

use App\Actions\Chat\ChatSession\ClassifyChatSessionNoise;
use App\Actions\Chat\ChatSession\SendOutOfHoursReply;
use App\Actions\Chat\ChatSession\FlagUrgentChatRequest;
use App\Actions\Chat\ChatSession\SuggestChatSessionCustomer;
use App\Actions\Chat\MetaChatSession\MergeMetaChatSessions;
use App\Actions\Chat\MetaChatSession\ReopenMetaChatSession;
use App\Actions\Chat\MetaChatSession\RestoreMetaChatSession;
use App\Actions\Chat\MetaChatSession\SetMetaChatMessageReaction;
use App\Actions\Chat\MetaChatSession\StoreMetaChatMessage;
use App\Actions\Chat\MetaChatSession\StoreMetaChatSession;
use App\Actions\Comms\WhatsappSubscriber\UnsubscribeWhatsappNumberFromMarketing;
use App\Enums\CRM\Livechat\ChatActorTypeEnum;
use App\Enums\CRM\Livechat\ChatMessageTypeEnum;
use App\Enums\CRM\Livechat\ChatSenderTypeEnum;
use App\Enums\CRM\Livechat\ChatSessionStatusEnum;
use App\Events\BroadcastMetaChatListEvent;
use App\Events\BroadcastRealtimeMetaChat;
use App\Models\CRM\Customer;
use App\Models\Catalogue\Shop;
use App\Models\Chat\MetaChannel;
use App\Models\Chat\MetaChatMessage;
use App\Models\Chat\MetaChatSession;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Lorisleiva\Actions\Concerns\AsAction;

class StoreIncomingWhatsappMessage
{
    use AsAction;

    public string $jobQueue = 'urgent';

    /**
     * @param  array<string, mixed>  $value  The `changes[].value` node of a WhatsApp webhook
     */
    public function asJob(array $value): void
    {
        $this->handle($value);
    }

    /**
     * @param  array<string, mixed>  $value
     *
     * @throws \Throwable
     */
    public function handle(array $value): void
    {
        [$shop, $metaChannel] = $this->shopAndChannel($value);

        if (!$shop || !$metaChannel) {
            return;
        }

        foreach (Arr::get($value, 'messages', []) as $message) {
            $this->storeMessage($shop, $metaChannel, $value, $message);
        }
    }

    /**
     * @param  array<string, mixed>  $value
     *
     * @return array{0: ?Shop, 1: ?MetaChannel}
     */
    protected function shopAndChannel(array $value): array
    {
        $phoneNumberId = (string) Arr::get($value, 'metadata.phone_number_id');

        $shop = Shop::whereJsonContains('settings->whatsapp->phone_number_id', $phoneNumberId)->first();

        if (!$shop) {
            Log::warning('WhatsApp message for unknown phone_number_id', [
                'phone_number_id' => $phoneNumberId,
            ]);

            return [null, null];
        }

        $metaChannel = MetaChannel::where('code', 'whatsapp')->first();

        if (!$metaChannel) {
            Log::warning('WhatsApp meta channel is not configured');
        }

        return [$shop, $metaChannel];
    }

    /**
     * @param  array<string, mixed>  $value
     * @param  array<string, mixed>  $message
     */
    protected function storeMessage(Shop $shop, MetaChannel $metaChannel, array $value, array $message): void
    {
        $waMessageId = (string) Arr::get($message, 'id');

        if ($waMessageId === '') {
            return;
        }

        if (MetaChatMessage::where('meta_message_id', $waMessageId)->exists()) {
            return;
        }

        $digits         = preg_replace('/\D/', '', (string) Arr::get($message, 'from'));
        $whatsappUserId = Arr::get($message, 'from_user_id') ?: Arr::get($value, 'contacts.0.user_id');
        $username       = Arr::get($value, 'contacts.0.profile.username');
        $profileName    = Arr::get($value, 'contacts.0.profile.name') ?: $username;

        $metaChatSession = $this->findSession($shop, $metaChannel, $digits, $whatsappUserId, $username);

        if (!$metaChatSession) {
            $customer = $digits !== '' ? $this->findCustomer($shop, $digits) : null;

            $metaChatSession = StoreMetaChatSession::run(array_filter([
                'shop_id'          => $shop->id,
                'customer_id'      => $customer?->id,
                'phone_number'     => $digits !== '' ? '+'.$digits : null,
                'whatsapp_user_id'  => $whatsappUserId,
                'whatsapp_username' => $username,
                'name'              => $profileName,
            ]));
        } else {
            if ($metaChatSession->trashed()) {
                $metaChatSession = RestoreMetaChatSession::make()->handle($metaChatSession, actorType: ChatActorTypeEnum::GUEST);
            }

            if ($metaChatSession->status === ChatSessionStatusEnum::CLOSED) {
                $metaChatSession = ReopenMetaChatSession::make()->reopenToWaiting($metaChatSession);
            }
        }

        $type     = (string) Arr::get($message, 'type');
        $waNode   = Arr::get($message, $type);
        $isMedia  = in_array($type, DownloadWhatsappMedia::MEDIA_TYPES, true);

        if ($type === 'reaction') {
            $metaChatSession->update(['last_visitor_message_at' => now()]);
            $this->storeReaction($metaChatSession, $waMessageId, (array) $waNode);

            return;
        }

        $quotedWaMessageId = (string) Arr::get($message, 'context.id');

        $metaChatMessage = StoreMetaChatMessage::run($metaChatSession, [
            'meta_message_id' => $waMessageId,
            'message_type'    => $this->messageType($type),
            'sender_type'     => ChatSenderTypeEnum::GUEST,
            'message_text'    => $this->messageText($type, $message, $waNode),
            'replied_to_id'   => $this->resolveQuotedMessageId($metaChatSession, $quotedWaMessageId),
            'metadata'        => [
                'wa_type'      => $type,
                'profile_name' => $profileName,
                'wa_payload'   => $type !== 'text' ? $waNode : null,
                'wa_context'   => Arr::get($message, 'context'),
                'wa_referral'  => Arr::get($message, 'referral'),
                'wa_errors'    => Arr::get($message, 'errors'),
            ],
        ]);

        // Meta waits for this response and retries a slow one, so pulling the binary —
        // a video can be tens of megabytes — happens after the webhook is answered.
        if ($isMedia) {
            DownloadWhatsappMedia::dispatch($metaChatMessage, $shop);
        }

        if (in_array($type, ['text', 'button', 'interactive'], true) && UnsubscribeWhatsappNumberFromMarketing::isStopRequest($metaChatMessage->message_text)) {
            UnsubscribeWhatsappNumberFromMarketing::run($metaChatSession, $digits);
        }

        $metaChatSession->update(['last_visitor_message_at' => now()]);

        if (SuggestChatSessionCustomer::isOpenToSuggestion($metaChatSession)) {
            SuggestChatSessionCustomer::dispatch($metaChatSession);
        }

        if (ClassifyChatSessionNoise::isCandidate($metaChatSession)) {
            ClassifyChatSessionNoise::dispatch($metaChatSession);
        }

        if (RecordWhatsappCustomerLanguage::isCandidate($metaChatMessage)) {
            RecordWhatsappCustomerLanguage::dispatch($metaChatMessage->id);
        }

        SendOutOfHoursReply::dispatch($metaChatSession);
        FlagUrgentChatRequest::dispatch($metaChatSession);

        $metaChatMessage = $metaChatMessage->fresh(['attachment', 'metaChatSession']);

        BroadcastRealtimeMetaChat::dispatch($metaChatMessage);
        BroadcastMetaChatListEvent::dispatch($metaChatMessage, $metaChatSession->fresh());
    }

    /**
     * A contact who switches to a WhatsApp username stops sending their phone number, so the
     * conversation is found by either, the phone first since it is the older thread, and keeps
     * the newest user id, as Meta issues a new one when the phone number changes.
     *
     * A binned thread is still theirs: writing again brings it back rather than starting a second
     * thread beside it, which is how one contact ended up with two conversations in one shop. A
     * thread merged into another is never found again; its messages live in the one it joined.
     */
    protected function findSession(Shop $shop, MetaChannel $metaChannel, string $digits, ?string $whatsappUserId, ?string $username = null): ?MetaChatSession
    {
        if ($digits === '' && !$whatsappUserId) {
            return null;
        }

        $metaChatSession = MetaChatSession::withTrashed()
            ->where('meta_channel_id', $metaChannel->id)
            ->where('shop_id', $shop->id)
            ->whereNull('metadata->'.MergeMetaChatSessions::MERGED_INTO_KEY)
            ->where(function ($query) use ($digits, $whatsappUserId) {
                if ($digits !== '') {
                    $query->whereIn('phone_number', ['+'.$digits, $digits]);
                }

                if ($whatsappUserId) {
                    $query->orWhere('whatsapp_user_id', $whatsappUserId);
                }
            })
            ->orderByRaw('deleted_at is null desc')
            ->when($digits !== '', fn ($query) => $query->orderByRaw('phone_number in (?, ?) desc nulls last', ['+'.$digits, $digits]))
            ->latest('id')
            ->first();

        if ($metaChatSession) {
            $metaChatSession->update(array_filter([
                'whatsapp_user_id' => $whatsappUserId,
                'phone_number'     => $digits !== '' && !$metaChatSession->phone_number ? '+'.$digits : null,
                'metadata'         => $username && Arr::get($metaChatSession->metadata, 'whatsapp_username') !== $username
                    ? array_merge($metaChatSession->metadata ?? [], ['whatsapp_username' => $username])
                    : null,
            ]));
        }

        return $metaChatSession;
    }

    /**
     * The contact's thread for a message that is not the customer writing in: a staff reply typed
     * on the Business app, or the app's chat history. A contact with no thread yet gets a closed
     * one, so it waits in nobody's inbox until the customer writes. The lock keeps two history
     * chunks for one contact, worked in parallel, from both creating it, since the second
     * StoreMetaChatSession would find the closed one and reopen it as waiting.
     */
    protected function threadWithoutReopening(Shop $shop, MetaChannel $metaChannel, string $digits): MetaChatSession
    {
        return Cache::lock('whatsapp-thread:'.$shop->id.':'.$digits, 10)->block(10, function () use ($shop, $metaChannel, $digits) {
            $metaChatSession = $this->findSession($shop, $metaChannel, $digits, null);

            if ($metaChatSession) {
                return $metaChatSession;
            }

            $metaChatSession = StoreMetaChatSession::run(array_filter([
                'shop_id'      => $shop->id,
                'customer_id'  => $this->findCustomer($shop, $digits)?->id,
                'phone_number' => '+'.$digits,
            ]));

            $metaChatSession->update(['status' => ChatSessionStatusEnum::CLOSED, 'closed_at' => now()]);

            return $metaChatSession;
        });
    }

    protected function resolveQuotedMessageId(MetaChatSession $metaChatSession, string $quotedWaMessageId): ?int
    {
        if ($quotedWaMessageId === '') {
            return null;
        }

        return $metaChatSession->messages()
            ->where('meta_message_id', $quotedWaMessageId)
            ->value('id');
    }


    protected function messageType(string $type): ChatMessageTypeEnum
    {
        return match (true) {
            in_array($type, DownloadWhatsappMedia::IMAGE_TYPES, true) => ChatMessageTypeEnum::IMAGE,
            in_array($type, DownloadWhatsappMedia::MEDIA_TYPES, true) => ChatMessageTypeEnum::FILE,
            default                                                   => ChatMessageTypeEnum::TEXT,
        };
    }

    /**
     * WhatsApp puts the readable part of a message in a different place for every type.
     * Anything without one would otherwise be stored blank, which is how a customer
     * tapping a template button ended up as an empty bubble.
     *
     * @param  array<string, mixed>  $message
     */
    protected function messageText(string $type, array $message, mixed $waNode): ?string
    {
        return match ($type) {
            'text'        => Arr::get($message, 'text.body'),
            'button'      => Arr::get($message, 'button.text'),
            'interactive' => $this->interactiveText((array) $waNode),
            'location'    => $this->locationText((array) $waNode),
            'contacts'    => $this->contactsText((array) $waNode),
            // WhatsApp refuses to deliver the content of some types — polls among them —
            // and sends only their name. Saying so beats an empty bubble the agent cannot
            // tell apart from a delivery bug.
            'unsupported' => __('Unsupported message: :type', [
                'type' => Arr::get($waNode, 'raw_type') ?: Arr::get($waNode, 'type', 'unknown'),
            ]),
            default       => Arr::get($waNode, 'caption'),
        };
    }

    /**
     * @param  array<string, mixed>  $interactive
     */
    protected function interactiveText(array $interactive): ?string
    {
        $reply = Arr::get($interactive, 'button_reply') ?? Arr::get($interactive, 'list_reply');

        return Arr::get((array) $reply, 'title');
    }

    /**
     * @param  array<string, mixed>  $location
     */
    protected function locationText(array $location): ?string
    {
        $label = collect([Arr::get($location, 'name'), Arr::get($location, 'address')])
            ->filter()
            ->implode(' — ');

        if ($label !== '') {
            return $label;
        }

        $latitude  = Arr::get($location, 'latitude');
        $longitude = Arr::get($location, 'longitude');

        return $latitude && $longitude ? $latitude.', '.$longitude : null;
    }

    /**
     * @param  array<string, mixed>  $contacts
     */
    protected function contactsText(array $contacts): ?string
    {
        $names = collect($contacts)
            ->map(fn ($contact) => Arr::get((array) $contact, 'name.formatted_name'))
            ->filter();

        return $names->isEmpty() ? null : $names->implode(', ');
    }

    /**
     * @param  array<string, mixed>  $reaction
     */
    protected function storeReaction(MetaChatSession $metaChatSession, string $waMessageId, array $reaction): void
    {
        $targetId = (string) Arr::get($reaction, 'message_id');

        $target = $metaChatSession->messages()
            ->where('meta_message_id', $targetId)
            ->first();

        if (!$target) {
            Log::info('WhatsApp reaction for unknown message', [
                'meta_chat_session_id' => $metaChatSession->id,
                'target_message_id'    => $targetId,
            ]);

            return;
        }

        SetMetaChatMessageReaction::run(
            $target,
            ChatSenderTypeEnum::GUEST->value,
            null,
            (string) Arr::get($reaction, 'emoji', ''),
            $waMessageId
        );
    }

    protected function findCustomer(Shop $shop, string $digits): ?Customer
    {
        // ponytail: customers.phone has no index, so try the exact E.164 form first (~97% of rows)
        // and only fall back to the full digit-stripped scan. Add an index on the normalised phone
        // if inbound volume makes the fallback hurt.
        $customers = fn () => Customer::where('shop_id', $shop->id)
            ->orderByRaw('last_invoiced_at desc nulls last')
            ->orderByDesc('id');

        return $customers()->where('phone', '+'.$digits)->first()
            ?? $customers()->whereRaw("regexp_replace(phone, '\\D', '', 'g') = ?", [$digits])->first();
    }
}
