import Foundation
import Testing
@testable import Hiru

private actor ParityCalls {
    var leaves: [LeaveRequestBody] = []
    var ranges: [String] = []
    func leave(_ body: LeaveRequestBody) { leaves.append(body) }
    func range(_ from: String, _ to: String) { ranges.append("\(from)…\(to)") }
}

private let parityToday = ClockingMapper.date(fromISO: "2026-11-11T10:00:00+00:00")!

private func parityStatus() -> ClockingStatusResponse {
    ClockingStatusResponse(
        employee: .init(id: 5, name: "Artha", organisation: .init(id: 1, code: "aw", name: "AW UK")),
        timezone: "UTC",
        status: "clocked_out",
        since: nil,
        today: ClockingTimesheetResponse(date: "2026-11-11", firstClockIn: nil, lastClockOut: nil, workingSeconds: 0, breaksSeconds: 0),
        sessions: [],
        methods: ["qr_code"],
        code: nil,
        hasShifts: true,
        canEditNotes: true
    )
}

private func session(_ id: Int, open: Bool, status: String? = nil, inAt: String, outAt: String? = nil) -> ClockingSessionResponse {
    ClockingSessionResponse(
        id: id, sequence: id, isOpen: open, startsAt: inAt, endsAt: outAt, duration: nil,
        clockIn: ClockingRecordResponse(id: id * 10, clockedAt: inAt, type: "clocking-machine", isLate: false, notes: nil),
        clockOut: outAt.map { ClockingRecordResponse(id: id * 10 + 1, clockedAt: $0, type: "manual", isLate: false, notes: "Left early") },
        status: status
    )
}

private let dayTimesheet = ClockingTimesheetResponse(
    id: 7, date: "2026-11-03", firstClockIn: "2026-11-03T08:00:00+00:00", lastClockOut: "2026-11-03T16:30:00+00:00",
    workingSeconds: 30_600, breaksSeconds: 0,
    sessions: [session(1, open: false, status: "closed", inAt: "2026-11-03T08:00:00+00:00", outAt: "2026-11-03T16:30:00+00:00")],
    hasPendingAdjustment: false, clockInCount: 1, clockOutCount: 1, numberTimeTrackers: 1, numberOpenTimeTrackers: 0
)

private func clockingService(
    calls: ParityCalls = ParityCalls(),
    timesheets: [ClockingTimesheetResponse] = [dayTimesheet],
    shifts: Result<[ClockingShiftResponse], APIError> = .success([]),
    notes: APIError? = nil,
    qr: ClockingQrResponse? = nil,
    adjustment: APIError? = nil
) -> ClockingService {
    ClockingService(
        status: { parityStatus() },
        timesheets: { from, to in
            await calls.range(from, to)
            return ClockingTimesheetsResponse(from: from, to: to, timezone: "UTC", targetSeconds: nil, timesheets: timesheets.filter { $0.date >= from && $0.date <= to })
        },
        shifts: { try shifts.get() },
        clockByQr: { _ in
            guard let qr else { throw APIError.offline }
            return qr
        },
        requestAdjustment: { _, _ in
            throw adjustment ?? APIError.offline
        },
        updateNotes: { _, _ in
            if let notes { throw notes }
        }
    )
}

private let leaveOptions = [
    LeavesResponse.TypeOption(code: "holiday", label: "Holiday", category: "annual", maxDaysPerYear: 14, value: 1),
    LeavesResponse.TypeOption(code: "flexi", label: "Flexi", category: "annual", maxDaysPerYear: 2.5, value: 1),
]

private func leaveService(calls: ParityCalls, refuse: APIError? = nil) -> LeaveService {
    LeaveService(
        list: { _ in LeavesResponse(leaves: [], balance: nil, annualSubmittedDays: 2, annualRemainingAfterSubmission: 10, typeOptions: leaveOptions, holidays: [.init(date: "2026-12-25", label: "Christmas Day")]) },
        request: { body, _ in
            await calls.leave(body)
            if let refuse { throw refuse }
            return LeaveResponse(id: 1, type: body.type, typeLabel: nil, startDate: body.startDate, endDate: body.endDate, durationDays: 0.5, session: body.session, reason: nil, status: "pending", statusLabel: nil, rejectionReason: nil, approvalTotalSteps: 1, approvalCompletedSteps: 0, approverName: nil)
        }
    )
}

