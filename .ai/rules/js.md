---
paths:
  - 'resources/js/**'
---

# Js

## Buttons have an icon; a dialog's submit is primary and full width
Vika, 4 Nov 2026 (replaces Raul's 11 Oct rule of white buttons everywhere): every button is `@/Components/Elements/Buttons/Button.vue` with an icon in the `#icon` slot. Outside a dialog footer it is `type="tertiary"` (white/transparent with a border) and the icon carries the colour: red (`text-red-500`, fal fa-times) for cancel, green (`text-green-600`, fal fa-check) for confirm, amber warning for a destructive one. No grey or PrimeVue severity fills.
A dialog footer is `<div class="flex w-full gap-2">` with Cancel as `type="tertiary" class="shrink-0"` (red fal fa-times) and the submit as `type="primary" full`, its icon without a colour class so it takes the button's text colour on the theme fill (`resources/js/Components/Procurement/AgentWarehouseStockPackDialog.vue` is the reference). A destructive submit keeps `type="tertiary" full` with the amber icon.
Our ConfirmDialog and ConfirmPopup already draw these buttons (see "Confirmations are our ConfirmDialog and ConfirmPopup"); set `group` on every `confirm.require` so the page's own dialog takes it.

## Codes and references never wrap
Product codes, SKO codes and PO/delivery references never break across lines in tables or lists: render them with `whitespace-nowrap` (a `#cell(code)` slot when the standard Table would otherwise wrap them). A code split at its hyphen, like "ACEBL-BOX-" / "01", reads as two codes. Let the name or description column wrap instead.

## Dialog headers are compact; table headers never wrap
Raul, 16 Oct 2026: a dialog never has a big title and a big circled (x): small grey semibold title (text-sm), tight header padding and a small borderless close button. This is built into our Dialog; do not add per-page `pt` for it.
Table column headers stay on one line: `whitespace-nowrap` on the `<thead>` of hand-built tables ("UNIT / COST" split over two lines is wrong). Let the name/description column wrap instead.

## No toast notifications: errors show where the user saved
Raul, 28 Oct 2026: we stop using toasts (`notify()` from @kyvg/vue3-notification) in new UI. An error is shown inside the modal, or right under the control the user clicked save on (Inertia onError / form.errors into a ref, red text-xs). Success shows in place: the dialog closes, the row appears, a Copy button reads "Copied". Convert any toast in a file you touch.

## Money is always shown in currency format
28 Oct 2026 (HELP-4369): an amount that has a currency is never printed as a bare number or as number + code ("169 INR", "12.5 EUR"), and never through an ad hoc `Intl.NumberFormat` without `style: "currency"`. Format it with `useLocaleStore()` from `@/Stores/locale`: `currencyFormat(code, amount)` for prices and totals (2 decimals), `currencyFormatUnitCost(code, amount)` for supplier unit costs and proposed prices, which are stored with 4 decimals (1,569 supplier products have costs like 0.0825 that `currencyFormat` would round to 0.08). In a translated string pass the formatted amount as one placeholder (`ctrans("current price :price", { price })`), not separate `:price :currency`. Money inputs take the currency too: our `InputNumber` with `mode="currency"` (`currencyInputOptions(code)` for 2-decimal prices). When the backend only sends a summary string with a price in it, send the amount and currency code as fields and format them in the component.

## Whispers on shared presence channels never ask everyone to answer
INI-151 (28 Oct 2026): a whisper on grp.live.users reaches every tab of every colleague, all through one soketi process. A whisper that makes every tab reply (requestCurrentPage, sendTo<id> on joining) costs tabs² frames per (re)connection: ~700 staff tabs pushed 100 GB/h and froze soketi 1–17 s in UK hours, stalling every ShouldBroadcastNow (chat replies). A tab announces only itself (otherIsNavigating), with announcedUser() fields only, never ...auth.user. Data a newcomer needs from everyone comes from the server, not from replies. Nothing listened to staffTyping either: don't whisper without a listener.

## Inertia 3 visits do not go through axios
INI-167 (31 Oct 2026): Inertia 3 has its own XHR client, so an axios interceptor never sees `router.*`, `useForm`, `<Form>`, prefetch or poll requests. Any header an interceptor adds must also be registered with `http.onRequest` from `@inertiajs/vue3`, as `X-Background-Request` (app-grp.js), the Shopify Bearer token (usePupilSessionToken.ts) and Echo's `X-Socket-Id` (bootstrap.ts) are. The first page is read from `script[data-page="app"]`, not `#app.dataset.page`. Iris SSR (ssr-iris.js) renders a copy of the page and builds the body from the original, because Inertia 3 serialises the page after rendering and the Iris layout changes props while it renders; keep that if you touch the render.

## Loading indicators use LoadingIcon
Vika, 2 Nov 2026: every loading state shows `@/Components/Utils/LoadingIcon.vue` (`<LoadingIcon />`), never a hand-written `FontAwesomeIcon` spinner (`fa-spinner-third` with `spin`/`animate-spin`) or a pulsing stand-in icon. A placeholder that stands in for content still loading (deferred props, a first fetch) is a skeleton with the `skeleton` class from `resources/css/app.css` (`class="skeleton h-14 rounded"`), never `animate-pulse bg-gray-100`. Convert any you find in a file you touch.

## Required fields carry a red asterisk
Vika, 9 Nov 2026: every form or dialog label of a field the user must fill ends with a red asterisk, `{{ ctrans("Amount") }} <span class="text-red-500">*</span>` inside the label's text span, so the user sees what blocks the save before pressing it. A field that is required only sometimes shows it under the same condition (`<span v-if="selectedType?.needs_order" class="text-red-500">*</span>`). Optional fields get no asterisk (an "(optional)" suffix is fine). Add the missing asterisks in any form you touch.

## Number and money inputs are our InputNumber, never PrimeVue's
INI-776 (23 Dec 2026): number, money and quantity fields use `@/Components/Pure/InputNumber.vue`, never `primevue/inputnumber`. It takes the PrimeVue props we used (mode, currency, currencyDisplay, locale, min/maxFractionDigits, min, max, step, showButtons, buttonLayout, prefix, suffix, useGrouping, allowEmpty, highlightOnFocus, inputClass, inputStyle, size, fluid, invalid, the four button icon slots) plus incrementButtonProps/decrementButtonProps and autofocus. It emits `update:modelValue` while the user types, so v-model is enough: never add an `@input` that copies `event.value` back. Work that must wait for the final value (a server save, clamping or rounding the value, a debounce to the basket) goes on `@change`, which fires with the number when the field is left, on Enter and on each plus/minus step, only if the value changed; `@update:modelValue` with side effects would run on every keystroke. Empty is `null`, never 0, unless `:allowEmpty="false"`. While focused the field holds the number without thousands separators, in the locale's decimal sign, with the currency symbol, prefix and suffix around it. Typing takes the locale's decimal sign and ignores its thousands sign (except right after a leading zero, where "0.125" cannot be thousands and becomes a decimal); add `anyDecimalSign` to a quantity field where a point and a comma must both mean the decimal sign (stock counts). `@blur` fires after the value has been clamped and rounded. The plus/minus buttons answer mouse events only (a tap still steps once, a swipe does not). Pasting reads bank-statement amounts ("146,17", "1.234,56", "1 234,56 €"). Parsing and formatting live in `@/Composables/numberInputValue` (tested in tests/JavaScript/numberInputValue.test.ts, and the component in tests/JavaScript/inputNumberComponent.test.ts). Style it with `class` (root) and `inputClass`, never `pt`; scoped CSS targets `.app-input-number`, `.app-input-number-input` and `.app-input-number-button` (`--app-input-number-button-width` sets the button width).

## Supplier pickers show code, company, contact, nickname and search product codes
Vika, 26 Nov 2026. Every Select that picks a supplier renders its options with `@/Components/SupplyChain/SupplierSelectOption.vue` (code + nickname badge, company · contact, matched product codes; extra badges go in its `#aside` slot) and filters with `supplierOptionFilterFields` from `@/types/supplier` (code, nickname, company_name, contact_name, product_codes), passing the typed text via `@filter`/`@hide` to `:search`. The backend builds those fields with App\Actions\SupplyChain\Supplier\GetSupplierOptionFields (product_codes = space-joined codes of the supplier's products). Used by Add to / Add from another supplier, Move to another supplier, PO line move, PO change supplier, Create product development, Agent Ledger supplier fee and Received e-invoices.

## Product dialogs show the product image
Vika, 26 Nov 2026. Every dialog about one product (price change, quantity, move, pack, keep at agent, etc.) opens with `@/Components/Product/ProductDialogHeader.vue` (`:code`, `:name`, `:image="item.image_preview ?? item.image_thumbnail"`): image box with a placeholder icon, code and name. A dialog for several products keeps a small image per row instead. When the dialog's data lacks the image, add `image_thumbnail`/`image_preview` (`imageSources(160, 160)` / `(480, 480)`) to the resource. Add the header to any product dialog you touch.

## A picture that opens large is our PreviewableImage, never primevue/image
INI-774 (29 Dec 2026): `@/Components/Utils/PreviewableImage.vue` takes plain addresses: src, previewSrc (the large one, src when left out), alt and imageClass for the `<img>`. A press opens ProductImageViewerDialog with its `showTools` buttons to rotate and zoom. For a picture from `imageSources()` with a full resolution download use `@/Components/Utils/ZoomableImage.vue`.
- Tests: `node --test tests/JavaScript/imageViewer.test.ts`.

## data-track keys are static identifiers, never text
UI usage analytics (5 Dec 2026): useUiUsage.ts counts clicks on the closest `[data-track]` into ui_usage (per day, user, route name, element), shown on Devops > Usage. A key is `kind:static-id` matching `[A-Za-z0-9_.:-]`, max 80 chars: `tab:<slug>`, `nav:<route name>`, `top:<route name>`, `action:<route name|key>`, `button:<icon>`. Never build a key from labels, translated text, ids, hrefs or record data (customer data, and cardinality explodes). To count a custom control, add `data-track="kind:name"` on it; a caller's data-track on Button wins over its icon key. The collector must stay off the interaction path: no request per click, no timers, no mousemove/hover; it sends once when the tab is hidden or left.

## PDF and Excel/CSV icons on light backgrounds are solid red and green
Vika, 7 Dec 2026: on a white or light background a PDF icon is solid `fas fa-file-pdf` with `text-red-500`, and an Excel, CSV or spreadsheet icon is solid (`fas fa-file-excel` / `fa-file-csv`) with `text-green-600`. Never use the light (fal) version or grey for these icons. Button.vue does this by itself for every non-filled button (tertiary, transparent, white, etc.), including icons sent from PHP like 'fal fa-file-pdf'. Icons outside Button need it set by hand. On a filled or primary button the icon keeps the button's text colour. A disabled or void state may stay grey.

## Old code is deleted, never commented out
Raul, 21 Dec 2026: do not leave switched-off code in comments (`// const old = ...`, `<!-- <OldBlock /> -->`); delete it, git keeps the history. When you touch a file that still has such fossils, remove them. Three build steps read raw source text, comments included, so a commented line is not inert: Tailwind generates classes found in comments, `app-module-graph.cjs` follows commented-out imports (pulling modules into the iris, retina, pupil and grp graphs), and `langFilter` in `vite.app-plugins.mjs` keeps translation keys whose text appears in a comment. Removing a fossil can therefore drop a class, a module or a lang key from a bundle: check that nothing builds that class or key dynamically before removing those.

## Date pickers are PureDatePicker, never PrimeVue DatePicker
INI-777 (22 Dec 2026): pick dates with `@/Components/Pure/PureDatePicker.vue` (vue-datepicker underneath). It takes PrimeVue's DatePicker props (dateFormat in PrimeVue tokens, selectionMode, view, timeOnly, showTime, minDate, showIcon, showButtonBar, inputClass instead of pt) and emits local Dates the same way: a date-only pick is local midnight. Never send that Date to the server as-is (toISOString shifts the day east of UTC): convert with `dateToIso`/`isoToDate` from `@/Composables/datePickerValue` (tested in tests/JavaScript/datePickerValue.test.ts), never a local padStart helper or `toISOString().slice(0, 10)`. A from/to pair bound to ISO day strings is `@/Components/Utils/IsoDateRange.vue` (v-model:from, v-model:to, @change). Style the popup through panelClass and scoped `:deep(.dp__...)` with the theme variables.

## Charts are our Chart, never primevue/chart
INI-772 (28 Dec 2026): draw charts with `@/Components/Utils/Chart.vue` (props type, data, options, plugins, width, height; Chart.js underneath through `@/Composables/useChartCanvas`, tested in tests/JavaScript/useChartCanvas.test.ts). It loads Chart.js on mount and draws the chart again when data (deep), type or options change, so pass `options` as a constant or a computed, not a function call in the template. Its root has the class `aiku-chart`; it fills a wrapper with a fixed height through `class="h-full"` and `maintainAspectRatio: false`.

## Dark view of the back office: palette classes go dark by themselves, dark-only classes are night:, never dark:
INI-791, Dec 2026. The back office builds with `tailwind.grp.config.js`, which gives every palette colour class its light and its dark value at once: a page written with palette classes (`bg-white`, `text-gray-700`, `border-gray-200`) is dark with no extra class, and light is unchanged.
- Never write `dark:`. For a different class in dark write `night:bg-gray-50` (its value is the dark value of that class). Only the grp config knows `night:`; a `dark:` class adds rules to the stylesheets the shops and the customer area serve.
- A colour literal (`#hex`, `rgb()`, `bg-[#...]`) does not go dark. Use a palette class, or in inline styles and `<style>` blocks `var(--tone-canvas | subtle | fill | fill-strong | line | line-strong | ink | ink-body | ink-soft | ink-faint, <the light literal>)` or `theme('textColor.gray.600')`. Keep the fallback: components shared with retina and iris have no `--tone-*`.
- A preview of what a customer or a printer sees gets the class `tone-light` and keeps its true colours.
- chart.js charts adapt by themselves (`Composables/useChartTone.ts`): no dark colours in chart options.
- Dark-only global CSS goes in `resources/css/grp-dark.css`, never in `app.css` (shared with every app).
- The right rail, the floating chat windows and the staff profile card take the right bar theme (`right_bar_theme`, Verba's `chat_theme` until the user picks one) through `--chat-*`, and Verba's side bar and the page headings in its colour through `--vx-sidebar*`, all written inline on `<html>` by `applyChatTheme`. In dark they are grey whatever the theme, like the left menu (Raul, 25 Dec 2026), and only the theme's accent and the selected row (`--vx-sidebar-active*`) stay: `grp-dark.css` sets them with `!important`, which is what wins over an inline value. A new `--chat-*` or `--vx-sidebar*` colour needs its dark value there, and `--vx-sidebar` read as a text colour on a page surface needs a `night:` class beside it, because in dark it is the grey of the bar.
- Any colour swap must keep the same light value: light must not change.
- The dark view costs nothing where it is not used, and it must stay that way. A light back-office page loads stylesheets with it taken out: the build keeps the stylesheet with both values as `x.night.css` and only a dark page loads those (`nightStylesheetTwins`, after `rtlStylesheetTwins` in `vite.grp.config.mjs`); it stops if a colour keeps both values or a `--tone-*` has no light fallback.
- The shops, the customer area, the widgets and the public site read shared files through `withoutDarkView` (first plugin of their Vite configs) and ship nothing of it. So in a file they share: read the state only as `isDark.value` or `isDark ? dark : light` (from `@/Composables/isDark`, never from `useAppearance`), and do not change the light text itself, add the dark part beside it. `node --test tests/JavaScript/appearance.test.ts` names a shared file that still carries something.
- In a file those apps share, a tone never goes inside a Tailwind class on the light side: write `bg-white night:bg-[var(--tone-canvas)]`, not `bg-[var(--tone-canvas,#fff)]`. Tailwind reads the file as written while `withoutDarkView` rewrites it, so the class and its rule would stop matching; it is left in place and the test names the file. The same test names `night:` text that is not a class (only classes the back office's Tailwind knows are taken out) and dark-view text in a stylesheet that another one `@import`s (those are built as written).

## Page labels are translated in PHP and sent as props
Raul, 25 Dec 2026, for performance: when a page has its own action, its labels, tabs, dropdown options and table headers are translated there with `__()` and passed as props (example: `labels()` in ShowTicketsReports). Use `ctrans` only where no page action can send the text: shared components, and messages that arise in the browser. Never do both for one text: a label already translated in PHP is shown as it is.

## Checkboxes and radio buttons are our Checkbox and RadioButton, never PrimeVue's
INI-773 (30 Dec 2026): one tick box is `@/Components/Pure/Checkbox.vue` and one radio is `@/Components/Pure/RadioButton.vue`, never `primevue/checkbox` or `primevue/radiobutton`. The root is the native input, so `class`, `name`, `disabled`, `aria-label` and `@change` reach it; there is no `pt`. Props: modelValue, value, inputId (the `<label for>`), size (small, large), invalid, and on Checkbox binary, indeterminate, readonly. A Checkbox is `binary` for true/false; without it the model is an array and `value` is added or removed.
- Ticked is the organisation's theme by itself: add no accent classes. For a colour that carries meaning set `--app-check-color`, `--app-check-hover-color` and `--app-check-text-color` on it. Scoped CSS targets `.app-checkbox`, `.app-radio-button` and `.app-check-checked`.
- A disabled input sends no mouse events: put its `v-tooltip` on a `<span class="inline-flex">` around it.
- Tests: `node --test tests/JavaScript/checkField.test.ts`.

## Notices on a page are our Message, never PrimeVue's
INI-773 (31 Dec 2026): a coloured notice is `@/Components/Pure/Message.vue`, never `primevue/message`. Props: severity (info, success, warn, error, secondary), size (small, large), variant (simple: text only), closable. Slots: default and `#icon`. It hides itself when closed and emits `close`. There is no `pt`: `class` reaches the box, with `!` to change its colours or radius. CSS targets `.app-message` and `.app-message-text`.
- What a save reported goes through `usePageMessages` and `@/Components/Utils/PageMessages.vue`, which is built on it.
- Tests: `node --test tests/JavaScript/messageField.test.ts`.

## Segmented switches are our SegmentedToggle or SelectButton, never PrimeVue's
INI-773 (31 Dec 2026): a Daily/Weekly style switch is `@/Components/Utils/SegmentedToggle.vue`. When the options need their own markup (`#option` slot) or a look of their own, use `@/Components/Pure/SelectButton.vue`, which SegmentedToggle is built on; one button that is on or off with two labels is `@/Components/Pure/ToggleButton.vue`. Never `primevue/selectbutton` or `primevue/togglebutton`, and there is no `pt`.
- SelectButton props: modelValue, options, optionLabel, optionValue, optionDisabled, dataKey, multiple, allowEmpty, disabled, size (small, large). `allowEmpty` is on by default: a second press on the selected option gives null, so set `:allowEmpty="false"` where nothing selected makes no sense.
- Scoped CSS targets `.app-segments` (the group), `.app-segment` (a button), `.app-segment-content` and `.app-segment-checked` through `:deep()`.
- Tests: `node --test tests/JavaScript/segmentField.test.ts`.

## On/off switches are our Toggle, never primevue/toggleswitch
INI-773 (31 Dec 2026): `@/Components/Pure/Toggle.vue`. Props: modelValue, inputId (the `<label for>`), size (sm, md, lg), loading, disabled, trueValue, falseValue, classes and hideIcon. The root is a native button, so `class`, `aria-label` and `v-tooltip` reach it. It has no `@change`: use `@update:modelValue`, which gives the new value.
- On is green everywhere (Vika, 30 Dec 2026), not the organisation's theme: add no accent classes. When off means blocked or not allowed, make it red with `:classes="isOn ? '' : '!bg-red-500'"`. A switch between two options that are both valid takes `hideIcon` and a neutral colour (`DashboardSettings.vue`).
- It shows the value the page gives it and never flips by itself. With `:modelValue` and a save to the server, pass `:loading` while it saves; a press is ignored meanwhile.
- Tests: `node --test tests/JavaScript/toggle.test.ts`.

## Dialogs are our Dialog, never primevue/dialog
INI-774 (28 Dec 2026): dialogs are `@/Components/Utils/Dialog.vue` (Headless UI's FocusTrap underneath). It takes the PrimeVue Dialog props we used (visible, header, breakpoints, dismissableMask, closable, closeOnEscape, showHeader, contentClass, contentStyle, position, maximizable, pt), the slots header, footer and container, and emits update:visible, show and hide. It differs in one way: `modal` is on by default. The header can be dragged unless the tag says `:draggable="false"`. The compact header is in the component and is the same in every app, shops and Pupil included.
- A click outside takes the focus, as with PrimeVue: only Tab is kept inside a modal dialog. Never switch Headless UI's `FocusLock` on: it pulls typing back from the page behind a non-modal dialog and from panels floating above a modal one.
- Order on the page: dialogs start at z-index 1000 and a later one goes over an earlier one; a popover takes the z-index of what it opens from (at least 1000) and lies over it by page order; menus and dropdowns start at 1001; the calendar is at 99999. Escape closes only the innermost layer. A new kind of floating layer is added to `DROPDOWN_LAYERS` (or `MODAL_LAYERS`, when it covers the page) in `@/Composables/overlayLayers`, the one list dialogs and popovers share.
- Code that looks for an open dialog in the page uses `[data-overlay='dialog']`, never a class name. The scroll lock is `@/Composables/pageScrollLock`.
- Tests: `node --test tests/JavaScript/dialog.test.ts`.

## Confirmations are our ConfirmDialog and ConfirmPopup, never primevue/useconfirm
INI-774 (28 Dec 2026): `useConfirm` from `@/Composables/useConfirm`, `@/Components/Utils/ConfirmDialog.vue` and `@/Components/Utils/ConfirmPopup.vue`. `confirm.require()` takes what it took: group, target, header, message, icon, acceptLabel, rejectLabel, acceptProps, rejectProps, accept, reject, onHide, and any extra field a `#container` or `#message` slot reads.
- One request is answered by one box: of the boxes with the same `group`, the popup when there is a `target`, else the dialog, and of those the one mounted last. PrimeVue opened all of them.
- The buttons are ours: `acceptProps: { severity: 'danger' }` gives the amber warning icon and, on the default buttons, starts the focus on No; anything else gets the green check and focus on Yes. `icon` is a FontAwesome icon, never `pi pi-*`.
- `onHide` runs when the question is closed without an answer (Escape, the x, a click outside a popup).
- Tests: `node --test tests/JavaScript/confirm.test.ts`.

## Drawers are our Drawer, never primevue/drawer
INI-774 (29 Dec 2026): `@/Components/Utils/Drawer.vue` is our Dialog against one side of the window, so everything written above about Dialog holds. Its own props are position (left by default, right, bottom), dismissable (a press outside closes it, on by default) and showCloseIcon; all others go to Dialog.
- Set the width with a class (`w-80`, `!w-full sm:!w-[34rem]`) or a style; without one it is 20rem wide, or 10rem high at the bottom.
- Code that looks for an open drawer uses `[data-overlay='dialog']`; only a drawer has the class `aiku-drawer`.
- Tests: `node --test tests/JavaScript/drawer.test.ts`.

## Popovers are our AnchoredPopover, never primevue/popover
INI-774 (28 Dec 2026): `import Popover from "@/Components/Utils/AnchoredPopover.vue"`. A ref on it has `toggle(event, target?)`, `show(event, target?)`, `hide()`, `visible` and `container`; it emits show and hide. Props: dismissable, closeOnEscape, placement (default bottom-start), boundary (a selector around the target the box stays inside, `[data-chat-drop]` in the chat) and pt (root, content).
- It follows its target on scroll, resize and when its content grows, stays inside the window, and closes when the target scrolls out of view: never move it by hand after `show`.
- Code that looks for an open popover uses `[data-overlay='popover']`, never a class name. A new kind of dropdown that can open inside a popover is added to `DROPDOWN_LAYERS` in `@/Composables/overlayLayers`, else a press in it closes the popover.
- `@/Components/Utils/Popover.vue` and `@/Components/Popover.vue` are older Headless UI ones that sit inside the page.
- Tests: `node --test tests/JavaScript/popover.test.ts`.

## Menus are our FloatingMenu, never primevue/menu, contextmenu or tieredmenu
INI-774 (28 Dec 2026): `import FloatingMenu from "@/Components/Utils/FloatingMenu.vue"`. A ref on it has `toggle(event, target?)`, `show(event, target?)`, `hide()` and `visible`. `model` is a list of `{ label, icon, disabled, separator, command, items }`, typed as `MenuItem` in `@/Composables/menuRows`; `icon` is a Font Awesome icon.
- An item with `items` is a heading above them; with the `submenus` prop it opens them beside it, one level deep.
- `atPointer` is the right-click menu: call `show(event)` from `@contextmenu`.
- To draw items yourself use the `item` slot (`item`, `props`, `hasSubmenu`) with `v-bind="props.action"` on the one element in it.
- A command runs after the menu closed and focus went back to the button, and takes nothing; `@choose` gives the chosen item and the event when they are needed.
- Code that looks for an open menu uses `[data-overlay='menu']` or `[role='menu']`, never a class name.
- Tests: `node --test tests/JavaScript/menu.test.ts`.

## Selects, colour pickers and chips are our own components, never PrimeVue's
INI-775 (29 Dec 2026): single-choice pickers are `@/Components/Pure/Select.vue`, never `primevue/select` or `primevue/dropdown`. It takes PrimeVue Select's props (optionLabel/optionValue as field, dotted path or function, optionDisabled, option groups, filter with filterFields, showClear, loading, size, fluid, invalid, appendTo, virtualScrollerOptions.itemSize, pt), its slots (value, option, optiongroup, header, footer, empty, emptyfilter, dropdownicon, clearicon, loadingicon) and emits the same events: change and filter as `{ originalEvent, value }`, clear sets null, show/hide. Without optionValue the model is the whole option, compared by deep equality (or dataKey).
- The open list is teleported to body with `data-overlay="list"` and `role="listbox"`, above dialogs through `zIndexAbove` in `@/Composables/overlayLayers`; code that looks for an open list uses those, never a class name.
- Style it through `pt` or scoped `:deep(.app-select | .app-select-label | .app-select-dropdown | .app-select-overlay | .app-select-option | .app-select-option-selected)`; state classes are app-select-focus, app-select-open, app-select-disabled, app-select-invalid. `.p-select*` and `--p-select-*` do nothing on it.
- To load more on scroll, pass `:pt="{ listContainer: { onScroll } }"`.
- Several choices are `@/Components/Pure/MultiSelect.vue`, never `primevue/multiselect`: the same props plus display (comma or chip), maxSelectedLabels with selectedItemsLabel (`{0}` is the count), selectionLimit and showToggleAll; the model is always an array, clear sets `[]`, and a ref exposes `show()` and `hide()` for footer buttons. Classes are `app-multiselect*`.
- Typing to search the server is `@/Components/Pure/AutoComplete.vue`, never `primevue/autocomplete`: `@complete` gets `{ originalEvent, query }` after `delay` (300 ms) once `minLength` is reached, the page fills `suggestions`; while typing the model is the typed string and after a pick the whole option, sent with `@option-select` as `{ originalEvent, value }`. forceSelection, dropdown (asks with an empty query), completeOnFocus, multiple (chips, compared by dataKey) and `pt.pcInputText` work as in PrimeVue. Classes are `app-autocomplete*`.
- An inline list to pick from (in a Popover) is `@/Components/Pure/Listbox.vue`, never `primevue/listbox`: as in PrimeVue, clicking the picked option again sends null. Its border is 1px at zero specificity, so `class="border-0"` removes it.
- A colour is `@/Components/Pure/ColorPicker.vue`, never `primevue/colorpicker`: with `format="hex"` the model is hex without `#` (default `ff0000`), `inline` shows the panel in place, and the maths in `@/Composables/colorPickerValue` gives the same values as PrimeVue's.
- Free text chips are `@/Components/Pure/InputChips.vue`, never `primevue/inputchips`: Enter adds, Backspace on empty text removes the last, `allowDuplicate`, `max`, `separator` and `addOnBlur` as in PrimeVue, rules in `@/Composables/chipValues`. Pass `:pt="{ root, input }"` as an object; `input` is the chip list, as in PrimeVue.
- The floating ones place their list through `@/Composables/useFloatingList`; option logic lives in `@/Composables/selectOptions`. Tests: `node --experimental-strip-types --test tests/JavaScript/selectOptions.test.ts tests/JavaScript/selectComponent.test.ts tests/JavaScript/colorAndChipValues.test.ts`.

## File choosers are our FileUpload, never primevue/fileupload
INI-778 (30 Dec 2026): `import FileUpload from "@/Components/Pure/FileUpload.vue"`. It never uploads: the page sends the files itself. `mode="basic"` is a button with the file name beside it, where a new choice replaces the old one; without it (advanced) it is a drop area whose files add up, drawn through the slots header (`chooseCallback`, `clearCallback`, `files`), content (`files`, `removeFileCallback`) and empty. Props: accept, multiple, maxFileSize (bytes), fileLimit, disabled, auto, chooseLabel, contentClass. It emits select `{ originalEvent, files }`, remove `{ file, files }` and, with auto, uploader `{ files }`; a ref has `choose()` and `clear()`.
- It shows the errors for wrong type, too big and too many itself, under the button: do not draw them in a slot, and do not bump a `:key` on select to reset it, that throws the error away; call `clear()`.
- Rules live in `@/Composables/fileSelection`. Tests: `node --experimental-strip-types --test tests/JavaScript/fileUpload.test.ts`.

## Tabs, accordions and page numbers are our own components, never PrimeVue's
INI-778 (30 Dec 2026): `Tabs`, `TabList`, `Tab`, `TabPanels` and `TabPanel` are in `@/Components/Pure/Tabs/`, `Accordion`, `AccordionPanel`, `AccordionHeader` and `AccordionContent` in `@/Components/Pure/Accordion/`. They are used as in PrimeVue: `v-model:value`, `lazy` on Tabs, `multiple` on Accordion, slots collapseicon and expandicon. `@/Components/Navigation/Tabs.vue` is a different thing, the tabs of a page.
- Without a panel (`TabList` only) the page draws the content from its own `v-model:value`.
- Style them with scoped `:deep(.app-tab | .app-tab-active | .app-tablist-tab-list | .app-tablist-nav-button | .app-tabpanels | .app-accordionpanel | .app-accordionpanel-active | .app-accordionheader | .app-accordioncontent-content)`. The active tab is marked by its bottom border, so colour it with `border-color`.
- An `AccordionHeader` is a button: put inputs and other buttons beside it, never inside (`@/Components/CMS/Fields/TabsInput.vue`), else a space typed in the input toggles the panel.
- Page numbers are `@/Components/Table/Pagination.vue`, with `:hasData="true"` written out (a bare `hasData` reads as false). `:onClick` gets a link: read the page with `pageOfLink` from `@/Composables/pageLinks`; when the server sends only page, per page and total, build `:meta` with `pageLinksFor`.
- To reload a page with a new search or filter use `currentPageUrl()` from `@/Composables/currentPageUrl`. `route().params` also holds the query of the current address, so `page=2` and a cleared filter come back; `route().routeParams` handed straight to `route()` throws in the browser (Laravel's Ziggy, not the npm one), so spread it: `{ ...route().routeParams }`.
- Tests: `node --experimental-strip-types --test tests/JavaScript/tabsAccordionPages.test.ts`.

## Small tables built from an array are our DataTable, never primevue/datatable
INI-778 (30 Dec 2026): a list of records from the server is `@/Components/Table/Table.vue`. Only a table whose rows the page already has (in a dialog, a form, a report computed in PHP) is `@/Components/Pure/DataTable/DataTable.vue` with `Column.vue` beside it. It has the look of the main Table: do not restyle it.
- Used as in PrimeVue: `value`, `dataKey`, `loading`, `removableSort`, `sortField` and `sortOrder`, `paginator` with `rows` and `rowsPerPageOptions`, `v-model:first`, `lazy` with `totalRecords` and `@page`, `v-model:selection` with a `<Column selectionMode="multiple">`, `selectionMode="single"` with `@row-click`, `rowClass`, `scrollHeight`, slots header, footer, empty and loading; on Column `field`, `header`, `sortable`, `sortField`, `frozen`, `headerClass`, `bodyClass`, slots header, body (`{ data, index }`) and footer.
- Numbers get `align="right"` on the Column, which moves the header too. There is no `pt`, `size`, `stripedRows` or `filters`: filter the array in the page.
- To load more on scroll listen to `@scroll` on the DataTable, never search its markup by class.
- `index` is the place on screen, not in your array: once sorted they differ, so remove or change a row through `data`.
- Tests: `node --experimental-strip-types --test tests/JavaScript/dataTable.test.ts`.

## Text fields are our InputText and Textarea, never PrimeVue's
INI-773 (30 Dec 2026): text fields are `@/Components/Pure/InputText.vue` and `@/Components/Pure/Textarea.vue`, never `primevue/inputtext` or `primevue/textarea`. The root is the native element, so attributes, listeners and `ref.value.$el.focus()` reach it directly. Props: modelValue, defaultValue, size (small, large), fluid, invalid, unstyled, and autoResize on Textarea; there is no `pt`, use `class`. A cleared field gives `""`, never null.
- The look is in `resources/css/text-field.css`, whose rules win over plain utilities as PrimeVue's did: write `!text-sm` or `!py-1` to change font, padding, border, radius, background or shadow. Scoped CSS targets `.app-input-text` and `.app-textarea` (both carry `.app-text-field`).
- An icon inside a field is `IconField` around `InputIcon` and the InputText; a fixed text or button joined to it is `InputGroup` with `InputGroupAddon`. All four are in `@/Components/Pure/`, never PrimeVue's; their CSS is `resources/css/field-group.css` (`.app-icon-field`, `.app-input-icon`, `.app-input-group`, `.app-input-group-addon`).
- Tests: `node --test tests/JavaScript/textField.test.ts`.

## Small display components are our own in Components/Pure, never PrimeVue's
INI-773 (31 Dec 2026): `Skeleton`, `Fieldset`, `Breadcrumb`, `Tag`, `Badge`, `Rating`, `ProgressBar`, `Slider`, `Card`, `Panel` and `Password` come from `@/Components/Pure/`, never from `primevue`. They take the PrimeVue props we used (Tag and Badge `severity`, ProgressBar `mode="indeterminate"`, Slider `range` and `@slideend`, Panel `collapsed`), not `pt`: put classes on the component itself.
- PrimeVue's Button is `@/Components/Elements/Buttons/Button.vue` (see "Buttons have an icon"), ProgressSpinner is `LoadingIcon`, and Divider, Chip and Avatar are a line of markup.
- Rating stars are amber; `readonly` and `disabled` draw a picture without radio buttons. Resize the stars with scoped CSS on `.app-rating-icon`. Pressing the chosen star clears it to null.
- Skeleton, Fieldset and Tag win over plain utilities as PrimeVue's did: write `!text-xs` or `!w-20` to change them. ProgressBar takes the colour of its fill through `valueClass`.
- Panel is a native `<details>`; `compact` is the small one. Attributes and classes on Password go to the input.
- Tests: `node --test tests/JavaScript/displayComponents.test.ts`.
