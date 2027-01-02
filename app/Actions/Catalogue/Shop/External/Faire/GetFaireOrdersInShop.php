<?php

namespace App\Actions\Catalogue\Shop\External\Faire;

use App\Actions\Catalogue\Product\UpdateProduct;
use App\Actions\CRM\Customer\StoreCustomer;
use App\Actions\CRM\Customer\UpdateCustomer;
use App\Actions\Helpers\Country\UI\IsEuropeanUnion;
use App\Actions\Helpers\CurrencyExchange\GetCurrencyExchange;
use App\Actions\Ordering\Order\StoreOrder;
use App\Actions\Ordering\Order\UpdateState\SendOrderToWarehouse;
use App\Actions\Ordering\Order\UpdateState\SubmitOrder;
use App\Actions\Ordering\Transaction\DeleteTransaction;
use App\Actions\Ordering\Transaction\StoreTransaction;
use App\Actions\OrgAction;
use App\Enums\Catalogue\Shop\ShopEngineEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\Ordering\Order\OrderPayDetailedStatusEnum;
use App\Enums\Ordering\Order\OrderPayStatusEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\Shop;
use App\Models\CRM\Customer;
use App\Models\Helpers\Country;
use App\Models\Helpers\Currency;
use App\Models\Helpers\TaxCategory;
use App\Models\Ordering\Order;
use App\Models\Ordering\SalesChannel;
use App\Models\Ordering\Transaction;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

class GetFaireOrdersInShop extends OrgAction
{
    /**
     * @throws \Throwable
     */
    public function handle(Shop $shop, Command|null $command = null): void
    {
        $this->fetchFaireOrders($shop, [
            'excluded_states' => 'PRE_TRANSIT,IN_TRANSIT,DELIVERED,PENDING_RETAILER_CONFIRMATION,CANCELED',
            'created_at_min'  => Carbon::parse('2026-02-01')->toIsoString(),
        ], $command);

        $this->fetchFaireOrders($shop, [
            'excluded_states' => 'NEW,PROCESSING,PRE_TRANSIT,IN_TRANSIT,DELIVERED,PENDING_RETAILER_CONFIRMATION,BACKORDERED',
            'updated_at_min'  => now()->subDays(2)->toIsoString(),
        ], $command);
    }

    /**
     * @throws \Throwable
     */
    private function fetchFaireOrders(Shop $shop, array $filters, Command|null $command): void
    {
        $cursor = null;
        $pages  = 0;
        do {
            $orders = $shop->getFaireOrders($cursor ? [
                'cursor' => $cursor,
                'limit'  => 50,
            ] : [
                'limit' => 50,
                ...$filters
            ]);

            if (Arr::get($orders, 'success') === false) {
                \Sentry\withScope(function ($scope) use ($orders, $shop) {
                    $scope->setContext('faire_api_error', [
                        'shop'  => $shop->slug,
                        'error' => Arr::get($orders, 'error'),
                    ]);
                    \Sentry\captureMessage('Faire orders API request failed ('.$shop->slug.')');
                });

                return;
            }

            $this->processFaireOrders($orders, $shop, $command);

            $cursor = Arr::get($orders, 'cursor');
        } while ($cursor && ++$pages < 100);
    }

