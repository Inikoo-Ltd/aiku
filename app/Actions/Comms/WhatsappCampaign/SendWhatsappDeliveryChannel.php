<?php

/*
 * Author: eka yudinata (https://github.com/ekayudinata)
 * Copyright (c) 2026, eka yudinata
 */

namespace App\Actions\Comms\WhatsappCampaign;

use App\Actions\Comms\WhatsappCampaign\Hydrators\WhatsappCampaignHydrateStats;
use App\Actions\Chat\MetaChatSession\StoreMetaChatMessage;
use App\Actions\Chat\Whatsapp\Concerns\WithWhatsappTemplatePayload;
use App\Actions\Chat\Whatsapp\StoreMetaTrackingEvent;
use App\Actions\Chat\Whatsapp\Templates\ResolveWhatsappTemplateTags;
use App\Enums\Comms\WhatsappCampaign\WhatsappCampaignStateEnum;
use App\Enums\Comms\WhatsappDeliveryChannel\WhatsappDeliveryChannelStateEnum;
use App\Enums\CRM\Livechat\ChatAssignmentStatusEnum;
use App\Enums\CRM\Livechat\ChatMessageStateEnum;
use App\Enums\CRM\Livechat\ChatMessageTypeEnum;
use App\Enums\CRM\Livechat\ChatSenderTypeEnum;
use App\Enums\CRM\Livechat\ChatSessionClosedByTypeEnum;
use App\Enums\CRM\Livechat\ChatSessionStatusEnum;
use App\Enums\CRM\Livechat\MetaTrackingEventTypeEnum;
use App\Models\Chat\MetaChatSession;
use App\Models\Comms\WhatsappCampaign;
use App\Models\Comms\WhatsappDeliveryChannel;
use App\Models\Comms\WhatsappRecipient;
use Illuminate\Console\Command;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

/**
 * Sends one delivery channel, a message at a time.
 *
 * Marketing templates go to /marketing_messages rather than /messages. The payload is the
 * same, but Meta accepts only marketing templates on that path and applies its own
 * marketing delivery rules to them.
 */
class SendWhatsappDeliveryChannel
{
    use AsAction;
    use WithWhatsappTemplatePayload;

    public const COEXISTENCE_MESSAGES_PER_SECOND = 20;

    public const LOCK_SECONDS = 3600;

    public const LOCKED_RETRY_DELAY_SECONDS = 60;

    public string $jobQueue = 'whatsapp-send';

    private ?string $headerMediaId = null;

    /**
     * One job at a time per channel, across servers (the default cache store is per server):
     * a resume pressed while an earlier job is still walking the same contacts would
     * otherwise message them twice. A job that finds the channel taken comes back later and
     * leaves quietly once the holder has finished it.
     */
    public function handle(int $whatsappDeliveryChannelId, bool $runOnlyInReady = true): void
    {
        $lock = $this->channelLock($whatsappDeliveryChannelId);

        if (!$lock->get()) {
            $isFinished = in_array(WhatsappDeliveryChannel::find($whatsappDeliveryChannelId)?->state, [
                null,
                WhatsappDeliveryChannelStateEnum::SENT,
                WhatsappDeliveryChannelStateEnum::STOPPED,
            ], true);

            if (!$isFinished) {
                SendWhatsappDeliveryChannel::dispatch($whatsappDeliveryChannelId, $runOnlyInReady)->delay(self::LOCKED_RETRY_DELAY_SECONDS);
            }

            return;
        }

        try {
            $this->send($whatsappDeliveryChannelId, $runOnlyInReady);
        } finally {
            $lock->release();
        }
    }

    /**
     * Anything the per contact handling did not answer (a database error, a killed worker)
     * still finishes the channel, as stopped, so the campaign is closed as stopped and can be
     * resumed rather than waiting in sending for a job that will never come back.
     */
    public function jobFailed(Throwable $exception, int $whatsappDeliveryChannelId, bool $runOnlyInReady = true): void
    {
        $channel = WhatsappDeliveryChannel::find($whatsappDeliveryChannelId);

        if (!$channel || $channel->state == WhatsappDeliveryChannelStateEnum::SENT) {
            return;
        }

        $channel->update(['state' => WhatsappDeliveryChannelStateEnum::STOPPED]);

        if ($campaign = $channel->whatsappCampaign) {
            WhatsappCampaignHydrateStats::dispatch($campaign->id);

            UpdateWhatsappCampaignSentState::run($campaign->refresh());
        }
    }

