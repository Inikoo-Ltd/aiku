---
paths:
  - app/Actions/Retina/Dropshipping/Portfolio/ZentradaWebApi.php
---

# Portfolio

## Zentrada feed sells a set as one item at the shop price, no expiry date
HELP-4960 (30 Nov 2026), reverses the per-piece pricing of HELP-4923. Zentrada pulls https://www.awgifts.eu/json/zentrada-web-api (shop EU) and imports it straight away, so every deploy goes live. Zentrada asked that a set match the shop listing to the cent: quantity_of_units_per_package 1, MOQ 1, net_price_per_unit = products.price exactly (per-piece rounding made AWFO-32 8.40 instead of 8.36). product_description is "Set of {units} {name}" when units is a whole number above 1, unless the name already starts with Set/Pack/Box/Display or "N x". short_product_description is only the description: never the packing line or "Price per piece". RRP is the pack rrp; weight and weightNetPcP = marketing_weight (per piece in aiku) x units, weightGrossPcP = gross_weight (already per pack); piece dimensions are sent only when units is 1, since aiku has no set dimensions. ean_code is the product's own barcode, falling back to the main trade unit's (piece) barcode when the set has none (621 of 4316 EU sets in Nov 2026), ean_ve empty. No activ_until column at all: Zentrada deactivates products missing from the daily feed itself. Products with no stock, no web image, a code ending in EXP or exclusive_for_customer_id are left out. promotion_discount is always sent, as 0 when unset (an empty column keeps the old discount running). Promotion and up to 3 volume tiers live in shops.settings.zentrada, set from Edit shop > Zentrada feed; tier prices are the set price less the discount, rounded up to the cent. Text fields allow only br/strong and lose phone numbers, emails and links (restrictedHtml). shop_product_categoryID1-3 stay empty until Zentrada confirms which category system the account uses.

## Zentrada GPSRIsRequired is always 1 or 2, never empty or 0
HELP-4960 (27 Nov 2026). Zentrada rejects the whole row when GPSRIsRequired is not 0, 1 or 2 (errorlog_437077: 100 products not uploaded because we sent it empty). Per csv_shop_vorlage: 1 = subject to GPSR (we have gpsr_warnings or gpsr_manual), 2 = no special instructions needed (still needs producer address + EU email, which we always send). Never send 0: it deletes every GPSR field Zentrada stores, including the producer and contact.
