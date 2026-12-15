<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Mon, 10 Mar 2025 16:53:20 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\Allegro\Order;

use App\Actions\Dropshipping\CustomerClient\StoreCustomerClient;
use App\Actions\Dropshipping\CustomerClient\UpdateCustomerClient;
use App\Actions\Ordering\Order\StoreOrder;
use App\Actions\Ordering\Order\Traits\WithPayAndSubmitOrder;
use App\Actions\Ordering\Transaction\StoreTransaction;
use App\Actions\Retina\Dropshipping\Client\Traits\WithGeneratedTiktokAddress;
use App\Actions\RetinaAction;
use App\Actions\Traits\WithActionUpdate;
use App\Models\Catalogue\Product;
use App\Models\Dropshipping\AllegroUser;
use App\Models\Dropshipping\CustomerClient;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Helpers\Address;
use App\Models\Helpers\Country;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Concerns\WithAttributes;

class StoreAllegroOrder extends RetinaAction
{
    use AsAction;
    use WithAttributes;
    use WithActionUpdate;
    use WithGeneratedTiktokAddress;
    use WithPayAndSubmitOrder;

    /**
     * @throws \Throwable
     */
    public function handle(AllegroUser $allegroUser, array $allegroOrders): void
    {
        /** @var CustomerSalesChannel $customerSalesChannel */
        $customerSalesChannel = $allegroUser->customerSalesChannel;

        $customerClient = $this->digestAllegroCustomerClient($allegroUser, $allegroOrders);
        [$orderedProducts, $unmatchedLineItems] = $this->digestAllegroProducts($allegroUser, $allegroOrders);

        $orderData = [
            'customer_client_id'        => $customerClient->id,
            'is_shipping_by_external'   => false,
            'platform_id'               => $customerSalesChannel->platform_id,
            'customer_sales_channel_id' => $allegroUser->customer_sales_channel_id,
            'platform_order_id'         => Arr::get($allegroOrders, 'id'),
            'customer_notes'            => Arr::get($allegroOrders, 'note.text'),
            'delivery_address'          => $this->digestAllegroAddress($allegroOrders),
            'data'                      => [
                'allegro_order' => $allegroOrders,
                ...($unmatchedLineItems ? ['allegro_unmatched_line_items' => $unmatchedLineItems] : [])
            ]
        ];

        $order = StoreOrder::make()->action($customerClient, $orderData);

        if ($unmatchedLineItems) {
            $order->update(['internal_notes' => $this->unmatchedLineItemsNote($unmatchedLineItems)]);
        }

        foreach ($orderedProducts as $orderedProduct) {
            $transactionData = [
                'quantity_ordered'        => $orderedProduct['quantity_ordered'],
                'platform_transaction_id' => $orderedProduct['platform_transaction_id'],
            ];

            StoreTransaction::make()->action(
                order: $order,
                historicAsset: $orderedProduct['historicAsset'],
                modelData: $transactionData
            );
        }

        $this->payAndSubmitOrder($order);
    }

    /**
     * @throws \Throwable
     */
    public function digestAllegroCustomerClient(AllegroUser $allegroUser, array $allegroOrderData): CustomerClient
    {
        $allegroOrderAddressData = Arr::get($allegroOrderData, 'delivery.address');
        $reference = trim(Arr::get($allegroOrderAddressData, 'firstName').' '.Arr::get($allegroOrderAddressData, 'lastName') . ' ' . Arr::get($allegroOrderData, 'buyer.login'));

        $customerClientID = DB::table('customer_clients')
            ->select('id')
            ->where('customer_sales_channel_id', $allegroUser->customer_sales_channel_id)
            ->whereRaw('lower(reference) = lower(?)', [$reference])
            ->first();

        if (!$customerClientID) {
            $customerClient = StoreCustomerClient::make()->action($allegroUser->customerSalesChannel, [
                'reference'    => $reference,
                'email'        => Arr::get($allegroOrderData, 'buyer.email'),
                'contact_name' => trim(Arr::get($allegroOrderAddressData, 'firstName').' '.Arr::get($allegroOrderAddressData, 'lastName')),
                'company_name' => Arr::get($allegroOrderAddressData, 'companyName'),
                'phone'        => Arr::get($allegroOrderAddressData, 'phoneNumber'),
                'address'      => $this->digestAllegroAddress($allegroOrderData)->toArray()
            ]);
        } else {
            $customerClient = CustomerClient::find($customerClientID->id);
            $customerClient = UpdateCustomerClient::make()->action($customerClient, [
                'email'        => Arr::get($allegroOrderData, 'buyer.email'),
                'contact_name' => trim(Arr::get($allegroOrderAddressData, 'firstName').' '.Arr::get($allegroOrderAddressData, 'lastName')),
                'company_name' => Arr::get($allegroOrderAddressData, 'companyName'),
                'phone'        => Arr::get($allegroOrderAddressData, 'phoneNumber'),
                'address'      => $this->digestAllegroAddress($allegroOrderData)->toArray()
            ]);
        }

        return $customerClient;
    }

