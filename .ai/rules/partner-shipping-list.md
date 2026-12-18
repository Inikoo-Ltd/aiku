---
paths:
  - app/Actions/Production/PartnerShippingList/StoreToProduceItemsFromOrder.php
---

# Partner Shipping List

## Stock made for a still-submitted order is not free for the next order's shortfall
INI-762 (18 Dec 2026). quantity_available only holds back stock on a delivery note (quantity_in_submitted_orders is never written in aiku-stock-control orgs), so StoreToProduceItemsFromOrder::shortfall also subtracts madeForOrdersWithoutDeliveryNote: the quantity of other SUBMITTED orders' own To Produce lines on that SKO whose job is received/booking_in/booked_in (not user-dismissed, not fill lines). Never widen it to every submitted order's quantity: old unpaid orders (e.g. 112 days, 29,000 units on prod) would make every later order raise lines with stock on the shelf.
