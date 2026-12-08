<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 30 Dec 2023 15:00:18 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

use App\Actions\Helpers\Upload\UI\IndexRecentUploads;
use App\Actions\HumanResources\Calendar\IndexCalendars;
use App\Actions\HumanResources\Calendar\ShowCalendar;
use App\Actions\HumanResources\Clocking\UI\CreateClocking;
use App\Actions\HumanResources\Clocking\UI\EditClocking;
use App\Actions\HumanResources\Clocking\UI\IndexClockings;
use App\Actions\HumanResources\Clocking\UI\ShowClocking;
use App\Actions\HumanResources\ClockingMachine\ExportWorkplaces;
use App\Actions\HumanResources\ClockingMachine\UI\CreateClockingMachine;
use App\Actions\HumanResources\ClockingMachine\UI\EditClockingMachine;
use App\Actions\HumanResources\ClockingMachine\UI\EditClockingMachineQRCode;
use App\Actions\HumanResources\ClockingMachine\UI\IndexClockingMachines;
use App\Actions\HumanResources\ClockingMachine\UI\ShowClockingMachine;
use App\Actions\HumanResources\Employee\DownloadEmployeesTemplate;
use App\Actions\HumanResources\Employee\ExportEmployees;
use App\Actions\HumanResources\Employee\ExportEmployeeTimesheets;
use App\Actions\HumanResources\Employee\GeneratePinEmployee;
use App\Actions\HumanResources\Employee\RegenerateEmployeePin;
use App\Actions\HumanResources\Employee\GetEmployeesByBirthMonth;
use App\Actions\HumanResources\Employee\AdjustEmployeeLeaveBalance;
use App\Actions\HumanResources\Employee\GetEmployeeContract;
use App\Actions\HumanResources\Employee\UI\CreateEmployee;
use App\Actions\HumanResources\EmployeeContract\UI\CreateEmployeeContract;
use App\Actions\HumanResources\EmployeeContract\UI\EditEmployeeContract;
use App\Actions\HumanResources\EmployeeContract\UI\IndexEmployeeContracts;
use App\Actions\HumanResources\Employee\UI\EditEmployee;
use App\Actions\HumanResources\Employee\UI\IndexEmployees;
use App\Actions\HumanResources\Employee\UI\ShowEmployee;
use App\Actions\HumanResources\JobPosition\UI\IndexJobPositions;
use App\Actions\HumanResources\JobPosition\UI\ShowJobPosition;
use App\Actions\HumanResources\Timesheet\ExportTimesheetsByDate;
use App\Actions\HumanResources\Timesheet\ExportTimesheetsByEmployee;
use App\Actions\HumanResources\Timesheet\Pdf\PdfTimesheet;
use App\Actions\HumanResources\Timesheet\Pdf\PdfTimesheets;
use App\Actions\HumanResources\Timesheet\StoreManualTimesheet;
use App\Actions\HumanResources\Timesheet\UI\IndexTimesheets;
use App\Actions\HumanResources\Timesheet\UI\ShowTimesheet;
use App\Actions\HumanResources\Overtime\UI\IndexOvertime;
use App\Actions\HumanResources\Overtime\UI\IndexOvertimeTypes;
use App\Actions\HumanResources\Overtime\StoreOvertimeType;
use App\Actions\HumanResources\Overtime\UpdateOvertimeRequest;
use App\Actions\HumanResources\Overtime\UpdateOvertimeType;
use App\Actions\HumanResources\Overtime\DeleteOvertimeType;
use App\Actions\HumanResources\Workplace\UI\CreateWorkplace;
use App\Actions\HumanResources\Workplace\UI\EditWorkplace;
use App\Actions\HumanResources\Workplace\UI\IndexWorkplaces;
use App\Actions\HumanResources\Workplace\UI\ShowWorkplace;
use App\Actions\SysAdmin\User\UI\EditUser;
use App\Actions\SysAdmin\User\UI\ShowUser;
use App\Actions\HumanResources\StaffChat\UI\ShowStaffChatConversation;
use App\Actions\SysAdmin\UI\IndexStaffChatAnalytics;
use App\Actions\UI\HumanResources\ShowHumanResourcesDashboard;
use App\Actions\UI\HumanResources\ShowOrgChart;
use App\Actions\HumanResources\Leave\ApproveLeave;
use App\Actions\HumanResources\Leave\ExportCalendar;
use App\Actions\HumanResources\Leave\ExportLeaveReport;
use App\Actions\HumanResources\Leave\PrintCalendar;
use App\Actions\HumanResources\Overtime\ExportOvertimeReport;
use App\Actions\HumanResources\Leave\RejectLeave;
use App\Actions\HumanResources\Leave\UpdateLeave;
use App\Actions\HumanResources\Leave\DeleteLeave;
use App\Actions\HumanResources\AttendanceAdjustment\UI\IndexAttendanceAdjustmentsAdmin;
use App\Actions\HumanResources\AttendanceAdjustment\ApproveAttendanceAdjustment;
use App\Actions\HumanResources\AttendanceAdjustment\RejectAttendanceAdjustment;
use Illuminate\Support\Facades\Route;
use App\Actions\HumanResources\Overtime\DeleteOvertimeRequest;
use App\Actions\HumanResources\Overtime\ApproveOvertimeRequest;
use App\Actions\HumanResources\Overtime\RejectOvertimeRequest;
use App\Actions\HumanResources\Overtime\StoreOvertimeRequest;
use App\Actions\HumanResources\Overtime\UI\DashboardOvertime;
use App\Actions\HumanResources\EmployeeBulkEmail\DownloadEmployeeBulkEmailAttachment;
use App\Actions\HumanResources\EmployeeBulkEmail\SendEmployeeBulkEmail;
use App\Actions\HumanResources\EmployeeBulkEmail\UI\CreateEmployeeBulkEmail;
use App\Actions\HumanResources\EmployeeBulkEmail\UI\IndexEmployeeBulkEmails;
use App\Actions\HumanResources\EmployeeBulkEmail\UI\ShowEmployeeBulkEmail;
use App\Actions\HumanResources\Holiday\UI\IndexHolidays;
use App\Actions\HumanResources\Holiday\StoreHoliday;
use App\Actions\HumanResources\Holiday\UpdateHoliday;
use App\Actions\HumanResources\Holiday\DeleteHoliday;
use App\Actions\HumanResources\Holiday\GenerateNextYearHolidays;
use App\Actions\HumanResources\Holiday\ExportHolidays;
use App\Actions\HumanResources\HolidayYear\UI\IndexHolidayYears;
use App\Actions\HumanResources\HolidayYear\StoreHolidayYear;
use App\Actions\HumanResources\HolidayYear\UpdateHolidayYear;
use App\Actions\HumanResources\HolidayYear\ActivateHolidayYear;