    public function digestAllegroAddress($allegroOrderData): Address
    {
        $allegroOrderAddressData = Arr::get($allegroOrderData, 'delivery.address');
        $country = Country::where('code', Arr::get($allegroOrderAddressData, 'countryCode'))->first();
        if (!$country) {
            $country = Country::where('code', 'GB')->first();
        }

        $address = [
            'address_line_1'      => Arr::get($allegroOrderAddressData, 'street'),
            'address_line_2'      => null,
            'sorting_code'        => null,
            'postal_code'         => Arr::get($allegroOrderAddressData, 'zipCode'),
            'dependent_locality'  => null,
            'locality'            => Arr::get($allegroOrderAddressData, 'city'),
            'administrative_area' => null,
            'country_code'        => $country->code,
            'country_id'          => $country->id
        ];

        return new Address($address);
    }

    /**
     * @return array{0: array<int, array{historicAsset: mixed, quantity_ordered: mixed, platform_transaction_id: string}>, 1: array<int, array{id: mixed, offer_id: mixed, external_id: mixed, name: mixed, quantity: mixed}>}
     */
    public function digestAllegroProducts(AllegroUser $allegroUser, array $allegroOrderData): array
    {
        $orderedProducts    = [];
        $unmatchedLineItems = [];
        foreach (Arr::get($allegroOrderData, 'lineItems', []) as $item) {
            $productId = $this->matchLineItemToProductId($allegroUser, $item);
            $product   = $productId ? Product::find($productId) : null;

            if (!$product) {
                $unmatchedLineItems[] = [
                    'id'          => Arr::get($item, 'id'),
                    'offer_id'    => Arr::get($item, 'offer.id'),
                    'external_id' => Arr::get($item, 'offer.external.id'),
                    'name'        => Arr::get($item, 'offer.name'),
                    'quantity'    => Arr::get($item, 'quantity'),
                ];

                continue;
            }

            $orderedProducts[] = [
                'historicAsset'           => $product->currentHistoricProduct,
                'quantity_ordered'        => Arr::get($item, 'quantity'),
                'platform_transaction_id' => $item['id']
            ];
        }

        return [$orderedProducts, $unmatchedLineItems];
    }

    public function matchLineItemToProductId(AllegroUser $allegroUser, array $lineItem): ?int
    {
        return $this->productIdByOfferId($allegroUser, $lineItem) ?? $this->productIdByExternalId($allegroUser, $lineItem);
    }

    public function productIdByOfferId(AllegroUser $allegroUser, array $lineItem): ?int
    {
        $offerId = (string) Arr::get($lineItem, 'offer.id');
        if ($offerId === '') {
            return null;
        }

        return $this->channelProductPortfolios($allegroUser)->where('platform_product_id', $offerId)->value('item_id');
    }

    /**
     * Every offer we upload carries its portfolio id as offer.external.id, and a copy of the offer made in Allegro keeps it
     * under a new offer id, which no portfolio knows (PRE-197). A seller can also type their own external id on an offer,
     * so only a portfolio id of this channel is taken.
     */
    public function productIdByExternalId(AllegroUser $allegroUser, array $lineItem): ?int
    {
        $externalId = (string) Arr::get($lineItem, 'offer.external.id');
        if (!preg_match('/^\d{1,18}$/', $externalId)) {
            return null;
        }

        return $this->channelProductPortfolios($allegroUser)->where('id', (int) $externalId)->value('item_id');
    }

    public function channelProductPortfolios(AllegroUser $allegroUser): Builder
    {
        return DB::table('portfolios')
            ->where('item_type', 'Product')
            ->whereNotNull('item_id')
            ->where('customer_sales_channel_id', $allegroUser->customer_sales_channel_id);
    }

    /**
     * Platform orders cannot be modified in aiku, so the lines the buyer paid for that are not in the order are named
     * where staff read them, instead of the order reaching the warehouse short with nothing saying so.
     */
    public function unmatchedLineItemsNote(array $unmatchedLineItems): string
    {
        $lines = collect($unmatchedLineItems)->map(fn (array $lineItem) => $lineItem['quantity'].' x '.$lineItem['name'].' (offer '.$lineItem['offer_id'].')');

        return Str::limit(__('Allegro lines not in this order, their offers are not linked to a product of this channel:')."\n- ".$lines->implode("\n- "), 3900);
    }
}
