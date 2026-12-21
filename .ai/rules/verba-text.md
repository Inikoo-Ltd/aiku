---
paths:
  - 'app/Actions/Chat/Staff/**'
  - 'app/Http/Resources/Chat/**'
  - 'app/Mcp/Tools/Verba*'
  - 'resources/js/Components/Messaging/**'
  - 'apps/verba-desktop/**'
  - 'apps/aiku_droid/**'
  - 'apps/staff-ios/**'
---

# Verba text

## One stored format for every Verba message: Verba text v1
Louis, 18 Dec 2026. Every message saved in staff_messages.body, in Verbs, V·Desks, V·Ops, V·Teams, the Alerts feed and task chats alike, is Verba text v1. It is plain text with Slack-style markers, close to Slack's own markup on purpose, so Slack history converts into it without loss. ParseVerbaText is the only reader: it turns a body into the same node tree FormatSlackMessages gives Slack messages, so every app draws Verba and Slack messages with one node renderer and never parses a body itself.

| Thing | Written as | Node |
| --- | --- | --- |
| Bold, italic, strike | `*b*` `_i_` `~s~`, opening after a non-word character and closing before one, so snake_case and 2*3*4 stay as written | bold, italic, strike |
| Inline code | `` `x` ``, nothing inside is read | code |
| Code block | a line of ```` ``` ```` to a line of ```` ``` ````, nothing inside is read | pre |
| Quote | `> ` at the start of each quoted line | quote |
| Lists | `• `, `- ` or `* ` for bullets, `1. ` or `1) ` numbered, one level deeper for every 4 spaces or a tab | list, items hold nested lists |
| Link | a bare http(s) URL, or `[label](url)`; mailto: only as `[label](mailto:…)` | link |
| Person | `<@123>`, the aiku user id | user (user_id, name) |
| Everyone here | `<@here>`, `<@channel>` | broadcast |
| Conversation | `<#ULID>`, the staff_conversations ulid | channel |
| Emoji | Unicode as typed; a custom emoji as `:name:` | text, or emoji when the name resolves |

- **No escaping.** Only `<@…>` and `<#…>` are tokens. Any other `<`, `>` or `&` is just a character, and apps must never read a body as HTML.
- **Boxes write v1; readers also accept Markdown** (HELP-5305, Yudhistira, 17 Dec 2026). Bots, Aiku and pasted text bring Markdown, so ParseVerbaText reads `**b**`, `__b__` (bold), `~~s~~`, `# heading`, `---` lines and `+` bullets the same way FormatSlackMessages does; keep the two parsers in step. No message box writes these, and there is no underline or table (Louis, 18 Dec 2026).
- **Ids for mentions.** A person is stored by aiku user id and shown by the reader's naming rule: the reader's nickname for them, then their chat nickname, then their full name (`User::chatName`). A renamed handle never breaks an old message.
- **mentions column.** staff_messages.mentions keeps the ids of the people a message alerts. It is still worked out on the server; the tokens do not replace it.

## Old messages are read, not guessed
A message saved before v1 (staff_messages.format null) is read by the same parser with one addition: an `@handle` that names someone in its mentions list becomes a user node, as the apps highlighted it before. Nothing else about old text is guessed: Slack's `<…>` codes stay as written until the conversion rewrites them as v1.

## Readers before writers
An app shown a token it cannot draw prints `<@123>` raw. Change things in this order:
1. The server sends nodes and plain text next to body, which stays for installed apps.
2. Every app draws nodes.
3. Only then may the server and the message boxes save v1 tokens, with format = 1.
4. Old messages are converted.

Never save tokens while a supported app version still draws body itself.

## Nothing new holds words
Nodes and plain text are made when a message is read, never stored. A new column or table holding message text needs the three privacy lists of INI-427 (see chat.md) and StaffMessageAccessRequest, so it is avoided. The format marker is a number and holds no words.

## Message boxes behave like Slack's
Every Verba message box shows formatting as it is typed, never raw markers, and saves v1. Shortcuts:
- Ctrl/⌘+B bold, Ctrl/⌘+I italic, Ctrl/⌘+Shift+X strike
- Ctrl/⌘+Shift+C code, Ctrl/⌘+Alt+Shift+C code block
- Ctrl/⌘+Shift+9 quote, Ctrl/⌘+Shift+7 numbered list, Ctrl/⌘+Shift+8 bullets
- Ctrl/⌘+Shift+U link

Enter sends; Shift+Enter, Ctrl+Enter and ⌘+Enter add a new line; Polish & send is Ctrl/⌘+Shift+Enter (HELP-5179). No shortcut may take Ctrl+J, Ctrl+/ or Ctrl+F, which the apps use.
