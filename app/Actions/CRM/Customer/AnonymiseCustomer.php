<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 23 Aug 2026 10:12:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\CRM\Customer;

use App\Actions\Catalogue\Shop\Hydrators\ShopHydrateCustomers;
use App\Actions\Chat\ChatSession\ArchiveChatMedia;
use App\Actions\Comms\Email\SendAccountErasedEmail;
use App\Actions\Comms\WhatsappSubscriber\SyncCustomerWhatsappSubscriber;
use App\Actions\OrgAction;
use App\Enums\Accounting\Invoice\InvoicePayStatusEnum;
use App\Enums\Accounting\Invoice\InvoiceTypeEnum;
use App\Enums\CRM\Livechat\ChatActorTypeEnum;
use App\Enums\CRM\Livechat\ChatAiDraftStatusEnum;
use App\Enums\CRM\Livechat\ChatEventTypeEnum;
use App\Enums\CRM\Livechat\ChatSenderTypeEnum;
use App\Models\Chat\ChatAiDraft;
use App\Models\Chat\ChatAuraQuestion;
use App\Models\Chat\ChatEvent;
use App\Models\Chat\ChatKnowledgeEntry;
use App\Models\Chat\ChatMessage;
use App\Models\Chat\ChatMessageTranslation;
use App\Models\Chat\ChatPhoneCall;
use App\Models\Chat\ChatReplyExample;
use App\Models\Chat\ChatSession;
use App\Models\Chat\ChatTurnReading;
use App\Models\Chat\MetaChatCall;
use App\Models\Chat\MetaChatEvent;
use App\Models\Chat\MetaChatMessage;
use App\Models\Chat\MetaChatMessageTranslation;
use App\Models\Chat\MetaChatSession;
use App\Models\Chat\MetaTrackingEvent;
use App\Models\Tasks\StaffTask;
use App\Models\Comms\ChatEmailRecipient;
use App\Models\Comms\EmailAddress;
use App\Models\Comms\EmailArchiveMessage;
use App\Models\Comms\WhatsappRecipient;
use App\Models\Comms\WhatsappSubscriber;
use App\Models\CRM\Customer;
use App\Models\CRM\CustomerCompanyDetailsLog;
use App\Models\CRM\Prospect;
use App\Models\CRM\CustomerClaim\CustomerClaim;
use App\Models\CRM\ShoppingAssistant\ShoppingAssistantConversation;
use App\Actions\CRM\ShoppingAssistant\WipeShoppingAssistantConversations;
use App\Models\CRM\WebUser;
use App\Models\Helpers\Address;
use App\Models\Helpers\Audit;
use App\Models\Helpers\Media;
use App\Models\SysAdmin\User;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Schema;
use Laravel\Nightwatch\Facades\Nightwatch;
use Lorisleiva\Actions\ActionRequest;
use OwenIt\Auditing\Events\AuditCustom;

class AnonymiseCustomer extends OrgAction
{
    public string $commandSignature = 'customer:anonymise {slug} {--reason=} {--keep-company-name} {--fraud-note=}';

    public const string ERASED = '[erased]';

    public const string AUDIT_EVENT = 'anonymised';

    public const string DELETED_CAUSE = 'anonymised';

    private const string FORMER_CHAT_MESSAGE_CLASS = 'App\\Models\\CRM\\Livechat\\ChatMessage';

    private const array KEPT_DRAFT_FACTS = ['mode', 'model', 'client', 'shadow', 'instant', 'cost', 'user_id', 'near_match', 'premonitions', 'source', 'topic'];

    private const array EVENT_KEYS_ABOUT_CUSTOMER = ['name', 'email', 'phone', 'phone_number', 'message', 'subject', 'contact_name', 'customer_name', 'guest_identifier', 'ip_address', 'user_agent'];

    private Customer $customer;

    public const string HELD_AUDIT_EVENT = 'erasure_held';