    public static function lockKey(int $whatsappDeliveryChannelId): string
    {
        return 'whatsapp-delivery-channel:'.$whatsappDeliveryChannelId;
    }

    private function channelLock(int $whatsappDeliveryChannelId): Lock
    {
        return Cache::store('redis')->lock(self::lockKey($whatsappDeliveryChannelId), self::LOCK_SECONDS);
    }

    private function send(int $whatsappDeliveryChannelId, bool $runOnlyInReady): void
    {
        $this->headerMediaId = null;

        $channel = WhatsappDeliveryChannel::find($whatsappDeliveryChannelId);

        if (!$channel) {
            return;
        }

        if ($runOnlyInReady && $channel->state != WhatsappDeliveryChannelStateEnum::READY) {
            return;
        }

        $campaign = $channel->whatsappCampaign;

        if (!$campaign) {
            return;
        }

        $template = $campaign->metaMessageTemplate;

        if (!$template) {
            $this->stopChannel($channel, $campaign);

            return;
        }

        [
            'phone_number_id' => $phoneNumberId,
            'access_token'    => $accessToken,
        ] = $this->whatsappCredentials($campaign->shop);

        if ($phoneNumberId === '' || $accessToken === '') {
            $this->stopChannel($channel, $campaign);

            return;
        }

        $channel->update([
            'state'            => WhatsappDeliveryChannelStateEnum::SENDING,
            'start_sending_at' => now(),
        ]);

        /* ponytail: no throttling between sends on Cloud API numbers. Meta caps throughput per
           phone number, but the 50 per channel split already spreads a campaign over separate
           jobs. If Meta starts rejecting, extend the Coexistence throttle in sendToRecipient. */
        foreach ($campaign->recipients()->where('whatsapp_delivery_channel_id', $channel->id)->get() as $recipient) {
            $campaign->refresh();

            if ($campaign->state == WhatsappCampaignStateEnum::STOPPED) {
                $channel->update(['state' => WhatsappDeliveryChannelStateEnum::STOPPED]);

                return;
            }

            if ($this->hasBeenSentTo($recipient)) {
                continue;
            }

            $this->sendToRecipient($campaign, $recipient, $phoneNumberId, $accessToken);
        }

        $channel->update([
            'state'   => WhatsappDeliveryChannelStateEnum::SENT,
            'sent_at' => now(),
        ]);

        WhatsappCampaignHydrateStats::dispatch($campaign->id);

        UpdateWhatsappCampaignSentState::run($campaign->refresh());
    }

    /**
     * A channel that cannot send is finished, not paused, so the campaign is reconciled
     * here the same way a completed one reconciles it. Without this the campaign waits in
     * SENDING for a channel that has already given up.
     */
    private function stopChannel(WhatsappDeliveryChannel $channel, WhatsappCampaign $campaign): void
    {
        $channel->update(['state' => WhatsappDeliveryChannelStateEnum::STOPPED]);

        UpdateWhatsappCampaignSentState::run($campaign->refresh());
    }

    private function hasBeenSentTo(WhatsappRecipient $recipient): bool
    {
        return (bool) $recipient->meta_chat_message_id;
    }

