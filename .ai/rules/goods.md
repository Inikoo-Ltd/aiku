---
paths:
  - 'app/Actions/Goods/**'
---

# Goods

## Trade unit dimensions are stored in metres; units is only how they are shown
INI-274 (16 Nov 2026). trade_units.marketing_dimensions (and products/master_assets copies) hold l/w/h in METRES; `units` (mm/cm/m/inch) is only the unit to display them in, and `type` picks the shape. DimensionsFormatter, PureInputDimension.vue, eBay and Shopify all read it that way. Any writer taking sizes typed in a unit must convert with DimensionsFormatter::toMetres() and always set type and units; readers that show numbers back in the unit use fromMetres(). Rows with no units/type show no dimensions on sites and feeds.

## Agent price requests are grouped in the Goods dialog, and one price increase raises selling prices once
HELP-5013 (30 Nov 2026). A price request lives on each purchase order line, so one supplier price becomes one request per order (ES, SK, UK). Never delete the "duplicates": that order would stay at the old price and the agent could confirm it. ShowGoodsStockPriceRequests groups them by supplier product + asked price + currency (one card; tallyByStock counts the same groups) and the answer goes to the other lines through also_answer_transaction_ids. AnswerPurchaseOrderTransactionPriceChange::sameQuestions spans organisations, so it must check procurement.{org}.edit on every line (siblings are saved through action(), which skips authorize). Accepting can also reprice the other draft and submitted orders (update_open_purchase_orders), so the agent does not ask again for each one.
effective_cost only moves when the goods arrive, so each accepted request suggested the full increase again on the already raised selling price (CJew-08 went £24 → £28.43 → £28 → £33.17). An agent request that does not start from the price last accepted on goods not yet received (earlier_accepted_price, repeatsAcceptedIncrease in GoodsPriceRequestDialog.vue) repeats that increase: saving the selling prices starts unticked and nothing is filled in unless the buyer ticks it. A request starting from that price is a further increase and stays ticked. Supplier portal price changes (supplier_price_changes) have no such guard.
