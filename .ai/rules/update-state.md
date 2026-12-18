---
paths:
  - app/Actions/Ordering/Order/UpdateState/CancelOrder.php
---

# Update State

## Cancelling an order releases its own To Produce lines
INI-762 (18 Dec 2026). Besides fill lines (FillToOrder::dismissForCancelledOrder) and partner lines (ReopenPartnerShoppingListItemsOfTransactions), CancelOrder::releaseOwnToProduceLines handles our own open lines (partner_organisation_id null) on the order: untouched ones are dismissed (dismiss_reason 'order cancelled'), ones on a job lose transaction_id and become restock lines, which closeIfAllReceived dismisses on receipt. "ordered" is the normal end state of own lines once the order is dispatched (DispatchOrder), not a stuck line.
