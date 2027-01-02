---
paths:
  - 'app/Actions/Chat/Staff/Notes/**'
  - 'resources/js/VerbaNotes/**'
  - 'apps/verba-desktop/**'
  - 'apps/aiku_droid/**'
  - 'apps/staff-ios/Verba/**'
---

# Verba: My notes

Raul, 24 Dec 2026 (INI-788). Private notes and checklists to oneself, on the web, Verba Desktop, Android and iPhone, in two places, like the Hidden album of iPhone Photos:

- **Normal notes** open straight away, without a passphrase. aiku encrypts them at rest with its own key (`staff_plain_notes`), so aiku can read them: only the author is ever shown them, and never a log, an error report, an audit, a search index or an analytics event.
- **The Hidden folder** is one locked row at the bottom of the list, good enough to keep passwords in. Its notes are encrypted on the device. aiku never receives the passphrase, the recovery key, the data key or a readable hidden note, also not in a log, an error report, a performance trace or an analytics event (`SentryScrubber` takes the request out of both what Sentry calls events and transactions).

The folder replaced the "Secret" switch and the passphrase for the whole of My notes. From here on, key, passphrase, locking, reset and start over are about the Hidden folder only.

**Nobody can recover them.** Whoever loses both the passphrase and the recovery key loses the hidden notes, never the normal ones. Never add a company recovery key, a server-side unlock or a "forgot passphrase" that keeps the notes. On a phone that is the only place with the key, losing that phone loses them too: the note under the list says so.

**Not a chat.** Own tables (`staff_notes`, `staff_note_keys`, `staff_plain_notes`, `staff_note_categories`), never a StaffConversation: chats are read by search, push, access reviews, leaver archiving, translation and the assistant. No MCP tool reads or changes notes; all four are in `never` and `unrestricted_hidden_tables` of `mcp_sql_tiers.php`.

## Format 1
`resources/js/VerbaNotes/noteCrypto.ts` is the reference. Every app has a test that opens `tests/fixtures/verba-notes-format-1.json` with the passphrase and with the recovery key and gets `note` back, and refuses it with another version, note id, key id or user id.

- Data key: 32 random bytes, made on the device. All base64 is standard with padding. All sealing is AES-256-GCM, 12 random bytes of nonce every time, the 16-byte tag at the end of the ciphertext.
- Passphrase lock: PBKDF2-HMAC-SHA256, 16 random bytes of salt, 600,000 iterations, 32 bytes. An app refuses fewer than 600,000 or more than 10,000,000 whatever the server says. The passphrase is cleaned first, exactly so: NFKC; every run of these characters becomes one space: U+0009 to U+000D, U+0020, U+0085, U+00A0, U+1680, U+2000 to U+200A, U+2028, U+2029, U+202F, U+205F, U+3000; one space at the start and at the end is removed; then UTF-8. Case is kept. Do not use the language's own trim or white space class. Every `passphrase_as_typed` in the fixture opens the same key.
- Recovery key: 32 random bytes used directly as an AES key. Shown as those 32 bytes plus the first byte of their SHA-256, bits padded with zeros to a multiple of 5, in Crockford letters (`0123456789ABCDEFGHJKMNPQRSTVWXYZ`): 53 characters in groups of 4 with dashes. Reading ignores case, dashes and spaces, O is 0, I and L are 1, and the check byte must match.
- Additional data, UTF-8, ids in lower case: `verba-notes|1|key|passphrase|{key_id}|{user_id}`, `verba-notes|1|key|recovery|{key_id}|{user_id}`, `verba-notes|1|note|{key_id}|{note_id}|{user_id}|{version}`. `version` is the one the note will have after the save (`base_version` + 1).
- Write proof: HMAC-SHA256 with the data key as key over `verba-notes|1|write|{key_id}|{user_id}`, base64. It is the only thing made from the data key that aiku sees, and aiku keeps only its SHA-256. Computed once at unlock and dropped with the key, except beside a sealed save still waiting to be sent. Telemetry must never keep the header (`redact_headers` in `config/nightwatch.php`). `write_proof` in the fixture is the right one for its key.
- Plain note: JSON `{"title": string, "text": string, "secret": boolean}`. **Keep every field you do not know** when saving again: a newer app may have added it. A checklist line in `text` starts with `- [ ] ` or `- [x] `.
- Ids are always lower case, also in the requests: iPhone's `uuidString` is upper case, aiku refuses it.
- iPhone's `Endpoint.jsonBody` turns struct fields into snake case, never the keys of a dictionary: write those as aiku expects them (`base_version`). Deleting a note failed on this.
- Note ids are lower case ULIDs made on the device. Another `format` than 1: say "Update this app to open your notes.", never guess.

## Endpoints
Under `/vx/notes` (web, `grp.chat.staff.notes.*`) and `mobile/verba/notes` (apps), one action for all.

