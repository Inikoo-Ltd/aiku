---
paths:
  - 'app/Actions/Chat/Staff/Notes/**'
  - 'resources/js/VerbaNotes/**'
  - 'apps/verba-desktop/**'
  - 'apps/aiku_droid/**'
  - 'apps/staff-ios/Verba/**'
---

# Verba: My notes

Raul, 24 Dec 2026 (INI-788). Private notes and checklists to oneself, on the web, Verba Desktop, Android and iPhone, good enough to keep passwords in. Encrypted on the device. aiku never receives the passphrase, the recovery key, the data key or a readable note, also not in a log, an error report or an analytics event.

**Nobody can recover them.** Whoever loses both the passphrase and the recovery key loses the notes. Never add a company recovery key, a server-side unlock or a "forgot passphrase" that keeps the notes.

**Not a chat.** Own tables (`staff_notes`, `staff_note_keys`), never a StaffConversation: chats are read by search, push, access reviews, leaver archiving, translation and the assistant. No MCP tool reads or changes notes; both tables are in `never` of `mcp_sql_tiers.php`.

## Format 1
`resources/js/VerbaNotes/noteCrypto.ts` is the reference. Every app has a test that opens `tests/fixtures/verba-notes-format-1.json` with the passphrase and with the recovery key and gets `note` back, and refuses it with another version, note id, key id or user id.

- Data key: 32 random bytes, made on the device. All base64 is standard with padding. All sealing is AES-256-GCM, 12 random bytes of nonce every time, the 16-byte tag at the end of the ciphertext.
- Passphrase lock: PBKDF2-HMAC-SHA256, 16 random bytes of salt, 600,000 iterations, 32 bytes. An app refuses fewer than 600,000 or more than 10,000,000 whatever the server says. The passphrase is cleaned first, exactly so: NFKC; every run of these characters becomes one space: U+0009 to U+000D, U+0020, U+0085, U+00A0, U+1680, U+2000 to U+200A, U+2028, U+2029, U+202F, U+205F, U+3000; one space at the start and at the end is removed; then UTF-8. Case is kept. Do not use the language's own trim or white space class. Every `passphrase_as_typed` in the fixture opens the same key.
- Recovery key: 32 random bytes used directly as an AES key. Shown as those 32 bytes plus the first byte of their SHA-256, bits padded with zeros to a multiple of 5, in Crockford letters (`0123456789ABCDEFGHJKMNPQRSTVWXYZ`): 53 characters in groups of 4 with dashes. Reading ignores case, dashes and spaces, O is 0, I and L are 1, and the check byte must match.
- Additional data, UTF-8, ids in lower case: `verba-notes|1|key|passphrase|{key_id}|{user_id}`, `verba-notes|1|key|recovery|{key_id}|{user_id}`, `verba-notes|1|note|{key_id}|{note_id}|{user_id}|{version}`. `version` is the one the note will have after the save (`base_version` + 1).
- Write proof: HMAC-SHA256 with the data key as key over `verba-notes|1|write|{key_id}|{user_id}`, base64. It is the only thing made from the data key that aiku sees, and aiku keeps only its SHA-256. Computed once at unlock and dropped with the key. `write_proof` in the fixture is the right one for its key.
- Plain note: JSON `{"title": string, "text": string, "secret": boolean}`. **Keep every field you do not know** when saving again: a newer app may have added it. A checklist line in `text` starts with `- [ ] ` or `- [x] `.
- Ids are always lower case, also in the requests: iPhone's `uuidString` is upper case, aiku refuses it.
- iPhone's `Endpoint.jsonBody` turns struct fields into snake case, never the keys of a dictionary: write those as aiku expects them (`base_version`). Deleting a note failed on this.
- Note ids are lower case ULIDs made on the device. Another `format` than 1: say "Update this app to open your notes.", never guess.

## Endpoints
Under `/vx/notes` (web, `grp.chat.staff.notes.*`) and `mobile/verba/notes` (apps), one action for all.

| Call | Body | Answer |
| --- | --- | --- |
| `GET /key` | | `user_id`, `exists`, `key_id`, `is_open`, `key` (null until open) |
| `POST /key/open` | `password` (aiku password) | as above; 422 `password` when wrong, 5 tries per 15 minutes; open for 12 hours for this sign-in only |
| `POST /key` | `key_id`, `format`, `iterations`, `salt`, `passphrase_nonce`, `passphrase_wrapped_key`, `recovery_nonce`, `recovery_wrapped_key`, `write_proof` | as `GET /key`; 409 when a key exists |
| `PATCH /key/passphrase` | `key_id`, `revision`, `iterations`, `salt`, `passphrase_nonce`, `passphrase_wrapped_key` | as `GET /key`; 409 when changed |
| `POST /key/reset` | a new key as in `POST /key`, `old_key_id`, `old_revision`, `notes` (every note: `id`, `version` = old + 1, `nonce`, `ciphertext`), `sign_out_devices` | as `GET /key`; 409 when any note changed |
| `DELETE /key` | `key_id`, `delete_all_notes: true` | deletes every note and the key |
| `GET /` | | `data`: `id`, `key_id`, `version`, `nonce`, `ciphertext`, `updated_at` |
| `GET /{id}` | | `data` as above; 404 when deleted |
| `PUT /{id}` | `key_id`, `base_version` (0 for a new note), `nonce`, `ciphertext` | `data`; 409 with the current `data` and `key_id` |
| `DELETE /{id}` | `base_version` | `ok`; 409 with the current `data` |