    private function sendToRecipient(
        WhatsappCampaign $campaign,
        WhatsappRecipient $recipient,
        string $phoneNumberId,
        string $accessToken
    ): void {
        $session = $this->resolveSession($campaign, $recipient);

        if (!$session) {
            return;
        }

        $template = $campaign->metaMessageTemplate;
        $language = (string) $template->language;

        $tags   = Arr::get($template->data ?? [], 'merge_tags.body', []);
        $merged = $this->mergeTagValues($recipient, $session, $tags);

        /* Rendered before the send is attempted so a failure keeps the text it was going to
           send; an unresolved tag stays as its {{n}} placeholder, which is what shows the
           agent the slot that had no value. */
        $messageText = $this->renderTemplateBody($template->id, $campaign->shop_id, $template->name, $language, $merged['values']);

        // WhatsApp rejects a blank parameter, so a template whose tags cannot all be
        // filled for this contact is not sent to them rather than sent broken.
        if ($merged['missing']) {
            $this->recordFailure($session, $campaign, $recipient, $messageText, __('Missing :tags', [
                'tags' => implode(', ', $merged['missing']),
            ]));

            return;
        }

        $built = $this->templatePayload(
            $template->id,
            $campaign->shop_id,
            $recipient->phone,
            $template->name,
            $language,
            $merged['values'],
            $phoneNumberId,
            $accessToken,
            $this->headerMediaId
        );

        if (!$built['ok']) {
            $this->recordFailure($session, $campaign, $recipient, $messageText, $built['message']);

            return;
        }

        $this->headerMediaId = $built['header_media_id'] ?? null;

        if ($this->isWhatsappSendHeldLocally('newsletter', [
            'whatsapp_campaign_id'  => $campaign->id,
            'whatsapp_recipient_id' => $recipient->id,
            'template'              => $template->name,
            'message_text'          => $messageText,
        ])) {
            return;
        }

        $send = fn () => Http::withToken($accessToken)->post(
            $this->whatsappEndpoint($phoneNumberId.'/marketing_messages'),
            $built['payload'] + ['recipient_type' => 'individual']
        );

        // Meta fixes a Coexistence number at 20 messages a second, shared by every channel
        // sending for it; Cloud API numbers keep the unthrottled loop.
        try {
            $response = $this->isWhatsappCoexistence($campaign->shop)
                ? Redis::throttle('whatsapp-send:'.$phoneNumberId)->allow(self::COEXISTENCE_MESSAGES_PER_SECOND)->every(1)->block(60)->then($send, fn () => null)
                : $send();
        } catch (ConnectionException $exception) {
            $this->recordFailure($session, $campaign, $recipient, $messageText, __('WhatsApp could not be reached: :error', [
                'error' => $exception->getMessage(),
            ]));

            return;
        }

        if (!$response) {
            $this->recordFailure($session, $campaign, $recipient, $messageText, __('WhatsApp was too busy to send this message.'));

            return;
        }

        if ($response->failed()) {
            $this->recordFailure(
                $session,
                $campaign,
                $recipient,
                $messageText,
                Arr::get($response->json(), 'error.message') ?: __('Failed to send WhatsApp message.')
            );

            return;
        }

        $headerMedia = $built['header_media'] ?? null;

        $metaChatMessage = StoreMetaChatMessage::run($session, [
            'meta_message_id' => Arr::get($response->json(), 'messages.0.id'),
            'message_type'    => $headerMedia ? $this->headerMessageType($headerMedia) : ChatMessageTypeEnum::TEXT,
            'sender_type'     => ChatSenderTypeEnum::SYSTEM_CAMPAIGN,
            'state'           => ChatMessageStateEnum::SENT,
            'message_text'    => $messageText ?: null,
            'media_id'        => $headerMedia?->id,
            'metadata'        => [
                'template'                 => $template->name,
                'meta_message_template_id' => $template->id,
                'template_parameters'  => $merged['values'],
                'whatsapp_campaign_id' => $campaign->id,
                'wa_status'            => 'sent',
            ],
        ]);

        $recipient->update(['meta_chat_message_id' => $metaChatMessage->id]);

        $session->update(['last_agent_message_at' => now()]);

        $this->parkSession($session);
    }

    /**
     * A promotion is not a conversation. Left open, every recipient shows up in the inbox as
     * a chat waiting for an agent and the customers who actually wrote back drown among them.
     * Closing it here, without the system notice and broadcast a manual close makes, keeps it
     * out of the inbox until the customer replies, when the incoming webhook reopens it to
     * waiting like any other closed chat. A chat an agent is already handling is left alone.
     */
    public function parkSession(MetaChatSession $session): void
    {
        $isBeingHandled = $session->assignments()
            ->where('status', ChatAssignmentStatusEnum::ACTIVE->value)
            ->exists();

        if ($isBeingHandled || $session->status === ChatSessionStatusEnum::CLOSED) {
            return;
        }

        $session->update([
            'status'    => ChatSessionStatusEnum::CLOSED,
            'closed_by' => ChatSessionClosedByTypeEnum::SYSTEM,
            'closed_at' => now(),
        ]);
    }

