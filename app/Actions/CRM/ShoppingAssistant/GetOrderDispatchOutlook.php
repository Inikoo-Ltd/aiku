<?php

/*
 * Created: Thu, 19 Nov 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\CRM\ShoppingAssistant;

use App\Actions\Dispatching\Capacity\GetWarehouseCapacity;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteTypeEnum;
use App\Models\Catalogue\Shop;
use App\Models\Dispatching\DeliveryNote;
use App\Models\HumanResources\Holiday;
use App\Models\Inventory\Warehouse;
use App\Models\Ordering\Order;
use Carbon\Carbon;
use Illuminate\Support\Carbon as LaravelCarbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * INI-392. Where an order in our warehouse stands, for the AI shopping assistant: an estimated
 * dispatch day range worked out from this week's pace, or why it is stuck. Raul, 19 Nov 2026: an
 * estimate from data, always said to be one, never a promise; a stuck order is told plainly so the
 * customer can act. The queue size and the daily pace are commercially sensitive: they are used here
 * and never returned. Only the delivery note of this customer's own order is read; the queue is an
 * aggregate count.
 *
 * kind: estimate (from, to), waiting_decision (items a picker could not find, waiting for customer
 * services), warehouse_hold (held on our side), overdue (waiting far longer than this week's pace,
 * or picked or being packed past the same bar: INI-691, an order in packing for eleven days was told
 * it was nearly ready).
 *
 * Days the organisation is closed (its HR holidays, public and company) are not working days: no
 * dispatch date falls on one and waiting through one does not make an order overdue. Around a long
 * closure the pace is the one of the week before it, as the quiet week says nothing.
 */
class GetOrderDispatchOutlook
{
    use AsObject;

    public const int CACHE_SECONDS = 900;

    public const float FAST = 1.2;

    public const float SLOW = 0.8;

    /**
     * INI-394 backtest (8 weeks of prod history, 19 Nov 2026): wholesale queues swing more, so their
     * range is wider. UK wholesale hits rose from 82% to 90% at the same median width of 3 days.
     */
    public const float WHOLESALE_FAST = 1.5;

    public const float WHOLESALE_SLOW = 0.6;

    public const int OVERDUE_MIN_HOURS = 120;

    public const int OVERDUE_MEDIANS = 3;

    public const int MAX_DAYS = 15;

    /**
     * HELP-4886. Busier than usual when the orders waiting in the warehouse are more than this many
     * days of this week's pace: our shipping page promises dispatch in 1-2 working days.
     */
    public const float BUSY_DAYS = 2;

    public const int LONG_CLOSURE_DAYS = 3;

    /**
     * The last day before a long closure ends early: at Christmas 2026 the UK warehouses stop at
     * 11:00 or 12:00 and the Slovak one at 12:00. HR holidays hold whole days only.
     */
    public const int LAST_DAY_CLOSES_AT_HOUR = 11;

