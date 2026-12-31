---
paths:
  - 'app/Actions/Dispatching/PrintStation/**'
  - 'app/Actions/Dispatching/Printer/**'
  - 'app/Actions/Traits/WithPrintNode.php'
  - 'app/Models/Dispatching/PrintStation*.php'
  - 'resources/js/Components/PrintStations/**'
  - 'apps/print-station/**'
---

# Print stations and Tinta

## WORK IN PROGRESS: only on a local aiku, never on staging or production
INI-806, Louis, 31 Dec 2026. Print stations are our own replacement for PrintNode, taken over slowly, one printer at a time. Tinta (`apps/print-station`, Tauri) is the app on the computer with the printer. None of it is finished, so it must not be usable on production or staging.

- The guard is `PrintStation::areAvailable()`: true only when APP_ENV is `local` or `testing`. Everything asks it: the `EnsurePrintStationsAreAvailable` middleware (404) on every print station page, web call and API call of Tinta, the Print stations menu entry, My computers and the Tinta download in Personal settings > Printers, the Document printer field, the printers of a packing bench, where a print goes, and the `print-station:code` and `print-station:link` commands.
- With the guard on, staging and production print through PrintNode exactly as before. `FallBackPrintStationJob` is left out on purpose: a print already waiting for a station must still reach PrintNode.
- A new route, page, field or command for print stations or Tinta gets the same guard in the same change.
- When the guard is lifted or loosened, update this note in the same change: what is now live, where, and since when.

## What works and what does not (31 Dec 2026)
- Done: aiku's pages, the pairing code, the API of the station (pair, printers, claim, result), the fall back to PrintNode, printers per bench and per person.
- Not done: Tinta runs on sample data and does not talk to aiku yet; nothing has been printed on a real printer; a computer cannot be removed; Tinta is in English only.

## Where the Tinta download comes from
`npm run installer` in `apps/print-station` builds the installer of the system it runs on and copies it to `storage/app/tinta` (another checkout: set `AIKU_DIR`). `TintaInstallers` offers the newest file per system. Installers are never committed. Before Tinta goes to staff it needs a signed build and a release workflow, as Verba Desktop has.
