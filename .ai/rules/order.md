---
paths:
  - 'app/Actions/Ordering/Order/**'
---

# Order

## Order lines keep old org and group amounts after a discount
HELP-5040 (1 Dec 2026). Until this fix, CalculateOrderDiscounts changed transactions.net_amount and left org_net_amount and grp_net_amount at the old price. It now writes the three together, at the line's own exchange rate: any raw write of net_amount must do the same. Older lines were not repaired, and a line's rate can differ from its order's, so never sum those two from order lines: take the net_amount share of the order's own org and group amounts, as GetOrderBacklog::onlyProductionOfPartnerOrders and GetOrderBacklog::brandsQuery do.
