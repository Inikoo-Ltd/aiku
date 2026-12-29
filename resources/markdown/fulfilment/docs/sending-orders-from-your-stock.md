---
title: Sending orders from your stock
summary: Ask us to send items from the stock we keep for you - one order at a time, or a whole day of orders from a spreadsheet - and follow each order until it leaves our warehouse.
date: 2026-12-18
tags: orders, goods out, dispatch, collection, shipping label, upload, tracking
category: orders
help_routes: retina.fulfilment.storage.pallet_returns
---

<aside class="tldr">
Go to <b>Storage → Goods Out</b> and press <b>Send items</b>. Type how many of each item you want, choose whether we send the order or it is collected, set the estimated delivery date and press <b>Submit</b>. We choose which pallets to pick from. You can change or cancel the order until we start picking it. For many orders at once, use <b>Upload orders</b> with a spreadsheet. The <b>Goods Out</b> list shows every order with its status, when it was dispatched and its tracking number.
</aside>

## Before you start

- Log in to your account at the top of this website. If you do not have a login yet, ask us and we will send you one.
- Your items must already be booked into our warehouse. You can see them, with how many we hold of each, under <b>Inventory</b> in the menu on the left. Your pallets are under <b>Storage → Goods</b>.

## Send items or return whole pallets

On the <b>Goods Out</b> page, <b>Send items</b> sends some of your items to a customer, a shop or another address. This is the one you will use for everyday orders, and the rest of this guide is about it.

To have whole pallets sent back to you, as they are stored, press <b>Return whole pallets</b> next to it.

## Create an order

1. Go to <b>Storage → Goods Out</b>.
2. Press <b>Send items</b>. A new order opens with the status <b>In process</b>.
3. Press <b>Edit Customer reference</b> and type your own order number, so you can find the order later. It shows in the list as <b>Your reference</b>.

### Add the items

The list at the bottom shows every item you have in stock, with its <b>Current stock</b>. Use the search box above the list to find an item by its code.

For each item you want, type the quantity in the box, or use <b>+</b> and <b>-</b>. Each quantity is saved as soon as you change it. To take an item off the order, set it back to 0.

You only choose how many. We choose which pallets to pick from, and the pallets used are shown under the quantity for your information. If you ask for more than is free, you see a message under the box: the rest is already kept for your other open orders, so nothing is saved.

### Delivery or collection

- <b>For collection</b> switched on: the order waits at our warehouse. Under <b>Collection by</b>, choose <b>My Self</b> if you collect it, or <b>Third Party</b> if someone else does, and write who will come.
- <b>For collection</b> switched off: we send the order. The address is shown under <b>Send to</b>. Press <b>Edit</b> to change it. Under <b>Recipient</b>, press <b>Add</b> to give the name of the person who receives the parcel: it is printed on the courier label and used for the tracking emails.

### Shipping labels and other papers

If you do not attach a shipping label, we supply one.

To use your own label, press <b>Attach invoice, delivery note or label</b>, choose the type <b>Shipping label</b>, add the file and press <b>Submit</b>. Then choose the courier of your label in <b>Courier of your label</b>.

Use the same button for anything that must go with the order, such as an invoice or a delivery note: choose the matching type, or <b>Other</b>. Our warehouse team sees everything you attach when they prepare the order.

### Notes

Write anything we should know about the order, such as packing instructions, in <b>Return's note</b>.

### Submit

1. Press <b>Set estimated delivery</b> and choose the date.
2. Press <b>Submit</b>.

<b>Submit</b> stays grey until the order has at least one item and an estimated delivery date. If something else is missing, for example the delivery address, a message tells you what to fix.

An order you no longer need before you submit it can be removed with <b>Delete</b>.

## Many orders at once: Upload orders

If you have a day of orders, put them in one spreadsheet instead of entering them one by one.

1. Go to <b>Storage → Goods Out</b> and press <b>Upload orders</b>.
2. Press <b>Download the template</b>. It is a CSV file with the columns <b>order</b>, <b>sku</b>, <b>quantity</b>, <b>name</b>, <b>address</b>, <b>postcode</b> and <b>notes</b>, and a few of your own items as an example.
3. Fill in one line per item. An order with three different items has three lines with the same <b>order</b> number. The name, address, postcode and notes only need to be on the first line of each order.
4. Save the file as CSV or Excel, then press <b>Choose a CSV or Excel file</b> and pick it.

Before anything is created, you see each order with its address and items:

- <b>Ready</b>: the order is fine.
- In red: what is wrong, for example an item code that is not one of yours, a quantity that is not a whole number, not enough stock for all the orders in the file, or an order number you have already sent us, with our reference of that order.

Press <b>Create N orders</b> to create the orders that are ready. Each order then shows <b>Created</b> with our reference, or <b>Not created</b> with the reason. The ones in red are left out: fix them in the file and upload it again. Orders already created are recognised by their order number and are not created twice.

Uploaded orders go straight to <b>Confirmed</b>: you do not need to submit them, and we choose the pallets for them.

## Change or cancel an order

You can change an order until we start picking it, while its status is <b>Submitted</b> or <b>Confirmed</b>. Open it from the <b>Goods Out</b> list and change the quantities in the same boxes, or add another item.

To cancel it, press <b>cancel return</b>. Once we have started picking, the order can no longer be changed or cancelled in the portal: contact us as soon as possible.

Sometimes we change an order for you, for example when you ask us by email. Each change is recorded on the order, and you get a notice in the portal asking you to check it.

## Follow your orders

<b>Storage → Goods Out</b> lists all your orders, newest first. For each one you see:

- the status: <b>In process</b> (not sent to us yet), <b>Submitted</b>, <b>Confirmed</b>, <b>Picking</b>, <b>Picked</b> and <b>Dispatched</b>
- <b>Your reference</b>, and how many different items are on it (<b>SKO</b>)
- <b>Dispatched</b>: when it left our warehouse
- <b>Tracking</b>: the courier and tracking number, or <b>Collected</b> for a collection

Click an order to see all its details. The timeline at the top shows the date of each step.
