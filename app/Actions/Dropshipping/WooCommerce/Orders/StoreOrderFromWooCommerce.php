<?php

/*
 * author Arya Permana - Kirin
 * created on 02-06-2025-08h-34m
 * github: https://github.com/KirinZero0
 * copyright 2025
*/

namespace App\Actions\Dropshipping\WooCommerce\Orders;

use App\Actions\Dropshipping\CustomerClient\StoreCustomerClient;
use App\Actions\Dropshipping\CustomerClient\UpdateCustomerClient;
use App\Actions\Dispatching\Shipment\ApiCalls\FindPacketaPickupPoint;
use App\Actions\Dropshipping\WithSanitizedPhone;
use App\Actions\Ordering\Order\StoreOrder;
use App\Actions\Ordering\Order\UpdateOrderPacketaPickupPoint;
use App\Actions\Ordering\Order\Traits\WithPayAndSubmitOrder;
use App\Actions\Ordering\Transaction\StoreTransaction;
use App\Actions\OrgAction;
use App\Actions\Retina\Dropshipping\Client\Traits\WithGeneratedWooCommerceAddress;
use App\Actions\Traits\WithActionUpdate;
use App\Models\Catalogue\Product;
use App\Models\Dropshipping\CustomerClient;
use App\Models\Dropshipping\WooCommerceUser;
use App\Models\Helpers\Address;
use App\Models\Helpers\Country;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Concerns\WithAttributes;
use Sentry;

class StoreOrderFromWooCommerce extends OrgAction
{
    use AsAction;
    use WithAttributes;
    use WithActionUpdate;
    use WithGeneratedWooCommerceAddress;
    use WithPayAndSubmitOrder;
    use WithSanitizedPhone;

    /**
     * @throws \Throwable
     */
    public function handle(WooCommerceUser $wooCommerceUser, array $wooOrderData): void
    {
        $customerClient = $this->digestWooCustomerClient($wooCommerceUser, $wooOrderData);

        $orderedProducts = $this->digestWooProducts($wooCommerceUser, $wooOrderData);


        $orderData = [
            'customer_client_id'        => $customerClient->id,
            'platform_id'               => $wooCommerceUser->platform_id,
            'customer_sales_channel_id' => $wooCommerceUser->customer_sales_channel_id,
            'customer_reference'        => Arr::get($wooOrderData, 'number'),
            'platform_order_id'         => Arr::get($wooOrderData, 'order_key'),
            'delivery_address'          => $this->digestWooAddress(Arr::get($wooOrderData, 'shipping')),
            'customer_notes'            => Str::limit(trim((string) Arr::get($wooOrderData, 'customer_note')), 4000, '') ?: null,
            'data'                      => array_filter([
                'woo_order'                             => $wooOrderData,
                UpdateOrderPacketaPickupPoint::DATA_KEY => $this->digestWooPacketaPickupPoint($wooOrderData),
            ])
        ];


        $order = StoreOrder::make()->action($customerClient, $orderData);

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

        $order = $this->payAndSubmitOrder($order);



    }

    /**
     * @throws \Throwable
     */
    public function digestWooCustomerClient(WooCommerceUser $wooCommerceUser, array $wooOrderData): CustomerClient
    {
        $reference = trim(Arr::get($wooOrderData, 'shipping.first_name').' '.Arr::get($wooOrderData, 'shipping.last_name').' '.Arr::get($wooOrderData, 'shipping.company')) . $wooCommerceUser->customer_sales_channel_id;

        $customerClientID = DB::table('customer_clients')
            ->select('id')
            ->where('customer_sales_channel_id', $wooCommerceUser->customer_sales_channel_id)
            ->whereRaw('lower(reference) = lower(?)', [$reference])
            ->first();

        if (!$customerClientID) {
            $customerClient = StoreCustomerClient::make()->action($wooCommerceUser->customerSalesChannel, [
                'reference'    => $reference,
                'email'        => Arr::get($wooOrderData, 'billing.email'),
                'contact_name' => trim(Arr::get($wooOrderData, 'shipping.first_name').' '.Arr::get($wooOrderData, 'shipping.last_name')),
                'company_name' => Arr::get($wooOrderData, 'shipping.company'),
                'phone'        => $this->sanitizePhone(Arr::get($wooOrderData, 'shipping.phone')),
                'address'      => $this->digestWooAddress(Arr::get($wooOrderData, 'billing'))->toArray(),
            ], strict: false);
        } else {
            $customerClient = CustomerClient::find($customerClientID->id);
            $customerClient = UpdateCustomerClient::make()->action($customerClient, [
                'email'        => Arr::get($wooOrderData, 'billing.email'),
                'contact_name' => trim(Arr::get($wooOrderData, 'shipping.first_name').' '.Arr::get($wooOrderData, 'shipping.last_name')),
                'company_name' => Arr::get($wooOrderData, 'shipping.company'),
                'phone'        => $this->sanitizePhone(Arr::get($wooOrderData, 'shipping.phone')),
                'address'      => $this->digestWooAddress(Arr::get($wooOrderData, 'billing'))->toArray(),

            ], strict: false);
        }


        return $customerClient;
    }