    /**
     * @throws \Throwable
     */
    public function processFaireOrders(array $orders, Shop $shop, Command|null $command = null): void
    {
        foreach (Arr::get($orders, 'orders', []) as $faireOrder) {
            $externalId                   = Arr::get($faireOrder, 'id');
            $retailerId                   = Arr::get($faireOrder, 'retailer_id');
            $retailer                     = GetFaireRetailers::run($shop, $retailerId);
            $transactionCommissionsFactor = Arr::get($faireOrder, 'payout_costs.commission_bps', 0) / 10000;
            $orderCommission              = Arr::get($faireOrder, 'payout_costs.commission.amount_minor', 0) / 100;

            $command?->info('Processing order '.Arr::get($faireOrder, 'display_id'));


            $existingOrder = Order::where('shop_id', $shop->id)->where('external_id', $externalId)->first();

            if ($existingOrder) {
                $this->clearSkippedFaireOrder($shop, $externalId);

                if (Arr::get($faireOrder, 'state') == 'CANCELED'
                    && !in_array($existingOrder->state, [OrderStateEnum::CANCELLED, OrderStateEnum::DISPATCHED, OrderStateEnum::FINALISED])) {
                    UpdateFaireOrder::run($existingOrder);
                }

                continue;
            }

            if (Arr::get($faireOrder, 'state') == 'CANCELED') {
                continue;
            }

            if ($retailer) {
                $address = $this->getFormattedAddress(Arr::get($faireOrder, 'address'));

                $customer = Customer::where('shop_id', $shop->id)->where('external_id', $retailerId)->first();

                $contactName = trim(Arr::get($faireOrder, 'customer.first_name', '').' '.Arr::get($faireOrder, 'customer.last_name', ''));
                $phone       = Arr::get($faireOrder, 'address.phone_number');

                $customerData = [
                    'company_name'    => (Arr::get($retailer, 'name')),
                    'contact_name'    => $contactName,
                    'external_id'     => $retailerId,
                    'reference'       => $retailerId,
                    'contact_address' => $address,

                ];
                if ($contactName != '') {
                    $customerData['contact_name'] = $contactName;
                }
                if ($phone != '') {
                    $customerData['phone'] = $phone;
                }

                $isRe = false;
                foreach (Arr::get($faireOrder, 'payout_costs.taxes', []) as $taxData) {
                    if (Arr::get($taxData, 'tax_type') == 'RECARGO' && Arr::get($taxData, 'value.amount_minor', 0) > 0) {
                        $isRe = true;
                    }
                }
                data_set($customerData, 'is_re', $isRe);

                if ($customer) {
                    $customer = UpdateCustomer::make()->action(customer: $customer, modelData: $customerData, strict: false);
                } else {
                    $customer = StoreCustomer::make()->action(shop: $shop, modelData: $customerData, strict: false);
                }


                $orderData = [
                    'is_shipping_by_external' => Arr::get($shop->settings, 'faire.is_shipping_by_external') ?? false,
                    'external_id'             => $externalId,
                    'marketplace_id'          => $externalId,
                    'reference'               => $faireOrder['display_id'],
                    'created_at'              => Carbon::parse(Arr::get($faireOrder, 'created_at'))->toDateTimeString(),
                    'billing_address'         => $address,
                    'delivery_address'        => $address,
                    'commission_amount'       => $orderCommission,
                    'pay_status'              => OrderPayStatusEnum::UNPAID->value,
                    'pay_detailed_status'     => OrderPayDetailedStatusEnum::UNPAID->value
                ];


                $tax = Arr::get($faireOrder, 'payout_costs.net_tax.amount_minor', 0);

                if ($tax == 0) {
                    if (IsEuropeanUnion::run($shop->organisation->country->code)) {
                        $taxCategory = TaxCategory::where('status', true)->where('type', 'eu_vtc')->first();
                    } else {
                        $taxCategory = TaxCategory::where('status', true)->where('type', 'outside')->first();
                    }
                    $orderData['tax_category_id'] = $taxCategory->id;
                }

                $salesChannel = SalesChannel::where('code', 'faire')->first();
                if ($salesChannel) {
                    $orderData['sales_channel_id'] = $salesChannel->id;
                }

                $result = $this->processFaireOrderItems(
                    Arr::get($faireOrder, 'items', []),
                    $shop,
                    $transactionCommissionsFactor
                );

                $transactionsData = $result['transactions'];
                $errors           = $result['errors'];

                if (empty($errors)) {
                    try {
                        $order = DB::transaction(function () use ($customer, $orderData, $transactionsData) {
                            $order = StoreOrder::make()->action($customer, $orderData);

                            foreach ($transactionsData as $transactionData) {
                                StoreTransaction::make()->action(
                                    order: $order,
                                    historicAsset: $transactionData['historical_asset'],
                                    modelData: Arr::except($transactionData, 'historical_asset')
                                );
                            }

                            return $order;
                        });
                    } catch (Throwable $e) {
                        if ($this->recordSkippedFaireOrder($shop, $faireOrder, [$e->getMessage()])) {
                            \Sentry\captureException($e);
                        }

                        continue;
                    }

                    $order = SubmitOrder::make()->action($order);
                    /** @var \App\Models\Inventory\Warehouse $warehouse */
                    $warehouse = $order->shop->organisation->warehouses()->first();


                    $sendOrderToWarehouse = true;

                    if (Arr::get($shop->settings, 'faire.dont_send_first_orders_automatically_to_warehouse', false)) {
                        $numberOrders = Order::where('customer_id', $customer->id)->where('state', '!=', OrderStateEnum::CANCELLED)->count();
                        if ($numberOrders == 0) {
                            $sendOrderToWarehouse = false;
                        }
                    }

                    if ($sendOrderToWarehouse) {
                        SendOrderToWarehouse::make()->action($order, [
                            'warehouse_id' => $warehouse->id
                        ]);
                    }

                    AcceptFaireOrder::run($order, Arr::get($faireOrder, 'ship_after'));

                    UpdateFaireOrder::run($order);

                    $this->clearSkippedFaireOrder($shop, $externalId);

                    $command?->info('Order '.$externalId.' created');
                } else {
                    $isNewOrChanged = $this->recordSkippedFaireOrder($shop, $faireOrder, array_map(
                        fn (array $error) => trim(Arr::get($error, 'product_name', '').' ('.Arr::get($error, 'product_code', '').'): '.Arr::get($error, 'message', '')),
                        $errors
                    ));
                    if ($isNewOrChanged) {
                        $this->reportSkippedFaireOrder($shop, $faireOrder, 'Faire order skipped', $errors);
                    }
                    if ($command) {
                        print_r($orderData);
                        print_r($errors);
                    }
                }
            } else {
                if ($this->recordSkippedFaireOrder($shop, $faireOrder, ['Retailer not found on Faire'])) {
                    $this->reportSkippedFaireOrder($shop, $faireOrder, 'Faire order skipped, retailer not found');
                }
            }
        }
    }