@MainActor
struct HiruParityTests {
    @Test("Server field errors go under their field, dotted keys included, and the rest goes to the alert")
    func fieldErrors() {
        let errors = HrFieldErrors(message: "Invalid", fields: ["attachments.0": "Too big", "start_date": "Pick a later day", "employee": "Not allowed"])

        #expect(errors.field("attachments") == "Too big")
        #expect(errors.field("start_date", "end_date") == "Pick a later day")
        #expect(errors.field("reason") == nil)
        #expect(errors.alertMessage(shownFields: ["attachments", "start_date"]) == "Not allowed")
        #expect(errors.alertMessage(shownFields: ["attachments", "start_date", "employee"]) == nil)
        #expect(HrFieldErrors(message: "").alertMessage(shownFields: []) == "Aiku did not accept this request.")
        #expect(HrFieldErrors(APIError.validation(message: "Bad", code: nil, fields: ["type": ["Choose one"]])).field("type") == "Choose one")
    }

    @Test("A half-day leave sends one day with its session, a full leave sends Full")
    func halfDayLeave() async throws {
        let calls = ParityCalls()
        let store = LeaveStore(service: leaveService(calls: calls), today: { "2026-11-11" })
        await store.load()

        _ = await store.request(type: "holiday", start: "2026-11-12", end: "2026-11-16", reason: "", isHalfDay: true, session: .afternoon)
        _ = await store.request(type: "holiday", start: "2026-11-12", end: "2026-11-13", reason: "", isHalfDay: false, session: .afternoon)

        let half = try #require(await calls.leaves.first)
        #expect(half.isHalfDay)
        #expect(half.session == "Afternoon")
        #expect(half.endDate == "2026-11-12")
        let full = try #require(await calls.leaves.last)
        #expect(!full.isHalfDay)
        #expect(full.session == "Full")
        #expect(full.endDate == "2026-11-13")
        #expect(LeaveCalculator.days(type: leaveOptions[0], start: "2026-11-12", end: "2026-11-16", holidays: [], isHalfDay: true) == 0.5)

        let encoder = JSONEncoder()
        encoder.keyEncodingStrategy = .convertToSnakeCase
        let json = try #require(try JSONSerialization.jsonObject(with: encoder.encode(half)) as? [String: Any])
        #expect(json["is_half_day"] as? Bool == true)
        #expect(json["session"] as? String == "Afternoon")
    }

    @Test("Leave checks are placed under their field, holidays are refused and a 422 keeps its fields")
    func leaveFieldErrors() async {
        let calls = ParityCalls()
        let store = LeaveStore(service: leaveService(calls: calls, refuse: .validation(message: "Too many days", code: nil, fields: ["duration_days": ["Too many days"]])), today: { "2026-11-11" })
        await store.load()

        #expect(store.validate(type: nil, start: "2026-11-12", end: "2026-11-12", reason: "")?.fields["type"] == "Choose a leave type")
        #expect(store.validate(type: "holiday", start: "2026-12-25", end: "2026-12-25", reason: "")?.fields["start_date"] == "Past days and public holidays can’t be chosen.")
        #expect(store.latestLeaveDate == "2028-11-11")

        let result = await store.request(type: "holiday", start: "2026-11-12", end: "2026-11-12", reason: "")
        #expect(result == .failure(LeaveFormError(message: "Too many days", fields: ["duration_days": "Too many days"])))
    }

    @Test("The leave form and list read like Android")
    func leaveTexts() throws {
        #expect(LeaveCalculator.maxDaysLabel(leaveOptions[0]) == "Maximum 14 days per year")
        #expect(LeaveCalculator.maxDaysLabel(leaveOptions[1]) == "Maximum 2.5 days per year")
        #expect(LeaveCalculator.maxDaysLabel(nil) == nil)
        #expect(LeaveCalculator.submittedLabel(submitted: 2, of: 12) == "2 of 12 days submitted")

        let json = ##"{"id":1,"type":"hd","type_label":"Half","type_color_hex":"#16A34A","start_date":"2026-11-12","end_date":"2026-11-12","duration_days":1,"is_half_day":true,"leave_type_value":0.5,"session":"Morning","status":"pending","status_label":"Pending","approval_total_steps":2,"approval_completed_steps":1}"##
        let decoder = JSONDecoder()
        decoder.keyDecodingStrategy = .convertFromSnakeCase
        let leave = try decoder.decode(LeaveResponse.self, from: Data(json.utf8))
        #expect(leave.isHalfDayDuration)
        #expect(leave.typeColorHex == "#16A34A")
    }

    @Test("A QR clocking at another office says so and keeps its working hours")
    func visitingClocking() async {
        let response = ClockingQrResponse(success: true, message: nil, machine: .init(id: 1, name: "Bali"), isVisiting: true, workingHours: .init(start: "08:00:00", end: nil, name: nil), clocking: .init(id: 3, clockedAt: "2026-11-11T09:00:00+00:00", type: "clock_in", isLate: false))
        let store = ClockingStore(service: clockingService(qr: response), clock: { parityToday })

        guard case .success(let event) = await store.clock(code: "abc") else {
            Issue.record("Expected a clocking")
            return
        }
        #expect(event.isVisiting)
        #expect(event.workingHours == nil)
    }

