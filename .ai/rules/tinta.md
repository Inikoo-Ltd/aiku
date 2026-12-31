---
paths:
  - 'app/Actions/Dispatching/Tinta/**'
  - 'app/Actions/Dispatching/Printer/**'
  - 'app/Actions/Traits/WithPrintNode.php'
  - 'app/Models/Dispatching/Tinta*.php'
  - 'resources/js/Components/Tinta/**'
  - 'apps/tinta/**'
---

# Tinta

## WORK IN PROGRESS: only on a local aiku, never on staging or production
INI-806, Louis, 31 Dec 2026. Tinta is our own replacement for PrintNode, taken over slowly, one printer at a time: the pages in aiku, and the app (`apps/tinta`, Tauri) on the computer with the printer. None of it is finished, so it must not be usable on production or staging.

- The guard is `TintaComputer::areAvailable()`: true only when APP_ENV is `local` or `testing`. Everything asks it: the `EnsureTintaIsAvailable` middleware (404) on every Tinta page, web call and API call of Tinta, the Tinta menu entry, My computers and the Tinta download in Personal settings > Printers, the Document printer field, the printers of a packing bench, where a print goes, and the `tinta:code` and `tinta:link` commands.
- With the guard on, staging and production print through PrintNode exactly as before. `FallBackTintaJob` is left out on purpose: a print already waiting for a station must still reach PrintNode.
- A new route, page, field or command for Tinta gets the same guard in the same change.
- When the guard is lifted or loosened, update this note in the same change: what is now live, where, and since when.

## The name
All of it was called "print station" until 31 Dec 2026. Only the database keeps that name: the tables `print_stations`, `print_station_printers` and `print_station_jobs`, their columns, and their migrations, because they were already on production. The models name them: `TintaComputer`, `TintaPrinter` and `TintaJob`. Write Tinta everywhere else.

## What works and what does not (31 Dec 2026)
- Done: aiku's pages, the pairing code, the API of the station (pair, show, disconnect, printers, test label, claim, result, cancel), the fall back to PrintNode, printers per bench and per person. Tinta pairs, sends the computer's printers, takes prints every 2 seconds, prints them and reports back.
- Tried: printing on Windows to "Microsoft Print to PDF" only.
- Not done: nothing has been printed on a real printer; the macOS and Linux part (CUPS) has never run; a computer cannot be removed; Tinta is in English only and not signed.

## How Tinta works
- Everything that talks or prints is in Rust (`src-tauri/src/engine`, `src-tauri/src/printing`), so it goes on with the window closed. The window only shows the snapshot the engine sends (`src/station/aiku.ts`). Sample data (`src/station/sample.ts`) is for the browser and `VITE_SAMPLE_SCENARIO`.
- The server is fixed when Tinta is built: `VITE_AIKU_API_BASE_URL` from the environment or `.env.local`, else `https://app.aiku.test`. When the guard is lifted, change that default too.
- The token lives in the computer's own secure storage (Windows Credential Manager, macOS Keychain, Secret Service), one per server. Never log it, nor a PDF.
- "Not printed" is only reported when nothing reached the printer, because aiku then prints it through PrintNode. A failure after a page went out is reported as nothing, and aiku shows No answer. The reason is a short code (`Problem::code`), never the words of the system.
- On Windows a PDF is drawn in software (Direct3D WARP), never by the graphics card: an AMD driver crashed Tinta when Windows drew it on the card.
- PDFs stay in memory only (the latest 100, for Print again) and are gone when Tinta closes.
- `cargo test --test engine` in `src-tauri` runs the engine against a fake aiku.

## Where the Tinta download comes from
`npm run installer` in `apps/tinta` builds the installer of the system it runs on and copies it to `storage/app/tinta` (another checkout: set `AIKU_DIR`). `TintaInstallers` offers the newest file per system. Installers are never committed. Before Tinta goes to staff it needs a signed build and a release workflow, as Verba Desktop has.