    public function digestWooAddress($wooOrderData): Address
    {
        $country = Country::where('code', Arr::get($wooOrderData, 'country'))->first();
        if (!$country) {
            $country = Country::where('code', 'GB')->first(); // ¯\_(ツ)_/¯
            Sentry::captureMessage('WooCommerceUserHasCountry >>'.Arr::get($wooOrderData, 'country').'<< country not found, using GB as default when creating CustomerClient. Please check the country code in the order data.');
        }


        $address = [
            'address_line_1'      => Arr::get($wooOrderData, 'address_1'),
            'address_line_2'      => Arr::get($wooOrderData, 'address_2'),
            'sorting_code'        => null,
            'postal_code'         => Arr::get($wooOrderData, 'postcode'),
            'dependent_locality'  => null,
            'locality'            => Arr::get($wooOrderData, 'city'),
            'administrative_area' => Arr::get($wooOrderData, 'state'),
            'country_code'        => $country->code,
            'country_id'          => $country->id
        ];

        return new Address($address);
    }


    /**
     * PRE-199. The Packeta plugin keeps the point the buyer chose in the shipping line. A point of
     * Packeta's own network (Z-POINT, Z-BOX) is kept on the order as if chosen at our checkout,
     * which locks Packeta and books the parcel to it. A point of another carrier (numeric
     * carrier_id) cannot be booked automatically and is left to GetShipmentDeliveryType.
     *
     * @return array<string, mixed>|null
     */
    public function digestWooPacketaPickupPoint(array $wooOrderData): ?array
    {
        foreach ((array) Arr::get($wooOrderData, 'shipping_lines', []) as $shippingLine) {
            $pointId = trim((string) data_get($shippingLine, 'packeta.point_id'));
            if ($pointId === '' || is_numeric(data_get($shippingLine, 'packeta.carrier_id'))) {
                continue;
            }

            $point = FindPacketaPickupPoint::make()->getPoints()[$pointId] ?? null;
            if ($point) {
                return Arr::only($point, ['id', 'type', 'name', 'street', 'city', 'zip', 'country', 'max_weight']);
            }

            return [
                'id'         => $pointId,
                'name'       => (string) data_get($shippingLine, 'packeta.point_name'),
                'country'    => strtolower((string) Arr::get($wooOrderData, 'shipping.country')),
                'max_weight' => null,
            ];
        }

        return null;
    }

    /**
     * A line for a variation carries both the variation id and the parent product id. A portfolio
     * matched to the variation wins, one matched to the parent covers every variation of it.
     *
     * @return array<int, string>
     */
    public static function lineItemPlatformProductIds(array $item): array
    {
        return array_values(array_map(
            'strval',
            array_filter([Arr::get($item, 'variation_id'), Arr::get($item, 'product_id')])
        ));
    }

    /**
     * Matched by the line's Woo ids first. A store that translates products (WPML) gives each
     * language its own Woo id with the same SKU, so a line no id matches falls back to the SKU
     * of an active portfolio linked on the same channel (PRE-161), preferring the one whose
     * product code is that SKU, as the Shopify SKU match does.
     */
    public static function matchLineItemPortfolio(int $customerSalesChannelId, array $item, ?string $itemType = 'Product', bool $withSkuFallback = true): ?object
    {
        $platformProductIds = self::lineItemPlatformProductIds($item);

        $portfolio = DB::table('portfolios')
            ->select('item_id', 'platform_product_id')
            ->when($itemType, fn ($query) => $query->where('item_type', $itemType))
            ->where('customer_sales_channel_id', $customerSalesChannelId)
            ->whereIn('platform_product_id', $platformProductIds)
            ->get()
            ->sortBy(fn ($portfolio) => array_search($portfolio->platform_product_id, $platformProductIds))
            ->first();

        $sku = mb_strtolower(trim((string) Arr::get($item, 'sku')));
        if ($portfolio || $sku === '' || !$withSkuFallback) {
            return $portfolio;
        }

        return DB::table('portfolios')
            ->select('item_id', 'platform_product_id')
            ->when($itemType, fn ($query) => $query->where('item_type', $itemType))
            ->where('customer_sales_channel_id', $customerSalesChannelId)
            ->where('status', true)
            ->whereNotNull('platform_product_id')
            ->whereRaw('lower(sku) = ?', [$sku])
            ->orderByRaw('(lower(item_code) = ?) desc nulls last', [$sku])
            ->orderBy('id')
            ->first();
    }

    public function digestWooProducts(WooCommerceUser $wooCommerceUser, array $wooOrderData): array
    {
        $orderedProducts = [];
        foreach (Arr::get($wooOrderData, 'line_items', []) as $item) {
            $portfolioData = self::matchLineItemPortfolio($wooCommerceUser->customer_sales_channel_id, $item);

            if ($portfolioData && $portfolioData->item_id) {
                $product       = Product::find($portfolioData->item_id);
                $historicAsset = $product?->currentHistoricProduct;
                if ($historicAsset) {
                    $orderedProducts[] = [
                        'historicAsset'           => $historicAsset,
                        'quantity_ordered'        => $item['quantity'],
                        'platform_transaction_id' => $item['id']
                    ];
                } else {
                    Sentry::captureMessage('Woo order item '.$item['id'].' matched portfolio for product '.$portfolioData->item_id.' but could not resolve a '.($product ? 'historic asset' : 'product').', item dropped');
                }
            }
        }

        return $orderedProducts;
    }
}
