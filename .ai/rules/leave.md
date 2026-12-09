---
paths:
  - 'app/Actions/HumanResources/Leave/**'
---

# Leave

## Leave approvers are per department; every approver check about one request goes through forDepartment
HELP-5158 (9 Dec 2026). leave_approvers.department (EmployeeDepartmentEnum, the HR column employees.department) null = approver of every department, set = that department only. Any check "may this user decide, edit or read this leave / its attachments" uses LeaveApprover::forDepartment($leave->employee?->department); an org-wide "is an approver" check is only for opening the page (IndexLeavesAdmin limits the list to the approver's departments when they have no HR rights). Who is told about a pending request is Leave::approversToAsk(): the department's approvers at the level it waits on, and the every-department ones only when there is none, they are on approved leave today, or the request is their own. Every-department approvers can still decide any request. Requests are sent through LeaveRequestedNotification::sendToApprovers (UserNotificationEnum::LEAVE_REQUEST), from StoreLeave and from ApproveLeave when a next level remains. An approver without HR view gets the Leave Requests menu entry (WithLayoutNavigation), so Store/DeleteLeaveApprover flush that user's menu (BreakUserUiProps).
