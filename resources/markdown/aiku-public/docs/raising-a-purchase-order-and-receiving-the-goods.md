---
title: Raising a purchase order and receiving the goods
summary: Buy from an ordinary supplier - raise the purchase order, get it confirmed, then turn the delivery into stock you can sell.
date: 2026-12-16
tags: procurement, purchase orders, stock deliveries, suppliers, supplier claims, customs
category: procurement
help_routes: grp.org.procurement.org_suppliers, grp.org.procurement.purchase_orders, grp.org.procurement.stock_deliveries
---

<aside class="tldr">
When you buy from an ordinary supplier - not a partner organisation, which has its own guide - the job runs in two stages. First you raise a <b>purchase order</b> and get the supplier to confirm it. Then, when the goods turn up, you record a <b>stock delivery</b> against that order and check it in until the stock is placed on your shelves. This article covers both, plus what each state button along the way actually does.
</aside>

## Suppliers and agents

Every supplier your organisation buys from directly lives in **Procurement → Suppliers**. Each supplier's page gives you a **Purchase Order** button to start a new order, plus a side menu with **Products**, **Purchase Orders** and **Stock Deliveries** so far.

Some suppliers are only reachable through an **agent** - a person or company who buys on your behalf rather than shipping to you directly. Agents have their own list under **Procurement → Agents**. An order through an agent is one purchase order per supplier, numbered in the agent's series and sent to the agent. See [placing an order through an agent](/docs/placing-an-order-through-an-agent).

## Raising a purchase order

From the supplier's page, press **Purchase Order**. This creates a new order in the **In process** state - it exists, but nothing has been sent to the supplier yet.

While it is in process:

- Use **Add Product** to add a line for a product you want, one at a time.
- Each line can be adjusted while the order is still in process.
- **Delete** removes the whole order, as long as nothing has been sent to the supplier yet.

Once you have added everything you want, press **Submit**. This sends the order onward and moves it to **Submitted**.

A purchase order's total is the goods ordered from the supplier. Shipping, duty and other extra costs are not on the order: they are entered on the stock delivery, where the goods are costed.

## Suppliers who sell in another unit

Some suppliers quote and invoice in a unit that is not ours - incense by the **kg** that we count in 500 g bags, for example. On the supplier product's **Edit** page, set **Supplier sells in** (kg, g, litre, metre, pack, set, dozen or piece) and **Our units in one supplier unit** (2 for a 500 g bag sold by the kg, 0.2 for a 5 kg pack sold by the kg). If you choose kg or g and leave the number empty, aiku works it out from the weight of the trade unit, and the field's help text warns you when the number you typed does not match that weight.

Quantities are still stored in our units. The supplier unit only changes how you type and read them:

- On a purchase order in process, the **Ordering supplier units** tab lets you type the quantity in the supplier's unit, and every line shows it next to units, SKOs and cartons (for example *160u. | 160sko. | 1.6C. | 80 kg*).
- The purchase order PDF sent to the supplier shows those lines in the supplier's unit and price per unit (*80 kg* at *253.00 / kg*).
- The stock delivery shows both units, and the invoice check on the **Costing** panel converts the invoice's kg into our units before comparing.

## Placing it through your AI assistant

If an administrator has switched on order placing for you, your AI assistant can raise and submit the order for you, also for suppliers bought through an agent. Tell it the supplier and what you want, for example *"order 144 CIC-25 and 20 TIB-134SET from RME"*.

- It first shows the order: the supplier, the agent, each line with units, cartons and cost, the total, and any order already being prepared for that supplier.
- Quantities are in units and are rounded up to whole cartons, and never below the supplier's minimum carton order.
- Only after you confirm does it add the lines (to the order being prepared, or a new one) and **Submit** it. It does not email it: send it to the supplier from the purchase order page.
- The order is logged with your request but **cannot be undone** from the AI changes log: use **Undo Submit** or **Cancel** on the order.

## What the states mean

A purchase order moves through a short, deliberate chain:

- **In process** - you're still building the order. Add products, submit, or delete it.
- **Submitted** - the order has gone to the supplier. You can **Confirm** it once the supplier has agreed to it, **Undo Submit** to pull it back to In process if something needs changing, or **Cancel** it altogether.
- **Confirmed** - the supplier has accepted the order. You can set or change the **Delivery date** (the estimated arrival), and press **New Delivery** to create the stock delivery that will receive the goods. Until a delivery exists for it, you can also **Undo Confirm** to send it back to Submitted.

From here the order settles on its own as its stock deliveries progress - there's nothing further to click on the purchase order itself. It ends up **Settled** once everything has arrived, or **Not Received**/**Cancelled** if it didn't work out.

A cancelled order can be brought back with **Undo cancel** on its page. The order and its lines go back to Submitted or Confirmed, whichever they were, with the amounts they had. You give a reason and confirm the supplier, agent or partner knows the order is back on; who did it, when and why show in the order's **History**. If the same products are already on an order raised after the cancellation, the dialog lists those orders so nothing is bought twice. **Undo cancel** is greyed out, with the reason on hover, when the order was cancelled because its lines were moved to another supplier or because it was left empty, when a product on it is discontinued or no longer available, or when it has a stock delivery that is not cancelled. An old order with no record of what it had before cancelling can not be brought back.

