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

aiku enforces the route too (22 Dec 2026): a new message (not a reply) sent to Verba in a direct chat or attached V·Desk whose messages go to Slack is refused (also through Pika's send, Send later when it is scheduled, and the assistant's send tool) with 422 `slack` "Messages in this chat now go to Slack. Send it again.", whatever app sent it, and a scheduled message whose chat has since started going to Slack fails with that reason instead of landing in Verba. Every app keeps the message unsent with the reason and reloads the route.

V·Desk options come from aiku: the desk header's `options` (`can_add_people`, `can_change_topic`, `can_rename`, `can_leave`, `can_archive`, `can_join`, `can_move_to_verba`) say exactly what to offer; every app shows only those (22 Dec 2026).
Decided by `GetStaffDirectRoute` (see "Direct chats" in `chat.md`), read through `GET conversations/{ulid}/slack-messages` (`sends_to`). In all four apps:

| Case | What happens |
| --- | --- |
| `sends_to` is `slack` | It goes to Slack; `POST conversations/{ulid}/slack-direct` opens the Slack chat first when there is none |
| `sends_to` is `aiku` | It is saved in Verba |
| Not loaded, or could not be loaded | Not sent; the person can try again |
| Slack refuses, or the connection must be renewed | Not sent, with aiku's reason |
| A reply to a Verba message | Saved in Verba, next to what it answers |
| The person must still connect Slack (`join.dm` in `verba/settings`, `verba_dm_join` on the web) | aiku refuses every direct message with 403 (INI-635). The message box gives way to "To send direct messages, connect your Slack to Verba. It takes a minute." with a button to connect. An app that is refused asks for `join` again, and once more when the person comes back to it. The chat with Aiku stays open: `is_bot_direct` on the conversation (HELP-5367, 23 Dec 2026) |
| Text, files, voice notes, GIFs, Send later | All the same as above |
| Sent by an assistant (`VerbaSendTool`, `to` or a Verba `conversation`) | Always saved in Verba, on purpose, also when the pair's chat goes to Slack; the preview says so. Louis, 21 Dec 2026, confirming Raul's INI-666 (7 Dec). A Slack chat named as `slack-<id>` is still written in Slack |
| A message forwarded into the chat | `ForwardStaffMessage` follows the same route on the server (`OpenStaffConversationSlackDirect::channelForSending`) and starts with "Forwarded", as Slack has no such mark |

In code: `directRoute` (web, `MessagingConversation.vue`), `slackChannelForSending` (desktop, `state/verba.ts`; iOS, `VerbaStore`), `sendRoute` (Android, `VerbaChatViewModel`).

## Long text, and voice notes that were played
Louis, 21 Dec 2026.

- **Never cut what someone wrote.** A message may have 5,000 characters in Verba and 40,000 when it goes to Slack, counted by code points after trimming. The box shows the count near the limit and refuses to send above it (`staffMessageLimit.ts` on the web, `Composer.vue` on Desktop, `VerbaTextLimit` on Android and iOS). Send later has the same two limits (`ScheduleStaffMessage`; until 21 Dec 2026 it refused more than 5,000 in Slack too).
- **Playing a voice note reports it** (`messages/{id}/voice/listened`, `slack/messages/{id}/voice/listened`), once, never for your own. The time turns blue: for the listener once played, for the author once everyone else in a Verba chat, or anyone in Slack, has played it.

## Who is marked Assistant
Louis, 21 Dec 2026. Only messages of the `aiku-assistant` account carry the Assistant line (`StaffMessageResource::assistant()`). The shared tool accounts `aiku` and `wayan`, and people's own accounts used by an assistant, are left unmarked on purpose.