    public const string HELD_DELETED_CAUSE = 'erasure_held';

    public function handle(Customer $customer, string $reason, bool $keepCompanyName = false, ?string $fraudNote = null): Customer
    {
        if (static::isAnonymised($customer) || static::isErasureHeld($customer)) {
            return $customer;
        }

        if ($holdReasons = static::erasureHoldReasons($customer, $fraudNote)) {
            return $this->holdErasure($customer, $reason, $holdReasons, $fraudNote);
        }

        SendAccountErasedEmail::run($customer);

        $webUserIds = $customer->webUsers()->withTrashed()->pluck('id');
        $emails     = $customer->webUsers()->withTrashed()->pluck('email')->push($customer->email);

        DB::transaction(fn () => Customer::withoutAuditing(function () use ($customer, $keepCompanyName, $webUserIds, $emails) {
            $this->anonymiseAddresses($customer);
            $this->anonymiseCustomerRecord($customer, $keepCompanyName);
            $this->anonymiseCustomerClients($customer);
            $this->anonymiseWebUsers($customer);
            $this->anonymiseChats($customer, $emails);
            $this->anonymiseShoppingAssistantConversations($customer);
            $this->anonymiseClaims($customer);
            $this->anonymiseDispatchedEmailRecipients($customer, $webUserIds->all());
            $this->unsubscribeFromAllComms($customer);
            $customer->mitSavedCard()->delete();
            $this->scrubEarlierAudits($customer, $webUserIds->all());

            $customer->delete();
        }, globally: true));

        $customer->unsearchable();
        $this->removeChatsFromSearch($customer);
        $this->writeErasureAudit($customer, $reason, $keepCompanyName);

        ShopHydrateCustomers::dispatch($customer->shop);

        return $customer;
    }

    public static function isAnonymised(Customer $customer): bool
    {
        return $customer->trashed() && Arr::get($customer->data, 'deleted.cause') === self::DELETED_CAUSE;
    }

    public static function isErasureHeld(Customer $customer): bool
    {
        return $customer->trashed() && Arr::get($customer->data, 'deleted.cause') === self::HELD_DELETED_CAUSE;
    }

    /**
     * Erasure gives way to fraud prevention and to money still owed (GDPR art. 17(3)(e)): such a
     * customer is closed but their identity is kept, so it can be checked or claimed later (HELP-4652).
     *
     * @return array<int, string>
     */
    public static function erasureHoldReasons(Customer $customer, ?string $fraudNote = null): array
    {
        $holdReasons = [];
        if (filled($fraudNote)) {
            $holdReasons[] = 'suspected_fraud';
        }
        if ((float)$customer->balance < 0 || static::unpaidInvoicesQuery($customer)->exists()) {
            $holdReasons[] = 'owes_money';
        }

        return $holdReasons;
    }

    public static function unpaidInvoicesQuery(Customer $customer): HasMany
    {
        return $customer->invoices()
            ->where('type', InvoiceTypeEnum::INVOICE)
            ->where('pay_status', InvoicePayStatusEnum::UNPAID)
            ->where('in_process', false)
            ->whereColumn('total_amount', '>', 'payment_amount')
            ->where('date', '>=', now()->subYear());
    }

    /** @param array<int, string> $holdReasons */
    private function holdErasure(Customer $customer, string $reason, array $holdReasons, ?string $fraudNote): Customer
    {
        DB::transaction(function () use ($customer) {
            $customer->webUsers()->get()->each(fn (WebUser $webUser) => $webUser->delete());
            $this->unsubscribeFromAllComms($customer);
            $customer->mitSavedCard()->delete();
            $customer->forceFill([
                'data' => array_merge((array)$customer->data, ['deleted' => ['cause' => self::HELD_DELETED_CAUSE, 'at' => now()->toIso8601String()]]),
            ])->saveQuietly();
            $customer->delete();
        });

        $customer->auditEvent     = self::HELD_AUDIT_EVENT;
        $customer->isCustomEvent  = true;
        $customer->auditCustomOld = [];
        $customer->auditCustomNew = [
            'reason'          => $reason,
            'hold_reasons'    => $holdReasons,
            'fraud_note'      => $fraudNote,
            'balance'         => $customer->balance,
            'unpaid_invoices' => static::unpaidInvoicesQuery($customer)->count(),
            'held_at'         => now()->toIso8601String(),
        ];
        Event::dispatch(new AuditCustom($customer));

        ShopHydrateCustomers::dispatch($customer->shop);

        return $customer;
    }