    @Test("A note that cannot be saved says whether the connection failed")
    func noteOutcomes() async {
        let event = ClockingEvent(time: 0, kind: .clockIn, clockingID: 4)
        #expect(await ClockingStore(service: clockingService(notes: .offline), clock: { parityToday }).saveNote("x", for: event) == .offline)
        #expect(await ClockingStore(service: clockingService(notes: .http(statusCode: 500)), clock: { parityToday }).saveNote("x", for: event) == .failed)
        #expect(ClockingNoteOutcome.offline.message == "No connection. The note was not saved.")
    }

    @Test("Each time tracker keeps the notes of its clock in and out")
    func trackerNotes() {
        let day = ClockingMapper.day(date: "2026-11-03", sessions: [session(1, open: false, inAt: "2026-11-03T08:00:00+00:00", outAt: "2026-11-03T16:30:00+00:00")], in: TimeZone(identifier: "UTC")!, isToday: false)
        #expect(day.trackers.first?.notes == ["Left early"])
        #expect(day.events.last?.typeSummary == "Out · Manual")
        #expect(day.events.first?.placeSummary == nil)
    }

    @Test("Only active shifts are offered, and a failed load can be tried again")
    func shifts() async {
        let list = [
            ClockingShiftResponse(id: 1, name: "Early", type: "shift", isActive: true),
            ClockingShiftResponse(id: 2, name: "Old", type: "shift", isActive: false),
            ClockingShiftResponse(id: 3, name: "Office", type: "regular", isActive: true),
        ]
        #expect(ClockingStore.activeShifts(list).map(\.scheduleID) == [1])

        let loaded = ClockingStore(service: clockingService(shifts: .success(list)), clock: { parityToday })
        await loaded.loadShifts()
        #expect(loaded.shiftsState == .loaded)
        #expect(loaded.shifts.map(\.name) == ["Early"])

        let failed = ClockingStore(service: clockingService(shifts: .failure(.offline)), clock: { parityToday })
        await failed.loadShifts()
        #expect(failed.shiftsState == .failed)
        failed.reset()
        #expect(failed.shiftsState == .idle)
    }

    @Test("The Clocking tab stays marked on every clocking screen")
    func tabMarking() {
        #expect(HiruTabs.highlighted(selected: .menu, topRoute: .timesheets) == .clocking)
        #expect(HiruTabs.highlighted(selected: .home, topRoute: .day(date: "2026-11-03")) == .clocking)
        #expect(HiruTabs.highlighted(selected: .inbox, topRoute: nil) == .inbox)
    }

    @Test("Calendar leave is painted by its session")
    func calendarFill() throws {
        func leave(session: String, value: Double, halfDay: Bool = false) -> CalendarResponse.Leave {
            CalendarResponse.Leave(id: 1, type: "x", typeLabel: "X", typeColorHex: "#16A34A", startDate: "2026-11-12", endDate: "2026-11-12", durationDays: 1, isHalfDay: halfDay, leaveTypeValue: value, session: session, status: "approved", statusLabel: "Approved")
        }
        #expect(CalendarText.fill(leave(session: "Full", value: 1)) == .full)
        #expect(CalendarText.fill(leave(session: "Morning", value: 1, halfDay: true)) == .morning)
        #expect(CalendarText.fill(leave(session: "Afternoon", value: 0.5)) == .afternoon)
        #expect(CalendarText.fill(leave(session: "Full", value: 0.5)) == .halfDay)
        #expect(CalendarText.halfDayLabel(leave(session: "Morning", value: 0.5)) == "Half day · Morning")
        #expect(CalendarText.leaveDetail(leave(session: "Afternoon", value: 0.5)) == "Half day · Afternoon · Thu 12 Nov 2026")
        #expect(CalendarText.isLight(0xFDE68A))
        #expect(!CalendarText.isLight(0x1E3A8A))
    }