| Call | Body | Answer |
| --- | --- | --- |
| `GET /key` | | `user_id`, `exists`, `key_id`, `is_open` (the password was confirmed), `key` (null until open, unless the write proof is sent) |
| `POST /key/open` | `password` (aiku password) | as above; 422 `password` when wrong, 5 tries per 15 minutes; open for 12 hours for this sign-in only |
| `POST /key` | `key_id`, `format`, `iterations`, `salt`, `passphrase_nonce`, `passphrase_wrapped_key`, `recovery_nonce`, `recovery_wrapped_key`, `write_proof` | as `GET /key`; 409 when a key exists |
| `PATCH /key/passphrase` | `key_id`, `revision`, `iterations`, `salt`, `passphrase_nonce`, `passphrase_wrapped_key` | as `GET /key`; 409 when changed |
| `POST /key/reset` | a new key as in `POST /key`, `old_key_id`, `old_revision`, `notes` (every note: `id`, `version` = old + 1, `nonce`, `ciphertext`), `sign_out_devices` | as `GET /key`; 409 when any note changed |
| `DELETE /key` | `key_id`, `delete_all_notes: true` | deletes every note and the key |
| `GET /` | | `data`: `id`, `key_id`, `version`, `nonce`, `ciphertext`, `updated_at` |
| `GET /{id}` | | `data` as above; 404 when deleted |
| `PUT /{id}` | `key_id`, `base_version` (0 for a new note), `nonce`, `ciphertext` | `data`; 409 with the current `data` and `key_id` |
| `DELETE /{id}` | `base_version` | `ok`; 409 with the current `data` |

| `GET /plain`, `GET /plain/{id}` | | `data`: `id`, `version`, `content`, `updated_at` |
| `PUT /plain/{id}` | `base_version`, `content` | `data`; 409 with the current `data` |
| `DELETE /plain/{id}` | `base_version` | `ok`; 409 with the current `data` |
| `GET /categories` | | `data`: `id`, `name`, `items` (note ids), in the person's order |
| `PUT /categories` | `categories`: the whole list, as above | `data` as aiku kept it; the last save wins |

`content` is the plain note of format 1 as one JSON **string**, never separate fields: aiku trims fields, and a checklist line would lose its space. No proof and no key are needed. A 409 whose `content` is what was just sent is our own save.

**Hide** is `PUT /{id}` with `base_version` 0 and `plain_base_version`; **unhide** is `PUT /plain/{id}` with `base_version` 0, `hidden_base_version` and the write proof. aiku moves the note in one transaction or not at all: never save in one place and delete in the other with two calls. A first save (`base_version` 0) of an id that is in the other place gets 409, so a late retry never makes a readable copy of a hidden note. The id stays, and the version is the old one + 1, also in the additional data of the sealed note.

423 on a key change means "Confirm your password first". The first `POST /key` does not need it: with no key there are no hidden notes to protect. `PATCH /key/passphrase` takes the write proof instead of the password (Raul, 25 Dec 2026: the phone was just opened with a face, a password on top is too much): only a device that already opened the folder has it, and the words open nothing on another device without the aiku password there. A reset and starting over always need the password. `PUT /{id}` and `DELETE /{id}` need the header `X-Notes-Proof` with the write proof, so a stolen sign-in without the key cannot plant, overwrite or delete a single note (for twelve hours after the password was confirmed it can still start over, reset the key or change the passphrase lock; the owner then sees that the key changed or that the passphrase no longer opens it); 403 means the proof is wrong: `GET /key` again, and with the same key id say it could not be saved, never drop the text. A note holds 64 KB encrypted, a person 1,000 notes and 4.5 MB together (a reset sends them all in one request). `staff-notes-changed` on `grp.personal.{user}` carries `note_id`, `version`, `key_changed` and `plain` (a normal note, else a hidden one), never content. An app that already holds that version does nothing, otherwise it fetches that one note; no version means it was deleted; `key_changed` means `GET /key` again; `categories: true` (sent only then, with no `note_id`, so an older app ignores it) means `GET /categories` again. After a lost connection, or coming back to the front, fetch the list.

## Categories
Louis, 29 Dec 2026: the same as the categories of Verbs, V·Desks and V·Ops, for the notes.

