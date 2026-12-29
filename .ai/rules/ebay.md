---
paths:
  - 'app/Actions/Dropshipping/Ebay/**'
---

# Ebay

## eBay answers an empty collection without a total: never require total to accept a list
PRE-231 (28 Dec 2026). GET /sell/inventory/v1/location on an eBay account with no inventory location answers {"locations":[]} with no total (16 bytes in NightOwl), and an account with no postage policy answers {"fulfillmentPolicies":[]} the same way. UpdateEbayUserData::restoreLocation took the missing total for an answer it could not read and created nothing, so a channel moved to another eBay account (ReconnectEbayChannel keeps the stale location_key, PRE-137) had every upload refused with 25002 "Location information not found" and no create ever followed (awd channel 81954). isLocationList accepts total or locations; anything else is logged as "eBay inventory locations not read, location not restored" with eBay's answer and nothing is created on it. Fake both shapes in tests. NightOwl keeps no response body, only response_size: compare sizes (16 = the empty list, 299 = exactly one awd warehouse location) when the body is needed after the fact.

## eBay category: a banned suggestion moves on to the next keyword, never straight to the fallback
PRE-234 (29 Dec 2026). "Felted Bags Bags & Accessories" (PRE-17's family + department keyword) gets Books 261186 as eBay's top suggestion. The Books/Body Soap guard ran after the keyword loop, so the loop stopped on Books and the guard swapped it for 29511: every FHBag upload since 26 Oct went into the fallback when "Felted Bags" alone gives 169291. StoreEbayProduct::isUsableCategory (not Books 261186/116113, not Body Soap 180924 without a barcode, accepts New) is checked inside the loop and on the browse result. Add any new banned category there, never after the loop. NightOwl's outgoing requests show which category was suggested: the condition-policies call that follows a suggestion names it.