    @Test("Day rows come from the server's per-day fields")
    func timesheetSummaries() {
        let open = ClockingTimesheetResponse(date: "2026-11-11", firstClockIn: "2026-11-11T08:00:00+00:00", lastClockOut: nil, workingSeconds: 3600, breaksSeconds: 0, sessions: [session(2, open: true, inAt: "2026-11-11T08:00:00+00:00")])
        let error = ClockingTimesheetResponse(date: "2026-11-04", firstClockIn: nil, lastClockOut: nil, workingSeconds: 0, breaksSeconds: 0, sessions: [session(3, open: false, status: "error", inAt: "2026-11-04T08:00:00+00:00", outAt: "2026-11-04T09:00:00+00:00")])
        let utc = TimeZone(identifier: "UTC")!

        #expect(ClockingMapper.timesheetStatus(open, today: "2026-11-11") == .open)
        #expect(ClockingMapper.timesheetStatus(open, today: "2026-11-12") == .error)
        #expect(ClockingMapper.timesheetStatus(error, today: "2026-11-11") == .error)
        let done = ClockingMapper.timesheetSummary(dayTimesheet, today: "2026-11-11", in: utc)
        #expect(done.status == .ok)
        #expect(done.clockingCount == 2)
        #expect(done.rangeLabel == "08:00 → 16:30")
        #expect(done.summary == "2 clockings · break —")
        #expect(ClockingMapper.timesheetSummary(open, today: "2026-11-11", in: utc).rangeLabel == "08:00 → now")
    }

    @Test("Any week or month is loaded on demand with its own range")
    func periodsLoadOnDemand() async {
        let calls = ParityCalls()
        let store = ClockingStore(service: clockingService(calls: calls), clock: { parityToday })
        await store.load()
        let lastWeek = ClockingPeriodKey.week(starting: "2026-11-02")
        let november = ClockingPeriodKey.month(CalendarMonth(year: 2026, month: 11))

        await store.loadPeriod(lastWeek)
        await store.loadPeriod(november)
        await store.loadPeriod(.week(starting: "2025-01-06"))

        #expect(store.thisWeekStart == "2026-11-09")
        #expect(store.thisMonth == CalendarMonth(year: 2026, month: 11))
        #expect(await calls.ranges.suffix(3) == ["2026-11-02…2026-11-08", "2026-11-01…2026-11-30", "2025-01-06…2025-01-12"])
        #expect(store.summaries(for: lastWeek)?.map(\.date) == ["2026-11-03"])
        #expect(store.workingSeconds(for: november) == 30_600)
        #expect(store.summaries(for: .week(starting: "2025-01-06")) == [])
    }

    @Test("A day loads by itself and offers a correction only within the last month")
    func dayLoadsItself() async {
        let calls = ParityCalls()
        let store = ClockingStore(service: clockingService(calls: calls), clock: { parityToday })

        await store.loadDay("2026-11-03")
        await store.loadDay("2026-11-05")

        #expect(await calls.ranges == ["2026-11-03…2026-11-03", "2026-11-05…2026-11-05"])
        #expect(store.dayTimesheets["2026-11-03"]?.clockInCount == 1)
        #expect(store.loadedDays.contains("2026-11-05"))
        #expect(store.dayTimesheets["2026-11-05"] == nil)
        #expect(store.canRequestCorrection(on: "2026-11-03"))
        #expect(!store.canRequestCorrection(on: "2026-11-05"))
        #expect(store.recordedDay(on: "2026-11-03")?.timesheetID == 7)
    }

    @Test("Overtime and adjustment refusals keep their field errors")
    func refusalsKeepFields() async {
        let refused = APIError.validation(message: "Bad date", code: nil, fields: ["requested_date": ["Bad date"]])
        #expect(OvertimeFormError(refused).fields == ["requested_date": "Bad date"])

        let store = ClockingStore(service: clockingService(adjustment: .validation(message: "Bad reason", code: nil, fields: ["reason": ["Bad reason"]])), clock: { parityToday })
        let result = await store.requestAdjustment(date: "2026-11-10", start: "08:00", end: nil, reason: "x")
        #expect(result == .failure(.refused(HrFieldErrors(message: "Bad reason", fields: ["reason": "Bad reason"]))))
    }

    @Test("Profile shows the clocking status and the location reads like Android")
    func profileAndLocation() async {
        let store = ClockingStore(service: clockingService(), clock: { parityToday })
        #expect(HiruHomeContent.profileClockingValue(store) == "—")
        await store.load()
        #expect(HiruHomeContent.profileClockingValue(store) == "Clocked out")

        #expect(ClockingCoordinate(latitude: 51.507222, longitude: -0.1275).label == "51.50722, -0.12750")
        #expect(ClockingCoordinate(latitude: 1, longitude: 2, accuracyMeters: 12).detail == "1.00000, 2.00000 · accurate to 12 m")
        #expect(LocationProvider.isRecent(parityToday.addingTimeInterval(-119), now: parityToday))
        #expect(!LocationProvider.isRecent(parityToday.addingTimeInterval(-121), now: parityToday))
    }
}