    /**
     * @return array{kind: string, from?: Carbon, to?: Carbon, busy?: bool, items?: array<int, string>, delivery_note_id: int}|null
     */
    public function handle(Order $order, ?Carbon $now = null): ?array
    {
        $now  = $now ?? now();
        $note = $order->deliveryNotes()
            ->whereNotIn('state', [DeliveryNoteStateEnum::DISPATCHED->value, DeliveryNoteStateEnum::CANCELLED->value])
            ->latest('id')
            ->first();

        if (!$note || !$note->warehouse_id) {
            return null;
        }

        if ($note->number_items_waiting_crm > 0) {
            return ['kind' => 'waiting_decision', 'items' => $this->waitingItems($note), 'delivery_note_id' => $note->id];
        }

        if ($note->state === DeliveryNoteStateEnum::HANDLING_BLOCKED || $note->number_items_waiting_warehouse > 0 || $order->is_handling_on_hold) {
            return ['kind' => 'warehouse_hold', 'delivery_note_id' => $note->id];
        }

        $beingPacked = in_array($note->state, GetWarehouseCapacity::WAITING_TO_BE_PACKED, true);
        if (!$beingPacked && !in_array($note->state, GetWarehouseCapacity::WAITING_TO_BE_PICKED, true)) {
            return null;
        }

        $stream   = $this->streamOf($note->shop_id);
        $timezone = $note->warehouse->organisation->timezone?->name ?? 'UTC';
        $placed   = Carbon::parse($note->date);
        $closures = $this->closures($note->warehouse->organisation_id, $placed->min($now));
        $capacity = $this->capacity($note->warehouse, $stream, $now, $timezone, $closures);
        $pace     = (float) ($capacity['out_per_day'] ?? 0);
        $overdue  = max(self::OVERDUE_MIN_HOURS, self::OVERDUE_MEDIANS * (float) ($capacity['median_hours'] ?? 0));

        if ($placed->diffInHours($now) - 24 * $this->closedDaysBetween($placed, $now, $timezone, $closures) > $overdue) {
            return ['kind' => 'overdue', 'delivery_note_id' => $note->id];
        }

        if ($beingPacked) {
            return null;
        }

        if ($pace <= 0) {
            return null;
        }

        $ahead = $this->ordersAhead($note->warehouse_id, $stream, $note);
        $range = $this->range($ahead, $pace, $stream, $now, $timezone, $closures);

        if (!$range) {
            return null;
        }

        $backlog = $this->isPriority($note) ? $ahead : $this->ordersAhead($note->warehouse_id, $stream);

        return ['kind' => 'estimate', ...$range, 'busy' => $backlog / $pace > self::BUSY_DAYS, 'delivery_note_id' => $note->id];
    }

    /**
     * HELP-4886. The same estimate for an order placed now in this shop, for "how long is dispatch at
     * the moment?": it goes behind every order already waiting in the warehouse the shop's last orders
     * went to most in the last 30 days, so in a busy week it follows the real backlog, not the 30-day
     * figure or a website text. too_far when the backlog is deeper than MAX_DAYS: no date is given then.
     * busy when the backlog is more than BUSY_DAYS of this week's pace.
     *
     * @return array{from: Carbon, to: Carbon, busy: bool}|array{too_far: true}|null
     */
    public function forNewOrder(Shop $shop, ?Carbon $now = null): ?array
    {
        $warehouseId = DB::table('delivery_notes')->where('shop_id', $shop->id)->whereNotNull('warehouse_id')->whereNull('deleted_at')->where('date', '>=', now()->subDays(30))
            ->groupBy('warehouse_id')->orderByRaw('count(*) desc')->value('warehouse_id');
        $warehouse   = $warehouseId ? Warehouse::find($warehouseId) : null;

        if (!$warehouse) {
            return null;
        }

        $now      = $now ?? now();
        $stream   = $this->streamOf($shop->id);
        $timezone = $warehouse->organisation->timezone?->name ?? 'UTC';
        $closures = $this->closures($warehouse->organisation_id, $now);
        $capacity = $this->capacity($warehouse, $stream, $now, $timezone, $closures);
        $pace     = (float) ($capacity['out_per_day'] ?? 0);

        if ($pace <= 0) {
            return null;
        }

        $ahead = $this->ordersAhead($warehouse->id, $stream);
        $range = $this->range($ahead, $pace, $stream, $now, $timezone, $closures);

        return $range ? [...$range, 'busy' => $ahead / $pace > self::BUSY_DAYS] : ['too_far' => true];
    }

    /**
     * @param  Collection<int, Holiday>  $closures
     *
     * @return array{from: Carbon, to: Carbon}|null
     */
    private function range(int $ahead, float $pace, string $stream, Carbon $now, string $timezone, Collection $closures): ?array
    {
        $wholesale = $stream === GetWarehouseCapacity::WHOLESALE;
        $fast      = (int) floor($ahead / ($pace * ($wholesale ? self::WHOLESALE_FAST : self::FAST)));
        $slow      = (int) ceil(($ahead + 1) / ($pace * ($wholesale ? self::WHOLESALE_SLOW : self::SLOW)));

        if ($slow > self::MAX_DAYS) {
            return null;
        }

        return [
            'from' => $this->workingDaysFrom($now, $fast, $timezone, $closures),
            'to'   => $this->workingDaysFrom($now, max($slow, $fast), $timezone, $closures),
        ];
    }

