<?php

/*
 * Created: Fri, 04 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\CRM\ShoppingAssistant;

use App\Enums\Fulfilment\Pallet\PalletStateEnum;
use App\Enums\Fulfilment\PalletDelivery\PalletDeliveryStateEnum;
use App\Enums\Fulfilment\PalletReturn\PalletReturnStateEnum;
use App\Enums\Fulfilment\RentalAgreementClause\RentalAgreementCauseStateEnum;
use App\Enums\Fulfilment\StoredItem\StoredItemStateEnum;
use App\Models\Fulfilment\FulfilmentCustomer;
use App\Models\Fulfilment\PalletDelivery;
use App\Models\Fulfilment\PalletReturn;
use App\Models\Fulfilment\RentalAgreementClause;
use App\Models\Fulfilment\StoredItem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Merlin's fulfilment edition (INI-660): a fulfilment customer stores their own goods with us, so
 * Merlin answers about their account, not our range. Every lookup starts from the signed-in
 * customer's fulfilment_customer_id in the query itself (hard rule: never another customer's data),
 * and every figure is a line written here, under the reply, never by the model. An agreed price with
 * a 100% discount is left out: some agreements use it to leave a charge to be added by hand, so it is
 * never shown as free.
 */
class GetShoppingAssistantFulfilmentTools
{
    use AsObject;

    public const array TOOLS = ['fulfilment_stock', 'fulfilment_orders', 'fulfilment_account'];

    public const int MAX_LINES = 10;

    public const int MAX_PALLETS = 5;

    /**
     * The newest active clause per item, exactly as CalculateRecurringBillTransactionDiscountPercentage
     * bills it. Rent is billed from the rental's own price, which the asset's copy can lag behind. Shared with
     * Aura's fulfilment block and the customer portal so all quote the same price.
     *
     * @return Collection<int, array{code: string, name: string, unit: ?string, list_price: float, percentage_off: float, agreed_price: float}>
     */
    public static function agreedPrices(FulfilmentCustomer $fulfilmentCustomer): Collection
    {
        return $fulfilmentCustomer->rentalAgreementClauses()->where('state', RentalAgreementCauseStateEnum::ACTIVE)->with(['asset:id,code,name,price,unit', 'asset.rental:id,asset_id,price'])->get()
            ->unique('asset_id')
            ->filter(fn (RentalAgreementClause $clause) => $clause->asset)
            ->map(function (RentalAgreementClause $clause): array {
                $listPrice = (float) ($clause->asset->rental?->price ?? $clause->asset->price);

                return [
                    'code'           => $clause->asset->code,
                    'name'           => $clause->asset->name,
                    'unit'           => $clause->asset->unit,
                    'list_price'     => $listPrice,
                    'percentage_off' => (float) $clause->percentage_off,
                    'agreed_price'   => round($listPrice * (100 - (float) $clause->percentage_off) / 100, 4),
                ];
            })
            ->values();
    }

