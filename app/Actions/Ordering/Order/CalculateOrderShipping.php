<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 02 May 2025 01:09:27 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Ordering\Order;

use App\Actions\Ordering\Order\Hydrators\OrderHydrateTransactions;
use App\Actions\Ordering\Transaction\StoreTransaction;
use App\Actions\Ordering\Transaction\UpdateTransaction;
use App\Enums\Ordering\Order\OrderShippingEngineEnum;
use App\Models\Billables\ShippingZone;
use App\Models\Billables\ShippingZoneSchema;
use App\Models\Ordering\Order;
use App\Models\Ordering\Transaction;
use CommerceGuys\Addressing\Address;
use CommerceGuys\Addressing\Zone\Zone;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

class CalculateOrderShipping
{
    use AsAction;

    protected bool $toBeConfirmed = false;

    public function handle(Order $order): Order
    {
        if (in_array($order->shipping_engine, [OrderShippingEngineEnum::MANUAL, OrderShippingEngineEnum::NO_APPLICABLE])) {
            return $order;
        }

        $discount                           = false;
        $insertTransactionHasOfferAllowance = false;
        $offerId                            = null;
        $shippingOfferData                  = [];
        $shopOffersData                     = $order->shop->offers_data;

        if (Arr::get($shopOffersData, 'discounted_shipping.active')) {
            $minAmount = Arr::get($shopOffersData, 'discounted_shipping.min_amount');
            if ($minAmount <= $order->gross_amount) {
                $discount = true;

                $shippingOfferData = Arr::get($shopOffersData, 'discounted_shipping', []);
                $offerId           = Arr::get($shopOffersData, 'discounted_shipping.id');
                if ($order->discounted_shipping_offer_id != $offerId) {
                    $insertTransactionHasOfferAllowance = true;
                }
            }
        }

        if (!$discount) {
            $scopedOfferData = $this->matchScopedShippingOffer($order, $shopOffersData);
            if ($scopedOfferData) {
                $discount = true;

                $shippingOfferData = $scopedOfferData;
                $offerId           = Arr::get($scopedOfferData, 'id');
                if ($order->discounted_shipping_offer_id != $offerId) {
                    $insertTransactionHasOfferAllowance = true;
                }
            }
        }

        if (!$discount && $order->offer_voucher_id) {
            $discountVoucherData = Arr::get($order->shop->offers_data, 'discounted_shipping_vouchers', []);
            if (!empty($discountVoucherData) && key_exists($order->offer_voucher_id, $discountVoucherData)) {
                $voucherOfferData = $discountVoucherData[$order->offer_voucher_id];
                $minAmount        = Arr::get($voucherOfferData, 'min_amount', 0);
                if ($minAmount <= $order->gross_amount) {
                    $discount = true;

                    $shippingOfferData = $voucherOfferData;
                    $offerId           = Arr::get($voucherOfferData, 'id');
                    if ($order->discounted_shipping_offer_id != $offerId) {
                        $insertTransactionHasOfferAllowance = true;
                    }
                }
            }
        }

        if (!$discount) {
            $this->removeOffer($order);
        }


        if ($order->stats->number_item_transactions == 0) {
            DB::table('transactions')->where('order_id', $order->id)
                ->where('model_type', 'ShippingZone')
                ->delete();
            $order->update([
                'shipping_engine' => OrderShippingEngineEnum::AUTO,
            ]);
            CalculateOrderTotalAmounts::run(order: $order, calculateShipping: false, calculateDiscounts: false);
            OrderHydrateTransactions::dispatch($order);

            if ($discount) {
                $this->removeOffer($order);
            }

            return $order;
        }


        if ($order->collection_address_id) {
            DB::table('transactions')->where('order_id', $order->id)
                ->where('model_type', 'ShippingZone')
                ->delete();

            UpdateOrder::run(
                $order,
                [
                    'shipping_zone_schema_id' => null,
                    'shipping_zone_id'        => null
                ]
            );
            if ($discount) {
                $this->removeOffer($order);
            }
        } else {
            if ($discount) {
                $shippingZoneSchema = $order->shop->discountShippingZoneSchema;
            } else {
                $shippingZoneSchema = $order->shop->currentShippingZoneSchema;
            }


            $shippingZone = null;
            if ($shippingZoneSchema) {
                list($shippingAmount, $shippingZone) = $this->getShippingAmountAndShippingZone($order, $shippingZoneSchema);
            }

            if (!$shippingZone && $discount) {
                $this->removeOffer($order);
                $discount           = false;
                $shippingZoneSchema = $order->shop->currentShippingZoneSchema;
                if ($shippingZoneSchema) {
                    list($shippingAmount, $shippingZone) = $this->getShippingAmountAndShippingZone($order, $shippingZoneSchema);
                }
            }

            if (!$shippingZone) {
                if ($order->shipping_engine == OrderShippingEngineEnum::AUTO) {
                    UpdateOrder::run(
                        $order,
                        [
                            'shipping_engine'         => OrderShippingEngineEnum::MANUAL,
                            'shipping_zone_schema_id' => null,
                            'shipping_zone_id'        => null,
                        ]
                    );
                }

                if ($discount) {
                    $this->removeOffer($order);
                }

                return $order;
            }

            if ($this->toBeConfirmed) {
                $shippingAmount = $order->shipping_tbc_amount;
                if ($discount) {
                    $this->removeOffer($order);
                }
            }

            if (!is_numeric($shippingAmount)) {
                $shippingAmount = 0;
            }


            $shippingTransaction = $order->transactions()->where('model_type', 'ShippingZone')->first();


            if ($shippingTransaction) {
                $shippingTransaction->setRelation('shop', $order->shop);
                $shippingTransaction = $this->updateShippingTransaction($shippingTransaction, $shippingZone, $shippingAmount);
            } else {
                $shippingTransaction = $this->storeShippingTransaction($order, $shippingZone, $shippingAmount);
            }


            if (!$this->toBeConfirmed && $discount) {
                $order->update([
                    'discounted_shipping_offer_id' => $offerId,
                ]);
                if ($insertTransactionHasOfferAllowance) {
                    $this->saveTransactionOfferAllowances($order, $shippingTransaction, $shippingOfferData);
                }
            }


            $order->update([
                'shipping_engine'         => OrderShippingEngineEnum::AUTO,
                'shipping_zone_id'        => $shippingZone?->id,
                'shipping_zone_schema_id' => $shippingZone?->shipping_zone_schema_id,
            ]);

            $order = UpdateOrderIsShippingTBC::run($order);
        }


        return $order;
    }


