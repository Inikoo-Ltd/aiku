<p align="center">
  <img src="public/art/invader-sketch.svg" alt="aiku" width="140">
</p>

<h1 align="center">aiku</h1>

<h3 align="center">The open source operating system for commerce.</h3>

<p align="center"><a href="https://aiku.io">aiku.io</a> · <a href="https://aiku.io/blog">Engineering notes</a></p>

<p align="center">
  One platform to run wholesale, retail, dropshipping, marketplaces, 3PL fulfilment and your own storefronts —<br>
  across many companies, warehouses, countries and currencies.
</p>

<p align="center">
  <a href="https://github.com/Inikoo-Ltd/aiku/actions/workflows/testing.yml"><img src="https://github.com/Inikoo-Ltd/aiku/actions/workflows/testing.yml/badge.svg?branch=main" alt="Tests"></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-AGPL--3.0-blue.svg" alt="AGPL-3.0"></a>
</p>

<p align="center">
  <img src="public/art/readme/draw-dashboard.svg" alt="Group dashboard (sketch)" width="900">
</p>

---

## Why aiku

Most businesses glue together an ERP, a WMS, a shop platform, a marketplace connector, a mailing tool and a CRM — then spend their lives reconciling them. aiku is all of those, built as **one system with one source of truth**: a product is defined once and sold everywhere, stock moves once and every channel knows, a customer is one record whether they bought on your website, on Amazon or through your sales team.

It is not a demo. aiku runs real multi-country wholesale and retail operations in production every day, and it's released under the AGPL so you can run it too.

## Everything, in one place

### 🏢 Multi-entity by design
One **group**, many **organisations**, **shops**, **warehouses** and **brands**. Share masters, stock and staff across entities; keep pricing, tax, invoicing and websites separate per market. Multi-currency with live exchange rates, multi-language everywhere.

### 🧩 Masters & catalogue
Define products once at group level — master products, families, departments, trade units, barcodes, ingredients and GPSR data — and publish them to as many shop catalogues as you like, each with its own pricing, RRPs and availability.

### 🛒 Ordering & billing
B2B and B2C orders, baskets, pricing rules, offers and discounts, customer credit, VAT handling, invoices, credit notes, refunds, proformas. Orders flow straight into the warehouse without re-keying.

<p align="center"><img src="public/art/readme/draw-orders.svg" alt="Orders (sketch)" width="800"></p>

### 🏭 Warehouse & dispatch
Locations, stock levels, stock valuation, lost & found. Delivery notes, picking routes and picking sessions, packing benches, boxes, trolleys, label printers — and a handheld app for the floor. Carrier APIs built in: **Royal Mail** (Click & Drop), **DPD** (GB, SK), **GLS** (ES, SK incl. cash on delivery), **APC**, **CTT**, **Packeta**, **ITD**.

<p align="center"><img src="public/art/readme/draw-warehouse.svg" alt="Warehouse (sketch)" width="800"></p>

### 📦 Procurement & goods in
Suppliers and agents, purchase orders, stock deliveries, supplier products, landed cost. Supplier agreements, change requests, deposit requests, agent invoices and payments, and a supplier portal with share links. Goods in with packing checks, delivery claims and returns.

### 🏗️ 3PL fulfilment
Run a fulfilment business for third parties: pallet storage, pallet deliveries and returns, stored items, recurring billing and fulfilment invoicing, with a customer portal for your 3PL clients.

### 🔗 Dropshipping & marketplaces
Let your customers sell your catalogue on their own channels — or sell it yourself — with two-way sync of products, orders and shipments:

<p align="center">
  <img src="public/art/readme/channel-logos.png" width="760" alt="Shopify, WooCommerce, Magento, TikTok Shop, Amazon, eBay, Allegro, Wix">
</p>

Plus wholesale marketplaces whose orders arrive by themselves — **Faire**, **Ankorstore** and **Orderchamp** through their APIs, **Zentrada** from its order emails — and a manual channel for everything else.

<p align="center"><img src="public/art/readme/draw-channels.svg" alt="Channels (sketch)" width="800"></p>

### 🌐 Websites & storefronts
A built-in CMS and storefront engine: drag-and-drop web blocks, banners, announcements, menus, merchandised search, SEO, GDPR pages, unsubscribe handling — server-side rendered and cached for speed. Launch a new shop website without touching code. Shop videos are hosted by aiku itself, no Vimeo needed.

