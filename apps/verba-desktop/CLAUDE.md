# Verba Desktop

Tauri 2 app with its own Vue 3 UI. It talks to aiku only through the mobile API (`/app/api/mobile/verba/...`), like aiku_droid.

## Running it locally

Verba Desktop talks to an aiku you run yourself. `npm run local` starts it as **Verba Local** (`src-tauri/tauri.local.conf.json`, identifier `io.aiku.verba-local`, its icon in inverted colours from `src-tauri/icons-local/`), so it runs beside an installed Verba and is easy to tell apart: its own single instance, keychain entry, data folder, SQLite store and log. Never run plain `npx tauri dev` while the installed Verba is open: it shares the installed app's identity, exits at once because Verba is already running, and its sign-in would replace the installed one's.

### What you need

| | Windows | macOS | Linux (Debian/Ubuntu) |
| --- | --- | --- | --- |
| Node | 22 (`nvm install 22`) | 22 | 22 |
| Rust | stable via `rustup`, MSVC toolchain | stable via `rustup` | stable via `rustup` |
| Build tools | Visual Studio Build Tools 2022, "Desktop development with C++" | Xcode Command Line Tools (`xcode-select --install`) | `build-essential` |
| Web engine | Microsoft Edge WebView2 Runtime, kept up to date (calls need a recent one) | built in | `libwebkit2gtk-4.1-dev` |
| Other system packages | none | none | `libayatana-appindicator3-dev librsvg2-dev libxdo-dev libssl-dev libdbus-1-dev patchelf file`, and for calls `gstreamer1.0-plugins-base gstreamer1.0-plugins-good gstreamer1.0-plugins-bad gstreamer1.0-libav gstreamer1.0-nice` (the same list as `.github/workflows/verba-desktop.yml`) |

Everything else comes from the lock files: `npm install` (Vue 3, Vite 6, the Tauri 2 CLI and plugins, LiveKit) and Cargo on the first build (Tauri 2, rusqlite, keyring and the rest of `src-tauri/Cargo.toml`). Nothing is installed globally.

### Quick install

1. Install the tools in the table above for your system.
2. Have a local aiku running (below), then from `apps/verba-desktop`:
   ```
   npm install
   cp .env.example .env.local
   ```
3. In `.env.local` set `VITE_AIKU_API_BASE_URL` to your aiku (`https://app.aiku.test`) and `VITE_AIKU_APP_KEY` to your local app key (below).
4. `npm run local`. The first Rust build takes several minutes; later starts take seconds. Sign in with a local aiku username and password.

### The aiku side

1. **aiku:** a local aiku answering at `https://app.aiku.test` (Valet), signed-in users with a password, and its database and Redis reachable. Run its migrations: Verba needs the newest ones (message edits, staff app devices).
2. **App key:** aiku only answers apps whose `X-Aiku-App-Key` is listed in `MOBILE_APP_KEYS` (comma-separated) in aiku's `.env`. Make up a long random key, add it there, and use the same key in `.env.local`. Never commit a key: this repository is public.
3. **Calls (optional):** they need a LiveKit server. Set aiku's `LIVEKIT_URL`, `LIVEKIT_API_KEY` and `LIVEKIT_API_SECRET` (a secret of at least 32 characters, or calls stay off), and restart Verba Local, which reads `calls_enabled` at sign-in.
4. **Live updates (optional):** aiku sends them through Pusher/Soketi with a 1 second connect timeout. If that host is slow from your network, every action that sends one answers 500; set `BROADCAST_DRIVER=log` in aiku's `.env` to work without live updates.

### Checks before a commit

`npm run typecheck`, `npm run i18n:extract` then `npm run i18n:check` (no problems), and for a store change `cargo test --lib store::tests` in `src-tauri`. `npm run build` also checks What's new.

Problems show in the terminal and in `verba.log` in Verba Local's log folder; aiku's own errors are in its `storage/logs/laravel.log`.

## Every release ships a What's new

- `whats-new.json` holds the release notes, newest first. Every version bump in `src-tauri/tauri.conf.json` gets a new entry at the top, written in the same change.
- `npm run build` runs `scripts/check-whats-new.mjs` first, so a build fails without an entry for the current version. The release workflow checks again and uploads the file next to `latest.json`, where Devops > Apps reads it.
- The app bundles the file and opens it once after each update, like a release-notes window: a title, sections with a heading and a `tone` (accent, green, amber, sky, pink, red), and items with a short bold `lead` and a `text`.
- Never use emoji anywhere in What's new. The check rejects them.
- Describe what people can now do, in plain words. Never name other chat products or services.