## Booking the shipping at Clean Hand Over

When you book the shipping yourself, as for suppliers in India or Nepal, record it on the **Clean Hand Over** stage of the order. This shows on orders from a supplier in another country than your organisation; an order through an agent does not have it, as the agent books the shipping. **Add shipping** asks for the shipping company, the tracking number or link and a note; the stage then shows them, and the tracking number opens a search for it, or the link itself. Upload the quote document with the upload icon next to **Shipping quote** on the same stage.

Until the order has a stock delivery, these are kept on the order (also under **Edit**) and copied onto the delivery when it is made. From then on the stage shows and edits the delivery's own, as under **Tracking** when you edit the delivery, where the shipping quote amount in your own currency is also entered. The quote is only a note: the costs of the delivery are still entered when it is costed.

## The stock delivery: recording what arrived

Pressing **New Delivery** on a confirmed purchase order creates the stock delivery for you, already linked to that order's lines. You can also start one from scratch under **Procurement → Stock Deliveries**, which just asks for a delivery **number** and **date**.

A stock delivery's page has tabs for its **Items**, the **Pending Items** still to deal with, **Done Items**, **Under/Over delivered items** once it is booked in, **Customs** once it has been dispatched, **Attachments**, and **History**.

The delivery then moves through its own states:

- **In process / Confirmed / Ready to ship** - while it's still on its way, you can press **Mark as Dispatched** once the supplier has sent it, **Mark as Received** if it's already arrived, or **Delete** if it was created by mistake.
- **Dispatched** - the parcel is on the road. **Mark as Received** once it lands at your warehouse, or **Unmark as Dispatched** to undo that if it hasn't actually left.
- **Received** - the goods are physically at the warehouse. From here you check each item against what was ordered; the delivery becomes **Checked** once that's done, or you can **Unmark as Received** or **Cancel** the whole delivery.
- **Checked** - if nothing has been placed into stock yet, you can still **Cancel** here.
- **Booking in / Booked in** - the checked quantities are being booked into the warehouse's stock.
- **Booked in** - press **Place** to put the received stock away. This is the delivery's final working state.

For deliveries created from 12 October 2026, the costs come before the goods: marking a delivery as received while its costs are missing asks for a reason, and its goods can not be put away until the invoice, the shipping and the duty each have an amount, an estimate or **N/A**. See [costing a stock delivery](/docs/costing-a-stock-delivery).

Checking an item means confirming how much of each line actually arrived - not every order arrives complete, and short or extra quantities show up on the **Under/Over delivered items** tab so nothing gets lost in the gap between what you ordered and what showed up.