    private function reportSkippedFaireOrder(Shop $shop, array $faireOrder, string $message, array $errors = []): void
    {
        \Sentry\withScope(function ($scope) use ($shop, $faireOrder, $message, $errors) {
            $scope->setFingerprint(['faire-order-skipped', $shop->slug]);
            $scope->setContext('faire_order', [
                'shop'       => $shop->slug,
                'display_id' => Arr::get($faireOrder, 'display_id'),
                'errors'     => $errors,
            ]);
            \Sentry\captureMessage($message.': '.Arr::get($faireOrder, 'display_id').' ('.$shop->slug.')');
        });
    }

    /**
     * @return bool whether the order was not recorded as skipped yet, or was for other reasons
     */
    public function recordSkippedFaireOrder(Shop $shop, array $faireOrder, array $reasons): bool
    {
        $skipped        = Arr::get($shop->settings, 'faire.skipped_orders', []);
        $externalId     = Arr::get($faireOrder, 'id');
        $isNewOrChanged = Arr::get($skipped, "$externalId.reasons") !== $reasons;

        $skipped[$externalId] = [
            'display_id' => Arr::get($faireOrder, 'display_id'),
            'reasons'    => $reasons,
            'first_seen' => Arr::get($skipped, "$externalId.first_seen", now()->toIso8601String()),
            'last_seen'  => now()->toIso8601String(),
        ];

        $this->saveSkippedFaireOrders($shop, $skipped);

        return $isNewOrChanged;
    }

    public function clearSkippedFaireOrder(Shop $shop, ?string $externalId): void
    {
        $skipped = Arr::get($shop->settings, 'faire.skipped_orders', []);
        if ($externalId === null || !array_key_exists($externalId, $skipped)) {
            return;
        }
        unset($skipped[$externalId]);
        $this->saveSkippedFaireOrders($shop, $skipped);
    }

    private function saveSkippedFaireOrders(Shop $shop, array $skipped): void
    {
        $settings = $shop->settings;
        data_set($settings, 'faire.skipped_orders', $skipped);
        $shop->settings = $settings;
        if ($shop->exists) {
            $shop->save();
        }
    }

    public function processFaireOrderItem($item, Shop $shop, float $transactionCommissionsFactor): array
    {
        $product = Product::where('shop_id', $shop->id)
            ->where('marketplace_id', $item['variant_id'])
            ->first();

        if (!$product && Arr::get($item, 'product_id')) {
            $faireProduct = $shop->getFaireProduct($item['product_id']);
            if (Arr::get($faireProduct, 'success') !== false) {
                GetFaireProducts::make()->upsertFaireProduct($shop, $faireProduct);
                $product = Product::where('shop_id', $shop->id)
                    ->where('marketplace_id', $item['variant_id'])
                    ->first();
            }
        }

        if (!$product) {
            return [
                'state' => 'error',
                'data'  => [
                    'product_code'           => Arr::get($item, 'sku', 'NO SKU'),
                    'product_name'           => Arr::get($item, 'product_name', 'NO NAME').' '.Arr::get($item, 'variant_name', 'NO VARIANT NAME'),
                    'product_marketplace_id' => Arr::get($item, 'variant_id', 'NO VARIANT ID'),
                    'message'                => "Product not found in catalogue"
                ]
            ];
        }

        $product = UpdateProduct::run(
            $product,
            [
                'price' => $product->units * Arr::get($item, 'price.amount_minor') / 100,
            ]
        );

        $historicAsset = $product->currentHistoricProduct;

        if (!$historicAsset) {
            return [
                'state' => 'error',
                'data'  => [
                    'product_code'           => $item['sku'],
                    'product_name'           => $item['name'],
                    'product_marketplace_id' => $item['variant_id'],
                    'product_slug'           => $product->slug,
                    'message'                => "Product has no historic asset"
                ]
            ];
        }

        $price        = Arr::get($item, 'price.amount_minor', 0) / 100;
        $currencyCode = Arr::get($item, 'price.currency');
        $currency     = Currency::where('code', $currencyCode)->first();
        if (!$currency) {
            return [
                'state' => 'error',
                'data'  => [
                    'message' => 'Currency ('.$currencyCode.') not found'
                ]
            ];
        }

        $price = $price * GetCurrencyExchange::run($currency, $shop->currency);


        $quantity = $item['quantity'] / $product->units;

        $movedFromOrder = $this->releaseFaireItemMovedFromAnotherOrder($shop, $item['id']);
        if ($movedFromOrder) {
            return [
                'state' => 'error',
                'data'  => [
                    'product_code'           => $item['sku'],
                    'product_name'           => Arr::get($item, 'product_name'),
                    'product_marketplace_id' => $item['variant_id'],
                    'message'                => 'Faire moved this line here from order '.$movedFromOrder->reference.', where it was already sent to the warehouse'
                ]
            ];
        }

        return [
            'state' => 'ok',
            'data'  => [
                'historical_asset'  => $historicAsset,
                'quantity_ordered'  => $quantity,
                'external_id'       => $item['id'],
                'net_amount'        => $price * $quantity,
                'gross_amount'      => $price * $quantity,
                'commission_amount' => $price * $transactionCommissionsFactor * $quantity,
                'marketplace_id'    => $item['id'],
                'created_at'        => Carbon::parse(Arr::get($item, 'created_at'))->toDateTimeString(),
            ]
        ];
    }