Route::get('/', ShowHumanResourcesDashboard::class)->name('dashboard');
Route::get('/org-chart', ShowOrgChart::class)->name('org_chart');
Route::get('/staff-chat', [IndexStaffChatAnalytics::class, 'inOrganisation'])->name('staff_chat.index');
Route::get('/staff-chat/{staffConversation}', ShowStaffChatConversation::class)->name('staff_chat.show');
Route::get('/bulk-emails', IndexEmployeeBulkEmails::class)->name('bulk_emails.index');
Route::get('/bulk-emails/create', CreateEmployeeBulkEmail::class)->name('bulk_emails.create');
Route::post('/bulk-emails', SendEmployeeBulkEmail::class)->name('bulk_emails.store');
Route::get('/bulk-emails/{employeeBulkEmail}', ShowEmployeeBulkEmail::class)->name('bulk_emails.show')->whereNumber('employeeBulkEmail');
Route::get('/bulk-emails/{employeeBulkEmail}/attachments/{attachment}', DownloadEmployeeBulkEmailAttachment::class)->name('bulk_emails.attachments.download')->whereNumber(['employeeBulkEmail', 'attachment']);

Route::prefix('employees')->as('employees.')->group(function () {
    Route::get('', IndexEmployees::class)->name('index');
    Route::get('create', CreateEmployee::class)->name('create');
    Route::get('export', ExportEmployees::class)->name('export');
    Route::get('history-uploads', [IndexRecentUploads::class, 'inEmployee'])->name('history-uploads');
    Route::get('template', DownloadEmployeesTemplate::class)->name('uploads.templates');

    Route::prefix('{employee}')->group(function () {
        Route::get('', ShowEmployee::class)->name('show');
        Route::get('edit', EditEmployee::class)->name('edit');

        Route::get('pin', GeneratePinEmployee::class)->name('generate-pin');
        Route::post('pin/regenerate', RegenerateEmployeePin::class)->name('regenerate-pin');

        Route::as('show.')->group(function () {
            Route::get('/positions', [IndexJobPositions::class,'inEmployee'])->name('positions.index');
            Route::get('/users/{user:slug}', [ShowUser::class,'inEmployee'])->name('users.show');
            Route::get('/users/{user:slug}/edit', [EditUser::class,'inEmployee'])->name('users.edit');

            Route::get('/timesheets-pdf', [PdfTimesheet::class, 'inEmployee'])->name('timesheets.pdf');
            Route::get('timesheets', [IndexTimesheets::class,'inEmployee'])->name('timesheets.index');
            Route::get('timesheets/export', ExportEmployeeTimesheets::class)->name('timesheets.export');
            Route::get('timesheets/{timesheet}', [ShowTimesheet::class, 'inEmployee'])->name('timesheets.show');

            Route::get('contracts', IndexEmployeeContracts::class)->name('contracts.index');
            Route::get('contracts/create', CreateEmployeeContract::class)->name('contracts.create');
            Route::get('contracts/{contract}/edit', EditEmployeeContract::class)->name('contracts.edit');
        });
    });
});


