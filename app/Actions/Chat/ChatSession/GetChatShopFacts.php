<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 01 Oct 2026 00:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\ChatSession;

use App\Actions\Ordering\Order\CalculateOrderShipping;
use App\Actions\Ordering\Order\WithOrderForbiddenCountryCheck;
use App\Enums\Accounting\PaymentAccount\PaymentAccountTypeEnum;
use App\Enums\Accounting\PaymentAccountShop\PaymentAccountShopStateEnum;
use App\Enums\Catalogue\Charge\ChargeStateEnum;
use App\Enums\Catalogue\Charge\ChargeTriggerEnum;
use App\Enums\Catalogue\Charge\ChargeTypeEnum;
use App\Enums\Catalogue\Shop\ShopStateEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Web\Website\WebsiteStateEnum;
use App\Models\Billables\Charge;
use App\Models\Catalogue\Shop;
use App\Models\Billables\ShippingZone;
use App\Models\CRM\Customer;
use App\Models\Dropshipping\Bundle;
use App\Models\Helpers\Country;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;
use Locale;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * What the shop's own settings say about delivery, payment, offers and currency, and which couriers carried its
 * shipments, one entry each, for the knowledge base: read from this shop's settings and records, never by a query a
 * model writes.
 */
class GetChatShopFacts
{
    use AsAction;
    use WithOrderForbiddenCountryCheck;

    public const array DROPSHIPPING_SHOP_BY_ORGANISATION = ['aw' => 'awd', 'sk' => 'dssk', 'es' => 'dse', 'aroma' => 'awd'];

    public const int HOME_SHOP_MIN_CUSTOMERS = 10;

    public const int COURIER_DAYS = 30;

    public const int RESTOCK_MONTHS = 12;

    public const int RESTOCK_MIN_SPELLS = 30;

    public const int COURIER_MIN_SHIPMENTS = 10;

    public const int COURIER_MAX_COUNTRIES = 12;

    public const int COURIER_MIN_SHARE = 5;

    /**
     * Shippers whose labels a marketplace buys (Faire, TikTok Shop, marketplace UPS): they carry that marketplace's
     * orders, never one placed on our website, so they are not "the couriers we use".
     */
    public const string MARKETPLACE_SHIPPER = '/\((faire|tiktok)\)|market ?places/i';

    /**
     * The carrier a shipper record is, from its name and trade name: one carrier has several shipper records (API,
     * manual tracking, Faire labels) and some trade as another (ITD prints Royal Mail labels).
     */
    public const array CARRIER_BRANDS = [
        '/\bitd\b|royal mail/'                => 'Royal Mail',
        '/\bapc\b/'                           => 'APC',
        '/\bdpd|parcel distribution/'         => 'DPD',
        '/\bgls\b|general logistics/'         => 'GLS',
        '/\bups\b/'                           => 'UPS',
        '/\bdhl/'                             => 'DHL',
        '/fedex/'                             => 'FedEx',
        '/\btnt\b/'                           => 'TNT',
        '/\bevri\b/'                          => 'Evri',
        '/correos express/'                   => 'Correos Express',
        '/correos/'                           => 'Correos',
        '/\bctt\b/'                           => 'CTT',
        '/packeta|paketa/'                    => 'Packeta',
        '/schenker|shenker/'                  => 'DB Schenker',
        '/kuehne/'                            => 'Kuehne+Nagel',
        '/slovak parcel service/'             => 'Slovak Parcel Service',
        '/slovensk[aá] po[sš]ta/u'            => 'Slovenská pošta',
    ];

    public const int PREMIUM_DISPATCH_DAYS = 90;

    public const int PREMIUM_DISPATCH_MIN_ORDERS = 20;