    private function streamOf(?int $shopId): string
    {
        $isDropshipping = $shopId && DB::table('shops')->where('id', $shopId)->whereRaw(Shop::dispatchingChannelSql().' = ?', [ShopTypeEnum::DROPSHIPPING->value])->exists();

        return $isDropshipping ? GetWarehouseCapacity::DROPSHIPPING : GetWarehouseCapacity::WHOLESALE;
    }

    /**
     * Delivery notes of the same warehouse and stream that will leave before this one: every one
     * already picked or being packed, and those waiting to be picked that the warehouse takes first.
     * Premium dispatch and replacements are picked before the rest, as in the warehouse lists
     * (IsDeliveryNotesIndex is_priority): a priority note only waits for older priority ones, any
     * other note for every priority one and every older one (PRE-154). Notes on hold are left out:
     * they do not hold this one up. Without a note (an order placed now) every note waiting in the
     * warehouse is ahead.
     */
    private function ordersAhead(int $warehouseId, string $stream, ?DeliveryNote $note = null): int
    {
        $dropshippingShopIds = DB::table('shops')->whereRaw(Shop::dispatchingChannelSql().' = ?', [ShopTypeEnum::DROPSHIPPING->value])->pluck('id');
        $toPick              = array_map(fn (DeliveryNoteStateEnum $state) => $state->value, array_filter(GetWarehouseCapacity::WAITING_TO_BE_PICKED, fn (DeliveryNoteStateEnum $state) => $state !== DeliveryNoteStateEnum::HANDLING_BLOCKED));
        $afterPick           = array_map(fn (DeliveryNoteStateEnum $state) => $state->value, [...GetWarehouseCapacity::WAITING_TO_BE_PACKED, ...GetWarehouseCapacity::WAITING_TO_BE_SHIPPED]);

        $priority            = fn ($query) => $query->where('is_premium_dispatch', true)->orWhere('type', DeliveryNoteTypeEnum::REPLACEMENT->value);

        return DB::table('delivery_notes')
            ->where('warehouse_id', $warehouseId)
            ->whereNull('deleted_at')
            ->when($note, fn ($query) => $query->where('id', '!=', $note->id))
            ->when(
                $stream === GetWarehouseCapacity::DROPSHIPPING,
                fn ($query) => $query->whereIn('shop_id', $dropshippingShopIds),
                fn ($query) => $query->where(fn ($query) => $query->whereNotIn('shop_id', $dropshippingShopIds)->orWhereNull('shop_id'))
            )
            ->where(fn ($query) => $query->whereIn('state', $afterPick)
                ->orWhere(fn ($query) => $query->whereIn('state', $toPick)->when($note, fn ($query) => $query->where(
                    fn ($query) => $query->where('date', '<', $note->date)
                        ->where($priority, null, null, $this->isPriority($note) ? 'and' : 'or')
                ))))
            ->count();
    }

    private function isPriority(DeliveryNote $note): bool
    {
        return $note->is_premium_dispatch || $note->type === DeliveryNoteTypeEnum::REPLACEMENT;
    }

