<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 30 Jun 2026 21:08:17 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\ChatSession;

use App\Enums\CRM\Livechat\ChatActorTypeEnum;
use App\Enums\CRM\Livechat\ChatAssignmentStatusEnum;
use App\Enums\CRM\Livechat\ChatChannelEnum;
use App\Enums\CRM\Livechat\ChatEventTypeEnum;
use App\Enums\CRM\Livechat\ChatMessageTypeEnum;
use App\Enums\CRM\Livechat\ChatPriorityEnum;
use App\Enums\CRM\Livechat\ChatSenderTypeEnum;
use App\Enums\CRM\Livechat\ChatSessionStatusEnum;
use App\Models\Catalogue\Shop;
use App\Models\Chat\ChatSession;
use App\Models\CRM\WebUser;
use Illuminate\Http\JsonResponse;
use App\Services\Gmail\GmailClient;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class StoreOfflineMessage
{
    use AsAction;
    use WithTrustedChatWebUser;

    public function handle(Shop $shop, array $data): ChatSession
    {
        $data['web_user_id'] = $data['trusted_web_user_id'] ?? $this->trustedWebUserId($data['web_user_id'] ?? null);
        $data                = $this->withWebUserContact($data);

        return DB::transaction(function () use ($shop, $data) {
            $session = $this->findSession($shop, $data['session_ulid'] ?? null)
                ?? $this->findOpenGuestSessionByEmail($shop, $data);

            if ($session) {
                $this->reopenSessionIfNeeded($session, $data);
            } else {
                $session = $this->createSession($shop, $data);
            }

            $this->updateOfflineContactMetadata($session, $data);

            $this->routeRepliesToEmail($session, $data);

            $this->sendOfflineMessage($session, $data);

            return $session;
        });
    }

    /**
     * A logged in customer is already known to us, so the form does not ask them to type their
     * name and email again; whatever they left blank is taken from their account.
     */
    private function withWebUserContact(array $data): array
    {
        $webUser = blank($data['web_user_id'] ?? null) ? null : WebUser::find($data['web_user_id']);

        if (!$webUser) {
            return $data;
        }

        $data['name']  = $data['name']  ?? $webUser->contact_name ?? $webUser->username;
        $data['email'] = $data['email'] ?? $webUser->email;

        return $data;
    }

    private function findSession(Shop $shop, ?string $ulid): ?ChatSession
    {
        if (empty($ulid)) {
            return null;
        }

        return ChatSession::where('ulid', $ulid)
            ->where('shop_id', $shop->id)
            ->first();
    }

    /**
     * A guest who writes again without the widget's chat id, from another browser or a form sent
     * twice, joins the conversation still waiting under their email instead of opening another.
     * A scanner that never kept the id opened 318 conversations saying "e" this way (HELP-3467).
     */
    private function findOpenGuestSessionByEmail(Shop $shop, array $data): ?ChatSession
    {
        if (!blank($data['web_user_id'] ?? null) || blank($data['email'] ?? null)) {
            return null;
        }

        return ChatSession::where('shop_id', $shop->id)
            ->whereNull('web_user_id')
            ->where('status', '!=', ChatSessionStatusEnum::CLOSED)
            ->whereRaw("lower(metadata->>'email') = ?", [strtolower($data['email'])])
            ->latest('id')
            ->first();
    }

    /**
     * A customer writing again after the conversation was closed is new work nobody holds yet, so it goes back to the
     * waiting queue for every agent to see, as an email reply does, rather than to the agent who closed it (HELP-3660).
     * A conversation still open stays with whoever holds it.
     */
    private function reopenSessionIfNeeded(ChatSession $session, array $data): void
    {
        if (! $session->isClosed()) {
            return;
        }

        $session->update([
            'status'    => ChatSessionStatusEnum::WAITING,
            'closed_by' => null,
            'closed_at' => null,
        ]);

        $session->assignments()
            ->where('status', ChatAssignmentStatusEnum::ACTIVE->value)
            ->update([
                'status'      => ChatAssignmentStatusEnum::RESOLVED->value,
                'resolved_at' => now(),
            ]);

        $this->logReopenEvent($session, $data);
    }

    private function logReopenEvent(ChatSession $session, array $data): void
    {
        $payload = [
            'reopened_at' => now()->toISOString(),
            'session_previous_status' => $session->getOriginal('status'),
            'session_new_status' => $session->status->value,
            'name' => $data['name'] ?? null,
            'email' => $data['email'] ?? null,
            'message' => $data['message'],
            'is_offline_message' => true,
        ];

        $actorType = $data['sender_type'] ? ChatActorTypeEnum::USER : ChatActorTypeEnum::GUEST;

        StoreChatEvent::make()->customEvent(
            $session,
            ChatEventTypeEnum::REOPEN,
            $actorType,
            $data['web_user_id'],
            $payload
        );
    }

    private function createSession(Shop $shop, array $data): ChatSession
    {
        return StoreChatSession::run([
            'shop_id' => $shop->id ?? null,
            'trusted_web_user_id' => $data['web_user_id'] ?? null,
            'language_id'         => $data['language_id'] ?? null,
            'priority' => ChatPriorityEnum::NORMAL,
        ]);
    }

    private function updateOfflineContactMetadata(ChatSession $session, array $data): void
    {
        $old = $session->metadata ?? [];

        $session->update([
            'metadata' => array_merge($old, [
                'name'  => $old['name']   ?? $data['name']  ?? null,
                'email' => $data['email'] ?? $old['email'] ?? null,
                // The form has just told them we are offline and will get back to them.
                SendOutOfHoursReply::SENT_KEY => now()->toISOString(),
            ]),
        ]);
    }

    /**
     * The form is only shown when nobody is on cover, and it asks for an email address because
     * the answer is written hours later, into a widget the visitor closed on their way out. A
     * website conversation is not delivered anywhere, so the answer went nowhere; an email one
     * is sent through the mailbox the shop already answers on, and their reply comes back to the
     * same thread. Off until a shop turns it on, and never on without a mailbox to send from.
     */
    private function routeRepliesToEmail(ChatSession $session, array $data): void
    {
        $settings = $session->shop?->settings ?? [];

        if (!Arr::get($settings, 'chat.email_offline_replies') || !$session->shop || !GmailClient::isShopMailboxUsable($session->shop)) {
            return;
        }

        if (blank($data['email'] ?? null)) {
            return;
        }

        $metadata = $session->metadata ?? [];

        $session->update([
            'channel'  => ChatChannelEnum::EMAIL,
            'metadata' => array_merge($metadata, [
                'email_from'      => $metadata['email_from'] ?? $data['email'],
                'email_from_name' => $metadata['email_from_name'] ?? $data['name'],
                'email_subject'   => $metadata['email_subject'] ?? __('Your message to :shop', ['shop' => $session->shop->name]),
            ]),
        ]);
    }

    private function sendOfflineMessage(ChatSession $session, array $data): void
    {
        $messageData = [
            'message_text' => $data['message'],
            'message_type' => ChatMessageTypeEnum::TEXT->value,
            'sender_type' => $data['sender_type'] === ChatSenderTypeEnum::USER->value && !blank($data['web_user_id'] ?? null)
                ? ChatSenderTypeEnum::USER->value
                : ChatSenderTypeEnum::GUEST->value,
            'sender_id' => $data['web_user_id'] ?? null,
            'page_url'  => $data['page_url'] ?? null,
            'attachments' => $data['attachments'] ?? [],
        ];

        $message = SendChatMessage::run($session, $messageData);

        $message->update([
            'metadata' => array_merge($message->metadata ?? [], [
                'is_offline_message' => true,
            ]),
        ]);

        NotifyOfflineMessageReplyOnWhatsapp::markPending($session);
    }

    public function asController(ActionRequest $request): JsonResponse
    {
        $shop = Shop::findOrFail($request->validated('shop_id'));

        $refusal = SendChatMessage::make()->customerUploadRefusal($request);

        if ($refusal) {
            return response()->json(['message' => $refusal['message']], $refusal['code']);
        }

        $session = $this->handle($shop, $request->validated());

        $response = [
            'status'  => 'success',
            'message' => __('Message received. We will contact you via email.'),
        ];

        if ($this->isCallersOwnSession($session, $request->validated('session_ulid'))) {
            $response['session_ulid'] = $session->ulid;
            $response['data']         = ['ulid' => $session->ulid];
        }

        return response()->json($response);
    }

    /**
     * The chat id is the only key a website guest holds to read a conversation, so it goes back
     * only to whoever opened the conversation or already had its id. A post joined to an open
     * conversation by email alone is written by anyone who types that address, and must not be
     * handed someone else's conversation.
     */
    private function isCallersOwnSession(ChatSession $session, ?string $requestedUlid): bool
    {
        return $session->wasRecentlyCreated || ($requestedUlid !== null && $session->ulid === $requestedUlid);
    }

    public function rules(ActionRequest $request): array
    {
        return [
            'web_user_id' => [
                Rule::requiredIf(fn () => $request->input('sender_type') === ChatSenderTypeEnum::USER->value),
                'nullable',
                'integer',
                'exists:web_users,id',
            ],

            'shop_id' => ['required', 'integer', 'exists:shops,id'],
            'session_ulid' => ['nullable', 'string'],
            'name' => [
                Rule::requiredIf(fn () => blank($request->input('web_user_id'))),
                'nullable',
                'string',
                'max:100',
            ],
            'email' => [
                Rule::requiredIf(fn () => blank($request->input('web_user_id'))),
                'nullable',
                'email',
                'max:150',
            ],
            'message' => ['required', 'string', 'max:5000'],
            'attachments'   => ['sometimes', 'array', 'max:10'],
            'attachments.*' => [File::types(SendChatMessage::ATTACHMENT_TYPES)->max(SendChatMessage::MAX_CUSTOMER_FILE_BYTES / 1024)],
            'page_url' => ['nullable', 'url:http,https', 'max:2048'],
            'language_id' => ['required', 'integer', 'exists:languages,id'],
            'sender_type' => [
                'required',
                Rule::enum(ChatSenderTypeEnum::class),
            ],
        ];
    }
}