## Updates install by themselves when nobody is there

Raul, 29 Dec 2026: people ignored the update card for days, so a waiting update no longer needs a click.

- `src/desktop/automaticUpdate.ts` looks every minute and installs only when nobody touched the computer, in any app, for 15 minutes (`computer_unused_ms`), and asks again after the download. The whole computer counts, not only Verba: a restarting Verba takes the keyboard from the app someone types in, and the Windows installer shows a window.
- Never during a call or while one rings, with unsent text, files, voice notes or replies, a message still sending or failed, an open dialog, text in any field, a recording, a running download, a floating video, or My notes opened since Verba started. Anything new that a restart would lose must be added to `mayRestart`. In those cases the card waits for a click, as before.
- One automatic try per version a day, so a failing installer cannot restart Verba over and over.
- Verba comes back shown or hidden as it was. Linux does not say when the computer is unused, so it keeps the card only.

## Every visible text is translated

- Verba Desktop speaks the 37 languages of aiku's `lang/` folder that are written left to right (not Arabic, Hebrew or Urdu: it has no mirrored layout). Text people read goes through `t("English text", { placeholder })` or `tp("1 thing", ":count things", count)` from `src/i18n`; constants defined once at module level hold `phrase("…")` and are shown with `t(label)`, so the language can change without a restart.
- Whole sentences with `:placeholders`, never sentences glued from translated pieces. Dates and numbers use `Intl` with `localeTag()`.
- After adding or changing text: `npm run i18n:extract` (rewrites `src/i18n/locales/en.json`), add the new keys to every other locale file, then `npm run i18n:check` must report no problems.
- The chosen language is kept on the device (no flash of English at start) and saved to the aiku account; a change made elsewhere is followed after sign-in.

## The local SQLite store never breaks

`src-tauri/src/store.rs` keeps one SQLite file per user on the device (`verba-store-<user>.sqlite`). People update, roll back, and run older and newer builds against the same file, so every build must open every file any other build wrote, without losing data or failing. No exceptions.