    /**
     * @return array<int, string>
     */
    private function waitingItems(DeliveryNote $note): array
    {
        return DB::table('delivery_note_items')
            ->join('transactions', 'transactions.id', '=', 'delivery_note_items.transaction_id')
            ->join('products', fn ($join) => $join->on('products.id', '=', 'transactions.model_id')->where('transactions.model_type', 'Product'))
            ->where('delivery_note_items.delivery_note_id', $note->id)
            ->where('delivery_note_items.quantity_waiting_crm', '>', 0)
            ->orderBy('products.code')
            ->limit(10)
            ->pluck('products.name')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, Holiday>  $closures
     */
    private function workingDaysFrom(Carbon $now, int $days, string $timezone, Collection $closures): Carbon
    {
        $local = $now->copy()->setTimezone($timezone);
        $day   = $local->copy()->startOfDay();

        if ($local->hour >= self::LAST_DAY_CLOSES_AT_HOUR && $this->longClosures($closures)->contains(fn (Holiday $closure) => $closure->from->toDateString() === $day->copy()->addDay()->toDateString())) {
            $day->addDay();
        }

        while (!$this->isWorkingDay($day, $closures)) {
            $day->addDay();
        }
        for ($added = 0; $added < $days;) {
            $day->addDay();
            if ($this->isWorkingDay($day, $closures)) {
                $added++;
            }
        }

        return $day;
    }

    /**
     * @param  Collection<int, Holiday>  $closures
     */
    private function isWorkingDay(Carbon $day, Collection $closures): bool
    {
        return !$day->isWeekend() && !$this->isClosed($day, $closures);
    }

    /**
     * @param  Collection<int, Holiday>  $closures
     */
    private function isClosed(Carbon $day, Collection $closures): bool
    {
        $date = $day->toDateString();

        return $closures->contains(fn (Holiday $closure) => $closure->from->toDateString() <= $date && $closure->to->toDateString() >= $date);
    }

    /**
     * @param  Collection<int, Holiday>  $closures
     */
    private function closedDaysBetween(Carbon $from, Carbon $to, string $timezone, Collection $closures): int
    {
        $last   = $to->copy()->setTimezone($timezone)->startOfDay();
        $closed = 0;
        for ($day = $from->copy()->setTimezone($timezone)->startOfDay()->addDay(); $day->lte($last); $day->addDay()) {
            $closed += (int) $this->isClosed($day, $closures);
        }

        return $closed;
    }

    /**
     * @return Collection<int, Holiday>
     */
    private function closures(int $organisationId, Carbon $since): Collection
    {
        return Holiday::where('organisation_id', $organisationId)
            ->whereDate('to', '>=', $since->copy()->subDays(GetWarehouseCapacity::DEMAND_DAYS + 1)->toDateString())
            ->get(['from', 'to']);
    }

    /**
     * @param  Collection<int, Holiday>  $closures
     *
     * @return Collection<int, Holiday>
     */
    private function longClosures(Collection $closures): Collection
    {
        return $closures->filter(fn (Holiday $closure) => $closure->from->diffInDays($closure->to) + 1 >= self::LONG_CLOSURE_DAYS);
    }

    /**
     * @param  Collection<int, Holiday>  $closures
     *
     * @return array<string, mixed>
     */
    private function capacity(Warehouse $warehouse, string $stream, Carbon $now, string $timezone, Collection $closures): array
    {
        return Cache::remember('dispatch-outlook-capacity:'.$warehouse->id.':'.$stream, self::CACHE_SECONDS, fn () => GetWarehouseCapacity::run($warehouse, $stream, $this->paceAsOf($now, $timezone, $closures)));
    }

    /**
     * The start of a long closure while it runs and until a full week has passed after it, else null.
     *
     * @param  Collection<int, Holiday>  $closures
     */
    private function paceAsOf(Carbon $now, string $timezone, Collection $closures): ?LaravelCarbon
    {
        $today   = $now->copy()->setTimezone($timezone)->toDateString();
        $closure = $this->longClosures($closures)
            ->filter(fn (Holiday $closure) => $closure->from->toDateString() <= $today && $closure->to->copy()->addDays(GetWarehouseCapacity::DEMAND_DAYS)->toDateString() >= $today)
            ->sortByDesc('from')
            ->first();

        return $closure ? LaravelCarbon::parse($closure->from->toDateString(), $timezone)->utc() : null;
    }
}
