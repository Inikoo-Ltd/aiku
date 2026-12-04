---
paths:
  - app/Actions/Chat/ChatSession/MeasureChatAiDraft.php
---

# Chat Session

## change_class reads the reply plus the author's follow-on messages, only when that is kinder
4 Dec 2026: staff send "Goededag" then the answer, so a draft sent nearly word for word was classed rewritten (words_kept 0). MeasureChatAiDraft::withFollowOn joins the reply with the same agent's next messages within FOLLOW_ON_MINUTES (10), until anyone else writes (system messages skipped). The draft is measured against that text only when it gives a better class than the first message alone, so as_is is never lost. The nightly chat:measure-drafts (04:40 UTC, before chat:judge-drafts) re-measures used/edited drafts decided in the last REMEASURE_HOURS (48), because settling happens on the first message. Status (SettleChatAiDraft::statusFor) is untouched, and superseded drafts stay own_reply whatever the text, so WhatsApp own_reply counts do not move.