Route::get('/covers', \App\Actions\HumanResources\Leave\UI\IndexLeaveCovers::class)->name('covers.index');

Route::get('/positions', IndexJobPositions::class)->name('job_positions.index');
Route::get('/positions/{jobPosition}', ShowJobPosition::class)->name('job_positions.show');


Route::get('/calendars', IndexCalendars::class)->name('calendars.index');
Route::get('/calendars/{calendar}', ShowCalendar::class)->name('calendars.show');
Route::get('/holidays', IndexHolidays::class)->name('holidays.index');
Route::get('/holidays/export', ExportHolidays::class)->name('holidays.export');
Route::post('/holidays', StoreHoliday::class)->name('holidays.store');
Route::post('/holidays/generate', GenerateNextYearHolidays::class)->name('holidays.generate');
Route::patch('/holidays/{holiday}', UpdateHoliday::class)->name('holidays.update');
Route::delete('/holidays/{holiday}', DeleteHoliday::class)->name('holidays.delete');

Route::get('/holiday-years', IndexHolidayYears::class)->name('holiday_years.index');
Route::post('/holiday-years', StoreHolidayYear::class)->name('holiday_years.store');
Route::patch('/holiday-years/{holidayYear}', UpdateHolidayYear::class)->name('holiday_years.update');
Route::patch('/holiday-years/{holidayYear}/activate', ActivateHolidayYear::class)->name('holiday_years.activate');

Route::get('/timesheets', IndexTimesheets::class)->name('timesheets.index');
Route::post('/timesheets', StoreManualTimesheet::class)->name('timesheets.store');
Route::get('/timesheets-export', PdfTimesheets::class)->name('timesheets.export');
Route::get('/timesheets/export/by-date', ExportTimesheetsByDate::class)->name('timesheets.export_by_date');
Route::get('/timesheets/export/by-employee', ExportTimesheetsByEmployee::class)->name('timesheets.export_by_employee');
Route::get('/timesheets/{timesheet}', ShowTimesheet::class)->name('timesheets.show');