    /**
     * What the shop's own settings say, one entry each, for the knowledge base. A fulfilment shop gets no
     * checkout payment methods or restock time: its customers store their own goods with us and are billed
     * monthly, so neither is true for them (INI-659).
     *
     * @return array<int, array{title: string, body: string}>
     */
    public function shopFacts(Shop $shop): array
    {
        $zones        = $shop->currentShippingZoneSchema?->shippingZones()->where('status', true)->orderBy('position')->get() ?? collect();
        $isFulfilment = $shop->type === ShopTypeEnum::FULFILMENT;

        return array_values(array_filter([
            ...$zones->map(fn ($zone) => data_get($this->zonePrice($zone), 'type') === 'TBC'
                ? ['title' => __('Delivery').': '.$zone->name, 'body' => $zone->name.': '.__('delivery price to be confirmed by customer service')]
                : ['title' => __('Delivery').': '.$zone->name, 'body' => $zone->name.' ('.$this->zoneCountries($zone).'): '.$this->deliveryPrice($shop, $this->zonePrice($zone))])
                ->all(),
            ($banned = $this->bannedCountries($shop)) ? ['title' => __('Blocked delivery countries'), 'body' => $banned] : null,
            ($free = $this->freeShipping($shop)) ? ['title' => __('Free delivery offer'), 'body' => $free] : null,
            ($bonus = $this->firstOrderBonus($shop, null)) ? ['title' => __('First order bonus'), 'body' => $bonus] : null,
            !$isFulfilment && ($methods = $this->paymentMethods($shop)) ? ['title' => __('Payment methods'), 'body' => $methods] : null,
            ($charges = $this->charges($shop)) ? ['title' => __('Charges'), 'body' => $charges] : null,
            ($faster = $this->fasterDispatch($shop)) ? ['title' => __('How to get an order dispatched faster'), 'body' => $faster] : null,
            ($bundles = $this->bundleDiscount($shop)) ? ['title' => __('Bundle discount'), 'body' => $bundles] : null,
            !$isFulfilment && ($restock = $this->restockTime($shop)) ? ['title' => __('How long products are out of stock'), 'body' => $restock] : null,
            ($currency = $this->currency($shop)) ? ['title' => __('Currency'), 'body' => $currency] : null,
            ($goldReward = $this->goldRewardMembership($shop)) ? ['title' => __('How to keep Gold Reward membership'), 'body' => $goldReward] : null,
            ($couriers = self::couriersText($this->shipmentsByCountryAndShipper($shop))) ? ['title' => __('Delivery companies (couriers) we use'), 'body' => $couriers] : null,
            $this->dropshippingShop($shop),
            ...$this->homeShops($shop),
        ]));
    }

    /**
     * Where a wholesale customer can dropship: the dropshipping shop of the shop's organisation (Raul, 17 Nov 2026).
     *
     * @return ?array{title: string, body: string}
     */
    private function dropshippingShop(Shop $shop): ?array
    {
        $target = $shop->type === ShopTypeEnum::B2B && ($slug = self::DROPSHIPPING_SHOP_BY_ORGANISATION[$shop->organisation->slug] ?? null)
            ? Shop::where('slug', $slug)->where('type', ShopTypeEnum::DROPSHIPPING)->where('state', ShopStateEnum::OPEN)->with('website')->first()
            : null;

        if (!$target?->website?->domain || $target->website->state !== WebsiteStateEnum::LIVE) {
            return null;
        }

        return [
            'title' => __('Dropshipping'),
            'body'  => __('We also do dropshipping, for customers who sell our products to their own buyers one at a time from an online store (Shopify, WooCommerce, eBay, Wix, TikTok Shop and others): we send each order straight to their buyer. Our dropshipping shop is :name, :url, where they register separately. Almost every product there is sold as a single unit, so it also suits a customer who wants one item rather than a whole outer.', ['name' => $target->name, 'url' => 'https://'.ltrim($target->website->domain, '/')]),
        ];
    }

