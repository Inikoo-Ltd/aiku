---
paths:
  - 'app/Actions/Helpers/Dashboard/**'
---

# Dashboard

## Which partner sales count: one rule, three choices
HELP-5040 (1 Dec 2026). users.settings.partners_type is a PartnerSalesTypeEnum (external, production, all): never treat it as a boolean, an enum object is always truthy. "Own production" is defined only in App\Helpers\OwnProductionSales, from organisations.settings.sales.own_production ({"all": true} for Aroma, {"brand_ids": [...]} for ES tea). It goes by seller and brand, never by price: price labels are not reliable enough to split past sales. Totals are plain sums, on purpose: external is the group total without double counting. Changing the rule needs a full redo of organisations, shops, invoice-categories, platforms, sales-channels and brands.