    private function storeShippingTransaction(Order $order, ShippingZone $shippingZone, $shippingAmount): Transaction
    {
        return StoreTransaction::run(
            $order,
            $shippingZone->historicAsset,
            [
                'model_id'         => $shippingZone->id,
                'quantity_ordered' => 1,
                'gross_amount'     => $shippingAmount,
                'net_amount'       => $shippingAmount,

            ],
            false
        );
    }

    private function updateShippingTransaction(Transaction $transaction, ShippingZone $shippingZone, $shippingAmount): Transaction
    {
        return UpdateTransaction::run(
            $transaction,
            [
                'model_id'          => $shippingZone->id,
                'asset_id'          => $shippingZone->asset_id,
                'historic_asset_id' => $shippingZone->historicAsset->id,
                'gross_amount'      => $shippingAmount ?? 0,
                'net_amount'        => $shippingAmount ?? 0,
            ],
            false,
            false
        );
    }

    private function getShippingAmountAndShippingZone(Order $order, ShippingZoneSchema $shippingZoneSchema): array
    {
        $shippingZones = $shippingZoneSchema->shippingZones()
            ->where('status', true)
            ->orderBy('position', 'desc')
            ->get()
            ->sortBy(fn (ShippingZone $shippingZone) => empty($shippingZone->territories) ? 1 : 0)
            ->values();

        foreach ($shippingZones as $shippingZone) {
            if ($this->matchTerritories($order, $shippingZone)) {
                $shippingAmount = $this->getShippingAmountFromShippingZone($order, $shippingZone);

                return [$shippingAmount, $shippingZone];
            }
        }

        return [null, null];
    }

    public function isToBeConfirmed(Order $order, ShippingZone $shippingZone): bool
    {
        $this->getShippingAmountFromShippingZone($order, $shippingZone);

        return $this->toBeConfirmed;
    }

    public function getZonePriceDataForShipper(ShippingZone $shippingZone, ?int $shipperId): array
    {
        $shippersPrice = collect($shippingZone->shippers_price ?? []);
        if ($shippersPrice->isEmpty()) {
            return $shippingZone->price ?? [];
        }

        $entry = $shipperId ? $shippersPrice->firstWhere('shipper_id', $shipperId) : null;

        return $entry ?? $shippersPrice->first();
    }

    public function getShippingAmountFromPriceData(Order $order, array $priceData): string|float|null
    {
        $pricingType = Arr::get($priceData, 'type');
        if ($pricingType == 'Step Order Items Net Amount') {
            return $this->getPriceBlanketFromAmount($order->goods_amount, Arr::get($priceData, 'steps', []));
        } elseif ($pricingType == 'Step Order Estimated Weight') {
            return $this->getPriceBlanketFromAmount($order->estimated_weight / 1000, Arr::get($priceData, 'steps', []));
        } elseif ($pricingType == 'TBC') {
            return 'TBC';
        }

        return null;
    }

    private function getShippingAmountFromShippingZone(Order $order, ShippingZone $shippingZone)
    {
        $priceData = $this->getZonePriceDataForShipper($shippingZone, $order->shipper_id);
        $price     = $this->getShippingAmountFromPriceData($order, $priceData);

        if ($price === 'TBC') {
            $this->toBeConfirmed = true;

            return null;
        }

        return $price;
    }

    private function getPriceBlanketFromAmount($amount, array $priceBlankets)
    {
        foreach ($priceBlankets as $priceBlanket) {
            if (
                ($priceBlanket['to'] == 'INF' && $amount >= $priceBlanket['from'])
                || ($amount <= $priceBlanket['to'] && $amount >= $priceBlanket['from'])

            ) {
                return $priceBlanket['price'];
            }
        }

        return 'TBC';
    }

