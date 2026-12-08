<?php

/*
 * author Arya Permana - Kirin
 * created on 12-06-2025-09h-28m
 * github: https://github.com/KirinZero0
 * copyright 2025
*/

namespace App\Actions\Dropshipping\Ebay\Orders;

use App\Actions\Dropshipping\CustomerClient\StoreCustomerClient;
use App\Actions\Dropshipping\Ebay\Product\UpdateEbayPortfolio;
use App\Actions\Ordering\Order\StoreOrder;
use App\Actions\Ordering\Order\Traits\WithPayAndSubmitOrder;
use App\Actions\Ordering\Transaction\StoreTransaction;
use App\Actions\OrgAction;
use App\Actions\Retina\Dropshipping\Client\Traits\WithGeneratedEbayAddress;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Models\Catalogue\Product;
use App\Models\Dropshipping\CustomerClient;
use App\Models\Dropshipping\EbayUser;
use App\Models\Dropshipping\Portfolio;
use App\Models\Helpers\Address;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Concerns\WithAttributes;

class StoreOrderFromEbay extends OrgAction
{
    use AsAction;
    use WithAttributes;
    use WithActionUpdate;
    use WithGeneratedEbayAddress;
    use WithPayAndSubmitOrder;

    /**
     * @throws \Throwable
     */
    public function handle(EbayUser $ebayUser, array $ebayOrderData): void
    {
        $modelData = $this->digestEbayOrderData($ebayUser, $ebayOrderData);


        $order = StoreOrder::make()->action($ebayUser->customer, [
            'customer_reference'        => Arr::get($ebayOrderData, 'orderId'),
            'customer_client_id'        => $modelData['customer_client_id'],
            'platform_id'               => $ebayUser->platform_id,
            'customer_sales_channel_id' => $ebayUser->customer_sales_channel_id,
            'delivery_address'          => $modelData['delivery_address'],
            'billing_address'           => $modelData['billing_address'],
            'platform_order_id'         => Arr::get($ebayOrderData, 'orderId'),
            'platform_order_created_at' => Arr::get($ebayOrderData, 'creationDate'),
            'data'                      => [
                'ebay_order' => $ebayOrderData,
                ...($modelData['unmatched_line_items'] ? ['ebay_unmatched_line_items' => $modelData['unmatched_line_items']] : [])
            ]
        ], false);

        if ($modelData['unmatched_line_items']) {
            Log::warning('eBay order lines not matched to a portfolio', [
                'ebay_user_id' => $ebayUser->id,
                'order_id'     => $order->id,
                'line_items'   => $modelData['unmatched_line_items'],
            ]);
        }

        foreach ($modelData['ordered_products'] as $orderedProduct) {
            StoreTransaction::make()->action(
                order: $order,
                historicAsset: $orderedProduct['historicAsset'],
                modelData: [
                    'quantity_ordered'        => $orderedProduct['quantity_ordered'],
                    'platform_transaction_id' => $orderedProduct['platform_transaction_id'],

                ]
            );
        }

        rescue(fn () => $this->topUpCappedListings($ebayUser, array_column($modelData['ordered_products'], 'product')));

        $order = $this->payAndSubmitOrder($order);
    }

    /**
     * eBay takes each sale off the listing, while a channel with Max Quantity To Advertise keeps sending the same
     * capped number, so the stock sweep sees nothing to send and the listing sells down to zero. The sold listings
     * are sent again, but only while the stock still covers the cap after every order of the channel that has not
     * reached the warehouse, this one included: a sale leaves the product's available quantity only when its
     * delivery note exists, which is days later for an order on hold. The sale is the proof that eBay's count moved,
     * so the quantity is sent without asking the offer first.
     *
     * @param  array<int, Product>  $products
     */
    public function topUpCappedListings(EbayUser $ebayUser, array $products): void
    {
        $customerSalesChannel = $ebayUser->customerSalesChannel;
        $cap                  = (int) $customerSalesChannel->max_quantity_advertise;

        if (!$customerSalesChannel->stock_update || !$customerSalesChannel->platform_status || $cap <= 0) {
            return;
        }

        $products = collect($products)->keyBy('id');

        $unitsNotInWarehouse = DB::table('transactions')
            ->join('orders', 'orders.id', '=', 'transactions.order_id')
            ->where('orders.customer_sales_channel_id', $customerSalesChannel->id)
            ->whereIn('orders.state', [OrderStateEnum::CREATING, OrderStateEnum::SUBMITTED])
            ->whereNull('orders.deleted_at')
            ->where('transactions.model_type', 'Product')
            ->whereIn('transactions.model_id', $products->keys())
            ->whereNull('transactions.deleted_at')
            ->groupBy('transactions.model_id')
            ->selectRaw('transactions.model_id, sum(transactions.quantity_ordered) as units')
            ->pluck('units', 'model_id');

        $productIds = $products
            ->filter(function (Product $product) use ($customerSalesChannel, $cap, $unitsNotInWarehouse): bool {
                $stockLeft = $product->available_quantity - $unitsNotInWarehouse->get($product->id, 0);

                return $stockLeft >= $cap && $stockLeft > $customerSalesChannel->stock_threshold;
            })
            ->keys();

        Portfolio::where('customer_sales_channel_id', $customerSalesChannel->id)
            ->where('item_type', 'Product')
            ->whereIn('item_id', $productIds)
            ->whereNotNull('platform_product_id')
            ->where('platform_status', true)
            ->pluck('id')
            ->each(fn (int $portfolioId) => UpdateEbayPortfolio::dispatch($portfolioId, true));
    }