    private function anonymiseCustomerRecord(Customer $customer, bool $keepCompanyName): void
    {
        CustomerCompanyDetailsLog::where('customer_id', $customer->id)->delete();

        $location    = $customer->location;
        $location[2] = '';

        if (!$keepCompanyName) {
            $customer->taxNumber()->delete();
        }

        $customer->forceFill([
            'name'                     => 'Anonymised '.$customer->reference,
            'contact_name'             => null,
            'company_name'             => $keepCompanyName ? $customer->company_name : null,
            'fiscal_name'              => $keepCompanyName ? $customer->fiscal_name : null,
            'email'                    => null,
            'phone'                    => null,
            'marketing_whatsapp_phone' => null,
            'identity_document_type'   => null,
            'identity_document_number' => null,
            'contact_website'          => null,
            'internal_notes'           => null,
            'warehouse_internal_notes' => null,
            'warehouse_public_notes'   => null,
            'rejected_notes'           => null,
            'shop_profile'             => null,
            'accounting_reference'     => null,
            'contact_name_components'  => [],
            'location'                 => $location,
            'address_id'               => null,
            'delivery_address_id'      => null,
            'migration_data'           => [],
            'data'                     => ['deleted' => ['cause' => self::DELETED_CAUSE, 'at' => now()->toIso8601String()]],
        ]);
        $customer->syncSearchableText();
        $customer->saveQuietly();
    }

    private function anonymiseAddresses(Model $model): void
    {
        foreach ($model->addresses as $address) {
            $isSharedWithOtherModels = DB::table('model_has_addresses')
                ->where('address_id', $address->id)
                ->where(fn ($query) => $query->where('model_type', '!=', $model->getMorphClass())->orWhere('model_id', '!=', $model->id))
                ->exists();

            if (!$isSharedWithOtherModels) {
                $this->wipeAddress($address);
            }
        }
        $model->addresses()->detach();
    }

    private function wipeAddress(Address $address): void
    {
        $address->forceFill([
            'address_line_1'      => null,
            'address_line_2'      => null,
            'sorting_code'        => null,
            'postal_code'         => null,
            'dependent_locality'  => null,
            'locality'            => null,
            'administrative_area' => null,
            'latitude'            => null,
            'longitude'           => null,
            'geocoding_metadata'  => null,
            'checksum'            => null,
        ])->saveQuietly();
    }

    private function anonymiseCustomerClients(Customer $customer): void
    {
        foreach ($customer->clients()->withTrashed()->get() as $client) {
            $this->anonymiseAddresses($client);
            $client->forceFill([
                'name'                => 'Anonymised '.$client->reference,
                'contact_name'        => null,
                'company_name'        => null,
                'email'               => null,
                'phone'               => null,
                'address_id'          => null,
                'delivery_address_id' => null,
                'location'            => [],
            ])->saveQuietly();
        }
    }

    private function anonymiseWebUsers(Customer $customer): void
    {
        foreach ($customer->webUsers()->withTrashed()->get() as $webUser) {
            $webUser->tokens()->delete();
            DB::table('web_user_password_resets')->where('web_user_id', $webUser->id)->delete();
            DB::table('web_user_logins')->where('web_user_id', $webUser->id)->update(['ip_address' => null]);

            $webUser->forceFill([
                'username'          => 'gdpr-'.$webUser->id,
                'email'             => 'anonymised-'.$webUser->id.'@example.invalid',
                'contact_name'      => null,
                'about'             => null,
                'password'          => null,
                'remember_token'    => null,
                'email_verified_at' => null,
                'data'              => [],
            ])->saveQuietly();

            if (!$webUser->trashed()) {
                $webUser->delete();
            }
        }
    }