Route::get('/workplaces', IndexWorkplaces::class)->name('workplaces.index');
Route::get('/workplaces/create', CreateWorkplace::class)->name('workplaces.create');
Route::get('/workplaces/export', ExportWorkplaces::class)->name('workplaces.export');
Route::get('/workplaces/{workplace}', ShowWorkplace::class)->name('workplaces.show');
Route::get('/workplaces/{workplace}/edit', EditWorkplace::class)->name('workplaces.edit');

Route::scopeBindings()->group(function () {
    Route::get('/clocking-machines/{clockingMachine}/clockings', [IndexClockings::class, 'inClockingMachine'])->name('clocking_machines.clockings.index');
    Route::get('/clocking-machines/{clockingMachine}/clockings/{clocking}', [ShowClocking::class, 'inClockingMachine'])->name('clocking_machines.show.clockings.show');
    Route::get('/clocking-machines/{clockingMachine}/clockings/{clocking}/edit', [EditClocking::class, 'inClockingMachine'])->name('clocking_machines.show.clockings.edit');

    Route::get('/workplaces/{workplace}/clocking-machines', IndexClockingMachines::class)->name('workplaces.show.clocking_machines.index');
    Route::get('/workplaces/{workplace}/clocking-machines/create', CreateClockingMachine::class)->name('workplaces.show.clocking_machines.create');
    Route::get('/workplaces/{workplace}/clocking-machines/{clockingMachine}', [ShowClockingMachine::class, 'inWorkplace'])->name('workplaces.show.clocking_machines.show');
    Route::get('/workplaces/{workplace}/clocking-machines/{clockingMachine}/edit', [EditClockingMachine::class, 'inWorkplace'])->name('workplaces.show.clocking_machines.edit');

    Route::get('/workplaces/{workplace}/clocking-machines/{clockingMachine}/clockings', [IndexClockings::class, 'inWorkplaceInClockingMachine'])->name('workplaces.show.clocking_machines.show.clockings.index');
    Route::get('/workplaces/{workplace}/clocking-machines/{clockingMachine}/clockings/create', [CreateClocking::class, 'inWorkplaceInClockingMachine'])->name('workplaces.show.clocking_machines.show.clockings.create');
    Route::get('/workplaces/{workplace}/clocking-machines/{clockingMachine}/clockings/{clocking}/edit', [EditClocking::class, 'inWorkplaceInClockingMachine'])->name('workplaces.show.clocking_machines.show.clockings.edit');
    Route::get('/workplaces/{workplace}/clocking-machines/{clockingMachine}/clockings/{clocking}', [ShowClocking::class, 'inWorkplaceInClockingMachine'])->name('workplaces.show.clocking_machines.show.clockings.show');

    Route::get('/workplaces/{workplace}/clockings', [IndexClockings::class, 'inWorkplace'])->name('workplaces.show.clockings.index');
    Route::get('/workplaces/{workplace}/clockings/{clocking}', [ShowClocking::class, 'inWorkplace'])->name('workplaces.show.clockings.show');
    Route::get('/workplaces/{workplace}/clockings/{clocking}/edit', [EditClocking::class, 'inWorkplace'])->name('workplaces.show.clockings.edit');
});

Route::prefix('clocking-machines')->as('clocking_machines.')->group(function () {
    Route::get('', [IndexClockingMachines::class, 'inOrganisation'])->name('index');
    Route::get('create', [CreateClockingMachine::class, 'inOrganisation'])->name('create');
    Route::get('{clockingMachine}', [ShowClockingMachine::class,'inOrganisation'])->name('show');
    Route::get('{clockingMachine}/edit', EditClockingMachine::class)->name('edit');
    Route::get('{clockingMachine}/qr-codes/{clockingMachineQRCode:id}/edit', EditClockingMachineQRCode::class)->name('show.qr_codes.edit');
});

Route::get('/clocking', [IndexClockings::class, 'inOrganisation'])->name('clockings.index');
Route::get('/clocking/{clocking}', [ShowClocking::class, 'inOrganisation'])->name('clockings.show');
Route::get('/clocking/{clocking}/edit', [EditClocking::class, 'inOrganisation'])->name('clockings.edit');

