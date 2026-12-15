---
paths:
  - 'app/Actions/HumanResources/Leave/**'
---

# Leave

## Leave approvers are per department; every approver check about one request goes through forDepartment
HELP-5158 (9 Dec 2026). leave_approvers.department (EmployeeDepartmentEnum, the HR column employees.department) null = approver of every department, set = that department only. Any check "may this user decide, edit or read this leave / its attachments" uses LeaveApprover::forDepartment($leave->employee?->department); an org-wide "is an approver" check is only for opening the page (IndexLeavesAdmin limits the list to the approver's departments when they have no HR rights). Who is told about a pending request is Leave::approversToAsk(): the department's approvers of the level asked (see the HELP-5240 section), and the every-department ones of that level only when it has none of the department. Every-department approvers can still decide any request. Requests are sent through LeaveRequestedNotification::sendToApprovers (UserNotificationEnum::LEAVE_REQUEST) from StoreLeave. An approver without HR view gets the Leave Requests menu entry (WithLayoutNavigation), so Store/DeleteLeaveApprover flush that user's menu (BreakUserUiProps).

## One approval settles a leave; levels are the order approvers are asked in, not steps
HELP-5240 (14 Dec 2026). sequence_number is a backup order: any active approver of the department approves or rejects a pending leave at once, from any level, and ApproveLeave never waits for a second level. Leave::approversToAsk() asks the lowest level that has someone who is not the requester and not on approved leave today, so a higher level is told only when the levels before it have nobody. Nobody decides their own request but an organisation admin (Leave::approvalLevelForUser). The reason on StoreLeave is an optional note.

## Approvers edit pending and approved leave; rejected leave is never edited
HELP-5263 (14 Dec 2026). UpdateLeave on grp.org.hr.leaves.admin.update accepts a PENDING or APPROVED leave from an active approver of its department (forDepartment); an approved one is changed in place with no new approval, and handleAdminUpdate counts its balance again (previous and current balance). REJECTED is refused. The employee's own route stays pending medical leave only. Cancelling an approved leave is DeleteLeave (HR edit), which returns the days to the balance. The leave dashboard (DashboardLeave::canEditLeave) and every Leave Requests row (IndexLeavesAdmin::canEditLeave) send can_edit per leave by that same rule, never a page-wide approver flag: an approver with HR access sees other departments' leave but must not get Edit on it. The dashboard also sends can_delete; its Edit opens Leave Requests with ?edit=<id>, which LeaveAdmin opens on mount and then strips from the URL.