    /**
     * Erases the chats alone. Run it for customers anonymised before this covered WhatsApp,
     * chats in the trash, guest messages, formatted emails, files, AI drafts, the activity log,
     * the mailbox history and the people emailed from a chat: handle() skips them.
     */
    public function eraseChats(Customer $customer): void
    {
        DB::transaction(fn () => $this->anonymiseChats($customer, collect()));
        $this->removeChatsFromSearch($customer);
    }

    private function anonymiseChats(Customer $customer, Collection $emails): void
    {
        $this->anonymiseChatEmailRecipients($customer, $emails->concat($this->chatSessionsOf($customer)->pluck('metadata')->pluck('email')));

        $messages = $this->chatMessagesWrittenBy($customer);
        $this->deleteChatFiles([ChatMessage::class, self::FORMER_CHAT_MESSAGE_CLASS], (clone $messages)->pluck('id'));
        ChatMessageTranslation::whereIn('chat_message_id', (clone $messages)->select('id'))->update(['translated_text' => self::ERASED]);
        $messages->update([
            'message_text'  => self::ERASED,
            'original_text' => null,
            'html_body'     => null,
            'metadata'      => null,
        ]);

        $sessionIds = $this->chatSessionsOf($customer)->pluck('id');
        ChatSession::withTrashed()->whereIn('id', $sessionIds)->update(['metadata' => null, 'guest_identifier' => null, 'noise_note' => null, 'suggestion_hint' => null]);
        $this->anonymiseChatAiRecords('chat_session_id', $sessionIds);
        $this->anonymiseChatEvents(ChatEvent::whereIn('chat_session_id', $sessionIds));
        ChatPhoneCall::where('customer_id', $customer->id)->orWhereIn('chat_session_id', $sessionIds)->update(['contact_name' => null]);
        ChatReplyExample::where('source', 'chat')
            ->whereIn('source_id', ChatMessage::withTrashed()->whereIn('chat_session_id', $sessionIds)->select('id'))
            ->delete();

        $this->anonymiseWhatsappChats($customer);
        $this->anonymiseEmailArchive($customer);
    }

    /**
     * People emailed from a chat have no link to the customer: they are matched by address, or,
     * for a customer erased before this, by an email sent to them whose address was already erased.
     */
    private function anonymiseChatEmailRecipients(Customer $customer, Collection $emails): void
    {
        ChatEmailRecipient::where('shop_id', $customer->shop_id)
            ->where(fn (Builder $query) => $query
                ->whereIn(DB::raw('lower(email)'), $emails->filter()->map(fn (string $email) => mb_strtolower($email))->unique()->values())
                ->orWhereHas('dispatchedEmails.emailAddress', fn (Builder $query) => $query->where('email', 'like', "anonymised-$customer->id-%@example.invalid")))
            ->update(['name' => null, 'email' => DB::raw("'anonymised-$customer->id-' || id || '@example.invalid'")]);
    }

