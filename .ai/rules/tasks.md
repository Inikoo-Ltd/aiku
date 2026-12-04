---
paths:
  - 'app/Actions/Tasks/**'
---

# Tasks

## Task row buttons: allow-listed actions only, run with the presser's own permission (INI-662)
Raul, 4 Dec 2026. A staff task can carry data.row_actions: one line per record with a button the task's worker presses inside the task (RunStaffTaskRowAction). Only actions in RunStaffTaskRowAction::ACTIONS exist; never free HTML, JS or arbitrary routes. Each runs the record's own Action, after the same permission its page checks (cancel_pallet_return: fulfilment-shop.{id}.edit), under a lock on the task, once per row; the row keeps who and when, and the result is posted in the task thread. rowsFor reads the record's live state and shows a viewer without access only the stored reference. A new action needs: an ACTIONS entry (its text goes into the staff-task-write-tool description), record/refusal/run branches, record lookup in StaffTaskWriteTool::rowActions with the same access check, and a test of the refusal path.
