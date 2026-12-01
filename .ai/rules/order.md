---
paths:
  - 'app/Actions/Ordering/Order/**'
---

# Order

## Order lines keep old org and group amounts after a discount
HELP-5040 (1 Dec 2026). A discount can change transactions.net_amount and leave org_net_amount and grp_net_amount at the old price. Never sum those two from order lines: take the net_amount share of the order's own org and group amounts, as GetOrderBacklog::onlyProductionOfPartnerOrders does. GetOrderBacklog::brandsQuery still sums them.
