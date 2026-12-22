---
paths:
  - 'resources/js/**'
---

# Js

## Buttons have an icon; a dialog's submit is primary and full width
Vika, 4 Nov 2026 (replaces Raul's 11 Oct rule of white buttons everywhere): every button is `@/Components/Elements/Buttons/Button.vue` with an icon in the `#icon` slot. Outside a dialog footer it is `type="tertiary"` (white/transparent with a border) and the icon carries the colour: red (`text-red-500`, fal fa-times) for cancel, green (`text-green-600`, fal fa-check) for confirm, amber warning for a destructive one. No grey or PrimeVue severity fills.
A dialog footer is `<div class="flex w-full gap-2">` with Cancel as `type="tertiary" class="shrink-0"` (red fal fa-times) and the submit as `type="primary" full`, its icon without a colour class so it takes the button's text colour on the theme fill (`resources/js/Components/Procurement/AgentWarehouseStockPackDialog.vue` is the reference). A destructive submit keeps `type="tertiary" full` with the amber icon.
PrimeVue ConfirmDialog renders its own buttons: give it a `#container` slot that draws these buttons (`resources/js/Pages/Grp/Procurement/StockDelivery.vue`), set `group` on every `confirm.require` so the page's dialog takes it, and a fixed width (~28rem) so long messages wrap instead of stretching.

## Codes and references never wrap
Product codes, SKO codes and PO/delivery references never break across lines in tables or lists: render them with `whitespace-nowrap` (a `#cell(code)` slot when the standard Table would otherwise wrap them). A code split at its hyphen, like "ACEBL-BOX-" / "01", reads as two codes. Let the name or description column wrap instead.

## Dialog headers are compact; table headers never wrap
Raul, 16 Oct 2026: PrimeVue Dialog never uses its default big title and big circled (x): small grey semibold title (text-sm), tight header padding and a small borderless close button (h-7 w-7, grey icon, light grey hover). This is global, in the dialog `css` of `MyPreset` (`resources/js/app-grp.js`): the selector must be `.p-dialog .p-dialog-header .p-dialog-close-button.p-button` with `padding: 0` and no outline or ring on `:focus-visible`, because PrimeVue's button rules otherwise win (a 28x40 oval) and the dialog focuses the close button on open (the dark ring). Do not add per-page `pt` for it.
Table column headers stay on one line: `whitespace-nowrap` on the `<thead>` of hand-built tables ("UNIT / COST" split over two lines is wrong). Let the name/description column wrap instead.

## No toast notifications: errors show where the user saved
Raul, 28 Oct 2026: we stop using toasts (`notify()` from @kyvg/vue3-notification) in new UI. An error is shown inside the modal, or right under the control the user clicked save on (Inertia onError / form.errors into a ref, red text-xs). Success shows in place: the dialog closes, the row appears, a Copy button reads "Copied". Convert any toast in a file you touch.

## Money is always shown in currency format
28 Oct 2026 (HELP-4369): an amount that has a currency is never printed as a bare number or as number + code ("169 INR", "12.5 EUR"), and never through an ad hoc `Intl.NumberFormat` without `style: "currency"`. Format it with `useLocaleStore()` from `@/Stores/locale`: `currencyFormat(code, amount)` for prices and totals (2 decimals), `currencyFormatUnitCost(code, amount)` for supplier unit costs and proposed prices, which are stored with 4 decimals (1,569 supplier products have costs like 0.0825 that `currencyFormat` would round to 0.08). In a translated string pass the formatted amount as one placeholder (`ctrans("current price :price", { price })`), not separate `:price :currency`. Money inputs take the currency too: PrimeVue `InputNumber` with `mode="currency"` (`currencyInputOptions(code)` for 2-decimal prices). When the backend only sends a summary string with a price in it, send the amount and currency code as fields and format them in the component.

## Whispers on shared presence channels never ask everyone to answer
INI-151 (28 Oct 2026): a whisper on grp.live.users reaches every tab of every colleague, all through one soketi process. A whisper that makes every tab reply (requestCurrentPage, sendTo<id> on joining) costs tabs² frames per (re)connection: ~700 staff tabs pushed 100 GB/h and froze soketi 1–17 s in UK hours, stalling every ShouldBroadcastNow (chat replies). A tab announces only itself (otherIsNavigating), with announcedUser() fields only, never ...auth.user. Data a newcomer needs from everyone comes from the server, not from replies. Nothing listened to staffTyping either: don't whisper without a listener.

## Inertia 3 visits do not go through axios
INI-167 (31 Oct 2026): Inertia 3 has its own XHR client, so an axios interceptor never sees `router.*`, `useForm`, `<Form>`, prefetch or poll requests. Any header an interceptor adds must also be registered with `http.onRequest` from `@inertiajs/vue3`, as `X-Background-Request` (app-grp.js), the Shopify Bearer token (usePupilSessionToken.ts) and Echo's `X-Socket-Id` (bootstrap.ts) are. The first page is read from `script[data-page="app"]`, not `#app.dataset.page`. Iris SSR (ssr-iris.js) renders a copy of the page and builds the body from the original, because Inertia 3 serialises the page after rendering and the Iris layout changes props while it renders; keep that if you touch the render.

## Loading indicators use LoadingIcon
Vika, 2 Nov 2026: every loading state shows `@/Components/Utils/LoadingIcon.vue` (`<LoadingIcon />`), never a hand-written `FontAwesomeIcon` spinner (`fa-spinner-third` with `spin`/`animate-spin`) or a pulsing stand-in icon. A placeholder that stands in for content still loading (deferred props, a first fetch) is a skeleton with the `skeleton` class from `resources/css/app.css` (`class="skeleton h-14 rounded"`), never `animate-pulse bg-gray-100`. Convert any you find in a file you touch.

## Required fields carry a red asterisk
Vika, 9 Nov 2026: every form or dialog label of a field the user must fill ends with a red asterisk, `{{ ctrans("Amount") }} <span class="text-red-500">*</span>` inside the label's text span, so the user sees what blocks the save before pressing it. A field that is required only sometimes shows it under the same condition (`<span v-if="selectedType?.needs_order" class="text-red-500">*</span>`). Optional fields get no asterisk (an "(optional)" suffix is fine). Add the missing asterisks in any form you touch.

## Number inputs update while typing, never only on blur
Vika, 25 Nov 2026. PrimeVue InputNumber only emits update:modelValue on blur, so totals and amounts beside it lag until the field loses focus. Every InputNumber also listens to @input and writes the typed value at once: `@input="(event: InputNumberInputEvent) => (value = typeof event.value === 'number' ? event.value : null)"` (import `type InputNumberInputEvent` from "primevue/inputnumber"), keeping v-model or @update:modelValue for the blur. Pattern: PurchaseOrderDepositPayments.vue typedValue(), SupplierPortalPurchaseOrderDialog.vue deposit %.

## Supplier pickers show code, company, contact, nickname and search product codes
Vika, 26 Nov 2026. Every Select that picks a supplier renders its options with `@/Components/SupplyChain/SupplierSelectOption.vue` (code + nickname badge, company · contact, matched product codes; extra badges go in its `#aside` slot) and filters with `supplierOptionFilterFields` from `@/types/supplier` (code, nickname, company_name, contact_name, product_codes), passing the typed text via `@filter`/`@hide` to `:search`. The backend builds those fields with App\Actions\SupplyChain\Supplier\GetSupplierOptionFields (product_codes = space-joined codes of the supplier's products). Used by Add to / Add from another supplier, Move to another supplier, PO line move, PO change supplier, Create product development, Agent Ledger supplier fee and Received e-invoices.

## Product dialogs show the product image
Vika, 26 Nov 2026. Every dialog about one product (price change, quantity, move, pack, keep at agent, etc.) opens with `@/Components/Product/ProductDialogHeader.vue` (`:code`, `:name`, `:image="item.image_preview ?? item.image_thumbnail"`): image box with a placeholder icon, code and name. A dialog for several products keeps a small image per row instead. When the dialog's data lacks the image, add `image_thumbnail`/`image_preview` (`imageSources(160, 160)` / `(480, 480)`) to the resource. Add the header to any product dialog you touch.

## data-track keys are static identifiers, never text
UI usage analytics (5 Dec 2026): useUiUsage.ts counts clicks on the closest `[data-track]` into ui_usage (per day, user, route name, element), shown on Devops > Usage. A key is `kind:static-id` matching `[A-Za-z0-9_.:-]`, max 80 chars: `tab:<slug>`, `nav:<route name>`, `top:<route name>`, `action:<route name|key>`, `button:<icon>`. Never build a key from labels, translated text, ids, hrefs or record data (customer data, and cardinality explodes). To count a custom control, add `data-track="kind:name"` on it; a caller's data-track on Button wins over its icon key. The collector must stay off the interaction path: no request per click, no timers, no mousemove/hover; it sends once when the tab is hidden or left.

## PDF and Excel/CSV icons on light backgrounds are solid red and green
Vika, 7 Dec 2026: on a white or light background a PDF icon is solid `fas fa-file-pdf` with `text-red-500`, and an Excel, CSV or spreadsheet icon is solid (`fas fa-file-excel` / `fa-file-csv`) with `text-green-600`. Never use the light (fal) version or grey for these icons. Button.vue does this by itself for every non-filled button (tertiary, transparent, white, etc.), including icons sent from PHP like 'fal fa-file-pdf'. Icons outside Button need it set by hand. On a filled or primary button the icon keeps the button's text colour. A disabled or void state may stay grey.

## Old code is deleted, never commented out
Raul, 21 Dec 2026: do not leave switched-off code in comments (`// const old = ...`, `<!-- <OldBlock /> -->`); delete it, git keeps the history. When you touch a file that still has such fossils, remove them. Three build steps read raw source text, comments included, so a commented line is not inert: Tailwind generates classes found in comments, `app-module-graph.cjs` follows commented-out imports (pulling modules into the iris, retina, pupil and grp graphs), and `langFilter` in `vite.app-plugins.mjs` keeps translation keys whose text appears in a comment. Removing a fossil can therefore drop a class, a module or a lang key from a bundle: check that nothing builds that class or key dynamically before removing those.