    private function anonymiseWhatsappChats(Customer $customer): void
    {
        $messages = $this->whatsappMessagesWrittenBy($customer);
        $this->deleteChatFiles([MetaChatMessage::class], (clone $messages)->pluck('id'));
        MetaChatMessageTranslation::whereIn('meta_chat_message_id', (clone $messages)->select('id'))->update(['translated_text' => self::ERASED]);
        $messages->update([
            'message_text'  => self::ERASED,
            'original_text' => null,
            'metadata'      => null,
        ]);

        $sessionIds = $this->whatsappSessionsOf($customer)->pluck('id');
        MetaChatSession::withTrashed()->whereIn('id', $sessionIds)->update([
            'phone_number'     => null,
            'whatsapp_user_id' => null,
            'metadata'         => null,
            'guest_identifier' => null,
            'noise_note'       => null,
            'suggestion_hint'  => null,
        ]);
        MetaChatCall::whereIn('meta_chat_session_id', $sessionIds)->update(['phone_number' => null, 'metadata' => null]);
        MetaTrackingEvent::whereIn('meta_chat_session_id', $sessionIds)->update(['data' => DB::raw("data - array['recipient_id', 'recipient_user_id']")]);
        $this->anonymiseChatAiRecords('meta_chat_session_id', $sessionIds);
        $this->anonymiseChatEvents(MetaChatEvent::whereIn('meta_chat_session_id', $sessionIds));

        WhatsappRecipient::where(fn ($query) => $query->where('recipient_type', 'Customer')->where('recipient_id', $customer->id))
            ->orWhere(fn ($query) => $query->where('recipient_type', 'MetaChatSession')->whereIn('recipient_id', $sessionIds))
            ->update(['recipient_name' => null, 'phone' => self::ERASED, 'data' => null]);
    }

    /**
     * What happened, when and by which agent stays, as do the notes staff wrote.
     */
    private function anonymiseChatEvents(Builder $events): void
    {
        $isObject = "jsonb_typeof(payload) = 'object'";

        (clone $events)->whereRaw($isObject)->update(['payload' => DB::raw("payload - array['".implode("', '", self::EVENT_KEYS_ABOUT_CUSTOMER)."']")]);
        (clone $events)->whereRaw($isObject)->where('actor_type', ChatActorTypeEnum::SYSTEM)
            ->whereIn('event_type', [ChatEventTypeEnum::SPAM, ChatEventTypeEnum::NOT_SPAM, ChatEventTypeEnum::RUBBISH])
            ->update(['payload' => DB::raw("payload - 'note'")]);
        (clone $events)->whereRaw($isObject)->where('event_type', ChatEventTypeEnum::INTERNAL_NOTE)
            ->update(['payload' => DB::raw("jsonb_set(payload, '{text}', '\"".self::ERASED."\"')")]);
    }

    /**
     * The rows stay, emptied: ArchiveShopMailbox skips the Gmail ids it already holds, so a
     * deleted email could be read from the mailbox again.
     */
    private function anonymiseEmailArchive(Customer $customer): void
    {
        $emails = EmailArchiveMessage::where('customer_id', $customer->id);

        ChatReplyExample::where('source', 'email')
            ->whereIn('source_id', EmailArchiveMessage::whereIn('gmail_thread_id', (clone $emails)->select('gmail_thread_id'))->select('id'))
            ->delete();

        $emails->update([
            'from_address'        => null,
            'to_addresses'        => null,
            'counterpart_address' => null,
            'subject'             => null,
            'text'                => null,
            'learned_at'          => DB::raw('coalesce(learned_at, now())'),
        ]);
    }

    /**
     * The archive copy goes first, as in RedactChatMessage: a file told to be destroyed must not
     * survive there once its media row is gone.
     *
     * @param array<int, string> $messageClasses
     */
    private function deleteChatFiles(array $messageClasses, Collection $messageIds): void
    {
        $files = Media::whereIn('model_type', $messageClasses)->whereIn('model_id', $messageIds)->get();
        if ($files->isEmpty()) {
            return;
        }

        if (Schema::connection('archive')->hasTable(ArchiveChatMedia::ARCHIVE_TABLE)) {
            DB::connection('archive')->table(ArchiveChatMedia::ARCHIVE_TABLE)->whereIn('media_id', $files->modelKeys())->delete();
        }

        $files->each(fn (Media $file) => $file->delete());
    }

