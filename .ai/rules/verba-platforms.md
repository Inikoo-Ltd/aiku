---
paths:
  - 'app/Actions/Chat/Staff/**'
  - 'app/Http/Resources/Chat/**'
  - 'app/Mcp/Tools/Verba*'
  - 'routes/grp/web/verba*.php'
  - 'resources/js/Components/Messaging/**'
  - 'resources/js/Composables/useDirectSlackMessages.ts'
  - 'apps/verba-desktop/**'
  - 'apps/aiku_droid/**'
  - 'apps/staff-ios/**'
---

# Verba on every platform

## Verba behaves the same on the web, Verba Desktop, Android and iOS, and never differs silently
Louis, 21 Dec 2026. Verba is one product in four apps: the web (`resources/js/Components/Messaging`), Verba Desktop (`apps/verba-desktop`), Android (`apps/aiku_droid`) and iOS (`apps/staff-ios/Verba`). The same action by the same person must have the same result in all four. Layout may differ to suit the screen; what happens to a message, who sees it, where it is saved and what is refused may not.

- **aiku decides, the apps obey.** A rule about where, whether or to whom lives once, in a server action all four call. An app reads the answer and never works it out again.
- **No silent fallback.** When an app does not know the answer yet, cannot load it, or is refused, it says so and keeps what the person wrote. It never does something else instead.
- **Same server action.** Use the action the web uses (`verba_json.php` serves the web and, under `mobile/verba`, the apps). A new endpoint for one app only needs its reason written here.
- **One change, four apps.** A change to what Verba does is made in all four in the same piece of work. If one has to wait, or cannot have it, add it to "Known differences" below with the reason, the date and the ticket. A difference that is not listed there is a bug.
- **Installed apps are older than the server.** An answer an app already reads keeps its shape (new fields only), so an app that is not updated does not break or send twice.

## Write every Verba decision here or in the matching rule file
Louis, 21 Dec 2026. Whenever a decision is made about Verba itself (how it behaves, what is allowed, where something is saved, what an app leaves out on purpose), write it in `.ai/rules` in the same change: in the file that already covers the subject (`chat.md`, `staff.md`, `verba-text.md`, `call.md`), else here. Say who decided, when, the ticket, and why. Update the old rule instead of adding a second one that disagrees. Personal notes and one app's own `CLAUDE.md` are not enough: the people and agents working on the other three never see them.

"Not yet" counts as a decision. INI-635 said on 2 Dec 2026 that mobile and scheduled messages did not follow the direct chat route yet; nobody picked it up, and messages stayed out of Slack unnoticed until 21 Dec.

## Where a new message goes
Decided by `GetStaffDirectRoute` (see "Direct chats" in `chat.md`), read through `GET conversations/{ulid}/slack-messages` (`sends_to`). In all four apps:

| Case | What happens |
| --- | --- |
| `sends_to` is `slack` | It goes to Slack; `POST conversations/{ulid}/slack-direct` opens the Slack chat first when there is none |
| `sends_to` is `aiku` | It is saved in Verba |
| Not loaded, or could not be loaded | Not sent; the person can try again |
| Slack refuses, or the connection must be renewed | Not sent, with aiku's reason |
| A reply to a Verba message | Saved in Verba, next to what it answers |
| Text, files, voice notes, GIFs, Send later | All the same as above |
| Sent by an assistant (`VerbaSendTool`, `to` or a Verba `conversation`) | Always saved in Verba, on purpose, also when the pair's chat goes to Slack; the preview says so. Louis, 21 Dec 2026, confirming Raul's INI-666 (7 Dec). A Slack chat named as `slack-<id>` is still written in Slack |
| A message forwarded into the chat | `ForwardStaffMessage` follows the same route on the server (`OpenStaffConversationSlackDirect::channelForSending`) and starts with "Forwarded", as Slack has no such mark |

In code: `directRoute` (web, `MessagingConversation.vue`), `slackChannelForSending` (desktop, `state/verba.ts`; iOS, `VerbaStore`), `sendRoute` (Android, `VerbaChatViewModel`).

## Long text, and voice notes that were played
Louis, 21 Dec 2026.

- **Never cut what someone wrote.** A message may have 5,000 characters in Verba and 40,000 when it goes to Slack, counted by code points after trimming. The box shows the count near the limit and refuses to send above it (`staffMessageLimit.ts` on the web, `Composer.vue` on Desktop, `VerbaTextLimit` on Android). iOS sends it and shows aiku's refusal.
- **Playing a voice note reports it** (`messages/{id}/voice/listened`, `slack/messages/{id}/voice/listened`), once, never for your own. The time turns blue: for the listener once played, for the author once everyone else in a Verba chat, or anyone in Slack, has played it.

## Who is marked Assistant
Louis, 21 Dec 2026. Only messages of the `aiku-assistant` account carry the Assistant line (`StaffMessageResource::assistant()`). The shared tool accounts `aiku` and `wayan`, and people's own accounts used by an assistant, are left unmarked on purpose.

## Known differences
Checked in the code on 21 Dec 2026 (Louis asked for the list). Where the reason says "none recorded", nobody decided it: the four apps are separate code and the feature reached one without the others. Take a row out in the change that fixes it.

**Silent: the person is not told. Fix these first.**

| Difference | Where | Reason |
| --- | --- | --- |
| A message from Aiku or a person's assistant has no "Assistant" or "Answer by …'s assistant" line | Verba Desktop. The label comes from `StaffMessageResource::assistant()` and only for the `aiku-assistant` account, never for the bot accounts `aiku` and `wayan` | None recorded |

**Missing: the action is not offered.**

| Difference | Where | Reason |
| --- | --- | --- |
| Pin a Verba message and see a Verba chat's pins (Slack pins work) | Verba Desktop | None recorded |
| Live cards for order, ticket and task links, and the chips of a message's own tickets and tasks | Verba Desktop | None recorded |
| Find and join open V·Desks; change who may open one | Verba Desktop | None recorded |
| Connect a V·Desk to Slack, move one to Verba, show or hide a private one's name | Verba Desktop | None recorded |
| Ask a colleague to bring their missing Slack messages | Verba Desktop | None recorded |
| Add someone to My team or take them out | Verba Desktop | None recorded |
| Send a video to a Verba chat in pieces, so one close to 100 MB can fail | Verba Desktop | None recorded |
| Remove a member, choose who may invite, change a V·Desk's photo | Android | None recorded |
| Custom emoji show as `:name:` | Android, iOS | None recorded |
| Slack messages inside a direct chat can only be copied: no reaction, thread, edit, ticket or reminder | Android, iOS | Chosen for iOS and copied on Android, both say so in their `CLAUDE.md`; why is not recorded |
| Forward a Slack message | All four | Never built |

**Different answer to the same question.**

| Difference | Where | Reason |
| --- | --- | --- |
| Suggested quick replies: Desktop has its own lists in four languages and always offers some; the web and the phones only answer a question or a thank you | Each app has its own rules | None recorded; the rule should move to aiku |
| A forwarded file over 25 MB is refused when the chat goes to Slack, with the reason shown | aiku, so all four | `ForwardStaffMessage` sends inside the request; larger files need the queued upload (`UploadSlackLargeFile`) |
