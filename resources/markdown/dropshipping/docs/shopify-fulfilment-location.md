---
title: The AW fulfilment location in Shopify
summary: What the aiku- location and the AW Connect shipping profile in your Shopify store do, which shipping rates your customers see for our products, and what to do when products show as sold out or orders do not reach us.
date: 2026-11-02
tags: shopify, fulfilment location, shipping profile, shipping rates, markets, stock, sold out, returns, order routing
category: sales-channels
series: shopify
order: 3
help_routes: retina.dropshipping.customer_sales_channels.show
shops: awd, dssk, dse
---

<aside class="tldr">
When you install our app, we add a fulfilment location to your Shopify store, named <b>aiku-</b>, and set up shipping for our products. A store still on shipping profiles keeps your own shipping rates. A store on shipping by market gets a shipping profile, <b>AW Connect shipping</b>, with our shipping prices: at checkout your customers see <b>AW Standard</b> shipping for our products. You usually do nothing.
</aside>

## What the location is for

Shopify keeps stock by location. Our products are sent from our warehouse, so we add our warehouse to your store as a fulfilment location.

- Its name is <b>aiku-</b>, then the code of our website, then the code of your channel in brackets. For example <b>aiku-awd (sho-ab12cd-3e)</b>.
- The stock of every product you connect is kept in this location. We update it for you.
- When a customer buys one of these products, Shopify sends us a fulfilment request from this location. That is how the order reaches us.

Do not delete this location and do not move our products to another location. If you do, stock stops updating and orders stop reaching us.

## Shipping set up for you

If your store still uses shipping profiles, we add the <b>aiku-</b> location to your default shipping profile, and your customers pay your own rates for our products. When Shopify moves your store to shipping by market, we add a shipping profile of our own instead. Its name is <b>AW Connect shipping</b>, then the code of your channel in brackets, for example <b>AW Connect shipping (sho-ab12cd-3e)</b>. A store that already has this profile keeps it.

- It ships from the <b>aiku-</b> location only.
- It holds every product you connect from us. We add new products and take out removed ones for you, usually within ten minutes.
- Its rates are our shipping prices, by country and parcel weight, in your store's currency. At checkout they show as <b>AW Standard</b>. When we change our prices, the profile follows within a day.
- Where we price shipping by hand (very heavy parcels, countries outside our zones), the profile has no rate, so checkout offers no shipping for our products there unless you add a rate of your own (see below). Where some postcodes of a country cost more (for example Northern Ireland or the Scottish Highlands), checkout shows the rate most of the country pays. We still charge you the higher price for orders to those postcodes, so you pay more for shipping than your customer paid at checkout.
- Shopify does not let you edit these rates. You can turn them off, but then your customers see no shipping for our products, unless one of your own rates ships from the <b>aiku-</b> location.

Your other products keep your own shipping settings and rates. We do not change them.

## Stores on shipping by market

Shopify is moving every store from shipping profiles to shipping by market. Such a store shows <b>Shipping has moved to Markets</b> in <b>Settings</b>, <b>Shipping and delivery</b>. Our profile shows in each market as a service of our app, next to your own rates.

A market rate of your own that ships from the <b>aiku-</b> location applies to our products too, and your customers see it as well as <b>AW Standard</b>.

Add one where our profile has no rate, so your customers can still buy our products there: a country outside our zones, or parcels heavier than the heaviest weight we price for a country. You choose the price your customers pay. We still price the shipping of these orders by hand, so your rate does not change what we charge you.

1. In your Shopify admin, open <b>Markets</b> and open the market of that country.
2. In <b>Shipping</b>, add a rate. In <b>Ships from</b>, choose the <b>aiku-</b> location.
3. If we price the country but not its heavy parcels, add a weight condition so your rate only shows above our heaviest weight. Save.

A rate of yours that ships from <b>aiku-</b> in a country we already price shows next to ours, for example because you added it by hand as an older version of this guide said. To show only ours there, press <b>...</b> next to that rate, choose <b>Edit</b>, remove the <b>aiku-</b> location in <b>Ships from</b> and save.

Our products are only sold to the countries your markets include. A customer in a country none of your markets covers sees them as sold out.

## Use your own shipping rates

Your customers can pay your own shipping for our products instead of <b>AW Standard</b>, for example to offer free shipping above an order value.

1. In your Shopify admin, open <b>Markets</b>, then each market you sell to, then <b>Shipping</b>. Edit each of your rates and make sure <b>Ships from</b> includes the <b>aiku-</b> location. Without it your customers see no shipping for our products.
2. In your channel's <b>Settings</b>, under <b>Shipping</b>, turn on <b>Use my own shipping rates</b>. Within a few minutes we turn off every <b>AW Standard</b> rate in the <b>AW Connect shipping</b> profile, and we keep them off when our prices change.
3. Place a test order with one of our products to see only your rates at checkout.

What we charge you for each order does not change: we still charge our own shipping. Turn the setting off to show <b>AW Standard</b> again.

## Your own stock of our products

Products in our shipping profile ship only from the <b>aiku-</b> location, so Shopify does not send them from your own locations. If you hold some of our products yourself, for example an unused item a customer returned to you, list them in your store as a separate product and send those orders yourself.

## Check it yourself

Do this if our products show as sold out in your store, or checkout shows no shipping rate for them.

1. In your Shopify admin, open <b>Settings</b>.
2. Open <b>Shipping and delivery</b>.
3. Find <b>AW Connect shipping</b>, under our app. It must ship from the <b>aiku-</b> location and list our products.
4. If it is missing, or a product is not in it, wait a day: we check every store each night. If it does not come back, contact us.

<!-- screenshot: Shopify Shipping and delivery, the AW Connect shipping profile under the app, with the aiku-awd location -->

Shopify changes its menus from time to time, so the names may be a little different in your admin.

## When something goes wrong

**Our products show as sold out in Shopify.** Check the <b>AW Connect shipping</b> profile as above, and that the customer's country is in one of your markets. Also check that the product is connected: in <b>My Products</b> it must show a green handshake. See [Managing products on Shopify](/docs/managing-products-on-shopify).

**Upload error "No Shopify location, the AW fulfilment service is not installed on this store so stock can not be sent".** The <b>aiku-</b> location is missing. Open the channel. If you see <b>Click here to install</b>, press it and install the app in Shopify. If the channel shows <b>Reset channel</b>, use it to create the location again.

**Log message "The specified inventory item is not stocked at the location".** The product in Shopify is not stocked at the <b>aiku-</b> location, for example because it was moved to another location in Shopify. Link the product again with <b>Connect with other product</b> in <b>My Products</b>.

**Orders do not reach us.** Shopify only sends us orders for items stocked at the <b>aiku-</b> location. If the product was stocked in your own location, Shopify expects you to send it yourself. See [Your Shopify orders and their status](/docs/shopify-order-status).

<aside class="wayfinder"><strong>Where to click</strong>
<ul>
<li><b>Check our shipping profile:</b> Shopify admin → <b>Settings</b> → <b>Shipping and delivery</b> → <b>AW Connect shipping</b>.</li>
<li><b>Shipping by market:</b> Shopify admin → <b>Markets</b> → your market → <b>Shipping</b>.</li>
<li><b>Check the channel:</b> <b>Channels</b> → your Shopify store → the three icons next to its name.</li>
</ul>
</aside>
