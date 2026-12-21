---
paths:
  - 'app/Actions/Masters/MasterAsset/Hydrators/**'
---

# Hydrators

## Effective cost of a product we make: costed by the organisations selling that master shop
HELP-5366 (Raul, 21 Dec 2026), partly reversing INI-567. MasterAssetHydrateEffectiveCost::costingOrgStocks takes the organisations that have a shop of the master shop. When an organisation that does not sell there is flagged as making the trade unit (org_stocks.is_made_in_house) and a selling organisation has a cost, only the selling organisations are looked at; the INI-567 rule (plausible makers only, floored at the recipe) then runs among them. So aw and ds show what AW, SK and ES paid Aromatics (the maker's line is kept in the breakdown as excluded = maker), and aroma shows Aromatics' own cost. The pricing page shows the selling company's margin; the maker's own figure is mostly a years-old estimate without overheads. Decide by who sells, never by "no maker sells here": is_made_in_house is also set on AW, SK and ES SKOs of products Aromatics makes (about 1,200 SKOs), and that test left 580 aw and ds products on Aromatics' cost. Do not make the aroma master use buyer prices: its partner prices are compared with that cost (GetMasterAssetsPartnerPricing) and it would turn circular.