Route::get('/overtime/dashboard', DashboardOvertime::class)->name('overtime.dashboard');
Route::get('/overtime', IndexOvertime::class)->name('overtime.index');
Route::get('/overtime/export', [ExportOvertimeReport::class, 'asController'])->name('overtime.export');
Route::get('/overtime/report', [\App\Actions\HumanResources\Overtime\UI\ShowOvertimeReport::class, 'asController'])->name('overtime.report');
Route::post('/overtime-requests', StoreOvertimeRequest::class)->name('overtime_requests.store');
Route::patch('/overtime-requests/{overtimeRequest}/update', UpdateOvertimeRequest::class)->name('overtime_requests.update');
Route::patch('/overtime-requests/{overtimeRequest}/approve', ApproveOvertimeRequest::class)->name('overtime_requests.approve');
Route::patch('/overtime-requests/{overtimeRequest}/reject', RejectOvertimeRequest::class)->name('overtime_requests.reject');
Route::delete('/overtime-requests/{overtimeRequest}', DeleteOvertimeRequest::class)->name('overtime_requests.delete');
Route::get('/overtime-types', IndexOvertimeTypes::class)->name('overtime_types.index');
Route::post('/overtime-types/store', StoreOvertimeType::class)->name('overtime_types.store');
Route::patch('/overtime-types/{overtimeType}', UpdateOvertimeType::class)->name('overtime_types.update');
Route::delete('/overtime-types/{overtimeType}', DeleteOvertimeType::class)->name('overtime_types.delete');


Route::prefix('leaves')->as('leaves.')->group(function () {
    Route::get('dashboard', \App\Actions\HumanResources\Leave\UI\DashboardLeave::class)->name('dashboard');
    Route::get('dashboard/pdf', [\App\Actions\HumanResources\Leave\PdfLeaveDashboard::class, 'asController'])->name('dashboard.pdf');
    Route::get('', \App\Actions\HumanResources\Leave\UI\IndexLeavesAdmin::class)->name('index');
    Route::get('report', [\App\Actions\HumanResources\Leave\UI\ShowLeaveReport::class, 'asController'])->name('report');
    Route::get('types', \App\Actions\HumanResources\Leave\UI\IndexLeaveTypes::class)->name('types.index');
    Route::post('types/store', \App\Actions\HumanResources\Leave\StoreLeaveType::class)->name('types.store');
    Route::patch('types/{leaveType}', \App\Actions\HumanResources\Leave\UpdateLeaveType::class)->name('types.update');
    Route::delete('types/{leaveType}', \App\Actions\HumanResources\Leave\DeleteLeaveType::class)->name('types.delete');
    Route::get('export', [ExportLeaveReport::class, 'asController'])->name('export');
    Route::get('export/calendar', [ExportCalendar::class, 'asController'])->name('export.calendar');
    Route::get('print', [PrintCalendar::class, 'asController'])->name('print');
    Route::post('employees/{employee:id}', \App\Actions\HumanResources\Leave\StoreEmployeeLeave::class)->name('store');
    Route::post('{leave}/approve', ApproveLeave::class)->name('approve');
    Route::post('{leave}/reject', RejectLeave::class)->name('reject');
    Route::patch('{leave}/admin', UpdateLeave::class)->name('admin.update');
    Route::patch('{leave}/cover', \App\Actions\HumanResources\Leave\UpdateLeaveCover::class)->name('cover.update');
    Route::delete('{leave}', DeleteLeave::class)->name('delete');
});

Route::prefix('leave_approvers')->as('leave_approvers.')->group(function () {
    Route::get('', \App\Actions\HumanResources\Leave\UI\IndexLeaveApprovers::class)->name('index');
    Route::post('', \App\Actions\HumanResources\Leave\StoreLeaveApprover::class)->name('store');
    Route::delete('{leaveApprover}', \App\Actions\HumanResources\Leave\DeleteLeaveApprover::class)->name('delete');
});