- **Only the normal notes have them.** aiku can read a category's name, so the Hidden folder stays one flat list and never shows a category.
- **In the list:** the categories first, in the person's order, then "Other notes" with the rest; newest first inside each. Without a category the list looks as it always did. An empty category stays and says how to fill it; a search shows only categories with a match, opened. Folding is ignored while no category is shown, or the Hidden folder and a list without categories would look empty. Which ones are folded is kept on the device until sign-out, in all four apps; "Other notes" folds too and stays in the list when it is empty (29 Dec 2026). The list of notes never waits for the categories.
- **Actions:** new, rename, move up, move down, delete, and move a note into or out of one. Web and Desktop: the folder button beside the title, right-click or drag a note, the three dots on a category. Phones: touch and hold a note, or "Move to category" in the note; the three dots on a category. Deleting a category asks first, in every app, and never deletes a note.
- **Limits:** 30 categories, 40 characters a name (aiku counts code points, so an app cuts between code points: never inside an emoji, and never by what is seen as one letter), a note in one category at most. A note aiku does not have yet cannot be moved: aiku drops ids it does not know.
- **A note that is hidden keeps its place**, so it is back in its category when it is unhidden.
- **Never save a list that was not loaded first**, or it wipes the person's categories. A failed `GET /categories` leaves the notes working without categories.
- **While a save is on its way** a change from another device waits, then `GET /categories` runs again. A refused save puts back the last list aiku confirmed and says so. A save still waiting when the person signs out is dropped, never sent with the next person's sign-in.
- The names are encrypted at rest, and never go in a log, an error report or an audit. Not in `settings.chat_categories`: that goes to every chat screen, and older apps rewrite it whole.

## What every app does
- **Opening My notes** shows the normal notes at once. The Hidden row shows no count and no titles, and search in one place never finds a note of the other.
- **Hide** warns that aiku could read the note until now, so a password in it should be changed; backups keep the readable copy until they expire. With the folder locked or not set up, it is opened first and the note then moves by itself. **Unhide** warns that aiku will be able to read it.
- **Setting up on a phone** (Raul, 25 Dec 2026: it has to be easy or nobody uses it): one tap and Face ID, fingerprint or the phone's code. No aiku password, no words, no recovery key. The app still makes a passphrase lock and a recovery lock, from random secrets it throws away, so the format and the routes stay the same. The key is kept on the phone BEFORE `POST /key` together with the mark that only this phone has it (iPhone also reads the key back and compares), or a crash in between leaves notes nobody can open.
- **Only this phone has the key:** until the person saves words, a small note under the hidden list says that losing, erasing or resetting the phone, removing its screen lock or deleting Verba loses the hidden notes, with **Save my 7 words**. That asks for the device unlock only, never the aiku password, then shows seven words with Copy and "I have saved them" (`PATCH /key/passphrase`), and the note goes. The words come from the notes key and its revision (HMAC-SHA256 with the data key over `verba-notes|1|words|{key_id}|{user_id}|{revision}`, seven big-endian 32-bit numbers, each modulo the length of the word list), never from chance: people leave the app to paste them into a password manager, the folder locks, and other words on the way back would leave them with words that open nothing. While it shows, the locked screen offers neither the passphrase nor "I lost both": there is nothing to type.
- **Setting up on the web, on Desktop, and on a phone without a screen lock or older than Android 11:** a passphrase: always seven random words from the app's own copy of `resources/js/VerbaNotes/words.json`, chosen with the system's secure random, with a button for other words. The person writes them down and types them once to go on. Nobody picks their own: whoever has a copy of the database can guess without limit, and no rule tells a weak one for sure. Then the recovery key, once, with copy; going on needs a tick that it was saved.
- **Locking:** after 5 minutes without use, when the app goes to the background (phones), and on sign-out. Locking drops the data key and every readable hidden note from memory; normal notes stay on screen. What was typed is sealed first, also at the 5 minute limit and after the computer slept: on Desktop Rust asks the page to lock (`notes:lock`) and drops the key itself only when the page did not answer within 4 seconds. Typing that could not be sealed because the key was already gone stays in that note's saver, is sealed at the next unlock, and makes Quit ask (29 Dec 2026). Signing out never deletes the key a phone keeps: it can be the only one. It is kept per person and per key id, so a shared phone never offers one person the key of another. It goes only when the same person resets or starts over on that phone and aiku confirmed it, or when the system itself made it useless.
- **The recovery key step is not locked by going to the background**, only after 5 minutes: the person has to reach a password manager to save it. Nothing readable and no key aiku knows is held then. The recovery key is shown again unchanged, never made anew behind their back. A reset needs the old key to go on, and that one is gone: a phone that keeps it asks for the device unlock again, any other for the passphrase or the recovery key (29 Dec 2026: on Android "Continue" could only fail).
- **Changing the passphrase** always asks again first, also when unlocked: the device unlock on a phone that keeps the key, otherwise the present passphrase or the recovery key and the aiku password. A phone that keeps the key is not asked for the password.
- **Typing that aiku has not accepted** is lost when the key was reset on another device, when the sign-in ended before it was saved, or at sign-out without a connection. Say so on the note when it can still be seen.
- **Unlocking:** a phone that keeps the key asks for the device unlock as soon as Hidden is opened, with an Unlock button for another try. A phone without the key takes the passphrase once and then keeps the key. Desktop and web take the passphrase every time, and say that someone who set Hidden up on a phone finds the words there. On the web nothing is ever stored.
- **Another key than before:** a device that knew a key id and now sees another one says "Your notes key changed. If you did not do this, tell the engineers." It never opens the first-time setup by itself when it knew a key. With another key it shows the normal unlock under the warning; with no key at all it shows the button "I did this myself", which forgets the old key id and opens the setup, or Start over on another device would leave this one stuck.
- **Saving:** by itself, one second after the last change, encrypted, never through the drafts or the message cache. One save per note at a time: the next one waits for the answer and builds on its version. A 409 whose `data` has the nonce just sent is our own save whose answer got lost: that is a success. On any other 409 what was typed stays, with "This note changed on another device." and the choice to copy it and load the newer one. A failed save says so and keeps the text.
- **A note that cannot be opened** still has a row, saying so, with Delete. Otherwise one damaged note blocks Reset for ever.
- **A reset or new passphrase whose answer got lost** did happen: look at `GET /key` before saying it failed, or the person throws away the only words that work.
- **A list asked for before a save, delete or move** never replaces what is on screen: ask again.
- **Deleting a new note whose first save is still being retried** is refused until aiku answered, or it comes back.
- **Reset with typing aiku has not accepted** is refused until it is saved: a reset never drops text.
- **Hidden notes:** only the title in the list, never a line of the text, with Copy in the note. The old `secret` field is ignored and kept. Copying clears the clipboard after 30 seconds if it still holds that text, and marks it sensitive where the system can.
- **Reset my notes key** (lost device or leaked passphrase): needs the passphrase or the recovery key, always asks for a new passphrase, gives a new recovery key, can sign out the other apps (their sign-ins only, never a browser: say so), and says to change any passwords kept in the notes, because a thief may have read them.
- **Start over:** only when both secrets are lost. Says every hidden note is deleted for good and asks to type DELETE.
- **Search** runs on the device, in the place that is open.