    /**
     * Faire re-orders a backordered line as a new order carrying the same item id. The line left on
     * the original order never reached the warehouse, so it goes: the item now belongs to the new order.
     * A line left unshipped on a closed order keeps its history and only gives up the Faire item id.
     * Returns the original order when its line was shipped, or is still in the warehouse, and cannot be moved.
     */
    public function releaseFaireItemMovedFromAnotherOrder(Shop $shop, string $faireItemId): ?Order
    {
        $staleTransaction = Transaction::where('group_id', $shop->group_id)->where('marketplace_id', $faireItemId)->first();
        if (!$staleTransaction) {
            return null;
        }

        if ($staleTransaction->quantity_dispatched > 0) {
            return $staleTransaction->order;
        }

        $isInOpenDeliveryNote = $staleTransaction->deliveryNoteItems()
            ->whereRelation('deliveryNote', fn ($query) => $query->whereNotIn('state', [DeliveryNoteStateEnum::DISPATCHED, DeliveryNoteStateEnum::FINALISED, DeliveryNoteStateEnum::CANCELLED]))
            ->exists();

        if (!$isInOpenDeliveryNote && in_array($staleTransaction->order->state, [OrderStateEnum::DISPATCHED, OrderStateEnum::FINALISED, OrderStateEnum::CANCELLED])) {
            $staleTransaction->update(['marketplace_id' => null]);

            return null;
        }

        if ($staleTransaction->deliveryNoteItems()->exists()) {
            return $staleTransaction->order;
        }

        DeleteTransaction::run($staleTransaction);

        return null;
    }

    public function processFaireOrderItems(array $items, Shop $shop, float $transactionCommissionsFactor): array
    {
        $transactionsData = [];
        $errors           = [];

        foreach ($items as $item) {
            $transactionData = $this->processFaireOrderItem($item, $shop, $transactionCommissionsFactor);
            if ($transactionData['state'] == 'error') {
                $errors[] = $transactionData['data'];
            } else {
                $transactionsData[] = $transactionData['data'];
            }
        }

        return [
            'transactions' => $transactionsData,
            'errors'       => $errors
        ];
    }

    public function getFormattedAddress(array $address): array
    {
        $country = Country::where('iso3', Arr::get($address, 'country_code'))->first();

        return [
            'address_line_1'      => Arr::get($address, 'address1', ''),
            'sorting_code'        => null,
            'postal_code'         => Arr::get($address, 'postal_code'),
            'dependent_locality'  => null,
            'locality'            => Arr::get($address, 'city'),
            'administrative_area' => Arr::get($address, 'state'),
            'country_code'        => $country->code,
            'country_id'          => $country->id
        ];
    }

    public string $commandSignature = 'faire:shop_orders {shop?}';

    /**
     * @throws \Throwable
     */
    public function asCommand(Command $command): int
    {
        if ($command->argument('shop')) {
            $shop = Shop::where('slug', $command->argument('shop'))->first();
            $this->handle($shop, $command);

            return 0;
        }

        $shops = Shop::where('type', ShopTypeEnum::EXTERNAL)
            ->where('engine', ShopEngineEnum::FAIRE)
            ->get();

        /** @var Shop $shop */
        foreach ($shops as $shop) {
            if (Arr::has($shop->settings, 'faire.access_token')) {
                $this->handle($shop, $command);
            }
        }

        return 0;
    }
}