    /**
     * What the AI wrote, read or was asked about these chats goes. Statuses, scores, cost and the
     * facts the adoption figures count by stay. A draft still waiting is settled, so staff are
     * never offered an erased text to send.
     */
    private function anonymiseChatAiRecords(string $sessionColumn, Collection $sessionIds): void
    {
        ChatAuraQuestion::whereIn($sessionColumn, $sessionIds)->update(['question' => self::ERASED, 'answer' => self::ERASED, 'tool_calls' => '[]']);
        ChatTurnReading::whereIn($sessionColumn, $sessionIds)->update(['customer_wrote' => null, 'suggested' => null, 'learned_at' => DB::raw('coalesce(learned_at, now())')]);

        ChatAiDraft::whereIn($sessionColumn, $sessionIds)->where('status', ChatAiDraftStatusEnum::PENDING)->update(['status' => ChatAiDraftStatusEnum::SUPERSEDED]);
        ChatAiDraft::whereIn($sessionColumn, $sessionIds)->update([
            'text'               => self::ERASED,
            'staff_translations' => null,
            'facts'              => DB::raw("case when jsonb_typeof(facts) = 'object' then (select coalesce(jsonb_object_agg(key, value), '{}'::jsonb) from jsonb_each(facts) where key in ('".implode("', '", self::KEPT_DRAFT_FACTS)."')) else '{}'::jsonb end"),
        ]);
    }

    private function removeChatsFromSearch(Customer $customer): void
    {
        $this->chatMessagesWrittenBy($customer)->unsearchable();
        $this->whatsappMessagesWrittenBy($customer)->unsearchable();
    }

    private function chatSessionsOf(Customer $customer): Builder
    {
        return ChatSession::withTrashed()->whereIn('web_user_id', $customer->webUsers()->withTrashed()->select('id'));
    }

    private function whatsappSessionsOf(Customer $customer): Builder
    {
        return MetaChatSession::withTrashed()->where('customer_id', $customer->id);
    }

    private function chatMessagesWrittenBy(Customer $customer): Builder
    {
        return ChatMessage::withTrashed()
            ->whereIn('chat_session_id', $this->chatSessionsOf($customer)->select('id'))
            ->whereIn('sender_type', [ChatSenderTypeEnum::USER, ChatSenderTypeEnum::GUEST]);
    }

    private function whatsappMessagesWrittenBy(Customer $customer): Builder
    {
        return MetaChatMessage::withTrashed()
            ->whereIn('meta_chat_session_id', $this->whatsappSessionsOf($customer)->select('id'))
            ->whereIn('sender_type', [ChatSenderTypeEnum::USER, ChatSenderTypeEnum::GUEST]);
    }

    /**
     * Wipes what the customer wrote and was told by the shopping assistant, the questions it
     * refused, and the shop notes kept from their questions. Counters, tokens, cost and the
     * product ids of the events stay for reporting.
     */
    private function anonymiseShoppingAssistantConversations(Customer $customer): void
    {
        DB::table('shopping_assistant_refusals')->where('customer_id', $customer->id)->update(['question' => null]);

        WipeShoppingAssistantConversations::run(ShoppingAssistantConversation::where('customer_id', $customer->id)->pluck('id')->all());
        $this->deleteKeptNotesOf($customer->id);
    }

    /**
     * The shop notes gurus kept from this customer's questions (before INI-574 removed the gurus):
     * a note carries the customer's own question as its title. Tasks answered before kept_note_id
     * was recorded are matched by that title in the task's shop.
     */
    private function deleteKeptNotesOf(int $customerId): void
    {
        StaffTask::where('data->kind', 'shopping_assistant_team_question')
            ->where('data->customer_id', $customerId)
            ->get()
            ->each(function (StaffTask $task) {
                $notes  = ChatKnowledgeEntry::where('is_manual', true)->where('kind', 'note');
                $noteId = data_get($task->data, 'kept_note_id');

                if ($noteId) {
                    $notes->whereKey($noteId)->delete();
                } elseif (data_get($task->data, 'kept_for_everyone') && data_get($task->data, 'shop_id')) {
                    $questions = array_values(array_filter([data_get($task->data, 'question'), ...array_column(data_get($task->data, 'more_questions', []), 'question')]));
                    $title     = count($questions) > 1
                        ? implode("\n", array_map(fn (string $text, int $index) => ($index + 1).'. '.$text, $questions, array_keys($questions)))
                        : ($questions[0] ?? '');

                    $notes->where('shop_id', data_get($task->data, 'shop_id'))
                        ->where('title', mb_substr(str_replace("\n", ' ', $title), 0, 200))
                        ->where('created_at', '>=', $task->created_at)
                        ->delete();
                }
            });
    }

