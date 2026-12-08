---
paths:
  - 'app/Actions/Fulfilment/PalletReturn/*AiOrderEmail*'
---

# Pallet Return

## Order emails are read by a Claude routine; the app checks every reading against the email
Raul, 7-8 Dec 2026 (HELP-5051).
- **No API call.** Free-text order emails of fulfilment customers switched on by `data.ai_order_email {senders, products}` are held in `ai_order_emails`, out of the inbox. The Fulfilment order emails routine (subscription, Opus) reads them through `fulfilment-order-email-tool`.
- **The reading is never trusted.** `ImportPalletReturnFromAiOrderEmail::check`, `checkChange` and `isAuthenticated` must bear it out from the email text itself: the product's listed words and no other product's, every count and quantity written, consumers = label PDFs, dedupe by message id and by label md5. Anything else is released into the CS inbox with the reason, and any email the routine has not read in 60 minutes is released too. A wrong automatic order ships wrong goods: never loosen a check for coverage.
- **Target is all orders automatic.** Every email released to a person is a gap to close with a new checked case, not with a looser check.
- **The original email on the return page is for customer service only** (`fulfilment-chat` permission), never for the warehouse.
- **Off until the customer agrees.** Nobody is switched on until the customer has been told and has confirmed.

## Each switched-on customer lists the order kinds it sends
Raul, 8 Dec 2026 (HELP-5051). The reader classifies an email, then the kind's own parser checks it; each customer is scoped to its own kinds via data.ai_order_email.kinds (ORDER_KINDS subset). A reading of a kind the customer does not send goes to customer service. Set kinds for every customer switched on; new parsers are added as new kinds and enabled only for the customers who send them: a customer with no kinds set gets DEFAULT_ORDER_KINDS, never a new kind. trade_delivery (cases of several products to one address, Tough Glove wholesale) needs units_per_case on each product it may order; each product's words must name only it ("orange gator gripz large", never a bare "gator gripz large" that also names the black one). Customer service still book the delivery (the return sets no address), so every trade delivery email goes to them with its return; short of stock it is left a draft holding no stock. Above the address only product lines and lines with no goods words are accepted, below it no goods at all: anything unexpected goes to a person rather than shipping without it.