    /**
     * @throws \Throwable
     */
    public function digestEbayOrderData(EbayUser $ebayUser, array $ebayOrderData): array
    {
        $deliveryAttributes = $this->getContactAttributes(Arr::get($ebayOrderData, 'fulfillmentStartInstructions.0.shippingStep.shipTo'));
        $deliveryAddress    = Arr::get($deliveryAttributes, 'address');
        $billingAddress     = $ebayUser->customer->address->getFields();

        $customerClient = $this->findRecipientClient($ebayUser, $deliveryAttributes)
            ?? StoreCustomerClient::make()->action($ebayUser->customerSalesChannel, $deliveryAttributes);

        $orderedProducts  = [];
        $unmatchedLineItems = [];

        foreach (Arr::get($ebayOrderData, 'lineItems', []) as $lineItem) {
            $productId = $this->matchLineItemToProductId($ebayUser, $lineItem);
            $product   = $productId ? Product::find($productId) : null;

            if (!$product) {
                $unmatchedLineItems[] = Arr::only($lineItem, ['lineItemId', 'legacyItemId', 'sku', 'title', 'quantity']);

                continue;
            }

            $orderedProducts[] = [
                'product'                 => $product,
                'historicAsset'           => $product->currentHistoricProduct,
                'quantity_ordered'        => $lineItem['quantity'],
                'platform_transaction_id' => $lineItem['lineItemId']
            ];
        }

        return [
            'delivery_address'   => new Address($deliveryAddress),
            'billing_address'    => new Address($billingAddress),
            'customer_client_id' => $customerClient->id,
            'ordered_products'     => $orderedProducts,
            'unmatched_line_items' => $unmatchedLineItems
        ];
    }

    /**
     * The buyer's anonymised email is the same on every order they place, while the recipient can change
     * (a gift, a reseller shipping to its own customers). The label name is read off the client, so a client
     * is reused only for the same email and the same recipient name, and never for an order without an email.
     */
    public function findRecipientClient(EbayUser $ebayUser, array $deliveryAttributes): ?CustomerClient
    {
        $email = Arr::get($deliveryAttributes, 'email');
        if (blank($email)) {
            return null;
        }

        $recipientName = $this->normalisedRecipientName(Arr::get($deliveryAttributes, 'contact_name'));

        return $ebayUser->customer->clients()
            ->where('customer_sales_channel_id', $ebayUser->customer_sales_channel_id)
            ->where('email', $email)
            ->get()
            ->first(fn (CustomerClient $client) => $this->normalisedRecipientName($client->contact_name) === $recipientName);
    }

    private function normalisedRecipientName(?string $name): string
    {
        return Str::lower(Str::squish((string) $name));
    }

    /**
     * A multi-variation listing shares one legacyItemId across every variation, so the line's SKU decides;
     * the listing id alone is trusted only when it points at a single portfolio.
     */
    public function matchLineItemToProductId(EbayUser $ebayUser, array $lineItem): ?int
    {
        $portfolios = DB::table('portfolios')
            ->where('item_type', 'Product')
            ->where('customer_sales_channel_id', $ebayUser->customer_sales_channel_id)
            ->whereNotNull('item_id');

        $listingProductIds = (clone $portfolios)->where('platform_product_variant_id', Arr::get($lineItem, 'legacyItemId'))->distinct()->pluck('item_id');

        $sku = Arr::get($lineItem, 'sku');
        if (filled($sku)) {
            $productIds = (clone $portfolios)
                ->where(fn ($query) => $query->where('sku', $sku)->orWhere('platform_sku', $sku))
                ->distinct()->pluck('item_id');

            if ($productIds->count() > 1) {
                $productIds = $productIds->intersect($listingProductIds)->values();
            }

            if ($productIds->count() === 1) {
                return $productIds->first();
            }
        }

        $productIds = $listingProductIds;
        if ($productIds->count() > 1) {
            $productIds = $portfolios->where('platform_product_variant_id', Arr::get($lineItem, 'legacyItemId'))->where('platform_status', true)->distinct()->pluck('item_id');
        }

        return $productIds->count() === 1 ? $productIds->first() : null;
    }

}