    /**
     * The customer's own claims keep their lines and amounts for the accounts; their comment and
     * photos go.
     */
    private function anonymiseClaims(Customer $customer): void
    {
        CustomerClaim::where('customer_id', $customer->id)->each(function (CustomerClaim $claim) {
            $claim->update(['comment' => null]);
            $claim->clearMediaCollection(CustomerClaim::PHOTOS);
        });
    }

    private function anonymiseDispatchedEmailRecipients(Customer $customer, array $webUserIds): void
    {
        $dispatchedEmailIds = $customer->dispatchedEmails()->pluck('dispatched_emails.id');

        foreach (['mailshot_recipients', 'email_bulk_run_recipients'] as $table) {
            DB::table($table)->whereIn('dispatched_email_id', $dispatchedEmailIds)->update(['recipient_name' => null]);
        }

        $emailAddressIds = DB::table('dispatched_emails')->whereIn('id', $dispatchedEmailIds)->whereNotNull('email_address_id')->distinct()->pluck('email_address_id');
        foreach (EmailAddress::whereIn('id', $emailAddressIds)->get() as $emailAddress) {
            if ($this->isEmailStillInUse($emailAddress->email, $customer)) {
                continue;
            }
            $emailAddress->updateQuietly(['email' => 'anonymised-'.$customer->id.'-'.$emailAddress->id.'@example.invalid']);
        }
    }

    private function isEmailStillInUse(string $email, Customer $customer): bool
    {
        return Customer::where('email', $email)->where('id', '!=', $customer->id)->exists()
            || WebUser::where('email', $email)->exists()
            || Prospect::where('email', $email)->exists();
    }

    private function unsubscribeFromAllComms(Customer $customer): void
    {
        $comms = $customer->comms;
        if (!$comms) {
            return;
        }

        $unsubscribed = [];
        foreach (Arr::where($comms->getAttributes(), fn ($value, string $key) => str_starts_with($key, 'is_subscribed_to_')) as $column => $value) {
            $channel                                        = substr($column, strlen('is_subscribed_to_'));
            $unsubscribed[$column]                          = false;
            $unsubscribed[$channel.'_unsubscribed_at']      = now();
            $unsubscribed[$channel.'_unsubscribed_origin_type'] = 'Customer';
        }
        $comms->forceFill($unsubscribed)->saveQuietly();

        WhatsappSubscriber::withTrashed()
            ->where('parent_type', 'Customer')
            ->where('parent_id', $customer->id)
            ->update(['consented_at' => null, 'consent' => null]);

        SyncCustomerWhatsappSubscriber::run($customer);
    }

    private function scrubEarlierAudits(Customer $customer, array $webUserIds): void
    {
        Audit::where(function ($query) use ($customer, $webUserIds) {
            $query->where(fn ($q) => $q->where('auditable_type', 'Customer')->where('auditable_id', $customer->id))
                ->orWhere(fn ($q) => $q->where('auditable_type', 'WebUser')->whereIn('auditable_id', $webUserIds))
                ->orWhere(fn ($q) => $q->where('auditable_type', 'CustomerClient')->whereIn('auditable_id', $customer->clients()->withTrashed()->pluck('id')))
                ->orWhere(fn ($q) => $q->where('user_type', 'WebUser')->whereIn('user_id', $webUserIds));
        })->update([
            'old_values' => DB::raw("'{}'::jsonb"),
            'new_values' => DB::raw("'{}'::jsonb"),
            'ip_address' => null,
            'user_agent' => null,
        ]);
    }