423 on a key change means "Confirm your password first". `PUT /{id}` and `DELETE /{id}` need the header `X-Notes-Proof` with the write proof, so a stolen sign-in without the key cannot plant, overwrite or delete a note; 403 means the proof is wrong: `GET /key` again, and with the same key id say it could not be saved, never drop the text. A note holds 64 KB encrypted, a person 1,000 notes and 4.5 MB together (a reset sends them all in one request). `staff-notes-changed` on `grp.personal.{user}` carries `note_id`, `version` and `key_changed`, never content. An app that already holds that version does nothing, otherwise it fetches that one note; no version means it was deleted; `key_changed` means `GET /key` again. After a lost connection, or coming back to the front, fetch the list.

## What every app does
- **Setting up:** aiku password, then a passphrase: always seven random words from the app's own copy of `resources/js/VerbaNotes/words.json`, chosen with the system's secure random, with a button for other words. The person writes them down and types them once to go on. Nobody picks their own: whoever has a copy of the database can guess without limit, and no rule tells a weak one for sure. Then the recovery key, once, with copy; going on needs a tick that it was saved.
- **Locking:** after 5 minutes without use, when the app goes to the background (phones), and on sign-out. Locking drops the data key and every readable note from memory.
- **The recovery key step is not locked by going to the background**, only after 5 minutes: the person has to reach a password manager to save it. Nothing readable and no key aiku knows is held then. The recovery key is shown again unchanged, never made anew behind their back.
- **Changing the passphrase** always asks for the present passphrase or the recovery key first, also when unlocked.
- **Typing that aiku has not accepted** is lost when the key was reset on another device, or at sign-out without a connection. Say so on the note when it can still be seen.
- **Unlocking:** phones with biometrics or the device PIN after the passphrase was given once on that device; Desktop and web with the passphrase every time. On the web nothing is ever stored.
- **Another key than before:** a device that knew a key id and now sees another one says "Your notes key changed. If you did not do this, tell the engineers." It never opens the first-time setup by itself when it knew a key. With another key it shows the normal unlock under the warning; with no key at all it shows the button "I did this myself", which forgets the old key id and opens the setup, or Start over on another device would leave this one stuck.
- **Saving:** by itself, one second after the last change, encrypted, never through the drafts or the message cache. One save per note at a time: the next one waits for the answer and builds on its version. A 409 whose `data` has the nonce just sent is our own save whose answer got lost: that is a success. On any other 409 what was typed stays, with "This note changed on another device." and the choice to copy it and load the newer one. A failed save says so and keeps the text.
- **A note that cannot be opened** still has a row, saying so, with Delete. Otherwise one damaged note blocks Reset for ever.
- **Reset with typing aiku has not accepted** is refused until it is saved: a reset never drops text.
- **Secret notes:** title in the list, text hidden until "Show", with Copy. Copying clears the clipboard after 30 seconds if it still holds that text, and marks it sensitive where the system can.
- **Reset my notes key** (lost device or leaked passphrase): needs the passphrase or the recovery key, always asks for a new passphrase, gives a new recovery key, can sign out the other apps (their sign-ins only, never a browser: say so), and says to change any passwords kept in the notes, because a thief may have read them.
- **Start over:** only when both secrets are lost. Says every note is deleted for good and asks to type DELETE.
- **Search** runs on the device. Texts of secret notes are searched by title only.

## Where the key may be
- **Web:** `/vx/notes/open` is its own document with a strict CSP and no third-party script, opened with a full page load. The key is a non-extractable CryptoKey in memory. A CSP belongs to the document, so never turn it into an Inertia page.
- **Desktop:** only in Rust. The web view asks Rust to unlock, seal and open; it never gets the data key. My notes is its own window that never shows a chat message and loads no remote script, and the Rust commands refuse every other window: a script in a chat message must not reach them.
- **Android:** wrapped by its own Keystore key that needs biometrics or the device PIN. The screen has FLAG_SECURE.
- **iPhone:** its own Keychain item, this device only, that needs Face ID, Touch ID or the device code.

## Known limits (24 Dec 2026, INI-788)
- **Web:** the CSP covers only the notes page. A bad script on another aiku page in the same browser could open notes there; only a separate address for notes would stop that. A hacked aiku server could change the page itself. The phone and Desktop apps are the safer place for passwords.
- **A hacked server** can delete notes or bring back an old version, but not read them.
- **Desktop:** when the computer goes to sleep the last second of typing can be lost. On Linux the clipboard cannot be marked as sensitive, and clearing it is not certain.
- **Android 8 and 8.1** ask for the passphrase every time; Android 9 and 10 unlock with biometrics only, not with the PIN. On Android 11 and later a newly added fingerprint also opens the notes.
- **Android keyboards** are asked not to learn from any note, and not to suggest in secret ones. A keyboard may ignore that.
- **iPhone** does not say on the note itself that typing was lost when the key was reset on another device.
