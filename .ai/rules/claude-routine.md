---
paths:
  - 'app/Actions/Chat/ClaudeRoutine/**'
---

# Claude Routine

## Starting a Claude routine: never send an unclear start again, and keep one definition of work
INI-621 (1 Dec 2026). aiku starts Claude routines (one per job and claude.ai account, no schedule of their own) through POST /v1/claude_code/routines/{id}/fire. Claude has no idempotency key and the after-hours routine writes to customers, so a timeout, 408 or 5xx counts as started and is never sent again, on that account or another: no HTTP retry, no queue retry. Only a clear refusal (400, 401, 403, 404, 429) lets the next account go. The claim before the call compares last_started_at with the value read; when it fails, the whole job stops for that minute, because moving on to the next account would start two. HasClaudeRoutineWork may say yes when there is nothing, never no when customer-service-inbox-tool would list a chat to that routine: change the WaitsForAiku scopes or AnswerWhatsappAfterHours::answerable, which both use, not one side, and change it with the brief (the fast chat brief has the 10-minute limit and its hours). The key is encrypted, hidden, left out of the history, never flashed (Handler $dontFlash), never sent to the browser, and claude_routines stays under never in config/mcp_sql_tiers.php, with api_key under unrestricted_hidden_columns too: the routines' own bot users are unrestricted, so never alone does not stop them. On Mondays until 08:00 UTC the weekend's backlog is shared: accounts with helps_on_mondays join normal CS, only while it is on for some account, and claim_chats gives an hourly or early_sweep run at most ChatAiRun::MONDAY_MAX_CHATS. Keep that limit: taking turns alone does not share the work, the first run claims nearly all of it.
