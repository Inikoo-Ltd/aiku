---
paths:
  - 'app/Actions/Chat/Staff/Records/**'
---

# Records

## Messages to tickets and tasks: StaffMessageSource decides, links hold ids only
INI-464, 30 Nov 2026. StaffMessageSource::mayCopy is the only answer to "may this person copy this message into a ticket or task" (StoreStaffTask's source_message_id and source_slack_message_id use it too). staff_message_links holds ids only, with staff_message_id or slack_message_id: never add morph aliases for StaffMessage or SlackMessage, their media is stored under the full class name. Private sources (every Verba chat, private Slack channels, DMs) need confirm_copy on the server, never prefill the subject (SyncTicketSlackAlert posts every ticket's subject to Slack, confidential ones too; the one exception is an Alerts feed message, whose first line is Aiku's monitor title and is prefilled without its **, INI-701), and add comments with mirrorToSlack false. Chips and back-links are worked out per viewer (GetStaffMessageLinks), never broadcast or put in StaffMessageResource: without access to the record only its reference and status, without access to the message no link. Only HELP/INI/CUS/PRE/MER/TASK references become links; order, invoice and delivery numbers are not safe to recognise by pattern.

## Record cards under messages: links only, the record's own permission, nothing stored (INI-732)
GetStaffMessageRecordCards (POST grp.chat.staff.record-cards) turns aiku links into live cards. The reader's browser sends only the aiku links (and HELP/INI/CUS/PRE/MER/TASK references as their URLs) found in text it already shows, never the message text, and nothing is stored. A link counts only on this app's host, a GET grp.* show route (not grp.api.*) whose last route parameter is order, customer, product, orgStock, purchaseOrder, staffTask or ticket; the record is found by that parameter alone (slugs are unique) and the permission is checked on the record's own shop or organisation, the same list as its show page's authorisation trait, never the shop or organisation written in the link. A record the reader may not open, or that does not exist, gets no card, so a card never tells that a record exists. New record kinds go in KINDS, mayOpen and card together, each with a cannot-open test in ChatStaffTasksTest.
