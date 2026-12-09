---
paths:
  - 'app/Actions/Chat/Staff/Records/**'
---

# Records

## Messages to tickets and tasks: StaffMessageSource decides, links hold ids only
INI-464, 30 Nov 2026. StaffMessageSource::mayCopy is the only answer to "may this person copy this message into a ticket or task" (StoreStaffTask's source_message_id and source_slack_message_id use it too). staff_message_links holds ids only, with staff_message_id or slack_message_id: never add morph aliases for StaffMessage or SlackMessage, their media is stored under the full class name. Private sources (every Verba chat, private Slack channels, DMs) need confirm_copy on the server, never prefill the subject (SyncTicketSlackAlert posts every ticket's subject to Slack, confidential ones too; the one exception is an Alerts feed message, whose first line is Aiku's monitor title and is prefilled without its **, INI-701), and add comments with mirrorToSlack false. Chips and back-links are worked out per viewer (GetStaffMessageLinks), never broadcast or put in StaffMessageResource: without access to the record only its reference and status, without access to the message no link. Only HELP/INI/CUS/PRE/MER/TASK references become links; order, invoice and delivery numbers are not safe to recognise by pattern.
