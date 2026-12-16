---
paths:
  - 'app/Actions/Catalogue/PreferredShipping/**'
---

# Preferred Shipping

## A shipping rule's weight band counts volumetric weight only when the rule has a divisor
HELP-5266 (16 Dec 2026). preferred_shippings.volumetric_divisor (cm3 per kg, CTT: 6000 Spain/Portugal, 5000 abroad) is per rule because it changes with carrier and service. With it, pickPreferredShippingRule checks the band against the sum over parcels of max(weight, L x W x H / divisor), never below weightForShipperChoice; null keeps the plain weight, so other organisations' bands (Packeta tiers) are untouched. Only findPreferredShippingRule (delivery notes) passes parcels; the basket, the Packeta pickup point and pallet returns have no measured boxes and go by weight. Unweighed boxes share the note's weight (parcelsWithCarrierWeights). A parcel's `boxes` is the number of boxes on that one pallet: never multiply by it. Filler sizes (5 x 5 x 5, typed by hand on about 10% of ES b2b notes) count by weight, by design: no repair, no blocking.