- Changes are additive only. Add a step to the end of `SCHEMA_STEPS`: `CREATE TABLE IF NOT EXISTS`, or a new column added only when `pragma table_info` shows it missing, with a default or allowing NULL. Never drop, rename or retype a table or column, never reorder or edit an existing step, never `DROP` anything.
- Every step must be safe to run again on every open; all of them run each time, in one transaction.
- `user_version` only goes up. A file with a higher version than this build knows was written by a newer build: use it as it is, never lower the version, never touch what this build does not know.
- Queries name their columns (no `SELECT *`, no `INSERT` without a column list), so extra columns from newer builds are ignored, and rows written by older builds read fine.
- The file is only deleted when SQLite reports it corrupt or not a database (`is_unreadable`). Any other error leaves it alone; Verba runs without saved chats for that session.
- Stored values are read defensively: sealed rows that cannot be opened are forgotten for that chat, preference values are checked and fall back to defaults. A changed value format gets a new key; old keys are never reused for another meaning.
- What is kept is L23 in `../../.ai/rules/verba-platforms.md`. A Verba chat's key is its ULID with the message id; a Slack channel's is `slack:<channel id>` with the Slack `ts` in microseconds (`slackOrderOf`). Only `src/state/localStore.ts` talks to the store, and its reads and writes run one after another, so a deletion never overtakes a write.
- What is stored must reach from the newest message back without a hole: a newest page that does not join the stored rows replaces them (`storeNewestMessages`, `storeNewestDeskMessages`). `slackCursor` `"saved"` marks a V·Desk that still shows only its stored copy. `savedCopyIds` does the same for a Verba chat. Until it has caught up, `storeChatSoon` writes nothing, and whether a page joins is decided by what was there before it was asked for, never by a message that arrived meanwhile.
- `fetchRecentChats` writes to the store only. Never call `loadDesk`, `openConversation` or `loadFirstPage` there: they mark chats read.
- Signing out stops Verba and closes the store before the vault is emptied (`whenClearingSession`). Anything that writes to the vault or the store must stop there, or it creates a new key after sign-out.
- A store failure never stops the app: every call is caught on both sides, and `localStorage` `verba.store.off = "1"` switches the store off.
- `store::tests` proves this (new file, first schema, a newer build's file, opening again, damaged file). A schema change adds a test for its step and must pass `cargo test --lib store::tests`.

## People never see error details

No server, database, system or library error text ever reaches the screen: not SQL, hosts, paths, class names, stack traces, exception text or LiveKit/device error codes.

- Show errors through `firstProblemOf` (`src/api/verba.ts`). It shows aiku's message only for 4xx answers that read as plain sentences (`isPlainForPeople`), a fixed sentence for 5xx and everything else, and logs the hidden detail to `verba.log`.
- A sentence the app writes for people is thrown as `UserFacingError` (`src/api/http.ts`); a plain `Error`'s message is never shown.
- Device and call failures map the error name to a fixed sentence (`deviceProblemOf` in `src/state/calls.ts`); the raw text goes to the log.
- Never interpolate `error.message`, `String(error)` or a server field into visible text without these checks.

## Crash reports go to Sentry without anything people wrote

- Uncaught window errors (`src/desktop/crashReporting.ts`) and Rust panics (`src-tauri/src/crash_reporting.rs`) go to the `verba-desktop` Sentry project. `VITE_SENTRY_DSN` is read when the app is built; when it is empty, nothing is sent.
- A report carries the version, the system, the window and the numeric user id. Never message text, names, file names, the computer's name, the person's town (the empty `geo` stops Sentry from working it out), breadcrumbs, screenshots or replay: windows carry names in their address, and error texts quote what was being read, so everything after `?` in an address and after the first quote in a text is cut, and a link keeps only its host. Keep the two cleaners the same, and never put a name, a file name or message text in an `Error` or a panic without quotes: the cleaners cannot recognise it.
- Errors aiku answers with (`ApiError`, `UserFacingError`, `AikuUnreachable`) are not crashes and are not sent. One window sends at most 20 reports an hour, the Rust side 10 each time Verba runs.
- Crash reporting never stops Verba: a wrong key or a failed start only switches it off, and quitting never waits for Sentry. A Rust crash says where it happened in the `panicked_at` tag.
- Trouble that does not crash goes through `reportTrouble` (`src/desktop/troubleReports.ts`): a request with no answer, aiku out of reach, the live connection down for 2 minutes while the computer is awake. Each kind is sent once an hour and at most 5 kinds an hour. Nothing is reported for 2 minutes after the computer wakes (`hasJustWoken` in `src/desktop/computerSleep.ts`). Only Rust (`src-tauri/src/computer_sleep.rs`) knows whether it slept: a late timer in a window can also mean the system froze the window, and then aiku may well have answered, so a timeout that fires more than 5 seconds late is not reported either. A computer with no internet cannot report. Addresses go through `routeOf`, which keeps only known words: ids and meeting codes never leave.
- Sentry's `rustls` and `ureq` features bring in `aws-lc-rs`, which needs extra build tools on Windows. Keep `reqwest` with `rustls-no-provider` and `ring`.
- The release workflow uploads the source maps with `SENTRY_AUTH_TOKEN`; they never ship in the app.

## People are named one way, everywhere

Wherever a person is shown (a message author, a mention, a list, a call tile, a notification, a typing line, a title or tooltip), the name is, in this order:

1. The nickname the reader set for them (`verba.settings.nicknames`).
2. Their own chat nickname.
3. Their full name.

aiku sends steps 2 and 3 as one name (`User::chatName()`, and `SlackUser::shownNames()` for Slack people, which falls back to their Slack name before the login username). The app adds step 1: show every person through `personName(userId, name)` from `src/state/verba.ts`, never a bare `.name` or `.user_name`. Code that can't import the app state (Slack text in `mrkdwn.ts`, calls in `calls.ts`) uses `namedPerson` from `mrkdwn.ts`, which the app wires to the same rule. Match search and pickers on both the nickname and the name.

## Verba is the same in every app

Before changing anything in Verba, read `../../.ai/rules/verba-platforms.md` (shared by the web, Verba Desktop, Android and iOS). The same action must have the same result in all four, and an app never does something else silently. Make a change to what Verba does in all four at once, or list it there under "Known differences" with the reason. Write every decision about Verba in `../../.ai/rules` in the same change, not only in this file.

## A message goes where aiku says, the same in every app

aiku decides whether a new message in a direct chat (or a V·Desk connected to Slack) goes to Slack or stays in Verba: `GetStaffDirectRoute`, read through `GET verba/conversations/{ulid}/slack-messages` (`sends_to`). The web, aiku_droid, staff-ios and Verba Desktop follow it with the same server actions; change one and you change all four.

- `slackChannelForSending` in `src/state/verba.ts` is the only place that reads it. Text, files, voice notes, GIFs and Send later all go through it. `POST …/slack-direct` opens the Slack chat first when there is none.
- While the route is unknown, or when Slack refuses, the message stays unsent with the reason. Never send it to Verba instead.
- A reply to a Verba message stays in Verba.

## Writing a message

The decisions are M1 to M22 in `../../.ai/rules/verba-platforms.md`. Where they live here:

- Dates sent to or picked for aiku go through `src/state/localTime.ts`, which works in the account's time zone. Never use `getHours()` or a plain `new Date(input)` for Send later or reminders.
- Unsent text, files, replies and voice notes are kept per chat in `src/state/drafts.ts`. The text is also saved encrypted on the device and goes at sign-out with the rest of the vault.
- `postToSlackChannel` is the only place that writes a message to Slack, threads included. The caller gives it the message's `key` and keeps it for a retry. Messages kept in Verba and Send later send a key too (`src/state/messageKeys.ts`).
- @here and @channel count only as tokens chosen from the list (`src/state/slackMentions.ts`); `EveryoneConfirmDialog` asks before `notify_everyone` is sent.

## Lists, counts and pop-ups

The decisions are L1 to L23 in `../../.ai/rules/verba-platforms.md`. Where they live here:

- The unread number comes from `badgeOf` (Verba chats, aiku's `badge_count`) and `badgeOfDesk` (Slack) in `src/state/verba.ts`; never add up `unread_count` for a badge.
- `sectionOfConversation` says where a chat is listed; every named chat is a V·Desk (`isNamedDesk`).
- A pop-up goes through `wantsPopup`, which asks the account's choices, Do not disturb and quiet hours in the account's time zone.
- `loadMessages` always says whether it marks the chat read (`marksRead`): only when `isReading` is true.
- `presenceClass` gives a person's dot (online, quiet).

## Calls, V·Desks and work

The decisions are C1 to C20 in `../../.ai/rules/verba-platforms.md`. Where they live here:

- `finishCall(true)` in `src/state/calls.ts` is the only place that posts `leave`, and never for a call that moved to another device (`isMoved`). A lost connection keeps the call window with Rejoin and stops pinging.
- The camera is always turned on through `startCamera` or `publishCamera`: the background (`src/state/callBackground.ts`) is on the track before anyone gets the picture, and a failure keeps the camera off. In a meeting `CameraCheck.vue` shows it to you first.
- `isRingingForMe` decides what rings; `calls.started` holds the calls others started that show as a card (`StartedCalls.vue`).
- "End meeting link" shows when `mayEndLinkOf` says the link is yours.
- `confirm_copy` is sent only after "Copy and continue" in `RecordDialog.vue`.
- The background picture and the links made here are forgotten at sign-out.

## The window on a Mac

`src-tauri/tauri.macos.conf.json` replaces the main window's settings on macOS: the Mac's own red, yellow and green buttons over Verba's title bar, no Verba logo, back, forward and history beside them. It repeats the whole window entry of `tauri.conf.json`, because Tauri replaces the list, so change both. The call window does the same in `callWindows.ts`. Everything at the top left keeps `--window-buttons-room` free (`src/desktop/platform.ts`).

- A window in full screen is never hidden or resized at once: macOS leaves a black screen. Use `leaveFullscreen()` first (`src/desktop/platform.ts`); `hide_main_window` in `lib.rs` waits until the window stops resizing.
- Cmd+W is Verba's own menu item (`build_mac_menu`): it hides the main window and makes a call small. The red button hangs up.

## Conventions

- No code comments; clear code instead.
- Icons are the app's own set in `src/icons.ts`, drawn by `Icon.vue`. Never add Font Awesome back.
- Colour that carries meaning (green done, red failed, amber waiting) keeps its colour; everything interactive uses `--desk-accent`.