    private function writeErasureAudit(Customer $customer, string $reason, bool $keepCompanyName): void
    {
        $customer->auditEvent     = self::AUDIT_EVENT;
        $customer->isCustomEvent  = true;
        $customer->auditCustomOld = [];
        $customer->auditCustomNew = [
            'reason'            => $reason,
            'keep_company_name' => $keepCompanyName,
            'anonymised_at'     => now()->toIso8601String(),
        ];
        Event::dispatch(new AuditCustom($customer));
    }

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return static::canBeAnonymisedBy($request->user(), $this->customer);
    }

    public static function confirmationText(Customer $customer): ?string
    {
        return DeleteCustomer::canBeDeleted($customer) ? null : $customer->reference.' with orders';
    }

    public static function canBeAnonymisedBy(User $user, Customer $customer): bool
    {
        if ($user->authTo("supervisor-crm.$customer->shop_id")) {
            return true;
        }

        return $user->authTo("crm.$customer->shop_id.edit") && DeleteCustomer::canBeDeleted($customer);
    }

    public function rules(): array
    {
        return [
            'reason'            => ['required', 'string', 'max:1000'],
            'reference'         => static::confirmationText($this->customer) === null ? ['nullable'] : ['required', 'string', 'in:'.static::confirmationText($this->customer)],
            'confirmed'         => static::confirmationText($this->customer) === null ? ['accepted'] : ['sometimes'],
            'keep_company_name' => ['sometimes', 'boolean'],
            'fraud_note'        => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    public function asController(Customer $customer, ActionRequest $request): Customer
    {
        $this->customer = $customer;
        $this->initialisationFromShop($customer->shop, $request);

        return $this->handle($customer, $this->validatedData['reason'], (bool)Arr::get($this->validatedData, 'keep_company_name', false), Arr::get($this->validatedData, 'fraud_note'));
    }

    public function htmlResponse(Customer $customer): RedirectResponse
    {
        return Redirect::route('grp.org.shops.show.crm.customers.index', [
            $customer->organisation->slug,
            $customer->shop->slug,
        ]);
    }

    public function action(Customer $customer, string $reason, bool $keepCompanyName = false, ?string $fraudNote = null): Customer
    {
        $this->asAction = true;
        $this->customer = $customer;
        $this->initialisationFromShop($customer->shop, [
            'reason'            => $reason,
            'reference'         => static::confirmationText($customer),
            'confirmed'         => true,
            'keep_company_name' => $keepCompanyName,
        ]);

        return $this->handle($customer, $reason, $keepCompanyName, $fraudNote);
    }

    public function asCommand(Command $command): int
    {
        Nightwatch::dontSample();

        $customer = Customer::withTrashed()->where('slug', $command->argument('slug'))->first();
        if (!$customer) {
            $command->error('Customer not found');

            return 1;
        }
        if (static::isAnonymised($customer) || static::isErasureHeld($customer)) {
            $command->info('Customer '.$customer->reference.' is already anonymised or closed');

            return 0;
        }

        $reason = $command->option('reason') ?: 'GDPR erasure request';

        if (!$command->option('no-interaction') && !$command->confirm("Anonymise customer {$customer->reference} ({$customer->name}, {$customer->shop->slug})? This can not be undone.")) {
            return 1;
        }

        $this->handle($customer, $reason, (bool)$command->option('keep-company-name'), $command->option('fraud-note'));

        $command->info('Customer '.$customer->reference.(static::isErasureHeld($customer) ? ' closed, identity kept (suspected fraud or money owed)' : ' anonymised and soft deleted'));

        return 0;
    }
}
