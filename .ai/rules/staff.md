---
paths:
  - 'app/Actions/Chat/Staff/**'
---

# Staff

## Messages as Aiku (aa) are important: pushed, a modal until read, an email if still unread
Raul, 2 Dec 2026. staff_messages.is_important is set only by SendStaffBotMessage(..., isImportant: true), which verba-send-tool aiku_to uses. Such a message is pushed (PushStaffMessage lets it through, always as a direct message), shows in AikuMessageModal on every grp page except Verba until the person reads their chat with Aiku (GetUnreadAikuMessage, shared prop aiku_message, read through grp.chat.staff.conversations.read), and EmailUnreadAikuMessage emails them after AFTER_HOURS if still unread, without its words. People opted in to Verba (GetStaffDirectRoute::hasOptedIn) never get the modal, only the normal direct message and push (Raul: a modal is too obtrusive for them); the modal invites the others to connect. Automatic notices stay unimportant and silent.