    /**
     * For each country whose customers mostly buy from another shop of the same catalogue (the same master shop), that shop
     * and its link, so a customer in that country can be told where most customers there buy (e.g. EU customers of the UK
     * shop, Brexit), only across the UK/EU customs border (customsSide). Only countries this shop has customers from. "Mostly" means at least HOME_SHOP_MIN_CUSTOMERS customers there and twice the customers this shop has
     * from that country, counted by the customer's own address over the last 12 months: a near tie (two French shops)
     * says nothing. It is where customers buy, not a delivery price comparison, and the facts say only that.
     *
     * @return array<int, array{title: string, body: string}>
     */
    private function homeShops(Shop $shop): array
    {
        if (!$shop->master_shop_id) {
            return [];
        }

        return collect(self::homeShopIds($this->customersByShopAndCountry(), $shop->id, $shop->master_shop_id))
            ->map(function (int $targetId, string $countryCode) {
                $target  = Shop::with('website')->find($targetId);
                $country = Locale::getDisplayRegion('-'.$countryCode, 'en') ?: $countryCode;

                return $target?->website?->domain && $target->website->state === WebsiteStateEnum::LIVE ? [
                    'title' => __('Customers in :country', ['country' => $country]),
                    'body'  => __('Most of our customers in :country buy from our shop :name, :url. It is a separate shop: a customer from :country registers there and orders there.', ['country' => $country, 'name' => $target->name, 'url' => 'https://'.ltrim($target->website->domain, '/')]),
                ] : null;
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @param  iterable<object{shop_id: int, master_shop_id: int, country_code: string, shop_country_code: ?string, customers: int}>  $rows
     * @return array<string, int> country code => the shop most of its customers buy from
     */
    public static function homeShopIds(iterable $rows, int $shopId, int $masterShopId): array
    {
        return collect($rows)
            ->where('master_shop_id', $masterShopId)
            ->groupBy('country_code')
            ->map(function ($rows, string $countryCode) use ($shopId) {
                $top      = $rows->sortByDesc('customers')->first();
                $current  = $rows->first(fn (object $row) => (int) $row->shop_id === $shopId);
                $here     = (int) ($current?->customers ?? 0);
                $customer = self::customsSide($countryCode);

                return $here === 0 || (int) $top->shop_id === $shopId || $top->customers < self::HOME_SHOP_MIN_CUSTOMERS || $top->customers < 2 * $here
                    || !$customer || self::customsSide($current->shop_country_code) === $customer || self::customsSide($top->shop_country_code) !== $customer
                    ? null
                    : (int) $top->shop_id;
            })
            ->filter()
            ->all();
    }

    /**
     * UK or EU: the customs border a shop's orders cross (Brexit). Only a shop on the customer's side of it is worth
     * recommending, because that saves the customer import VAT and customs; within the EU, or for a customer outside
     * both, moving shop gains them nothing (Raul, 17 Nov 2026: rare, only when it truly helps).
     */
    private static function customsSide(?string $countryCode): ?string
    {
        return match (true) {
            in_array($countryCode, ['GB', 'GG', 'JE', 'IM'], true)      => 'uk',
            in_array($countryCode, Country::getCountryCodesInEU(), true) => 'eu',
            default                                                      => null,
        };
    }

    /**
     * @return array<int, object{shop_id: int, master_shop_id: int, country_code: string, shop_country_code: ?string, customers: int}>
     */
    private function customersByShopAndCountry(): array
    {
        return Cache::remember('chat-shop-facts:customers-by-shop-and-country:v2', now()->addDay(), fn () => DB::select(
            "select shops.id as shop_id, shops.master_shop_id, addresses.country_code, organisation_addresses.country_code as shop_country_code, count(distinct orders.customer_id) as customers
             from orders
             join shops on shops.id = orders.shop_id
             join organisations on organisations.id = shops.organisation_id
             left join addresses as organisation_addresses on organisation_addresses.id = organisations.address_id
             join customers on customers.id = orders.customer_id
             join addresses on addresses.id = customers.address_id
             where orders.submitted_at > now() - interval '12 months' and orders.state <> 'cancelled' and shops.state = 'open' and shops.master_shop_id is not null
             group by shops.id, shops.master_shop_id, addresses.country_code, organisation_addresses.country_code"
        ));
    }

    /**
     * The shop's currency, which every price, basket, invoice and payment of the shop is in: the website has no
     * currency switch (INI-386: customers asked Merlin how to see prices in US dollars or euros).
     */
    private function currency(Shop $shop): ?string
    {
        if (!$shop->currency) {
            return null;
        }

        return __('Prices on this website are in :currency (:code), and orders are invoiced and paid in :code. The website cannot show prices in another currency and the currency cannot be changed.', ['currency' => $shop->currency->name, 'code' => $shop->currency->code]);
    }

    /**
     * How Gold Reward membership is kept, the storefront's rule (HasGrData::getGrData): a customer is a member for the
     * shop's interval after their last invoiced order, whatever its amount, or while staff extended it (INI-389: "how
     * much must I buy to keep Gold Reward?" went to a guru). Only where member prices exist (volume offers on ranges).
     */
    private function goldRewardMembership(Shop $shop): ?string
    {
        $offers = $shop->offers_data ?? [];

        if (!Arr::get($offers, 'gr.active') || !$this->shopHasMemberPrices($shop)) {
            return null;
        }

        return __(':label membership: a customer becomes a member when an order of theirs is invoiced, and stays a member for :days days after their last invoiced order. There is no minimum amount to spend to keep it: any order invoiced within those :days days keeps the membership going. Members get member prices on every range that has them; a customer who is not a member gets the same price on a range by ordering enough of it at once.', [
            'label' => Arr::get($offers, 'gr.label') ?: 'Gold Reward',
            'days'  => (int) Arr::get($offers, 'gr.interval', 30),
        ]);
    }

    protected function shopHasMemberPrices(Shop $shop): bool
    {
        return DB::table('offers')
            ->join('offer_campaigns', 'offer_campaigns.id', '=', 'offers.offer_campaign_id')
            ->where('offers.shop_id', $shop->id)
            ->where('offer_campaigns.type', 'volume-discount')
            ->where('offers.status', true)
            ->where('offers.state', 'active')
            ->where('offers.trigger_type', 'ProductCategory')
            ->exists();
    }

    /**
     * How long the shop's products stayed out of stock before coming back, over the last RESTOCK_MONTHS months (INI-386:
     * "how long does a restock usually take?" went to a guru). A spell is the days a stock it sells had nothing in
     * its locations, counted only when stock came back within those months; a day or less is noise. Twice the months
     * of history are read so a long spell that began earlier is counted whole, not cut at the window. Products being discontinued
     * are left out: they are not restocked. Stock belongs to the organisation, so the figure is its stocks sold active in
     * any of its shops, read once a day per organisation. Null under RESTOCK_MIN_SPELLS spells: no claim from a few.
     */
    private function restockTime(Shop $shop): ?string
    {
        $row = Cache::remember("chat-shop-facts:restock-time:$shop->organisation_id", now()->addDay(), fn () => DB::selectOne(
            "with history as (
                select org_stock_histories.org_stock_id, org_stock_histories.date, org_stock_histories.quantity_in_locations <= 0 as is_out
                from org_stock_histories
                where org_stock_histories.organisation_id = ? and org_stock_histories.date > current_date - 2 * ?::int
                    and org_stock_histories.org_stock_id in (
                        select product_has_org_stocks.org_stock_id from product_has_org_stocks
                        join products on products.id = product_has_org_stocks.product_id
                        join shops on shops.id = products.shop_id
                        where shops.organisation_id = ? and products.state = 'active'
                    )
            ), islands as (
                select org_stock_id, date, is_out, lead(is_out) over (partition by org_stock_id order by date) as next_is_out,
                    date - (row_number() over (partition by org_stock_id, is_out order by date))::int as island
                from history
            ), spells as (
                select org_stock_id, min(date) as started, max(date) as ended, max(date) - min(date) + 1 as days, bool_or(next_is_out is false) as came_back
                from islands where is_out group by org_stock_id, island
            )
            select count(*) as spells,
                percentile_cont(0.5) within group (order by days) as half,
                percentile_cont(0.75) within group (order by days) as three_quarters
            from spells
            where came_back and days >= 2 and ended > current_date - ?::int and started > (select min(date) from history)",
            [$shop->organisation_id, self::RESTOCK_MONTHS * 30, $shop->organisation_id, self::RESTOCK_MONTHS * 30]
        ));

        return self::restockText($row);
    }

    /**
     * @param  ?object{spells: int, half: float, three_quarters: float}  $row
     */
    public static function restockText(?object $row): ?string
    {
        if (!$row || $row->spells < self::RESTOCK_MIN_SPELLS) {
            return null;
        }

        return __('When a product runs out of stock we restock it, unless it is being discontinued. Over the last :months months, half of the products that ran out were back in stock within :half days, and 3 in 4 within :three_quarters days. For one product, the expected date depends on what is on order.', [
            'months'         => self::RESTOCK_MONTHS,
            'half'           => (int) ceil($row->half),
            'three_quarters' => (int) ceil($row->three_quarters),
        ]);
    }

    /**
     * Which couriers carried the shop's shipments to each destination country over the last COURIER_DAYS days, by
     * share of shipments (INI-386: "which delivery company do you use?" went to a guru although the shipments say).
     * Marketplace label shippers are left out. Countries with fewer than COURIER_MIN_SHIPMENTS shipments say nothing; carriers under COURIER_MIN_SHARE% of a
     * country are folded into "other couriers". Null when no country has enough shipments.
     *
     * @param  iterable<object{country_code: string, name: string, trade_as: ?string, shipments: int}>  $rows
     */
    public static function couriersText(iterable $rows): ?string
    {
        $countries = collect($rows)
            ->reject(fn (object $row) => preg_match(self::MARKETPLACE_SHIPPER, $row->name))
            ->groupBy('country_code')
            ->map(fn ($rows) => $rows->groupBy(fn (object $row) => self::carrierBrand($row->name, $row->trade_as))->map(fn ($rows) => (int) $rows->sum('shipments'))->sortDesc())
            ->filter(fn ($carriers) => $carriers->sum() >= self::COURIER_MIN_SHIPMENTS)
            ->sortByDesc(fn ($carriers) => $carriers->sum())
            ->take(self::COURIER_MAX_COUNTRIES);

        if ($countries->isEmpty()) {
            return null;
        }

        $lines = $countries->map(function ($carriers, string $countryCode) {
            $total  = $carriers->sum();
            $shares = $carriers->map(fn (int $shipments) => (int) round(100 * $shipments / $total));
            $named  = $shares->filter(fn (int $share) => $share >= self::COURIER_MIN_SHARE);
            $other  = 100 - $named->sum();

            return (Locale::getDisplayRegion('-'.$countryCode, 'en') ?: $countryCode).': '
                .$named->map(fn (int $share, string $carrier) => $carrier.' '.$share.'%')->join(', ')
                .($other > 0 && $named->count() < $carriers->count() ? ', '.__('other couriers').' '.$other.'%' : '');
        });

        return __('The delivery companies (couriers) that carried our shipments in the last :days days, by destination country, with their share of the shipments', ['days' => self::COURIER_DAYS]).': '.$lines->join('; ').'.';
    }

    public static function carrierBrand(string $name, ?string $tradeAs): string
    {
        $text = mb_strtolower($name.' '.$tradeAs);

        foreach (self::CARRIER_BRANDS as $pattern => $brand) {
            if (preg_match($pattern, $text)) {
                return $brand;
            }
        }

        return trim(preg_replace('/\s*(\(.*\)|-\s.*|\blegacy\b)\s*$/i', '', $name) ?: $name);
    }

    /**
     * @return array<int, object{country_code: string, name: string, trade_as: ?string, shipments: int}>
     */
    private function shipmentsByCountryAndShipper(Shop $shop): array
    {
        return DB::select(
            "select countries.code as country_code, shippers.name, shippers.trade_as, count(distinct shipments.id) as shipments
             from shipments
             join shippers on shippers.id = shipments.shipper_id
             join model_has_shipments on model_has_shipments.shipment_id = shipments.id and model_has_shipments.model_type = 'DeliveryNote'
             join delivery_notes on delivery_notes.id = model_has_shipments.model_id
             join countries on countries.id = delivery_notes.delivery_country_id
             where shipments.shop_id = ? and shipments.created_at > ? and shipments.deleted_at is null
             group by countries.code, shippers.name, shippers.trade_as",
            [$shop->id, now()->subDays(self::COURIER_DAYS)->toDateTimeString()]
        );
    }

    private function zoneCountries($zone): string
    {
        return collect($zone->territories ?? [])
            ->map(fn ($territory) => (Locale::getDisplayRegion('-'.data_get($territory, 'country_code'), 'en') ?: data_get($territory, 'country_code'))
                .(data_get($territory, 'included_postal_codes') ? ' ('.__('only postcodes matching').' '.data_get($territory, 'included_postal_codes').')' : '')
                .(data_get($territory, 'excluded_postal_codes') ? ' ('.__('except postcodes matching').' '.data_get($territory, 'excluded_postal_codes').')' : ''))
            ->unique()
            ->join(', ') ?: __('rest of the world');
    }

    /**
     * The price the checkout charges with no shipper picked yet: a shipper price replaces the zone's own.
     *
     * @return array<string, mixed>
     */
    private function zonePrice(ShippingZone $zone): array
    {
        return CalculateOrderShipping::make()->getZonePriceDataForShipper($zone, null);
    }

    /**
     * The zone's price steps as the checkout reads them (CalculateOrderShipping): bounds are the
     * goods amount, or the order's estimated weight in kg for a weight priced zone.
     *
     * @param  array<string, mixed>|null  $price
     */
    public function deliveryPrice(Shop $shop, ?array $price): string
    {
        $byWeight = data_get($price, 'type') === 'Step Order Estimated Weight';
        $bound    = fn ($value) => $byWeight ? Number::format((float) $value, maxPrecision: 2).' kg' : $this->money($shop, (float) $value);

        return collect(data_get($price, 'steps', []))
            ->map(fn ($step) => match (true) {
                $step['price'] === 'TBC'           => __('from').' '.$bound($step['from']).': '.__('delivery price to be confirmed by customer service'),
                (float) $step['price'] === 0.0     => __('free from').' '.$bound($step['from']),
                default                            => $this->money($shop, (float) $step['price']).($step['to'] !== 'INF' ? ' '.__('up to').' '.$bound($step['to']) : ''),
            })
            ->join(', ').' ('.($byWeight ? __('estimated order weight') : __('goods before VAT')).')';
    }

    private function bannedCountries(Shop $shop): ?string
    {
        $countries = collect($this->getBannedCountriesTarget($shop)->bannedDeliveryCountries())
            ->map(fn (array $ban, string $code) => (Locale::getDisplayRegion('-'.$code, 'en') ?: $code).(data_get($ban, 'postcode') ? ' ('.__('some postcodes').')' : ''))
            ->sort()
            ->join(', ');

        return $countries ? __('Blocked delivery countries').': '.$countries : null;
    }

    private function freeShipping(Shop $shop): ?string
    {
        $offer = data_get($shop->offers_data, 'discounted_shipping');

        return data_get($offer, 'active') && data_get($offer, 'min_amount')
            ? __('Free delivery from').' '.$this->money($shop, (float) data_get($offer, 'min_amount')).' '.__('of goods before VAT')
            : null;
    }

    private function bundleDiscount(Shop $shop): ?string
    {
        if ($shop->type !== ShopTypeEnum::DROPSHIPPING) {
            return null;
        }

        $percentage = Number::format(Bundle::discountPercentage($shop));

        return __('A bundle a customer creates for their sales channel costs :percentage% less than its products bought separately, and its suggested retail price is also :percentage% below theirs', ['percentage' => $percentage]);
    }

    private function paymentMethods(Shop $shop): ?string
    {
        $methods = $shop->paymentAccountShops()
            ->where('state', PaymentAccountShopStateEnum::ACTIVE)
            ->where('show_in_checkout', true)
            ->orderBy('checkout_display_position')
            ->get()
            ->map(fn ($paymentAccountShop) => $paymentAccountShop->type ? (PaymentAccountTypeEnum::labels()[$paymentAccountShop->type->value] ?? $paymentAccountShop->type->value) : null)
            ->filter()
            ->unique()
            ->join(', ');

        return $methods ? __('Payment methods at checkout').': '.$methods : null;
    }

    private function charges(Shop $shop): ?string
    {
        $charges = $shop->charges()
            ->where('state', ChargeStateEnum::ACTIVE)
            ->where('status', true)
            ->orderBy('id')
            ->get()
            ->map(fn (Charge $charge) => $this->charge($shop, $charge))
            ->filter()
            ->join('; ');

        return $charges ? __('Charges an order can carry').': '.$charges : null;
    }

    /**
     * The shop's premium dispatch charge and what it delivered: an active charge is on sale and running whatever its description says (Raul, 21 Nov 2026), so the text is never quoted.
     */
    private function fasterDispatch(Shop $shop): ?string
    {
        $charge = $shop->charges()
            ->where('state', ChargeStateEnum::ACTIVE)
            ->where('type', ChargeTypeEnum::PREMIUM->value)
            ->orderBy('id')
            ->first();

        if (!$charge || blank(data_get($charge->settings, 'amount'))) {
            return null;
        }

        $body    = __('For faster dispatch the customer can add :name in the basket, for :price extra', ['name' => $charge->name, 'price' => $this->money($shop, (float) data_get($charge->settings, 'amount'))]);
        $sameDay = $this->premiumSameDayOutOfTen($shop);

        return $sameDay === null
            ? $body
            : $body.'. '.__('Over the last :days days, :count out of 10 orders with it placed before 12 noon on a working day were dispatched the same day', ['days' => self::PREMIUM_DISPATCH_DAYS, 'count' => $sameDay]);
    }

    /**
     * Of the shop's premium dispatch orders placed before noon (shop time) Monday to Friday, how many in ten left the same day; null when there are too few to say or fewer than 8 in 10 made it, so no weak claim is made, and never more than 9, so it does not read as a guarantee.
     */
    protected function premiumSameDayOutOfTen(Shop $shop): ?int
    {
        $timezone = $shop->timezone?->name ?? 'UTC';
        $row      = DB::selectOne(
            <<<'SQL'
            select count(*) as orders,
                count(*) filter (where (dispatched_at at time zone ?)::date = (submitted_at at time zone ?)::date) as same_day
            from orders
            where shop_id = ?
                and is_premium_dispatch
                and deleted_at is null
                and dispatched_at is not null
                and submitted_at >= ?
                and extract(isodow from submitted_at at time zone ?) between 1 and 5
                and extract(hour from submitted_at at time zone ?) < 12
            SQL,
            [$timezone, $timezone, $shop->id, now()->subDays(self::PREMIUM_DISPATCH_DAYS)->toDateTimeString(), $timezone, $timezone]
        );

        $outOfTen = $row && $row->orders >= self::PREMIUM_DISPATCH_MIN_ORDERS ? (int) floor($row->same_day * 10 / $row->orders) : 0;

        return $outOfTen >= 8 ? min(9, $outOfTen) : null;
    }

    /**
     * When the checkout adds the charge, as CalculateOrderHangingCharges and the other charge actions decide it.
     */
    private function charge(Shop $shop, Charge $charge): ?string
    {
        $amount = data_get($charge->settings, 'amount');
        $price  = filled($amount) ? $this->money($shop, (float) $amount) : __('amount worked out at checkout');

        if ($charge->type === ChargeTypeEnum::HANGING->value) {
            $rules = (string) data_get($charge->settings, 'rules');
            if (!str_contains($rules, ';')) {
                return null;
            }
            [$operator, $limit] = explode(';', $rules);

            return $charge->name.' '.$price.' '.($operator === '>' ? __('when goods before VAT are over') : __('when goods before VAT are under')).' '.$this->money($shop, (float) $limit);
        }

        $when = match (true) {
            $charge->type === ChargeTypeEnum::COLLECTION->value         => __('on orders for collection'),
            $charge->trigger === ChargeTriggerEnum::SELECTED_BY_CUSTOMER => __('when the customer picks it at checkout'),
            $charge->trigger === ChargeTriggerEnum::PAYMENT_ACCOUNT      => __('when the customer pays with that method'),
            $charge->trigger === ChargeTriggerEnum::SELECTED_BY_USER     => __('only when staff add it by hand'),
            $charge->trigger === ChargeTriggerEnum::PRODUCT              => __('on some products'),
            default                                                     => __('on every order'),
        };

        return $charge->name.' '.$price.' '.$when;
    }

    private function firstOrderBonus(Shop $shop, ?Customer $customer): ?string
    {
        $bonus = data_get($shop->offers_data, 'fob');

        if (!data_get($bonus, 'active')) {
            return null;
        }

        $ordered = $customer && $customer->orders()->whereNotIn('state', ['creating', 'cancelled'])->exists();

        return __('First order bonus').': '.rtrim((string) data_get($bonus, 'percentage_off'), '%').'% '.__('off from').' '.$this->money($shop, (float) data_get($bonus, 'min_amount'))
            .($customer ? ' · '.($ordered ? __('this customer has ordered before, so it no longer applies') : __('this customer has not ordered yet')) : '');
    }

    private function money(Shop $shop, float $amount): string
    {
        return Number::currency($amount, $shop->currency?->code ?? 'GBP');
    }
}