    private function matchTerritories(Order $order, ShippingZone $shippingZone): bool
    {
        return self::zoneCoversAddress($shippingZone, $order->deliveryAddress->country_code, $order->deliveryAddress->postal_code);
    }

    public static function zoneCoversAddress(ShippingZone $shippingZone, ?string $countryCode, ?string $postalCode): bool
    {
        if (!$shippingZone->territories) {
            // The rest of the world does not have territories defined
            return true;
        }
        $helperZone = new Zone([
            'id'          => $shippingZone->slug,
            'label'       => $shippingZone->name,
            'territories' => $shippingZone->territories,
        ]);

        return $helperZone->match((new Address())->withCountryCode($countryCode)->withPostalCode(self::normalisePostalCode($countryCode, $postalCode)));
    }

    /**
     * Zone rules are written against upper-case postcodes, and UK ones against the "OUTWARD INWARD" form,
     * so a customer typing "ab53 5yg" or "PA26PA" is matched as "AB53 5YG" and "PA2 6PA".
     */
    public static function normalisePostalCode(?string $countryCode, ?string $postalCode): string
    {
        $postalCode = strtoupper(trim($postalCode ?? ''));

        if (in_array($countryCode, ['GB', 'JE', 'GG', 'IM'])) {
            $compact = preg_replace('/\s+/', '', $postalCode);
            if (preg_match('/^[A-Z]{1,2}[0-9][A-Z0-9]?[0-9][A-Z]{2}$/', $compact)) {
                return substr($compact, 0, -3).' '.substr($compact, -3);
            }
        }

        return $postalCode;
    }

    /**
     * The zone the checkout charges an address in: the first live zone, highest position first,
     * whose territories cover it, the rest of the world last.
     */
    public static function zoneForAddress(ShippingZoneSchema $shippingZoneSchema, ?string $countryCode, ?string $postalCode): ?ShippingZone
    {
        return $shippingZoneSchema->shippingZones()
            ->where('status', true)
            ->orderBy('position', 'desc')
            ->get()
            ->sortBy(fn (ShippingZone $shippingZone) => empty($shippingZone->territories) ? 1 : 0)
            ->first(fn (ShippingZone $shippingZone) => self::zoneCoversAddress($shippingZone, $countryCode, $postalCode));
    }

    public function matchScopedShippingOffer(Order $order, array $shopOffersData): ?array
    {
        foreach (Arr::get($shopOffersData, 'discounted_shipping_scoped', []) as $scopedOfferData) {
            $scopeAmount = $this->getScopeAmount($order, Arr::get($scopedOfferData, 'target_type'), Arr::get($scopedOfferData, 'target_id'));
            if ($scopeAmount > 0 && $scopeAmount >= Arr::get($scopedOfferData, 'min_amount', 0)) {
                return $scopedOfferData;
            }
        }

        return null;
    }

    private function getScopeAmount(Order $order, ?string $targetType, $targetId): float
    {
        if (!$targetId) {
            return 0.0;
        }

        return match ($targetType) {
            'department' => (float)Arr::get($order->categories_data, "department.$targetId.net_amount", 0),
            'sub_department' => (float)Arr::get($order->categories_data, "sub_department.$targetId.net_amount", 0),
            'family' => (float)Arr::get($order->categories_data, "family.$targetId.net_amount", 0),
            'product' => (float)DB::table('transactions')
                ->where('order_id', $order->id)
                ->where('model_type', 'Product')
                ->where('model_id', $targetId)
                ->whereNull('deleted_at')
                ->sum('net_amount'),
            'collection' => (float)DB::table('transactions')
                ->where('order_id', $order->id)
                ->where('model_type', 'Product')
                ->whereNull('deleted_at')
                ->whereIn(
                    'model_id',
                    DB::table('collection_has_models')
                        ->where('collection_id', $targetId)
                        ->where('model_type', 'Product')
                        ->pluck('model_id')
                )
                ->sum('net_amount'),
            default => 0.0,
        };
    }

    public function saveTransactionOfferAllowances(Order $order, Transaction $shippingTransaction, array $shippingOfferData): void
    {
        DB::table('transaction_has_offer_allowances')->insert([
            'order_id'           => $order->id,
            'transaction_id'     => $shippingTransaction->id,
            'offer_id'           => Arr::get($shippingOfferData, 'id'),
            'model_type'         => $shippingTransaction->model_type,
            'model_id'           => $shippingTransaction->model_id,
            'offer_campaign_id'  => Arr::get($shippingOfferData, 'offer_campaign_id'),
            'offer_allowance_id' => Arr::get($shippingOfferData, 'offer_allowance_id'),
            'created_at'         => now(),
            'updated_at'         => now(),
            'data'               => '{}'

        ]);
    }

    public function removeOffer(Order $order): void
    {
        $order->update([
            'discounted_shipping_offer_id' => null
        ]);
        DB::table('transaction_has_offer_allowances')->where('order_id', $order->id)
            ->where('model_type', 'ShippingZone')
            ->delete();
    }

}