Under the checked quantity, **Batch** records the batch code and best-before date printed on the goods. One line can hold several batches: press **Add batch** and split the quantity between them. When you place the stock, the batches go onto the shelf in the order you entered them, so the warehouse knows which batch sits where and the inventory reports can show best-before dates. Families marked **Batch tracked** (on the stock family's edit page) show a warning until every checked SKO has a batch, and flag a batch with no best-before. Nothing blocks the booking in, so a delivery without printed codes can still go on the shelf. A batch that is already on a shelf cannot be cut below what was put away; undo that put-away first.

A line can be counted and put away in lots. Enter what you counted and put it away: the line stays in **Pending Items**, marked **Partially placed**, with what was counted, placed and is still outstanding. The checked box then takes the next count, on top of what is already on a shelf, so after 7 are put away, typing 23 makes 30. Each put-away is listed on the line with its location, its batch, who did it and when. The line moves to **Done Items** only once everything expected is on a shelf. If the rest will not come with this delivery, press the red × that shows the missing quantity: the line closes with that many not received, and the shortfall stays on **Under/Over delivered items** for procurement to follow up. If the missing goods turn up while the delivery is still being booked in or is booked in, raise the checked quantity and the line comes back to **Pending Items**.

A delivery from a partner organisation (Aromatics, or another Ancient Wisdom company) is not booked in by itself when the last line is put away. It stays **Booking in** so you can have a last look, and a **Close delivery note** button appears. It lists every line that was not received, or came short or over, and asks you to confirm you have checked them; closing books the delivery in and starts its costing. On the web it opens by itself when you put away the last line. If nobody closes the delivery within 2 days of the last put-away, Aiku closes it and leaves a note on it; the lines that differ stay on **Under/Over delivered items**.

A partner's deliveries dispatched on the same day came on one truck. Their page shows **Truck: N deliveries**, which opens one page with every line still to deal with from all of them, each with the delivery it belongs to. There you can receive the whole truck at once, search for any product, count and put away each line, and close all their delivery notes together. If a count would take a line above what the delivery sent, Aiku asks whether it is extra stock that arrived. To move stock to another location, use **Move stock**, not put away again: that adds the stock a second time.

## When what arrived differs from what was expected

The **Under/Over delivered items** tab lists every line whose count differs, with the difference in units, SKOs and value, and a **Flag**:

- **Under delivered** or **Over delivered** - a real difference.
- **Possible unit mismatch** - the count is a clean multiple of what was expected (2×, 5×, 10× and so on, either way). That is almost always a supplier invoicing in another unit, not goods going missing, so check the unit before claiming anything.
- **Within tolerance** - small enough to show but not to flag. Administrators set the tolerance (a percentage, an amount, or both) under **Organisations** → the organisation → **Edit** → **Procurement**; it starts at 0, so every difference is flagged.

Press **Resolve** on a line and pick what happened:

- **Recount** - the warehouse gets a task to count the line again. You are told when they close it; then come back and pick one of the other outcomes.
- **Unit error** - correct what was expected (in our units, or in the supplier's unit when one is set) and the line's value. What was counted is never changed. If a real difference is still left, the line stays flagged so you can claim it - a line expected as 80 kg of 500 g bags becomes 160 bags expected, and 120 counted shows as 40 short.
- **Supplier claim** - only for a short line. Enter the units and value claimed and add photos from goods in; they go on the delivery's attachments. The claim starts **Open**: click it in the **Outcome** column to mark it **Sent to supplier**, **Credit received** (with the credit note number, amount and date) or **Rejected**. A claim is tracked only - it does not change the delivery's costing.
- **Accept surplus** - only for an over line: keep the extra units. The line then expects what arrived and its value grows at the same price per unit, so the delivery total and the costing count the extra units.

If the supplier sent a product that is on none of the delivery's purchase orders, press **Add item not ordered** while the delivery is being booked in: pick the supplier's product and enter the SKOs that arrived. It is added as received and counted, at the supplier's price, and is put away like the other lines. The purchase orders are not changed.

Accepting a surplus or correcting a unit error on a placed delivery re-prices the stock that was put away from it, so do it before the costing is finished; once costed, the costing has to be reopened first.

## Customs lines and duty

On the **Customs** tab, copy the import declaration: its **MRN**, **Release date** and its tariff lines, each with the tariff code, duty %, customs value, duty and import VAT. aiku never changes the declaration; that stays with the customs agent.

When you save, each item is matched to the line with the closest tariff code to its trade unit's, and you can change that per item. The delivery's duty cost is then shared line by line: each item takes its share of its own line's duty, by value among the items on that line, so a duty-free line takes none. Items on no line share whatever duty the lines do not account for. Import VAT is recorded only; it is deducted in the VAT return and never costed. A supplier claim shows whether its line paid any duty, so nobody asks for a customs amendment on a duty-free line.


## Putting it together

In short: raise the order against the supplier, submit it, wait for the supplier to confirm, then create the delivery from the confirmed order. Mark the delivery dispatched when the supplier ships it, received when it lands, work through checking each item, and finally place it - at which point the stock is in the warehouse and ready to sell.

<aside class="wayfinder"><strong>Where to click in aiku</strong>
<ul>
<li><b>Find a supplier or agent:</b> your organisation → <b>Procurement → Suppliers</b> (or <b>Agents</b> for agent-managed suppliers).</li>
<li><b>Start a purchase order:</b> on the supplier's page, press <b>Purchase Order</b>; add lines with <b>Add Product</b>, then <b>Submit</b> when ready.</li>
<li><b>Move it forward:</b> on the order's page, use <b>Confirm</b>, <b>Undo Submit</b>, or <b>Cancel</b> while submitted; once confirmed, set the <b>Delivery date</b> and press <b>New Delivery</b>.</li>
<li><b>Receive the goods:</b> on the stock delivery's page, work through <b>Mark as Dispatched → Mark as Received</b>, check the <b>Items</b> tab, then <b>Place</b> once it's booked in.</li>
<li>You can also start a delivery from scratch under <b>Procurement → Stock Deliveries</b>.</li>
<li><b>A supplier that sells by the kg:</b> the supplier product → <b>Edit</b> → <b>Supplier sells in</b> and <b>Our units in one supplier unit</b>.</li>
<li><b>Close a short or extra line:</b> the stock delivery → <b>Under/Over delivered items</b> → <b>Resolve</b>; follow a claim from the <b>Outcome</b> column.</li>
<li><b>Enter the import declaration:</b> the stock delivery → <b>Customs</b> → <b>Add line</b> → <b>Save customs</b>.</li>
<li><b>Set the delivery tolerance (administrators):</b> <b>Organisations</b> → the organisation → <b>Edit</b> → <b>Procurement</b>.</li>
<li><b>Let someone place orders through their AI assistant (administrators):</b> <b>Sysadmin → Users</b> → open the user → <b>Edit</b> → <b>Access</b> → switch on <b>Can place orders to the manufacturing hub, partners and suppliers through their AI assistant</b>. They also need permission to edit procurement.</li>
</ul>
</aside>

<aside class="permissions"><strong>Permissions you need</strong>
You need permission to view procurement for the organisation to see purchase orders and stock deliveries, and permission to edit procurement to raise, submit, confirm or otherwise change them.
</aside>
