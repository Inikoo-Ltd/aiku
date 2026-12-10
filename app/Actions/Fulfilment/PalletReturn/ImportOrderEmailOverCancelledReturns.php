<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 09 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Fulfilment\PalletReturn;

use App\Actions\Chat\ChatSession\StoreChatEvent;
use App\Actions\Chat\WithChatAgentAuthorisation;
use App\Events\BroadcastRealtimeChat;
use App\Http\Resources\CRM\Livechat\ChatMessageResource;
use App\Models\Catalogue\Shop;
use App\Models\Chat\ChatMessage;
use App\Models\Fulfilment\FulfilmentCustomer;
use App\Models\Fulfilment\PalletReturn;
use App\Models\SysAdmin\User;
use App\Services\Gmail\GmailClient;
use App\Services\Gmail\GmailMessageParser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * HELP-5187. The "Make the order anyway" button of an order email whose PO is only on cancelled
 * returns: the email is read again from Gmail and made into a return, unless a live return has
 * that PO by now (the same order resent twice, or made by hand meanwhile).
 */
class ImportOrderEmailOverCancelledReturns
{
    use AsAction;
    use WithChatAgentAuthorisation;

    public function handle(ChatMessage $chatMessage, User $user): PalletReturn
    {
        $held = Arr::get($chatMessage->metadata, 'order_email_on_cancelled_returns');
        if (! $held || isset($held['pallet_return'])) {
            throw ValidationException::withMessages(['message' => __('This email has no order to make.')]);
        }

        $raw   = GmailClient::forShop($chatMessage->chatSession->shop)?->getMessage($chatMessage->metadata['gmail_message_id']);
        $html  = $raw ? GmailMessageParser::htmlBody($raw) : null;
        $fulfilmentCustomer = FulfilmentCustomer::findOrFail($held['fulfilment_customer_id']);
        $order = $html ? ImportPalletReturnFromOrderEmail::parse(GmailMessageParser::header($raw, 'Subject'), $html, array_keys(ImportPalletReturnsFromPickNotice::make()->storedItemsByCode($fulfilmentCustomer))) : null;
        if ($order === null || $order['order'] !== $held['order']) {
            throw ValidationException::withMessages(['message' => __('The email could not be read again from Gmail.')]);
        }

        $palletReturn = DB::transaction(function () use ($fulfilmentCustomer, $order, $chatMessage, $held, $user) {
            FulfilmentCustomer::whereKey($fulfilmentCustomer->id)->lockForUpdate()->first();

            // A cancelled return keeps its reference, which stays unique: "1987 bamborough 2", as staff type it.
            $taken = $fulfilmentCustomer->palletReturns()->withTrashed()->pluck('customer_reference')->filter()->map(fn (string $reference) => mb_strtolower($reference))->all();
            $base  = $order['customer_reference'];
            for ($copy = 2; in_array(mb_strtolower($order['customer_reference']), $taken, true); $copy++) {
                $order['customer_reference'] = "$base $copy";
            }

            $palletReturn = ImportPalletReturnsFromPickNotice::make()->importOrders($fulfilmentCustomer, [$order], $chatMessage->metadata['gmail_message_id'], 'order_email', evenIfCancelled: true)[0] ?? null;
            if (! $palletReturn) {
                throw ValidationException::withMessages(['message' => __('PO :order is on a return that is not cancelled now.', ['order' => $order['order']])]);
            }

            $data = $palletReturn->data;
            Arr::set($data, 'order_email.over_cancelled_returns', ['returns' => $held['cancelled_returns'], 'user_id' => $user->id]);
            $palletReturn->update(['data' => $data]);

            $metadata = $chatMessage->metadata;
            Arr::set($metadata, 'order_email_on_cancelled_returns.pallet_return', $palletReturn->reference);
            $chatMessage->update(['metadata' => $metadata]);

            return $palletReturn;
        });

        StoreChatEvent::make()->internalNote($chatMessage->chatSession, __(':user made :return from this email, although PO :order was on cancelled :cancelled.', [
            'user'      => $user->contact_name ?: $user->username,
            'return'    => $palletReturn->reference,
            'order'     => $order['order'],
            'cancelled' => implode(', ', $held['cancelled_returns']),
        ]), $user->id);
        BroadcastRealtimeChat::dispatch($chatMessage->refresh());

        return $palletReturn;
    }

    public function authorize(ActionRequest $request): bool
    {
        $shop = $request->route('chatMessage')?->chatSession?->shop;

        return $shop instanceof Shop && $this->userCanActOnChatOnShop($request->user(), $shop);
    }

    public function asController(string $organisation, ChatMessage $chatMessage, ActionRequest $request): JsonResponse
    {
        try {
            $this->handle($chatMessage, $request->user());
        } catch (ValidationException $exception) {
            return response()->json(['message' => collect($exception->errors())->flatten()->first()], 422);
        }

        return response()->json(['data' => new ChatMessageResource($chatMessage->refresh())]);
    }
}
