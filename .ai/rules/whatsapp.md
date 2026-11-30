---
paths:
  - 'app/Actions/Chat/Whatsapp/**'
---

# Whatsapp

## WhatsApp after hours: one send path, its checks are the safety net
INI-610/611/614, 30 Nov 2026. Every automatic WhatsApp answer to a customer out of hours (aiku's order status, the Claude Code after-hours routines via customer-service-chat-write-tool send_after_hours) goes through AnswerWhatsappAfterHours::send, which refuses unless AnswerWhatsappAfterHours::refused() is null: shop switch chat.whatsapp_after_hours, B2B, nobody on chat, window >= MIN_LEFT_MINUTES, customer wrote since our last answer, no staff message in the chat for STAFF_CONVERSATION_DAYS (7: the 30 Nov replay's wrong answers were all mid-conversation), at most MAX_ANSWERS (2) a wait. Order or account data only when ownsThePhone (linked customer is the only one in the shop with that phone; prod had 62 of 559 linked chats sharing a phone). Never add another sending path; widen refused() instead. A fallback to the fixed closed message is SendOutOfHoursReply::handle(..., answerTried: true); a thanks after an automatic answer gets nothing back. INI-610's Yes/No window question (KeepWhatsappWindowOpen) is separate and live on 21 wholesale shops since 30 Nov.

## Being online never blocks the window question, and after-hours work leaves no outcome
INI-610/614, 30 Nov 2026. IsChatStaffed counts an agent outside chat hours only with a browser ping in the last RECENT_PING_MINUTES (10): any aiku page pings and agents stay "online" for 2 hours, which had silenced closed messages, window questions and after-hours answers after a quick look at aiku. KeepWhatsappWindowOpen uses chat hours only, never IsChatStaffed. send_after_hours and leave_after_hours add to chat_ai_runs.counts (ChatAiRun::addToCounts) and never write a chat_ai_outcomes row: an outcome settles the customer's message, so the CS routines would not draft a reply for the team.
