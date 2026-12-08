<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Fulfilment\PalletReturn;

use App\Actions\Fulfilment\StoredItem\AllocateStoredItemToReturn;
use App\Enums\Fulfilment\PalletReturn\PalletReturnAttachmentScopeEnum;
use App\Enums\Fulfilment\PalletReturn\PalletReturnStateEnum;
use App\Exceptions\Fulfilment\PalletReturnStockShortException;
use App\Models\Fulfilment\AiOrderEmail;
use App\Models\Fulfilment\PalletReturn;
use App\Models\Fulfilment\StoredItem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Nightwatch\Facades\Nightwatch;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

/**
 * HELP-5051. Every 15 minutes. Order emails the routine has not read within the hour go to customer
 * service. A return made from a customer's email for stock not booked in yet waits as a draft
 * holding no stock. Once there is enough free stock it takes its quantity and confirms, and the
 * labels that came with the email become the shipping labels the warehouse prints. A return a
 * person has taken over (lines added, submitted, deleted) is left alone.
 */
class ConfirmAiOrderEmailReturnsWaitingForStock
{
    use AsAction;

    public string $commandSignature = 'fulfilment:confirm-ai-order-email-returns';

    /**
     * An order email the routine has not read within this long goes to customer service: a routine
     * that stopped must never leave a customer's order unseen.
     */
    public const int READ_WITHIN_MINUTES = 60;

    public function handle(): int
    {
        AiOrderEmail::where('state', AiOrderEmail::STATE_WAITING)
            ->where('created_at', '<', now()->subMinutes(self::READ_WITHIN_MINUTES))
            ->each(function (AiOrderEmail $email) {
                try {
                    Cache::lock("ai-order-email:$email->fulfilment_customer_id", 180)->block(120, function () use ($email) {
                        if ($email->refresh()->state !== AiOrderEmail::STATE_WAITING) {
                            return;
                        }

                        // Made or changed already, then the release into the inbox failed: keep the return linked.
                        $made    = PalletReturn::where('data->ai_order_email->gmail_message_id', $email->gmail_message_id)->first();
                        $changed = $made ? null : ImportPalletReturnFromAiOrderEmail::returnChangedBy($email->gmail_message_id);
                        ImportPalletReturnFromAiOrderEmail::make()->release(
                            $email,
                            $made || $changed ? __('Aura made or changed :return from this email; the customer also asks something.', ['return' => ($made ?? $changed)->reference]) : __('Aura did not read it within an hour.'),
                            $made ? AiOrderEmail::STATE_CREATED : ($changed ? AiOrderEmail::STATE_CHANGED : AiOrderEmail::STATE_RELEASED),
                            $made ?? $changed
                        );
                    });
                } catch (Throwable $exception) {
                    Log::error('AI order email not released', ['ai_order_email' => $email->id, 'error' => $exception->getMessage()]);
                }
            });

        $confirmed = 0;

        PalletReturn::query()
            ->where('state', PalletReturnStateEnum::IN_PROCESS)
            ->where('data->ai_order_email->waiting_for_stock', true)
            ->each(function (PalletReturn $palletReturn) use (&$confirmed) {
                try {
                    $confirmed += (int) $this->confirm($palletReturn);
                } catch (Throwable $exception) {
                    Log::error('AI order email return not confirmed', ['pallet_return' => $palletReturn->id, 'error' => $exception->getMessage()]);
                }
            });

        return $confirmed;
    }

    public function confirm(PalletReturn $palletReturn): bool
    {
        // The same lock as the email import, so a change read from a reply is never lost.
        $lock = Cache::lock("ai-order-email:$palletReturn->fulfilment_customer_id", 180);
        if (! $lock->get()) {
            return false;
        }

        try {
            return DB::transaction(function () use ($palletReturn) {
                $palletReturn = PalletReturn::lockForUpdate()->find($palletReturn->id);
                $data         = $palletReturn?->data['ai_order_email'] ?? [];
                $storedItem   = StoredItem::find($data['stored_item_id'] ?? null);
                $quantity     = (float) ($data['quantity'] ?? 0);

                if (! $palletReturn || $palletReturn->state !== PalletReturnStateEnum::IN_PROCESS || ! ($data['waiting_for_stock'] ?? false)
                    || ! $storedItem || $quantity <= 0 || $palletReturn->items()->exists()
                    || AllocateStoredItemToReturn::freeQuantity($palletReturn, $storedItem) < $quantity) {
                    return false;
                }

                AllocateStoredItemToReturn::run($palletReturn, $storedItem, $quantity);
                $palletReturn = SubmitAndConfirmPalletReturn::run($palletReturn->refresh());

                if ($data['kind'] === 'consumer_order' && ($data['label_media_ids'] ?? []) !== []) {
                    DB::table('model_has_attachments')
                        ->where('model_type', 'PalletReturn')
                        ->where('model_id', $palletReturn->id)
                        ->whereIn('media_id', $data['label_media_ids'])
                        ->update(['scope' => PalletReturnAttachmentScopeEnum::SHIPPING_LABEL->value]);
                }

                $palletReturn->update(['data' => array_merge($palletReturn->data, ['ai_order_email' => array_merge($data, ['waiting_for_stock' => false])])]);
                UpdatePalletReturn::make()->action($palletReturn->refresh(), [
                    'internal_notes' => mb_substr(trim($palletReturn->internal_notes."\nConfirmed when the stock came in."), 0, 4000),
                ]);

                return true;
            });
        } catch (PalletReturnStockShortException) {
            return false;
        } finally {
            $lock->release();
        }
    }

    public function asCommand(): int
    {
        Nightwatch::dontSample();

        $this->handle();

        return 0;
    }
}