    /**
     * @return array<int, array{type: string, function: array{name: string, description: string, parameters: array<string, mixed>}}>
     */
    public function definitions(): array
    {
        $tool = fn (string $name, string $description, array $properties) => ['type' => 'function', 'function' => ['name' => $name, 'description' => $description, 'parameters' => ['type' => 'object', 'properties' => $properties]]];

        return [
            $tool('fulfilment_stock', 'The customer\'s own goods stored in our warehouse: how many of each item (SKU) they have and on which pallets. The system lists them under your reply.', [
                'query' => ['type' => 'string', 'description' => 'The item code (SKU), barcode or words of its name, as the customer wrote them. Empty for their whole stock.'],
            ]),
            $tool('fulfilment_orders', 'Where the customer\'s orders for us to pick and send are (with tracking once dispatched), and their deliveries of goods to our warehouse. The system lists them under your reply.', [
                'reference' => ['type' => 'string', 'description' => 'An order or delivery reference, their own reference or their sales channel\'s order number, as they wrote it. Empty for their latest ones.'],
            ]),
            $tool('fulfilment_account', 'The customer\'s account with us: pallets and items stored, the bill running now and their agreed prices. The system lists them under your reply.', []),
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     *
     * @return array{content: array<string, mixed>, products: array{}, error: ?string, fact?: string}
     */
    public function execute(string $name, FulfilmentCustomer $fulfilmentCustomer, array $arguments, string $locale): array
    {
        return match ($name) {
            'fulfilment_stock'   => $this->stock($fulfilmentCustomer, trim((string) ($arguments['query'] ?? '')), $locale),
            'fulfilment_orders'  => $this->orders($fulfilmentCustomer, trim((string) ($arguments['reference'] ?? '')), $locale),
            'fulfilment_account' => $this->account($fulfilmentCustomer, $locale),
        };
    }

    private function stock(FulfilmentCustomer $fulfilmentCustomer, string $query, string $locale): array
    {
        $token = mb_strtoupper(str_replace([' ', '-'], '', $query));
        $items = StoredItem::where('fulfilment_customer_id', $fulfilmentCustomer->id)
            ->whereIn('state', [StoredItemStateEnum::ACTIVE->value, StoredItemStateEnum::DISCONTINUING->value])
            ->when($query !== '', fn ($items) => $items->where(fn ($match) => $match
                ->whereRaw("translate(upper(reference COLLATE \"C\"), ' -', '') like ?", ['%'.addcslashes($token, '%_\\').'%'])
                ->orWhereRaw('name ilike ?', ['%'.addcslashes($query, '%_\\').'%'])
                ->orWhere('barcode', $query)))
            ->orderByDesc('total_quantity')
            ->limit(self::MAX_LINES)
            ->get(['id', 'reference', 'name', 'total_quantity']);

        if ($items->isEmpty()) {
            return $this->result(['found' => false, 'note' => $query === '' ? 'They have no items stored with us. Say so in one sentence.' : 'None of their stored items matches. Say so in one sentence and ask for the item code as it shows in their portal.']);
        }

        $pallets = DB::table('pallet_stored_items')
            ->join('pallets', 'pallets.id', '=', 'pallet_stored_items.pallet_id')
            ->where('pallets.fulfilment_customer_id', $fulfilmentCustomer->id)
            ->whereIn('pallet_stored_items.stored_item_id', $items->pluck('id'))
            ->where('pallet_stored_items.quantity', '>', 0)
            ->where('pallets.state', PalletStateEnum::STORING->value)
            ->orderBy('pallets.reference')
            ->get(['pallet_stored_items.stored_item_id', 'pallets.reference'])
            ->groupBy('stored_item_id');

        $lines = $items->map(function (StoredItem $item) use ($pallets, $locale) {
            $line = trim($item->reference.' · '.$item->name, ' ·').': '.__(':quantity in stock', ['quantity' => Number::format((float) $item->total_quantity, locale: $locale)], $locale);
            $on   = $pallets->get($item->id, collect())->pluck('reference')->unique();

            return $on->isEmpty() ? $line : $line.' ('.__('pallets: :pallets', ['pallets' => $on->take(self::MAX_PALLETS)->implode(', ').($on->count() > self::MAX_PALLETS ? ', …' : '')], $locale).')';
        });

        return $this->result(['found' => true, 'note' => 'The quantities are listed under your reply. Write one short lead-in without any figure.'], $lines->implode("\n"));
    }

    private function orders(FulfilmentCustomer $fulfilmentCustomer, string $reference, string $locale): array
    {
        $token  = mb_strtoupper(str_replace([' ', '-'], '', $reference));
        $match  = fn (array $columns) => fn ($query) => $query->where(function ($query) use ($columns, $token) {
            foreach ($columns as $column) {
                $query->orWhereRaw("translate(upper($column), ' -', '') = ?", [$token]);
            }
        });
        $returns = PalletReturn::where('fulfilment_customer_id', $fulfilmentCustomer->id)
            ->when($reference !== '', $match(['reference', 'customer_reference', 'platform_order_id']))
            ->with('shipments.shipper')
            ->latest('id')
            ->limit($reference !== '' ? 3 : 5)
            ->get();
        $deliveries = PalletDelivery::where('fulfilment_customer_id', $fulfilmentCustomer->id)
            ->when($reference !== '', $match(['reference', 'customer_reference']))
            ->withCount('pallets')
            ->latest('id')
            ->limit(3)
            ->get();

        if ($returns->isEmpty() && $deliveries->isEmpty()) {
            return $this->result(['found' => false, 'note' => $reference === ''
                ? 'They have no orders or deliveries with us yet. Say so in one sentence.'
                : 'No order or delivery of theirs has that reference. Never say it is lost or was not received: say we cannot find it under that reference and ask for another reference, or offer a person (offer_reason order_question).']);
        }

        $tracking = GetShoppingAssistantTools::make();
        $lines    = $returns->toBase()->map(function (PalletReturn $palletReturn) use ($tracking, $locale) {
            $line = __('Order :reference', ['reference' => $palletReturn->reference], $locale)
                .($palletReturn->customer_reference ? ' ('.$palletReturn->customer_reference.')' : '')
                .': '.$this->returnState($palletReturn, $locale);
            $numbers = $tracking->trackingOf($palletReturn->shipments);

            return $numbers->isEmpty() ? $line : $line."\n".__('Tracking: :tracking', ['tracking' => $numbers->implode(', ')], $locale);
        })->merge($deliveries->map(fn (PalletDelivery $palletDelivery) => __('Delivery :reference', ['reference' => $palletDelivery->reference], $locale)
            .($palletDelivery->customer_reference ? ' ('.$palletDelivery->customer_reference.')' : '')
            .': '.$this->deliveryState($palletDelivery, $locale)
            .($palletDelivery->pallets_count ? ', '.__('pallets: :pallets', ['pallets' => Number::format($palletDelivery->pallets_count, locale: $locale)], $locale) : '')));

        return $this->result([
            'found' => true,
            'note'  => 'Where each order and delivery is, with tracking, is listed under your reply. Write one short lead-in without any figure, date or reference. You cannot change, cancel or hurry an order or chase a carrier: for those, offer a person with offer_reason order_question.',
        ], $lines->implode("\n"));
    }

    private function account(FulfilmentCustomer $fulfilmentCustomer, string $locale): array
    {
        $currency = $fulfilmentCustomer->customer->shop->currency?->code ?? 'GBP';
        $lines    = [__('Pallets stored: :pallets. Items stored: :items.', [
            'pallets' => Number::format((int) $fulfilmentCustomer->number_pallets_status_storing, locale: $locale),
            'items'   => Number::format((int) $fulfilmentCustomer->number_stored_items_state_active, locale: $locale),
        ], $locale)];

        if ($bill = $fulfilmentCustomer->currentRecurringBill) {
            $lines[] = __('Your current bill :reference, from :date: :amount so far, plus VAT.', [
                'reference' => $bill->reference,
                'date'      => $bill->start_date?->locale($locale)->isoFormat('LL'),
                'amount'    => Number::currency((float) $bill->net_amount, $bill->currency?->code ?? $currency, $locale),
            ], $locale);
        }

        $agreed       = self::agreedPrices($fulfilmentCustomer)->filter(fn (array $price) => $price['percentage_off'] < 100);
        $arePublished = (bool) $fulfilmentCustomer->rentalAgreement?->hasPublishedPrices();
        $prices       = $arePublished ? $agreed->take(self::MAX_LINES) : collect();
        if ($prices->isNotEmpty()) {
            $lines[] = __('Your agreed prices, plus VAT:', [], $locale);
            foreach ($prices as $price) {
                $lines[] = $price['name'].': '.Number::currency($price['agreed_price'], $currency, $locale).($price['unit'] ? ' / '.$price['unit'] : '');
            }
        }

        $note = match (true) {
            $prices->isNotEmpty() => 'Their stock counts, current bill and agreed prices are listed under your reply. Write one short lead-in without any figure. A price not listed is the list price in shop_information, or a question for our team: never work one out.',
            $agreed->isNotEmpty() => 'Their stock counts and current bill are listed under your reply. Write one short lead-in without any figure. They may have prices agreed with our team that you cannot see: never say they have none and never give a list price from shop_information as what they pay. When they ask what something costs them, say our team can confirm their prices and use answer_kind offer_person with offer_reason not_sure.',
            default               => 'Their stock counts and current bill are listed under your reply. They have no agreed prices with us, so never say their prices are listed. Write one short lead-in without any figure. For what a service costs them, call shop_information and answer only from its texts with answer_kind shop_answer, else use answer_kind offer_person with offer_reason not_sure: never work a price out.',
        };

        return $this->result(['agreed_prices' => $prices->isNotEmpty(), 'note' => $note], implode("\n", $lines));
    }

    private function returnState(PalletReturn $palletReturn, string $locale): string
    {
        return match ($palletReturn->state) {
            PalletReturnStateEnum::IN_PROCESS => __('not sent to us yet, still open in your portal', [], $locale),
            PalletReturnStateEnum::SUBMITTED  => __('received, waiting to be confirmed', [], $locale),
            PalletReturnStateEnum::CONFIRMED  => __('confirmed, waiting to be picked', [], $locale),
            PalletReturnStateEnum::PICKING    => __('being picked', [], $locale),
            PalletReturnStateEnum::PICKED     => __('picked, waiting to be sent', [], $locale),
            PalletReturnStateEnum::DISPATCHED => __('dispatched on :date', ['date' => $palletReturn->dispatched_at?->locale($locale)->isoFormat('LL')], $locale),
            PalletReturnStateEnum::CANCEL     => __('cancelled', [], $locale),
        };
    }

    private function deliveryState(PalletDelivery $palletDelivery, string $locale): string
    {
        return match ($palletDelivery->state) {
            PalletDeliveryStateEnum::IN_PROCESS   => __('still being prepared in your portal, not sent to us yet', [], $locale),
            PalletDeliveryStateEnum::SUBMITTED    => __('sent to us, waiting to be confirmed', [], $locale),
            PalletDeliveryStateEnum::CONFIRMED    => __('confirmed, waiting to arrive at our warehouse', [], $locale),
            PalletDeliveryStateEnum::RECEIVED     => __('arrived, waiting to be booked in', [], $locale),
            PalletDeliveryStateEnum::NOT_RECEIVED => __('marked as not received: our team can tell you more', [], $locale),
            PalletDeliveryStateEnum::BOOKING_IN   => __('being booked in', [], $locale),
            PalletDeliveryStateEnum::BOOKED_IN    => __('booked in on :date', ['date' => $palletDelivery->booked_in_at?->locale($locale)->isoFormat('LL')], $locale),
        };
    }

    /**
     * @param  array<string, mixed>  $content
     *
     * @return array{content: array<string, mixed>, products: array{}, error: null, fact?: string}
     */
    private function result(array $content, ?string $fact = null): array
    {
        return array_merge(['content' => $content, 'products' => [], 'error' => null], $fact !== null ? ['fact' => $fact] : []);
    }
}
