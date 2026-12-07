# Verba Desktop

Tauri 2 app with its own Vue 3 UI. It talks to aiku only through the mobile API (`/app/api/mobile/verba/...`), like aiku_droid.

## Every release ships a What's new

- `whats-new.json` holds the release notes, newest first. Every version bump in `src-tauri/tauri.conf.json` gets a new entry at the top, written in the same change.
- `npm run build` runs `scripts/check-whats-new.mjs` first, so a build fails without an entry for the current version. The release workflow checks again and uploads the file next to `latest.json`, where Devops > Apps reads it.
- The app bundles the file and opens it once after each update, like a release-notes window: a title, sections with a heading and a `tone` (accent, green, amber, sky, pink, red), and items with a short bold `lead` and a `text`.
- Never use emoji anywhere in What's new. The check rejects them.
- Describe what people can now do, in plain words. Never name other chat products or services.

## Every visible text is translated

- Verba Desktop speaks the 24 languages of aiku's `lang/` folder. Text people read goes through `t("English text", { placeholder })` or `tp("1 thing", ":count things", count)` from `src/i18n`; constants defined once at module level hold `phrase("…")` and are shown with `t(label)`, so the language can change without a restart.
- Whole sentences with `:placeholders`, never sentences glued from translated pieces. Dates and numbers use `Intl` with `localeTag()`.
- After adding or changing text: `npm run i18n:extract` (rewrites `src/i18n/locales/en.json`), add the new keys to every other locale file, then `npm run i18n:check` must report no problems.
- The chosen language is kept on the device (no flash of English at start) and saved to the aiku account; a change made elsewhere is followed after sign-in.

## Conventions

- No code comments; clear code instead.
- Icons are the app's own set in `src/icons.ts`, drawn by `Icon.vue`. Never add Font Awesome back.
- Colour that carries meaning (green done, red failed, amber waiting) keeps its colour; everything interactive uses `--desk-accent`.
