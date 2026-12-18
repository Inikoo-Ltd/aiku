<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Created: Thu, 09 Jul 2026, Bali, Indonesia
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Comms\Outbox\AbandonedCart;

use App\Actions\Comms\EmailBulkRun\UpdateEmailBulkRunRecipientStoredAt;
use App\Actions\Comms\Outbox\WithGenerateEmailBulkRuns;
use App\Enums\Comms\Outbox\OutboxCodeEnum;
use App\Enums\Comms\Outbox\OutboxStateEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Enums\Ordering\Order\OrderStatusEnum;
use App\Models\Catalogue\Product;
use App\Models\Comms\Outbox;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * A basket is abandoned when the customer has not changed it for the interval of the reminder. Each
 * basket gets the reminders in order, 1st, 2nd and 3rd, whatever was sent to other baskets. A basket
 * changed again carries on with the next reminder, and starts again REPEAT_DAYS after the last one.
 * A customer never gets two reminders, whichever they are, less than DAYS_BETWEEN_REMINDERS apart.
 * Baskets last changed before FRESH_START were missed by the old reminders and are left alone.
 * Baskets left for longer than the interval plus CATCH_UP_DAYS are too old to be reminded.
 */
class ProcessAbandonedCartReminderPerOutbox
{
    use WithGenerateEmailBulkRuns;
    use AsAction;

    public const array REMINDER_CODES = [
        OutboxCodeEnum::ABANDONED_CART_REMINDER_1,
        OutboxCodeEnum::ABANDONED_CART_REMINDER_2,
        OutboxCodeEnum::ABANDONED_CART_REMINDER_3,
    ];
    public const string FRESH_START = '2026-12-16 00:00:00';
    public const int DAYS_BETWEEN_REMINDERS = 2;
    public const int REPEAT_DAYS = 7;
    public const int CATCH_UP_DAYS = 14;
    public const int CHUNK_SIZE = 50;

    public string $jobQueue = 'ses';

    public function handle(Outbox $outbox): void
    {
        if (!$outbox->shop->is_aiku || !$outbox->interval) {
            return;
        }

        $recipients = $this->recipientsQuery($outbox)
            ->orderBy('customers.id')
            ->get()
            ->filter(fn (object $customer) => filter_var($customer->email, FILTER_VALIDATE_EMAIL))
            ->map(fn (object $customer) => [
                'id'       => $customer->id,
                'order_id' => $customer->order_id,
            ]);

        if ($recipients->isEmpty()) {
            return;
        }

        $sentAt       = now()->utc();
        $emailBulkRun = $this->upsertEmailBulkRuns($outbox, $sentAt->toDateTimeString());

        foreach ($recipients->chunk(self::CHUNK_SIZE) as $customers) {
            ProcessAbandonedCartReminderRecipients::dispatch($emailBulkRun->id, $customers->values()->all());
        }

        $emailBulkRun->update([
            'recipients_prepared_at' => now(),
            'recipients_count'       => $recipients->count(),
        ]);

        UpdateEmailBulkRunRecipientStoredAt::run($emailBulkRun);

        $outbox->update([
            'last_sent_at' => $sentAt
        ]);
    }

    public function recipientsQuery(Outbox $outbox): Builder
    {
        $abandonedAt = now()->subHours($outbox->interval);

        $reminders                = Outbox::where('shop_id', $outbox->shop_id)->whereIn('code', self::REMINDER_CODES)->orderBy('code')->get();
        $thisAndLaterReminderIds  = $reminders->where('code.value', '>=', $outbox->code->value)->pluck('id')->all();
        $previousReminder         = $reminders->where('code.value', '<', $outbox->code->value)
            ->where('state', OutboxStateEnum::ACTIVE)
            ->where('is_applicable', true)
            ->whereNotNull('interval')
            ->last();

        $query = DB::table('customers')
            ->join('customer_comms', 'customer_comms.customer_id', '=', 'customers.id')
            ->join('orders', 'orders.id', '=', 'customers.current_order_in_basket_id')
            ->where('customers.shop_id', $outbox->shop_id)
            ->whereNull('customers.deleted_at')
            ->whereNotNull('customers.email')
            ->where('customers.email', '!=', '')
            ->where('customer_comms.is_subscribed_to_abandoned_cart', true)
            ->where('orders.state', OrderStateEnum::CREATING->value)
            ->where('orders.status', OrderStatusEnum::CREATING->value)
            ->whereNull('orders.submitted_at')
            ->whereNull('orders.deleted_at')
            ->where('orders.updated_by_customer_at', '<=', $abandonedAt)
            ->where('orders.updated_by_customer_at', '>', $abandonedAt->copy()->subDays(self::CATCH_UP_DAYS))
            ->where('orders.updated_by_customer_at', '>=', self::FRESH_START)
            ->whereExists(function (Builder $query) {
                $query->select(DB::raw(1))
                    ->from('transactions')
                    ->whereColumn('transactions.order_id', 'orders.id')
                    ->where('transactions.model_type', class_basename(Product::class))
                    ->whereNull('transactions.deleted_at');
            })
            ->whereNotExists(fn (Builder $query) => $this->reminderSentToBasket($query, $thisAndLaterReminderIds))
            ->whereNotExists(
                fn (Builder $query) => $this->reminderSentToCustomer($query, $reminders->pluck('id')->all())
                    ->where('dispatched_emails.created_at', '>', now()->subDays(self::DAYS_BETWEEN_REMINDERS))
            )
            ->select('customers.id', 'customers.email', 'orders.id as order_id');

        if ($previousReminder) {
            $hoursBetweenReminders = max(0, $outbox->interval - $previousReminder->interval);

            $query->whereExists(
                fn (Builder $query) => $this->reminderSentToBasket($query, [$previousReminder->id])
                    ->where('dispatched_emails.created_at', '<=', now()->subHours($hoursBetweenReminders))
            );
        }

        return $query;
    }

    private function reminderSentToCustomer(Builder $query, array $reminderIds): Builder
    {
        return $query->select(DB::raw(1))
            ->from('customer_has_dispatched_emails')
            ->join('dispatched_emails', 'dispatched_emails.id', '=', 'customer_has_dispatched_emails.dispatched_email_id')
            ->whereColumn('customer_has_dispatched_emails.customer_id', 'customers.id')
            ->whereIn('dispatched_emails.outbox_id', $reminderIds);
    }

    private function reminderSentToBasket(Builder $query, array $reminderIds): Builder
    {
        return $this->reminderSentToCustomer($query, $reminderIds)
            ->whereColumn('dispatched_emails.created_at', '>=', 'orders.created_at')
            ->whereRaw('dispatched_emails.created_at >= least(orders.updated_by_customer_at, ?::timestamptz)', [now()->subDays(self::REPEAT_DAYS)->toIso8601String()]);
    }
}
