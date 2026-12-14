---
paths:
  - 'app/Actions/Tasks/**'
---

# Tasks

## Task row buttons: allow-listed actions only, run with the presser's own permission (INI-662)
Raul, 4 Dec 2026. A staff task can carry data.row_actions: one line per record with a button the task's worker presses inside the task (RunStaffTaskRowAction). Only actions in RunStaffTaskRowAction::ACTIONS exist; never free HTML, JS or arbitrary routes. Each runs the record's own Action, after the same permission its page checks (cancel_pallet_return: fulfilment-shop.{id}.edit), under a lock on the task, once per row; the row keeps who and when, and the result is posted in the task thread. rowsFor reads the record's live state and shows a viewer without access only the stored reference. A new action needs: an ACTIONS entry (its text goes into the staff-task-write-tool description), record/refusal/run branches, record lookup in StaffTaskWriteTool::rowActions with the same access check, and a test of the refusal path.

## Quiet and unclaimed tasks: one morning Verba nudge, never per-task notifications (HELP-5256)
Raul, 13 Dec 2026. A director holding pseudo supervisor positions in every SK department got ~1,100 "Nobody has picked up" notifications a month, 77% at night or weekends. Quiet (48h) and unclaimed department tasks now reach people only through SendMorningTaskNudges: one silent (not is_important) Verba DM from Aiku at 8:00 on weekdays in the person's time zone, at most MAX_TASKS lines (overdue, due today, quiet, then oldest unclaimed), nothing when empty, once a day (Cache key). NudgeStaleStaffTasks is deleted: do not bring back a notification per quiet or unclaimed task. Reminders about unclaimed work go to StaffTask::departmentReminderSupervisors (employed in the position; pseudo holders only when nobody is employed in it). RemindStaffTaskDueDates still notifies, but only inside StaffTask::isWithinReminderHours (Mon-Fri 8-18 local).