## Where the key may be
- **Web:** `/vx/notes/open` is its own document with a strict CSP and no third-party script, opened with a full page load. The key is a non-extractable CryptoKey in memory. A CSP belongs to the document, so never turn it into an Inertia page.
- **Desktop:** only in Rust. The web view asks Rust to unlock, seal and open; it never gets the data key. My notes shows inside the main window, but as its own child web view laid over the page: it never shows a chat message and loads no remote script, and the Rust commands refuse every other web view, the main one included. They check the name, the page and that the view sits in the main window: the main page may open windows with any name, so the name alone proves nothing. Hiding the window locks the folder, however it is hidden, and Quit saves first and asks when something is not saved. A script in a chat message must not reach them, so never draw My notes as a page of the main web view.
- **Android:** wrapped by its own Keystore key that needs biometrics or the device PIN. The screen has FLAG_SECURE.
- **iPhone:** its own Keychain item, this device only, that needs Face ID, Touch ID or the device code.

## Where My notes is released (2 Jan 2027, INI-788)
Verba Desktop has My notes since version 0.2.43 (25 Dec 2026), and the easy phone setup's part since 0.2.44 (28 Dec 2026). Android and iPhone follow this file in the code; no released version of them has My notes yet. Face ID on a real iPhone was checked on 25 Dec 2026. Still to check: My notes inside the main window on Windows.

## Known limits (24 Dec 2026, INI-788)
- **Web:** the CSP covers only the notes page. A bad script on another aiku page in the same browser could open notes there; only a separate address for notes would stop that. A hacked aiku server could change the page itself. The phone and Desktop apps are the safer place for passwords.
- **A hacked server** can delete notes or bring back an old version, but not read them.
- **Desktop:** a bad script on Verba's main page could cover My notes with a copy of the unlock form and so catch the passphrase. Rust cannot see that; only asking for the passphrase in a window of its own would make it harder.
- **Desktop:** on Linux the clipboard cannot be marked as sensitive, and clearing it is not certain.
- **Android 8 and 8.1** ask for the passphrase every time; Android 9 and 10 unlock with biometrics only, not with the PIN. On Android 11 and later a newly added fingerprint also opens the notes.
- **Android keyboards** are asked not to learn from any note, and not to suggest in secret ones. A keyboard may ignore that.
- **iPhone:** typing still being sent when the person leaves the app is kept in memory while iOS pauses the app, and sent when they come back. It is lost only if iOS closes the paused app first.
- **iPhone** does not say on the note itself that typing was lost when the key was reset on another device.
- **Only one phone has the key:** hidden notes do not move to a new phone unless the seven words were saved; the note under the list says so.
- **A stolen aiku sign-in** can set up Hidden first for somebody who never did. It can read nothing; the owner sees a locked folder they never made and starts over.