    /**
     * The values the template's slots are filled with, taken from the snapshot
     * FillWhatsappRecipientData wrote when the audience was picked.
     *
     * The stored tag list is what says the snapshot still answers the right questions: a
     * template swapped after the picker ran, or a row stored before snapshots existed, leaves
     * values that belong to different slots, and filling {{1}} with the wrong one sends a
     * plausible looking message saying something untrue. Falling back to resolving is the
     * slower path, not the wrong one, so a mismatch takes it rather than refusing to send.
     *
     * @param  array<int, string>  $tags
     * @return array{values: array<int, string|null>, missing: array<int, string>}
     */
    private function mergeTagValues(WhatsappRecipient $recipient, MetaChatSession $session, array $tags): array
    {
        $snapshot = $recipient->data ?? [];

        if (Arr::get($snapshot, 'merge_tags') == $tags) {
            return [
                'values'  => Arr::get($snapshot, 'template_parameters', []),
                'missing' => Arr::get($snapshot, 'missing_tags', []),
            ];
        }

        return $tags
            ? ResolveWhatsappTemplateTags::run($session, $tags)
            : ['values' => [], 'missing' => []];
    }

    /**
     * The recipient row records who was messaged, which is the customer when there is one,
     * so the session is found by phone number the same way StoreMetaChatSession created it.
     */
    private function resolveSession(WhatsappCampaign $campaign, WhatsappRecipient $recipient): ?MetaChatSession
    {
        return MetaChatSession::where('shop_id', $campaign->shop_id)
            ->whereRaw("regexp_replace(phone_number, '[^0-9]', '', 'g') = ?", [$recipient->phone])
            ->latest('id')
            ->first();
    }

    /**
     * A failure is kept against the contact's thread rather than dropped, carrying the text
     * that was going to be sent, so both what was missed and why are visible where the rest
     * of their history is.
     *
     * The recipient is linked to that message the same way a sent one is, so every attempt
     * points at the record of itself and a re-run does not message them twice.
     */
    private function recordFailure(MetaChatSession $session, WhatsappCampaign $campaign, WhatsappRecipient $recipient, string $messageText, string $reason): void
    {
        $metaChatMessage = StoreMetaChatMessage::run($session, [
            'message_type' => ChatMessageTypeEnum::TEXT,
            'sender_type'  => ChatSenderTypeEnum::SYSTEM_CAMPAIGN,
            'state'        => ChatMessageStateEnum::FAILED,
            'message_text' => $messageText ?: null,
            'metadata'     => [
                'whatsapp_campaign_id'   => $campaign->id,
                'whatsapp_recipient_id'  => $recipient->id,
                'wa_status'              => 'failed',
                /* Shaped like the webhook's `errors.0` so the chat UI reads the reason from
                   the same wa_error.message path whichever way the failure arrived. */
                'wa_error'               => ['message' => $reason],
            ],
        ]);

        $recipient->update(['meta_chat_message_id' => $metaChatMessage->id]);

        /* The send never reached Meta, so no wamid was issued and no status webhook will
           ever follow; this is the only record these failures get. */
        StoreMetaTrackingEvent::run(
            MetaTrackingEventTypeEnum::FAILED,
            $metaChatMessage,
            data: [
                'whatsapp_campaign_id'  => $campaign->id,
                'whatsapp_recipient_id' => $recipient->id,
                'error'                 => $reason,
            ]
        );
    }

    public string $commandSignature = 'whatsapp-campaign:send-channel {channel?}';

    public function asCommand(Command $command): int
    {
        if ($command->argument('channel')) {
            $channel = WhatsappDeliveryChannel::findOrFail($command->argument('channel'));
            $this->handle($channel->id, false);

            return 0;
        }

        foreach (WhatsappDeliveryChannel::where('state', WhatsappDeliveryChannelStateEnum::READY)->whereNotNull('whatsapp_campaign_id')->get() as $channel) {
            SendWhatsappDeliveryChannel::dispatch($channel->id);
        }

        return 0;
    }
}
