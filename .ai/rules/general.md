---
paths:
  - 'vite.*.config.mjs'
---

# General

## Judge bundle changes only by A/B builds; vendor chunks only for what the entry loads
Vite 8, Dec 2026: `codeSplitting` is `startUpChunks` (vite.app-plugins.mjs) in grp, iris, retina and pupil. Only what the entry imports statically is grouped: one chunk per npm package, one for our own code and all styles; the rest stay with the pages that use them (iris and retina also keep one chunk per package there). grp has a second entry, the Verba notes window: what both load goes into `*-shared` files, so list every entry in `entries` (main one first) and keep `app.css` the first import of `app-grp.js`, or Tailwind loads after the component styles. One chunk per whole package had put every page's date-fns locales and datatable styles into the first load. Sentry stays out of vendor chunks (it makes a circular chunk, @sentry-internal -> @sentry). Measure a bundle change only by building the same source twice into a scratch --outDir (NODE_OPTIONS=--max-old-space-size=8192, VITE_SENTRY_GRP_DSN=dummy so Sentry is included as on prod) and comparing brotli sizes, never against a stale public/grp. A dialog or picker that renders only after a click is loaded with defineAsyncComponent; check what pulls a heavy package into a page before adding code, since an unused import of a Page file once dragged the whole Customer page into Product.