Route::prefix('restricted-periods')->as('restricted_periods.')->group(function () {
    Route::get('', \App\Actions\HumanResources\RestrictedPeriods\IndexRestrictedPeriods::class)->name('index');
    Route::post('', \App\Actions\HumanResources\RestrictedPeriods\StoreRestrictedPeriod::class)->name('store');
    Route::patch('{restrictedPeriod}', \App\Actions\HumanResources\RestrictedPeriods\UpdateRestrictedPeriod::class)->name('update');
    Route::delete('{restrictedPeriod}', \App\Actions\HumanResources\RestrictedPeriods\DeleteRestrictedPeriod::class)->name('delete');
    Route::post('{restrictedPeriod}/targets', \App\Actions\HumanResources\RestrictedPeriods\StoreRestrictedPeriodTarget::class)->name('targets.store');
    Route::delete('{restrictedPeriod}/targets/{restrictedPeriodTarget}', \App\Actions\HumanResources\RestrictedPeriods\DeleteRestrictedPeriodTarget::class)->name('targets.delete');
    Route::post('exceptions', \App\Actions\HumanResources\RestrictedPeriods\StoreRestrictedException::class)->name('exceptions.store');
});

Route::prefix('leave-concurrency-rules')->as('leave_concurrency_rules.')->group(function () {
    Route::get('', \App\Actions\HumanResources\Concurrency\IndexLeaveConcurrencyRules::class)->name('index');
    Route::post('', \App\Actions\HumanResources\Concurrency\StoreLeaveConcurrencyRule::class)->name('store');
    Route::patch('{leaveConcurrencyRule}', \App\Actions\HumanResources\Concurrency\UpdateLeaveConcurrencyRule::class)->name('update');
    Route::delete('{leaveConcurrencyRule}', \App\Actions\HumanResources\Concurrency\DeleteLeaveConcurrencyRule::class)->name('delete');
    Route::post('{leaveConcurrencyRule}/targets', \App\Actions\HumanResources\Concurrency\StoreLeaveConcurrencyTarget::class)->name('targets.store');
    Route::delete('{leaveConcurrencyRule}/targets/{leaveConcurrencyTarget}', \App\Actions\HumanResources\Concurrency\DeleteLeaveConcurrencyTarget::class)->name('targets.delete');
});

Route::prefix('adjustments')->as('adjustments.')->group(function () {
    Route::get('dashboard', \App\Actions\HumanResources\AttendanceAdjustment\UI\DashboardAdjustments::class)->name('dashboard');
    Route::get('', IndexAttendanceAdjustmentsAdmin::class)->name('index');
    Route::post('{adjustment}/approve', ApproveAttendanceAdjustment::class)->name('approve');
    Route::post('{adjustment}/reject', RejectAttendanceAdjustment::class)->name('reject');
});

Route::prefix('analytics')->as('analytics.')->group(function () {
    Route::get('', \App\Actions\HumanResources\EmployeeAnalytics\UI\IndexEmployeeAnalytics::class)->name('index');
    Route::get('employees/{employee}', \App\Actions\HumanResources\EmployeeAnalytics\UI\ShowEmployeeAnalytics::class)->name('show');
});

Route::prefix('shift-schedules')->as('shift_schedules.')->group(function () {
    Route::get('', \App\Actions\HumanResources\WorkSchedule\IndexWorkSchedules::class)->name('index');
    Route::post('', \App\Actions\HumanResources\WorkSchedule\StoreWorkSchedule::class)->name('store');
    Route::get('{workSchedule}/edit', \App\Actions\HumanResources\WorkSchedule\EditWorkSchedule::class)->name('edit');
    Route::patch('{workSchedule}', \App\Actions\HumanResources\WorkSchedule\UpdateWorkSchedule::class)->name('update');
    Route::delete('{workSchedule}', \App\Actions\HumanResources\WorkSchedule\DeleteWorkSchedule::class)->name('delete');
});

Route::prefix('employees')->as('employees.')->group(function () {
    Route::get('birthdays', GetEmployeesByBirthMonth::class)->name('birthdays');
    Route::patch('{employee}/adjust-leave', AdjustEmployeeLeaveBalance::class)->name('adjust-leave');
    Route::get('{employee}/contract', GetEmployeeContract::class)->name('contract');
});