**Merlin**, an AI shopping assistant on the storefront, answers customers about products, stock, prices and their own orders, and can fill their basket. Merlin also answers WhatsApp out of hours.

### 👥 Customer portal
Self-service for B2B, dropshipping and fulfilment customers: orders, invoices, pallets, channel connections, saved cards, top-ups, API keys.

### 💬 CRM, marketing & comms
Customers, prospects, web users, appointments, customer claims, reviews, polls, back-in-stock reminders. Transactional and marketing email with our own visual email editor, mailshots, outboxes, SES delivery tracking. Marketing attribution by traffic source.

**Customer service in one inbox**: live chat on the shop websites, email, WhatsApp and calls, with a queue, supervision, labels, priorities, saved replies, out-of-hours messages and the customer's whole history across channels next to the conversation. **Aura** drafts the reply from the customer's orders and the shop's policies and knowledge; staff send it as is or edit it, and reports show how often she had it right.


### 💳 Accounting & payments
Payments, payment accounts and gateways — Checkout.com, PayPal, Braintree, Pastpay, bank transfer, cash on delivery — invoice categories, top-ups, financial reports. Live bank feeds (Wise, Fio) with automatic matching of bank transactions to payments and payouts.

### 🧑‍💼 Human resources
Employees, clocking machines, timesheets, leave, job positions and roles.

### 🧪 Production
Run your own factory. Recipes with their steps, mixes, batch codes and expiry; raw materials and job orders, including repacks from stock. A To produce board fed by paid orders and by partner hubs, pre-pick, and requests to the warehouse for materials. aiku proposes the day's plan (who makes what, fastest artisans first) for the production manager to approve, then compares planned with actual. Artisans log their work on the production floor; their speed sets the pay band, and payroll, overtime and adjustments follow from it. Product development with formulation stages and trial runs, and goods made in-house enter stock at their recipe cost.

### 🗂️ Staff collaboration
**Verba**, our own staff chat (replaces Slack): direct messages, V·Desks, calls, presence and search, with Slack channels brought in during the move, on the web, as a desktop app and on phones with push. Ask **@Aiku** a question in any chat, and turn any message into a ticket or a task. Staff tasks to ask a colleague or a department to do something, and our own ticketing system for bugs and requests to engineers (replaces Jira), with projects and milestones.

### 📊 Analytics, search & AI
Time-series metrics and dashboards, margins, exports. Group-wide instant search (Typesense) and semantic search (pgvector). A first-party **MCP server** with permission-scoped tools so your AI assistants can answer questions about the business — safely.

## The apps

| App | For | Built with |
|---|---|---|
| **Staff back office** | Operations, sales, warehouse, accounting, HR | Laravel · Inertia · Vue 3 |
| **Customer portal** | B2B, dropshipping and fulfilment customers | Laravel · Inertia · Vue 3 |
| **Storefronts / CMS** | Public shop websites | Laravel · Inertia · Vue 3 (SSR) |
| **Shopify embedded app** | Dropshipping channel setup | Laravel · Inertia · Vue 3 |
| **Warehouse handheld** | Picking, packing, scanning | Android · Kotlin |
| **Staff iOS** | Clocking, warehouse, goods in and out, staff chat | iOS · Swift |
| **Verba desktop** | Staff chat | Tauri |

## Under the hood

**PHP 8.4 · Laravel 13 · Octane · Horizon · Passport · Pennant · Scout · laravel/mcp · PostgreSQL 18 + pgvector · Redis · Typesense · Vue 3 · Inertia v3 · Tailwind · Vite · TypeScript · Kotlin · Swift · Tauri · Pest 4**

## Getting started

```bash
composer install
npm install
cp .env.example .env && php artisan key:generate
php artisan migrate --seed
npm run dev
```

```bash
php artisan test --compact
```

## Contributing

Pull requests are welcome. See [CODE_OF_CONDUCT.md](CODE_OF_CONDUCT.md) and [SECURITY.md](SECURITY.md).

## License

GNU AGPLv3 — see [LICENSE](LICENSE).

Copyright (C) Raul A Perusquia Flores