## Messages and writing: what every app does
Louis, 21 Dec 2026, after the review of that day (its section 1; the numbers are the review's). The web was the model except where said. Every app does exactly this:

| No. | Subject | Decided |
| --- | --- | --- |
| M1 | Edit and delete | Offered only where aiku allows it (`StaffMessage::isChangeableBy`: your own, not a voice note, call, question to Aiku or alert note, never in a V·Ops or task chat; a forwarded message can be deleted, not edited). The screen changes only after aiku agreed, or goes back with the reason |
| M2 | @mentions in Slack | A person chosen from the list is sent as `U+E000 @U… U+E000` in every box that writes to Slack: V·Desks, V·Desks connected to Slack, direct chats, threads, Send later and edits. Text typed by hand stays text |
| M3 | @here and @channel | Only when chosen from the list. The box asks "Notify everyone?" above 6 members or when the number is unknown, also when aiku answers 422 on `notify_everyone`. Never sent with `notify_everyone` without that yes (INI-461) |
| M4 | Try again | Sends the same thing again: text, files, voice note, reply and "Also send to channel" |
| M5 | GIF | Sent by itself. What is typed stays, and a reply stays a reply |
| M6 | Voice notes in Slack | The file is named `voice-message-YYYY-MM-DD-HHmmss.<ext>`. aiku also accepts the names older apps used (`voice-message.webm`, `voice-note-…`), so notes sent before play too. The text beside it is "🎤 " and the transcript, or "Voice message" without one |
| M7 | Editing a Slack message | The box is filled from `slack/{id}/messages/own-text`, so mentions, formatting and links survive. Every app shows Slack's `&amp;`, `&lt;` and mentions as people read them, and sends the edit as `readable`. |
| M8 | Times | Every time picked or shown for Send later and reminders is in the account's time zone (INI-471): `timezone` in `GET verba/settings`. The device's own zone only while that is unknown |
| M9 | No double posts | One `idempotency_key` belongs to one message, in Slack, in Verba, for Send later and for Pika's Ask CRM. Trying that message again reuses it; another message never does. aiku saves it once (`StaffWriteOnce` for Verba and Send later, a day long) and answers a repeat with what the first try saved, or 409 while that is still being saved. A Send later tried again with another time moves the waiting message to that time; one cancelled or failed meanwhile is scheduled anew. A request without a key, from an older app, is saved as before. The key of a send without an answer stays with the text, also after switching chat. It covers text, files, thread replies and Send later (`messageKeys.ts` on the web and Desktop), until an answer arrives or the person signs out. aiku remembers a message Slack has for a day. Emptying the box by hand ends the message: the same words typed again are a new one. |
| M10 | Unsent work | Kept per chat when you switch: text, files and the reply. The text also survives closing the app, on that device only, and is wiped at sign-out. What is typed while a message is being sent or scheduled stays; only the sent words go. AI polishing stops when the chat or the text changed meanwhile. |
| M11 | Forwarding | "Forwarded to …" only after aiku agreed; otherwise aiku's reason. V·Desk and Slack direct messages forward too (`POST verba/slack/{channel}/forward` with `ts`, `ForwardSlackMessage`): offered on any message that is not deleted, system, a gap, still sending or a voice note, with words or files; people named in it are never told; files come from aiku's copy (copied from Slack first when missing) and a missing one stops the forward with the reason Both forward routes take an `idempotency_key`: one key per message and target chat, reused when that forward is tried again, so a lost answer never makes a second copy (22 Dec 2026) |
| M12 | Ticks | One tick until everyone has received it (`last_delivered_at`), two when they have, blue when everyone has read it. An app that names no chat acknowledges all of its own (`MarkStaffConversationsDelivered`). |
| M13 | Slack messages not brought over (`is_gap`) | A line says some messages could not be brought over, never an empty row |
| M14 | Too many files | The box takes as many as allowed (5 in Verba, 10 in Slack) and says how many were left out |
| M15 | A GIF in Slack | A message that is only a GIF address shows the picture |
| M16 | File size | A chat that goes to Slack takes what aiku says for that channel (`write.max_large_file_bytes`, else `max_file_bytes`), any type. A chat kept in Verba: 25 MB, videos as before |
| M17 | Slack thread box | Text, files, voice, mentions and Send later (text only: files cannot be scheduled anywhere). "Also send to channel" is hidden while there are files |
| M18 | Scheduled messages | Text and time can both be changed; only the time when `has_mentions`. A failed scheduled message can only be deleted. |
| M19 | Suggested replies | A tap puts the words in the box. The person sends |
| M20 | "Translate messages into my language" (`chat_auto_translate`) | On: other people's messages show translated, "Show original" turns one back. Off: the original shows, "Show translation" turns one. Your own messages are never translated |
| M21 | Copying a message and pasting it | Copy text copies the message as it shows (its lines, lists, bold and the rest, translated when the translation shows) as formatted text with a plain-text version. Pasting into the message box keeps the lines, lists and formatting; line breaks in copied message text stay line breaks |
| M22 | Copy image | Copies the picture that was right-clicked, never simply the first one. From the message's ⋮ menu it is offered only when the message has one picture. The full-screen view offers it too (right-click, button, Ctrl+C or Cmd+C) and copies the picture shown. The person is told whether it worked (Louis, 23 Dec 2026) |
| M23 | "Send pictures and files on drop" (`verba_send_on_drop`) | Web and Verba Desktop, as the phones have no drop. A chat kept in Verba: the drop is sent at once, with what is typed in the box; files that are too big or too many are left out, with the reason. A chat, V·Desk or thread that goes to Slack: the files always wait in the box, also with the setting on, as the web already did (INI-651, 23 Dec 2026) |

## Lists, unread counts, notifications and people: what every app does
Louis, 21 Dec 2026, section 2 of the review of that day (the numbers are the review's). L1 and L17 were his choice when asked; the rest follows the web or an older rule. Every app does exactly this:

| No. | Subject | Decided |
| --- | --- | --- |
| L1 | A message that goes to Slack | Pushed like any direct message: "New message from <name>", never the words (`PushSlackDirectMessage`), also in a Slack group chat. Do not disturb, mute, the choices of L10 and "already read" apply. Amends INI-593's "no mention notifications" for Slack direct chats. A reply in a thread of a Slack chat is told too, and never counted: one to one to the other person, in a group chat to whoever wrote in that thread or is mentioned (Louis, 21 Dec 2026; `PushSlackDirectMessage`). The first message of a new Slack chat is unread: members without a read position start just before it (`MarkSlackChannelRead::startBefore`), only for a message of the last ten minutes and only people who already have a position somewhere; whoever opens Verba for the first time finds every chat read. |
| L2 | Notifications while the app is closed | Every app gets them. iOS through the `apns` part of `VerbaPushNotification`; it stays silent until the APNs key is in Firebase (see Known differences) |
| L3 | Do not disturb and quiet hours | No pop-up and no sound in any app while either is on (INI-476). Counts still move |
| L4 | Notification choices | One set on the account, `chat_push`, with the keys `direct`, `group` and `mention` |
| L5 | What marks a chat read | Only a person looking at it: the chat open and the app in front. A reload in the background asks with `mark_read=0`. A plain GET still marks read, for older apps |
| L6 | Coming back to an open chat | It is marked read at that moment |
| L7 | After losing the connection | The lists and the open chat are loaded again, without marking read unless L5 holds |
| L8 | Read in one app | Cleared in the others at once: `staff-conversation-read` also goes to the reader. Only when nothing newer than `last_read_at` arrived, and never for a chat kept unread by hand there |
| L9 | Mark all as read | aiku marks every V·Desk the person may read, private ones too (`slack-read-all`), or with `only=directs` their Slack direct chats. An app never shows as read what it did not send. The button covers V·Desks kept in Verba too, which each app reads one by one. Verba Desktop also offers it by right-clicking a section in the left rail (V·Ops, Verbs, V·Desks, Activity; Calls marks calls as seen), the same reads as the section header (Louis, 22 Dec 2026). |
| L10 | What causes a pop-up | The choices of L4, as the pushes do: direct chats `direct`, group chats and V·Desks kept in Verba `group`, a mention `mention`, also one in a Slack V·Desk, public (`PushSlackPublicMentions`) or private (`NotifySlackPrivateMentions`), on phones too. A V·Ops chat only when mentioned. Never a call that was answered, your own message, a muted chat or the chat you are looking at. @here and @channel only count and never notify or pop up, in no app, because they reach many people at once (Louis, 21 Dec 2026). A mention waits 2 seconds and is not sent to someone who has read that far. `slack-notice` on the personal channel tells the open apps about it, with the words of the push and never the message: the web pops up from it, Desktop for private V·Desks. Phones keep one notification per V·Desk and take it away once it is read. A muted V·Desk also stays out of the profile's Slack mention switch. A mention in a thread is told even while its V·Desk is open (`in_thread`), since the reply is not on screen, and a thread reply never marks the V·Desk read. A V·Desk connected to Slack counts as open when its Verba chat is. `thread_ts` says which thread: an app stays quiet while that thread is open in front on it. A phone still buzzes while the thread is open on a computer, because aiku cannot tell whether it is being read, and telling twice is better than not at all. |
| L11 | The @ mark on a new mention | At once, from the message's own `mentions`. `mentioned_me` in a live message is about the sender, never use it there |
| L12 | V·Desks a Verba admin hid, and Slack chats closed in Slack | Not listed (`in_list` false, `is_closed`), unless starred, open or unread (INI-595) |
| L13 | One colleague, one line | The Verba chat and the Slack direct chat with the same person are one row, with both counts added |
| L14 | Where a chat is listed | V·Desks: every named chat, invite-only or open, V·Teams and Slack channels. Verbs: direct chats and groups without a name. V·Ops: chats about a record or task. Private means invite-only |
| L15 | Mute | A chat kept in Verba is muted per chat. A V·Desk connected to Slack takes the mute of its Verba chat (see L17). Any other V·Desk is muted from the desk itself in every app (web, Verba Desktop, Android, iOS): `muted_desks` in `verba/settings`, saved whole with `desk_muted`; aiku stops counting and pushing its mentions and every app shows a muted bell (Yudhistira bdc0b8bc85; phones 22 Dec 2026) |
| L16 | Who is online | Active within 15 minutes. Signing out of a browser or an app ends it at once, unless the person was active in another sign-in within those 15 minutes (`StaffPresence::markSignedOut`); a bot account is never online. Signing out counts for more than Slack: after signing out of the last active sign-in the person is not shown as online for being active in Slack, until they are active in aiku again or 12 hours pass (`StaffPresence::SIGNED_OUT_HOURS`; Raul, 22 Dec 2026). aiku decides all of it by sending `last_active_at` null, so no app works it out (INI-770, 22 Dec 2026). Do not disturb and quiet hours show their own mark (`quiet_until`), as in `useStaffPresence.ts` |
| L17 | The unread number (app icon, tabs, rows) | Messages in Verbs, in Verba and Slack, plus messages that mention you in V·Desks and V·Ops. aiku counts a Verba chat in `badge_count`; a Slack direct chat adds its unread messages, a Slack V·Desk its mentions. Muted chats add nothing, also the Slack side of a muted V·Desk connected to Slack (`is_muted` on its row, `StaffUnreadNumber::mutedDeskIds`), which causes no notification either. aiku keeps the Slack part for 5 minutes per person and forgets it on a read, a mute, a new direct message or a mention (`StaffUnreadNumber::forgetSlack`). Other unread chats are bold, without a number. `GetSlackDirectUnread` gives the Slack direct chats without an aiku person as `others`; archived ones never count. Mentions count only in V·Desks the person is in or starred, never in archived ones; `counts_mentions` on the row says so (`StaffUnreadNumber::countedPublicDeskIds`). Louis, 21 Dec 2026. |
| L18 | Names | The nickname the reader gave, then the person's own chat nickname, then the full name: in lists, messages, search, pop-ups and pushes |
| L19 | Signing out | Nothing of the last person stays on the device or on screen: chats, names, counts, notifications |
| L20 | Leaving a chat | aiku says who may leave with `can_leave` (`StaffConversation::mayBeLeftBy`), and every app offers Leave in the chat's own menu after a confirm. It covers a V·Desk kept in Verba, a group without a name and a V·Ops chat. Leaving takes the chat out of the person's list on all their devices, and nothing but being in it again brings it back: not a later message, and not marking it read or unread. The confirm says how to come back: from the record (an order, delivery note, picking session or return), by joining (an open V·Desk), by invitation (an invite-only one), or not at all (a group without a name). Being added again, a customer chat forwarded again, or becoming the one who does the task puts the person back in; a V·Ops chat is joined again by opening it from its record. Not a direct chat, the Alerts feed, a task chat while the task is yours (you asked for it, do it or help with it), nor a V·Team: its people follow their jobs and mute it (chat.md, INI-604). A Slack V·Desk is left in Slack; Slack direct and group chats have no Leave (Louis, 23 Dec 2026) |
| L21 | One menu for Verba and Slack chats | A Slack direct or group chat offers the same Mute and Archive as a Verba chat (never Personal notes; aiku refuses to archive them). A V·Team and the Alerts feed cannot be archived, only muted; aiku refuses it. Archive (`POST verba/slack/{channel}/archive`, `ArchiveSlackDirect`) marks it read and keeps the time in the person's settings; the list sends `is_hidden` until a newer message comes, also when it is starred, and Slack is not told. Archiving a Verba chat archives the Slack chat with the same person too, as they are one row (L13). Mute is the V·Desk mute (`desk_muted`) and stops the push and the number; a Slack chat with a colleague follows the mute of the Verba chat with the same person, also when that one is archived (`StaffUnreadNumber::mutedChannelIds`, which is what `muted_desks` and `is_muted` send). Apps never add the two mutes together. A Verba chat started with someone whose Slack chat is muted starts muted. The live event of an archive carries `is_archived`. An archive that fails puts the row back and says why. Watch is only for Verba chats: a Slack chat stays in the list until archived. Verba Desktop offers calls on a Slack chat with a colleague, through their Verba chat (Louis, 23 Dec 2026) |
| L22 | How long your own status stays | Choosing a duration or a preset counts from that moment, also when it is the same duration as before. The end time stays only when the duration is not touched (only the text or emoji changes) or with "Keep the current time" in Verba Desktop. A status that has ended goes away by itself, and its past end time is never sent again. Web and Verba Desktop; the phones differ, see Known differences (INI-654, 24 Dec 2026) |
| L23 | Messages kept on the computer | Verba Desktop only (INI-695); the web and the phones were not checked. Raul, 23 Dec 2026: V·Desks and Slack direct chats are kept too, like Verba chats, because the point is that everything opens at once. Every message is encrypted with a key in the system keychain, and signing out erases the file and the key: that is what covers a public computer. Up to 200 messages a chat; a chat not opened for 60 days is dropped. About 3 seconds after the start the 20 most recently active chats and V·Desks are fetched, two at a time, never marking anything read. A chat the person left or may no longer read is deleted at the next list refresh, only after a complete answer, or at once when aiku itself refuses it (403 or 404); a firewall's page does not count. While only the saved copy is shown, nothing is marked read. `GET conversations` stops at 100 chats: a chat missing from a full list is deleted only when its newest saved message is newer than the last chat listed |
| L24 | Old Slackbot and empty chats with yourself | Kept but out of the list (Raul, 24 Dec 2026). A Slack direct chat whose only member is the person but where Slackbot wrote is named Slackbot, never Personal notes; an empty chat with oneself leaves the list when the person has another one with messages. aiku decides (`ShowStaffSlackChannels::channels`) and sends `is_closed` true and `is_notes` false, which every installed app already obeys. Found by name in the search popup of Verba Desktop and in Jump to on the web. Slackbot's texts are not brought over: they are automatic notices, still in Slack |
| L25 | My notes | Private notes and checklists to oneself, with a locked Hidden folder encrypted on the device (INI-788, Raul, 24 Dec 2026), opened beside Activity and Calls. Not a chat: never in the chat list, search, badges or notifications. Everything about them is in `verba-notes.md`. |

## Calls, V·Desks and work: what every app does
Louis, 21 Dec 2026, section 3 of the review of that day (the numbers are the review's). The web was the model except where said. Every app does exactly this:

| No. | Subject | Decided |
| --- | --- | --- |
| C1 | Joining the same call on a second device | The first device closes its own call screen and says the call moved. It never posts `leave`, which would end the call for the other person. The web keeps this in `staff-calls.ts` (`hasMoved`). |
| C2 | Being called into a running call or meeting | Rings on every device of the person like a normal call, also phones (`PushStaffCallInvite` sends the app push too, with `is_meeting` and `meeting_code`), however long the call has run. The ring stops everywhere once the person joins on one device or the call ends (`PushStaffCallInvite::stopRinging`), and the same invite never rings twice. Joining deletes the person's invite, so the same ring never returns; someone who left and is called back without answering has a missed call (`JoinStaffCall`, `ExpireStaffCallInvites`). No app rings longer than the ring time. Every ring alerts anew, also a second one into the same call. Being called back and not answering is a missed call, in the list and the badge. |
| C3 | New private V·Desk | Kept in Verba: `POST conversations` with a name (INI-703). Never a Slack channel |
| C4 | Do not disturb and ringing | A call never rings for someone in `silenced_user_ids` (INI-476). aiku sends that list until the call ends, also after it is answered, because people can still be called into it |
| C5 | Camera background | Put on the camera before the picture is sent. If that fails the camera stays off with the reason (HELP-5088). The choice (none, blur, a preset, your own picture) is remembered on the device |
| C6 | Camera when joining | Off when joining a meeting, by link or by starting one. Turning it on there first shows yourself. A video call you start or answer with video starts with the camera |
| C7 | Chat in a one-to-one call | Not offered (HELP-5043); the direct chat is there for it |
| C8 | Recording | Before it starts: how long to keep the audio, "Do not keep" unless chosen, and that everyone sees it and gets the transcript and summary. While it runs: who started it (INI-586) |
| C9 | Task from a message | No due date and nobody chosen, until the person sets them |
| C10 | Copying a private message into a task or ticket | A step that asks first, then an empty subject. `confirm_copy` is sent only after that yes. When aiku's draft cannot be loaded the message counts as private (INI-464) |
| C11 | A call coming in while the app is open | Rings aloud, and vibrates on a phone. A second call shows a card; answering it leaves the current call. During a call the ringtone stays silent. |
| C12 | Losing the connection in a call | Reconnects by itself. When that fails, or the very first connection does, the call screen stays, with the reason, Rejoin and Leave. Only Leave posts `leave`. The person left behind in a direct call sees "Waiting for :name to come back"; aiku ends the call after `StaffCall::STALE_SECONDS` without a ping, so an app that lost its connection stops pinging and nobody hangs up on their own before that. Signing out leaves the call first, in all four, for at most 3 seconds. aiku itself leaves the calls of the browser that logs out, also one in another tab (`LeaveCallsOfBrowser`). `GetLiveStaffCalls` lists a call for everyone who was in it, so a dropped call can be rejoined. After a lost connection an app asks aiku which calls are live and drops the others. |
| C13 | "Others may not draw" on a shared screen | Obeyed by everyone, the pointer too; the sharer can switch it. The switch is remembered per person who shares, also when it arrives before the picture. |
| C14 | Someone starts the meeting you made | A card ":name started a call" with Join in the open app, and a push (`kind` `meeting_started`). Do not disturb applies |
| C15 | Lock meeting | Says what it does: guests who wait are turned away and nobody new can ask to join; colleagues still can |
| C16 | V·Team votes | Propose with a name, see each crest, vote only while voting runs |
| C17 | V·Ops before joining Verba | The chat says why and how to join, from `join` in `GET verba/settings` |
| C18 | Back during a call | Keeps the call and offers a way back to it. Only the red button hangs up |
| C19 | Call controls | In every app: camera also in a voice call, noise removal, echo removal and automatic volume as switches (all on at first, remembered on the device), remove a guest, copy and end a meeting link, data use remembered |
| C20 | V·Desk and ticket fields | In every app: add people to a Slack V·Desk, change topic and description, add the whole thread to a ticket, and the same ticket fields with the same preselection as the web |
| C21 | Meeting host | A meeting (never an ordinary call) has one host (`host_user_id`): its maker whenever they are in it, otherwise who it was, and when the host leaves whoever has been in longest; the host can hand it over (Make host, colleagues only). Only the host mutes someone, and the mute holds: the call server no longer lets them publish a microphone (`mic_blocked_identities`, later tokens leave it out) until the host lets them speak again (Let speak, `muted:false`, which leaves their microphone off for them to turn on); the host can also Mute all / Let everyone speak (`mute-all`, everyone in the call but the host, not people who join later). Two levels of mute show everywhere a person's mute shows: muted by the host in orange with its own mic-and-padlock icon, muted by themselves in red, each with a tooltip; a host-muted person's mic button is off with "The host muted you.". One menu per person: right-click or long-press on a row or tile opens the same host actions as the ⋯ button, and Verba Desktop shows no browser menu in any window. Whoever becomes host gets their own mute and share block lifted. A join refused because the host removed you carries `reason: removed`; only that 403 means removed. The host also removes someone (a colleague cannot join that call again, `removed_user_ids`; a guest as before), locks the meeting, removes a guest, and stops or allows someone's screen share (`screen_share_blocked_identities`, enforced by the call server's permissions). Admit and deny stay open to everyone in the call. Every app shows "Host" on the host, offers these actions to the host only, waits for aiku's answer, and tells the person on the LiveKit `host` topic (muted, removed, screen_share_stopped, screen_share_allowed) who did it. Chosen 22 Dec 2026 after comparing Teams (organizer and co-organizers), Meet (host and co-hosts) and Slack huddles (no host) |
| C22 | Call quality figures | With every ping an app sends what it measured since the last one (`quality`: path, connection, delay, loss, jitter, kbit/s), the same fields in all four, so Verba stats can compare people. LiveKit's own rating words (`poor`, not "weak"), because aiku drops others. A measurement that fails or takes over 2 seconds is left out; the ping always goes. iOS switches LiveKit's track statistics on only for the moment before each ping: left on, LiveKit sends a packet per track every second (INI-453, INI-786, 24 Dec 2026) |
| C23 | The phone's screen during a call | A phone keeps its screen on while the call screen shows: ringing, the camera check, connecting and the call itself, voice and video alike. Once the call is minimised or over the screen locks as usual. Android `KeepScreenForCall` in `VerbaCallScreen.kt`, iPhone `VerbaCallScreen` (`isIdleTimerDisabled`). The web and Verba Desktop have no code of their own for it. Raul, 24 Dec 2026: the iPhone did not do it, found in the audit of that day |

Who may end a meeting link: `meeting_made_by_user_id` on every call (added 21 Dec 2026) says who made it, and only that person sees "End meeting link".

## Known differences
Checked in the code on 21 Dec 2026 (Louis asked for the list). Where the reason says "none recorded", nobody decided it: the four apps are separate code and the feature reached one without the others. Take a row out in the change that fixes it.

**Silent: the person is not told. Fix these first.**

| Difference | Where | Reason |
| --- | --- | --- |
| A message from Aiku or a person's assistant has no "Assistant" or "Answer by …'s assistant" line | Verba Desktop. The label comes from `StaffMessageResource::assistant()` and only for the `aiku-assistant` account, never for the bot accounts `aiku` and `wayan` | None recorded |

**Missing: the action is not offered.**

| Difference | Where | Reason |
| --- | --- | --- |
| Verba's own "Copy image" (M22) | Web, Android and iOS. The web leaves it to the browser's right-click menu; the phones have none | none recorded |
| Pin a Verba message and see a Verba chat's pins (Slack pins work) | Verba Desktop | None recorded |
| Copy text copies the message as formatted text (M21); the phones copy plain text, and the web has no Copy text action (selecting and copying works) | Android, iOS, web | The phone message boxes are plain text, so formatting has nowhere to go. Android copies `text` for a V·Desk message, which may be empty for a message aiku sends only as parts: not checked |
| Live cards for order, ticket and task links, and the chips of a message's own tickets and tasks | Verba Desktop | None recorded |
| Find and join open V·Desks; change who may open one | Verba Desktop | None recorded |
| Connect a V·Desk to Slack, move one to Verba, show or hide a private one's name | Verba Desktop | None recorded |
| Ask a colleague to bring their missing Slack messages | Verba Desktop | None recorded |
| Add someone to My team or take them out | Verba Desktop | None recorded |
| Send a video to a Verba chat in pieces, so one close to 100 MB can fail | Verba Desktop | None recorded |
| Remove a member, choose who may invite, change a V·Desk's photo | Android | None recorded |
| A pencil on a chat with unsent text (Verba Desktop has it on every chat and on Home's people; the web only on V·Desks) | Web (Verbs, V·Ops), Android, iOS | None recorded. Found 23 Dec 2026 (INI-650) |
| Custom emoji show as `:name:` | Android, iOS | None recorded |
| Typing # in a chat that goes to Slack offers the V·Desks to name (`write.channels`) | Android, iOS | None recorded; found 23 Dec 2026 while adding it to Verba Desktop (INI-651) |
| Slack messages inside a direct chat can only be copied: no reaction, thread, edit, ticket or reminder | Android, iOS | Chosen for iOS and copied on Android, both say so in their `CLAUDE.md`; why is not recorded |
| Pictures and "Mute this ticket for me" when raising a ticket from a message | iOS | Left out on 21 Dec 2026; the form has the other fields |
| An iPhone does not ring for a call while Verba is closed: it shows an alert, which stays after the call is over | iOS | Ringing and taking it off need a VoIP push (CallKit), not built. Found 21 Dec 2026 |
| Notifications while the app is closed (L2) | iOS | Built on both sides on 21 Dec 2026, but Apple delivers nothing until an APNs key is uploaded to each Firebase project and the push capability is on the App IDs. Needs the Apple developer account |

**Different answer to the same question.**

| Difference | Where | Reason |
| --- | --- | --- |
| My notes: normal notes open without a passphrase and only the Hidden folder is locked; the other three still lock all of My notes and have not been released with it (L25) | Desktop, Android, iPhone | Web first (Raul, 24 Dec 2026, INI-788). They must not be released before they follow `verba-notes.md` |
| Suggested quick replies: Desktop has its own lists in four languages and always offers some; the web and the phones only answer a question or a thank you | Each app has its own rules | None recorded; the rule should move to aiku |
| Ticks: iPhone draws one tick, a circled tick and a blue circled tick instead of one, two and two blue. The three states mean the same (M12) | iOS | Its own icons, since before the rule |
| A message that failed: the web, Desktop and iPhone show it in the chat with Try again; Android keeps it in the box with the reason (voice notes and GIFs as a line above the box with Try again). Nothing is lost in either (M4) | Android | Layout |
| A forwarded file over 25 MB is refused when the chat goes to Slack, with the reason shown | aiku, so all four | `ForwardStaffMessage` sends inside the request; larger files need the queued upload (`UploadSlackLargeFile`) |
| A new Slack message: Android, the web and Desktop count it on the device; iPhone reloads its lists. The numbers are the same, the iPhone asks aiku more often | iOS | Only Android was changed on 21 Dec 2026 |
| Changing only the text of your status counts its duration again from now, instead of keeping the end time (L22) | Android, iOS | Both always work out the end time when saving. Found 24 Dec 2026 (INI-654), not changed |
| Your own status that has ended stays on an open Android app until the app comes to the front again or something else reloads it (L22). A new status still saves | Android | It has no refresh every minute, as the web, Verba Desktop and iPhone have. Found in the code 24 Dec 2026 (INI-654), not changed |
