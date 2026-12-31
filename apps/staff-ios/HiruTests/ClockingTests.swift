import CoreImage
import Foundation
import os
import Testing
import UIKit
@testable import Hiru

private actor ClockingCalls {
    var qrRequests: [ClockingQrRequest] = []
    var adjustments: [ClockingAdjustmentRequestBody] = []
    var notes: [(Int, String?)] = []
    var timesheetRanges: [(String, String)] = []

    func recordQr(_ request: ClockingQrRequest) { qrRequests.append(request) }
    func recordAdjustment(_ body: ClockingAdjustmentRequestBody) { adjustments.append(body) }
    func recordNotes(_ id: Int, _ notes: String?) { self.notes.append((id, notes)) }
    func recordRange(_ from: String, _ to: String) { timesheetRanges.append((from, to)) }
}

private func record(_ id: Int, _ time: String, notes: String? = nil, place: String? = "Main Warehouse") -> ClockingRecordResponse {
    ClockingRecordResponse(id: id, clockedAt: time, type: "clocking-machine", isLate: false, notes: notes, workplace: place.map { .init(id: 1, name: $0) })
}

private let todaySessions = [
    ClockingSessionResponse(id: 1, sequence: 1, isOpen: false, startsAt: nil, endsAt: nil, duration: nil, clockIn: record(10, "2026-11-11T08:02:14+00:00"), clockOut: record(11, "2026-11-11T12:30:05+00:00", place: "Goods-in door")),
    ClockingSessionResponse(id: 2, sequence: 2, isOpen: true, startsAt: nil, endsAt: nil, duration: nil, clockIn: record(12, "2026-11-11T13:01:40+00:00"), clockOut: nil),
]

private func status(sessions: [ClockingSessionResponse] = todaySessions, methods: [String] = ["qr_code", "pin"], code: String? = "4829", hasShifts: Bool = false, date: String = "2026-11-11") -> ClockingStatusResponse {
    ClockingStatusResponse(
        employee: .init(id: 5, name: "Artha", organisation: .init(id: 1, code: "aw", name: "AW UK")),
        timezone: "Europe/London",
        status: "clocked_in",
        since: nil,
        today: ClockingTimesheetResponse(date: date, firstClockIn: nil, lastClockOut: nil, workingSeconds: 0, breaksSeconds: 0),
        sessions: sessions,
        methods: methods,
        code: code,
        hasShifts: hasShifts,
        canEditNotes: true
    )
}

private let pastTimesheets = ClockingTimesheetsResponse(
    from: "2026-10-15",
    to: "2026-11-11",
    timezone: "Europe/London",
    targetSeconds: nil,
    timesheets: [
        ClockingTimesheetResponse(id: 1, date: "2026-11-05", firstClockIn: nil, lastClockOut: nil, workingSeconds: 0, breaksSeconds: 0, sessions: [
            ClockingSessionResponse(id: 3, sequence: 1, isOpen: true, startsAt: nil, endsAt: nil, duration: nil, clockIn: record(20, "2026-11-05T08:05:00+00:00"), clockOut: nil),
        ]),
        ClockingTimesheetResponse(id: 2, date: "2026-11-03", firstClockIn: nil, lastClockOut: nil, workingSeconds: 0, breaksSeconds: 0, sessions: [
            ClockingSessionResponse(id: 4, sequence: 1, isOpen: false, startsAt: nil, endsAt: nil, duration: nil, clockIn: record(21, "2026-11-03T08:00:00+00:00"), clockOut: record(22, "2026-11-03T16:30:00+00:00")),
        ]),
        ClockingTimesheetResponse(id: 3, date: "2026-11-11", firstClockIn: nil, lastClockOut: nil, workingSeconds: 0, breaksSeconds: 0, sessions: todaySessions),
    ]
)

private func service(
    calls: ClockingCalls = ClockingCalls(),
    status statusResult: Result<ClockingStatusResponse, APIError> = .success(status()),
    qr: Result<ClockingQrResponse, APIError> = .failure(.offline),
    adjustment: APIError? = nil
) -> ClockingService {
    ClockingService(
        status: { try statusResult.get() },
        timesheets: { from, to in
            await calls.recordRange(from, to)
            return pastTimesheets
        },
        shifts: { [ClockingShiftResponse(id: 9, name: "Early shift", type: "shift", isActive: true)] },
        clockByQr: { request in
            await calls.recordQr(request)
            return try qr.get()
        },
        requestAdjustment: { body, _ in
            await calls.recordAdjustment(body)
            if let adjustment { throw adjustment }
            return ClockingAdjustmentResponse(id: 50, date: body.date, timesheetId: body.timesheetId, originalStartTimeLocal: nil, originalEndTimeLocal: nil, requestedStartTimeLocal: body.requestedStartAt, requestedEndTimeLocal: body.requestedEndAt, reason: body.reason, status: "pending", statusLabel: "Pending", approvalComment: nil)
        },
        adjustments: { _ in ClockingAdjustmentsResponse(adjustments: [ClockingAdjustmentResponse(id: 40, date: "2026-11-03", timesheetId: 2, originalStartTimeLocal: "08:00", originalEndTimeLocal: "16:30", requestedStartTimeLocal: nil, requestedEndTimeLocal: "17:00", reason: "Stayed late", status: "pending", statusLabel: "Pending", approvalComment: nil)]) },
        updateNotes: { id, notes in await calls.recordNotes(id, notes) }
    )
}

private let nowAt1415 = ClockingMapper.date(fromISO: "2026-11-11T14:15:40+00:00")!

@MainActor
struct ClockingTests {
    @Test("Timesheets decode the statistics, the target and a pending correction, and an empty statistics list is ignored")
    func timesheetStatisticsDecode() throws {
        let json = ##"{"data":{"from":"2026-11-02","to":"2026-11-08","timezone":"Europe/London","target_seconds":135000,"statistics":{"on_time":3,"late_clock_in":1,"early_clock_out":0,"no_clock_out":1,"invalid":0,"absent":0,"total":5},"timesheets":[{"id":2,"date":"2026-11-03","working_seconds":0,"breaks_seconds":0,"has_pending_adjustment":true,"sessions":[]}]}}"##
        let empty = ##"{"data":{"from":"2026-11-02","to":"2026-11-08","timezone":"Europe/London","statistics":[],"timesheets":[]}}"##
        let decoder = JSONDecoder()
        decoder.keyDecodingStrategy = .convertFromSnakeCase

        let week = try decoder.decode(DataEnvelope<ClockingTimesheetsResponse>.self, from: Data(json.utf8)).value
        let none = try decoder.decode(DataEnvelope<ClockingTimesheetsResponse>.self, from: Data(empty.utf8)).value

        #expect(week.targetSeconds == 135000)
        #expect(week.statistics?.onTime == 3)
        #expect(week.statistics?.noClockOut == 1)
        #expect(week.statistics?.total == 5)
        #expect(week.timesheets.first?.hasPendingAdjustment == true)
        #expect(none.statistics == nil)
    }

    @Test("Durations read as hours and two-digit minutes")
    func durationsAreFormatted() {
        #expect(ClockingFormat.duration(ClockingFormat.seconds(4, 27, 51)) == "4h 27m")
        #expect(ClockingFormat.duration(ClockingFormat.seconds(0, 31, 35)) == "31m")
        #expect(ClockingFormat.time(ClockingFormat.seconds(8, 2, 14)) == "08:02:14")
    }

    @Test("Adjustment times must be valid 24-hour times")
    func timesAreParsed() {
        #expect(ClockingFormat.parseTime("16:30") == ClockingFormat.seconds(16, 30))
        #expect(ClockingFormat.parseTime("24:00") == nil)
        #expect(ClockingFormat.parseTime("late") == nil)
    }

    @Test("Clocking times are read in the organisation's timezone")
    func timesUseTheOrganisationTimezone() {
        let jakarta = TimeZone(identifier: "Asia/Jakarta")!

        #expect(ClockingMapper.secondsSinceMidnight("2026-11-11T08:02:14+00:00", in: jakarta) == ClockingFormat.seconds(15, 2, 14))
        #expect(ClockingMapper.secondsSinceMidnight("2026-11-11T15:02:14+07:00", in: jakarta) == ClockingFormat.seconds(15, 2, 14))
        #expect(ClockingMapper.secondsSinceMidnight(nil, in: jakarta) == nil)
    }

    @Test("Sessions become in and out clockings with their place and id")
    func sessionsBecomeEvents() {
        let day = ClockingMapper.day(date: "2026-11-11", sessions: todaySessions, in: TimeZone(identifier: "UTC")!, isToday: true)

        #expect(day.events.map(\.kind) == [.clockIn, .clockOut, .clockIn])
        #expect(day.events[1].place == "Goods-in door")
        #expect(day.events[0].clockingID == 10)
        #expect(day.title == "Wed 11 Nov 2026")
        #expect(day.isClockedIn)
    }

    @Test("Methods map from the API names and unknown ones are dropped")
    func methodsMap() {
        #expect(["qr_code", "pin", "barcode", "camera_qr", "nfc"].compactMap(ClockingMapper.method) == [.qrCode, .pin, .barcode, .cameraQr])
    }

    @Test("Weeks group days from Monday with readable labels")
    func weeksGroupFromMonday() {
        #expect(ClockingMapper.weekStart(of: "2026-11-11") == "2026-11-09")
        #expect(ClockingMapper.weekStart(of: "2026-11-09") == "2026-11-09")
        #expect(ClockingMapper.weekRange(start: "2026-11-09") == "09 – 15 Nov 2026")
        #expect(ClockingMapper.weekRange(start: "2026-10-26") == "26 Oct – 01 Nov 2026")
        #expect(ClockingMapper.weekLabel(start: "2026-11-02", thisWeekStart: "2026-11-09") == "Last week")
        #expect(ClockingMapper.weekLabel(start: "2026-10-26", thisWeekStart: "2026-11-09") == "2 weeks ago")
    }

    @Test("Loading fills today, the methods, the code and four weeks of history")
    func loadingFillsTheStore() async throws {
        let calls = ClockingCalls()
        let store = ClockingStore(service: service(calls: calls), clock: { nowAt1415 })

        await store.load()

        #expect(store.hasLoaded)
        #expect(store.isClockedIn)
        #expect(store.enabledMethods == [.qrCode, .pin])
        #expect(store.pin == "4829")
        #expect(store.employeeName == "Artha")
        #expect(store.statusSince == "Since: 13:01:40")
        #expect(store.pastDays.map(\.date) == ["2026-11-05", "2026-11-03"])
        #expect(store.day(for: "2026-11-05").status == .error)
        #expect(store.adjustmentDay.date == "2026-11-05")
        let range = try #require(await calls.timesheetRanges.first)
        #expect(range.0 == "2026-10-15")
        #expect(range.1 == "2026-11-11")
        #expect(store.weeks.first?.label == "This week")
        #expect(store.weeks.first?.days.first?.isToday == true)
    }

    @Test("Home shows the live clocking status, and sign out forgets it")
    func homeAndMenuShowTheLiveStatus() async {
        let store = ClockingStore(service: service(), clock: { nowAt1415 })
        #expect(HiruHomeContent.clockStatus(store) == nil)
        #expect(HiruHomeContent.items(clocking: store).first?.subtitle == nil)
        #expect(HiruHomeContent.weekTotal(store) == nil)

        await store.load()

        #expect(HiruHomeContent.clockStatus(store) == HiruClockStatus(title: "Clocked in · 5h 41m", detail: "Since 13:01 · AW UK", isClockedIn: true))
        #expect(HiruHomeContent.items(clocking: store).first?.subtitle == "Clocked in since 13:01")
        #expect(HiruHomeContent.items(clocking: store).first?.isClockedIn == true)
        #expect(HiruHomeContent.weekTotal(store) == "5h 41m")

        store.reset()

        #expect(HiruHomeContent.clockStatus(store) == nil)
        #expect(store.employeeName == nil)
        #expect(store.pin == nil)
        #expect(store.isClockedIn == false)
    }

    @Test("The organisation's timezone from clocking is handed to the lists, and sign out forgets it")
    func publishesTheOrganisationTimeZone() async {
        let published = OSAllocatedUnfairLock<[TimeZone?]>(initialState: [])
        let store = ClockingStore(service: service(), clock: { nowAt1415 }, publishTimeZone: { zone in published.withLock { $0.append(zone) } })

        await store.load()
        store.reset()

        #expect(published.withLock { $0 } == [TimeZone(identifier: "Europe/London"), nil])
    }

    @Test func onlyAQrCodeAikuRefusesIsARejectedClockingScan() {
        #expect(ClockingStore.isRefusal(APIError.validation(message: "This QR code is not valid.", code: nil)))
        #expect(ClockingStore.isRefusal(APIError.rejected(message: "This QR code has expired.")))
        #expect(!ClockingStore.isRefusal(APIError.http(statusCode: 500)))
        #expect(!ClockingStore.isRefusal(APIError.offline))
    }

    @Test("Clocked out shows the last clock out, none today, or that the status is unavailable")
    func clockedOutSummary() async {
        let out = ClockingStore(service: service(status: .success(status(sessions: [todaySessions[0]]))), clock: { nowAt1415 })
        await out.load()
        #expect(HiruHomeContent.clockStatus(out) == HiruClockStatus(title: "Clocked out", detail: "Last clock out 12:30", isClockedIn: false))
        #expect(HiruHomeContent.items(clocking: out).first?.subtitle == "Clocked out")
        #expect(HiruHomeContent.items(clocking: out).first?.isClockedIn == false)

        let none = ClockingStore(service: service(status: .success(status(sessions: []))), clock: { nowAt1415 })
        await none.load()
        #expect(HiruHomeContent.clockStatus(none)?.detail == "No clocking today")

        let failed = ClockingStore(service: service(status: .failure(.offline)), clock: { nowAt1415 })
        await failed.load()
        #expect(HiruHomeContent.clockStatus(failed) == HiruClockStatus(title: "Clocking", detail: "Clocking status unavailable", isClockedIn: false))
        #expect(HiruHomeContent.items(clocking: failed).first?.subtitle == nil)
    }

    @Test("A failed load keeps the screen and shows the error")
    func failedLoadShowsTheError() async {
        let store = ClockingStore(service: service(status: .failure(.offline)), clock: { nowAt1415 })

        await store.load()

        #expect(store.hasLoaded == false)
        #expect(store.loadError?.message == "There is no connection. Check Wi-Fi and try again.")
        #expect(store.lastUpdated == nil)
    }

    @Test("A QR clocking sends the code with the location and returns the clocking")
    func qrClockingSendsLocation() async throws {
        let calls = ClockingCalls()
        let response = ClockingQrResponse(
            success: true, message: "QR Code valid",
            machine: .init(id: 3, name: "Goods-in door"),
            isVisiting: false,
            workingHours: .init(start: "08:00:00", end: "17:00:00", name: "Default"),
            clocking: .init(id: 99, clockedAt: "2026-11-11T14:20:00+00:00", type: "clock_out", isLate: false)
        )
        let store = ClockingStore(service: service(calls: calls, qr: .success(response)), clock: { nowAt1415 })
        await store.load()
        store.setLocation(ClockingCoordinate(latitude: 51.5072, longitude: -0.1276))

        let outcome = await store.clock(code: "https://aiku.io/app/clocking-scan/abc123")

        guard case .success(let event) = outcome else {
            Issue.record("Expected a successful clocking")
            return
        }
        #expect(event.kind == .clockOut)
        #expect(event.clockingID == 99)
        #expect(event.place == "Goods-in door")
        #expect(store.workingHoursLabel == "08:00 - 17:00")
        #expect(event.workingHours == "08:00 – 17:00")
        #expect(!event.isVisiting)
        let request = try #require(await calls.qrRequests.first)
        #expect(request.qrCode == "https://aiku.io/app/clocking-scan/abc123")
        #expect(request.latitude == 51.5072)
    }

    @Test("A rejected QR code keeps the server message for the error screen")
    func rejectedQrKeepsTheMessage() async {
        let store = ClockingStore(service: service(qr: .failure(.rejected(message: "Invalid QR Code."))), clock: { nowAt1415 })

        let outcome = await store.clock(code: "LOC-A-03-02")

        #expect(outcome == .rejected)
        #expect(store.rejection.message == "Invalid QR Code.")
        #expect(store.rejection.scanned == "LOC-A-03-02")
    }

    @Test("A QR code that needs the location asks for it again")
    func locationRequiredAsksAgain() async {
        let store = ClockingStore(service: service(qr: .failure(.rejected(message: "Location access is required to validate this QR code."))), clock: { nowAt1415 })

        let outcome = await store.clock(code: "abc")

        #expect(outcome == .locationNeeded)
        #expect(store.location == .needed)
    }

    @Test("A QR code of another site shows why, not the location permission")
    func anotherSiteShowsTheReason() async {
        let message = "This is the AW UK QR code, and your device reports a location away from AW UK."
        let store = ClockingStore(service: service(qr: .failure(.rejected(message: message))), clock: { nowAt1415 })
        store.setLocation(ClockingCoordinate(latitude: 1, longitude: 2))

        #expect(await store.clock(code: "abc") == .rejected)
        #expect(store.rejection.message == message)
        #expect(store.location == .found)
    }

    @Test("A reload on return to the app the next day shows the new day and never empties the screen")
    func reloadingTheNextDayMovesToday() async {
        let answer = OSAllocatedUnfairLock(initialState: status())
        var clocking = service()
        clocking.status = { answer.withLock { $0 } }
        let store = ClockingStore(service: clocking, clock: { nowAt1415 })
        await store.load()
        #expect(store.today.date == "2026-11-11")
        #expect(store.isClockedIn)

        answer.withLock {
            $0 = ClockingStatusResponse(
                employee: .init(id: 5, name: "Artha", organisation: .init(id: 1, code: "aw", name: "AW UK")),
                timezone: "Europe/London",
                status: "clocked_out",
                since: nil,
                today: ClockingTimesheetResponse(date: "2026-11-12", firstClockIn: nil, lastClockOut: nil, workingSeconds: 0, breaksSeconds: 0),
                sessions: [],
                methods: ["qr_code", "pin"],
                code: "4829",
                hasShifts: false,
                canEditNotes: true
            )
        }
        await store.load()

        #expect(store.hasLoaded)
        #expect(store.today.date == "2026-11-12")
        #expect(!store.isClockedIn)
        #expect(store.pastDays.map(\.date).contains("2026-11-05"))
    }

    @Test("Signing out forgets the location that was found")
    func resetForgetsTheLocation() {
        let store = ClockingStore(service: service(), clock: { nowAt1415 })
        store.setLocation(ClockingCoordinate(latitude: 1, longitude: 2))

        store.reset()

        #expect(store.location == .needed)
    }

    @Test("No connection while clocking is reported as offline")
    func offlineClocking() async {
        let store = ClockingStore(service: service(qr: .failure(.offline)), clock: { nowAt1415 })

        #expect(await store.clock(code: "abc") == .offline)
    }

    private let lostSession = ClockingSessionResponse(id: 9, sequence: 2, isOpen: true, startsAt: nil, endsAt: nil, duration: nil, clockIn: record(12, "2026-11-11T14:15:01+00:00"), clockOut: nil)

    @Test("An older clocking the app had not loaded is not taken for the lost scan")
    func olderClockingIsNotTheLostScan() async {
        let calls = ClockingCalls()
        let store = ClockingStore(service: service(calls: calls, qr: .failure(.offline)), clock: { nowAt1415 })

        _ = await store.clock(code: "abc")
        #expect(await store.clock(code: "abc") == .offline)

        #expect(await calls.qrRequests.count == 2)
    }

    private func scanningTwice(savedAnyway: Bool, minutesLater: Double = 0, restarting: Bool = false, isConfirmed: Bool = false) async -> (ClockingScanOutcome, [ClockingQrRequest], ClockingStore) {
        let calls = ClockingCalls()
        let answer = OSAllocatedUnfairLock(initialState: status(sessions: [todaySessions[0]]))
        let now = OSAllocatedUnfairLock(initialState: nowAt1415)
        let suite = UUID().uuidString
        let memory = UserDefaults(suiteName: suite)
        defer { memory?.removePersistentDomain(forName: suite) }
        let clocking = ClockingService(
            status: { answer.withLock { $0 } },
            timesheets: { _, _ in pastTimesheets },
            shifts: { [] },
            clockByQr: { request in
                await calls.recordQr(request)
                throw APIError.offline
            },
            requestAdjustment: { _, _ in throw APIError.offline },
            updateNotes: { _, _ in }
        )
        var store = ClockingStore(service: clocking, clock: { now.withLock { $0 } }, memory: memory)
        await store.load()
        _ = await store.clock(code: "abc")
        now.withLock { $0 = nowAt1415.addingTimeInterval(minutesLater * 60) }
        if restarting { store = ClockingStore(service: clocking, clock: { now.withLock { $0 } }, memory: memory) }
        if savedAnyway { answer.withLock { $0 = status(sessions: [todaySessions[0], lostSession]) } }
        return (await store.clock(code: "abc", isConfirmed: isConfirmed), await calls.qrRequests, store)
    }

    @Test("A scan after a lost answer shows the clocking that was saved and does not clock again")
    func lostAnswerThatWasSaved() async {
        let (outcome, requests, _) = await scanningTwice(savedAnyway: true)

        guard case .success(let event) = outcome else {
            Issue.record("Expected the saved clocking")
            return
        }
        #expect(event.clockingID == 12)
        #expect(event.kind == .clockIn)
        #expect(requests.count == 1)
    }

    @Test("A scan after a lost answer that was not saved is sent again with the same code")
    func lostAnswerThatWasNotSaved() async {
        let (outcome, requests, _) = await scanningTwice(savedAnyway: false)

        #expect(outcome == .offline)
        #expect(requests.count == 2)
        #expect(requests.first?.requestID == requests.last?.requestID)
    }

    @Test("A scan long after a lost answer, or after a restart, asks first when the lost scan was saved", arguments: [false, true])
    func lateScanAfterALostAnswerAsks(restarting: Bool) async {
        let (outcome, requests, _) = await scanningTwice(savedAnyway: true, minutesLater: 20, restarting: restarting)

        guard case .alreadySaved(let event) = outcome else {
            Issue.record("Expected a question, got \(outcome)")
            return
        }
        #expect(event.kind == .clockIn)
        #expect(requests.count == 1)
    }

    @Test("A lost scan from before midnight is still found after midnight", arguments: [true, false])
    func lostScanAcrossMidnightAsks(isSaved: Bool) async throws {
        let calls = ClockingCalls()
        let beforeMidnight = try #require(ClockingMapper.date(fromISO: "2026-11-11T23:58:00+00:00"))
        let now = OSAllocatedUnfairLock(initialState: beforeMidnight)
        let answer = OSAllocatedUnfairLock(initialState: status(sessions: [todaySessions[0]]))
        let sessions = isSaved ? [todaySessions[0], ClockingSessionResponse(id: 9, sequence: 2, isOpen: true, startsAt: nil, endsAt: nil, duration: nil, clockIn: record(12, "2026-11-11T23:58:01+00:00"), clockOut: nil)] : [todaySessions[0]]
        let clocking = ClockingService(
            status: { answer.withLock { $0 } },
            timesheets: { from, to in
                ClockingTimesheetsResponse(from: from, to: to, timezone: "Europe/London", targetSeconds: nil, timesheets: [
                    ClockingTimesheetResponse(id: 3, date: "2026-11-11", firstClockIn: nil, lastClockOut: nil, workingSeconds: 0, breaksSeconds: 0, sessions: sessions),
                ])
            },
            shifts: { [] },
            clockByQr: { request in
                await calls.recordQr(request)
                throw APIError.offline
            },
            requestAdjustment: { _, _ in throw APIError.offline },
            updateNotes: { _, _ in }
        )
        let store = ClockingStore(service: clocking, clock: { now.withLock { $0 } })
        await store.load()
        _ = await store.clock(code: "abc")
        now.withLock { $0 = beforeMidnight.addingTimeInterval(600) }
        answer.withLock { $0 = status(sessions: [], date: "2026-11-12") }

        let outcome = await store.clock(code: "abc")

        if isSaved {
            guard case .alreadySaved(let event) = outcome else {
                Issue.record("Expected a question, got \(outcome)")
                return
            }
            #expect(event.clockingID == 12)
        } else {
            #expect(outcome == .offline)
        }
        #expect(await calls.qrRequests.count == (isSaved ? 1 : 2))
    }

    @Test("Saying yes to that question sends a new scan")
    func confirmedScanIsNew() async {
        let (_, requests, _) = await scanningTwice(savedAnyway: true, minutesLater: 20, isConfirmed: true)

        #expect(requests.count == 2)
        #expect(requests.first?.requestID != requests.last?.requestID)
    }

    @Test("An adjustment checks the date, the times and the reason like the web")
    func adjustmentIsValidated() async {
        let store = ClockingStore(service: service(), clock: { nowAt1415 })
        await store.load()

        #expect(store.earliestAdjustmentDate == "2026-10-11")
        #expect(store.validateAdjustment(date: "2026-11-12", start: "08:00", end: nil, reason: "x") == .futureDate)
        #expect(store.validateAdjustment(date: "2026-10-10", start: "08:00", end: nil, reason: "x") == .tooOld)
        #expect(store.validateAdjustment(date: "2026-11-05", start: nil, end: nil, reason: "x") == .missingTime)
        #expect(store.validateAdjustment(date: "2026-11-05", start: "17:00", end: "08:00", reason: "x") == .endBeforeStart)
        #expect(store.validateAdjustment(date: "2026-11-05", start: nil, end: "17:04", reason: "  ") == .missingReason)
        #expect(store.validateAdjustment(date: "2026-11-03", start: nil, end: "17:30", reason: "x") == .pendingExists)
        #expect(store.validateAdjustment(date: "2026-11-05", start: nil, end: "17:04", reason: "Forgot") == nil)
    }

    @Test("A day with clockings is corrected through its timesheet")
    func correctionSendsTheTimesheet() async throws {
        let calls = ClockingCalls()
        let store = ClockingStore(service: service(calls: calls), clock: { nowAt1415 })
        await store.load()

        let result = await store.requestAdjustment(date: "2026-11-05", start: nil, end: "17:04", reason: " Forgot to clock out ")

        #expect((try? result.get())?.summary == "Check-out 17:04 · Forgot to clock out")
        let body = try #require(await calls.adjustments.first)
        #expect(body.timesheetId == 1)
        #expect(body.requestedEndAt == "17:04")
        #expect(body.requestedStartAt == nil)
        #expect(store.adjustments(for: "2026-11-05").count == 1)
    }

    @Test("A day without clockings is sent by date only")
    func freeAdjustmentHasNoTimesheet() async throws {
        let calls = ClockingCalls()
        let store = ClockingStore(service: service(calls: calls), clock: { nowAt1415 })
        await store.load()

        _ = await store.requestAdjustment(date: "2026-11-04", start: "08:00", end: "17:00", reason: "Clocking machine was down")

        let body = try #require(await calls.adjustments.first)
        #expect(body.date == "2026-11-04")
        #expect(body.timesheetId == nil)
        #expect(store.recordedDay(on: "2026-11-04") == nil)
        #expect(store.recordedDay(on: "2026-11-03")?.timesheetID == 2)
    }

    @Test("A refused adjustment shows the server message and is not kept")
    func refusedAdjustment() async {
        let store = ClockingStore(service: service(adjustment: .validation(message: "You have approved leave on this date. Adjustments are not allowed.", code: nil)), clock: { nowAt1415 })
        await store.load()

        let result = await store.requestAdjustment(date: "2026-11-05", start: "08:00", end: nil, reason: "Late badge")

        #expect(result == .failure(.server("You have approved leave on this date. Adjustments are not allowed.")))
        #expect(store.adjustments(for: "2026-11-05").isEmpty)
    }

    @Test("Notes are saved on the clocking they belong to")
    func notesAreSaved() async throws {
        let calls = ClockingCalls()
        let store = ClockingStore(service: service(calls: calls), clock: { nowAt1415 })

        let saved = await store.saveNote("  Left via goods-in ", for: ClockingEvent(time: 0, kind: .clockOut, clockingID: 11))

        #expect(saved == .saved)
        let note = try #require(await calls.notes.first)
        #expect(note.0 == 11)
        #expect(note.1 == "Left via goods-in")
        #expect(await store.saveNote("note", for: ClockingEvent(time: 0, kind: .clockOut)) == .failed)
    }

    @Test("The clocking barcode is the employee's code as Code 128, with its quiet zones")
    func barcodeHoldsTheEmployeeCode() throws {
        let quiet = ClockingCodes.quietZoneModules
        let modules = try #require(ClockingCodes.barcode("ARTHA"))
        let bars = Array(modules.dropFirst(quiet).dropLast(quiet))
        let stop = "1100011101011".map { $0 == "1" }

        #expect(modules.prefix(quiet).allSatisfy { !$0 })
        #expect(modules.suffix(quiet).allSatisfy { !$0 })
        #expect(bars.count == 11 * (5 + 2) + 13)
        #expect(bars.first == true)
        #expect(Array(bars.suffix(13)) == stop)
        #expect(ClockingCodes.barcode("KADEK") != modules)
        #expect(ClockingCodes.barcode("ARTHA") == modules)
        #expect(ClockingCodes.barcode("Ārtha") == nil)
    }

    @Test("The clocking QR code reads back as the employee's code")
    func qrCodeHoldsTheEmployeeCode() throws {
        let image = try #require(ClockingCodes.qrCode("EMP-0042"))
        let picture = try #require(image.cgImage)
        let detector = try #require(CIDetector(ofType: CIDetectorTypeQRCode, context: nil, options: [CIDetectorAccuracy: CIDetectorAccuracyHigh]))
        let found = detector.features(in: CIImage(cgImage: picture)).compactMap { ($0 as? CIQRCodeFeature)?.messageString }

        #expect(found == ["EMP-0042"])
        #expect(ClockingCodes.qrCode("   ") == nil)
    }
}

struct ClockingAPITests {
    @Test("The status decodes the mobile clocking response")
    func statusDecodes() throws {
        let json = #"{"data":{"employee":{"id":595,"name":"Artha","organisation":{"id":1,"code":"aw","name":"AW UK"}},"timezone":"Asia/Makassar","status":"clocked_in","since":"2026-11-11T08:02:14+08:00","today":{"date":"2026-11-11","first_clock_in":"2026-11-11T08:02:14+08:00","last_clock_out":null,"working_seconds":3600,"breaks_seconds":0},"sessions":[{"id":1,"sequence":1,"status":"open","is_open":true,"starts_at":"2026-11-11T08:02:14+08:00","ends_at":null,"duration":null,"clock_in":{"id":7,"clocked_at":"2026-11-11T08:02:14+08:00","type":"clocking-machine","is_late":false,"notes":null},"clock_out":null}],"methods":["qr_code"],"code":null,"has_shifts":false,"can_edit_notes":false}}"#
        let decoder = JSONDecoder()
        decoder.keyDecodingStrategy = .convertFromSnakeCase

        let status = try decoder.decode(DataEnvelope<ClockingStatusResponse>.self, from: Data(json.utf8)).value

        #expect(status.employee?.organisation?.name == "AW UK")
        #expect(status.sessions.first?.clockIn?.id == 7)
        #expect(status.methods == ["qr_code"])
    }

    @Test("A 400 with a message becomes a rejection with that message")
    func badRequestKeepsTheMessage() async {
        struct Transport: HTTPTransport {
            func data(for request: URLRequest) async throws -> (Data, URLResponse) {
                (Data(#"{"success":false,"message":"Invalid QR Code."}"#.utf8), HTTPURLResponse(url: request.url!, statusCode: 400, httpVersion: nil, headerFields: nil)!)
            }
        }
        let client = APIClient(configuration: AppConfiguration(apiBaseURL: URL(string: "http://localhost/app/api")!), transport: Transport())

        await #expect(throws: APIError.rejected(message: "Invalid QR Code.", statusCode: 400)) {
            try await client.clockByQr(ClockingQrRequest(qrCode: "x", latitude: nil, longitude: nil))
        }
    }

    @Test("The QR request uses the API field names")
    func qrRequestFields() throws {
        let request = APIClient(configuration: AppConfiguration(apiBaseURL: URL(string: "http://localhost/app/api")!))
            .makeRequest(for: .jsonBody("mobile/clocking/qr", method: .post, ClockingQrRequest(qrCode: "abc", latitude: 1.5, longitude: 2.5, workScheduleId: 9)))
        let body = try JSONSerialization.jsonObject(with: try #require(request.httpBody)) as? [String: Any]

        #expect(request.url?.absoluteString == "http://localhost/app/api/mobile/clocking/qr")
        #expect(body?["qr_code"] as? String == "abc")
        #expect(body?["work_schedule_id"] as? Int == 9)
    }
}

private actor StatusAttempts {
    private var count = 0

    func next() -> Int {
        count += 1
        return count
    }
}

private final class ClockingProbe: @unchecked Sendable {
    weak var store: ClockingStore?
    var sawUnavailable = false
}

@MainActor
struct ClockingSavedCopyTests {
    private func signedInCache() -> ScreenCache {
        let cache = ScreenCache(fileURL: FileManager.default.temporaryDirectory.appending(path: "screen-cache-\(UUID().uuidString).json"), now: { nowAt1415 })
        cache.signedIn(userID: 291)
        return cache
    }

    @Test func homeShowsTheLastClockingOfflineButNothingCanBeActedOnLikeAndroid() async {
        let cache = signedInCache()
        await ClockingStore(service: service(), clock: { nowAt1415 }, cache: cache).load()

        let offline = ClockingStore(service: service(status: .failure(.offline)), clock: { nowAt1415 }, cache: cache)
        await offline.load()

        #expect(!offline.hasLoaded)
        #expect(offline.hasStatus)
        #expect(offline.isClockedIn)
        #expect(offline.organisationName == "AW UK")
        #expect(offline.lastUpdated == nowAt1415)
        #expect(offline.enabledMethods.isEmpty)
        #expect(offline.pin == nil)
        #expect(offline.employeeCode == nil)
        #expect(!offline.canEditNotes)
        #expect(HiruHomeContent.clockStatus(offline)?.isClockedIn == true)
        #expect(HiruHomeContent.weekTotal(offline) != nil)
        #expect(HiruHomeContent.items(clocking: offline).first?.subtitle != nil)
    }

    @Test func aFreshAnswerReplacesTheSavedCopy() async {
        let cache = signedInCache()
        await ClockingStore(service: service(), clock: { nowAt1415 }, cache: cache).load()

        let store = ClockingStore(service: service(), clock: { nowAt1415 }, cache: cache)
        await store.load()

        #expect(store.hasLoaded)
        #expect(store.savedAt == nil)
        #expect(store.lastUpdated == nil)
        #expect(!store.enabledMethods.isEmpty)
        #expect(store.pin == "4829")
    }

    @Test func aCopyFromAnotherDayIsNotShownAsToday() async {
        let cache = signedInCache()
        cache.save(ClockingSavedCopy(timezone: "Europe/London", todayDate: "2026-11-10", sessions: todaySessions, employeeName: "Artha", organisationName: "AW UK", thisWeek: []), key: ScreenCacheKey.clocking)

        let store = ClockingStore(service: service(status: .failure(.offline)), clock: { nowAt1415 }, cache: cache)
        await store.load()

        #expect(store.hasStatus)
        #expect(store.today.date == "2026-11-11")
        #expect(!store.isClockedIn)
    }

    @Test func homeKeepsTheSavedCopyUntilTheFreshAnswerIsComplete() async {
        let cache = signedInCache()
        await ClockingStore(service: service(), clock: { nowAt1415 }, cache: cache).load()
        let probe = ClockingProbe()
        let attempts = StatusAttempts()
        var flaky = service()
        flaky.status = {
            if await attempts.next() == 1 { throw APIError.offline }
            return status()
        }
        flaky.adjustments = { _ in
            await MainActor.run {
                if probe.store?.hasStatus == false { probe.sawUnavailable = true }
            }
            return ClockingAdjustmentsResponse(adjustments: [])
        }
        let store = ClockingStore(service: flaky, clock: { nowAt1415 }, cache: cache)
        probe.store = store

        await store.load()
        #expect(store.lastUpdated == nowAt1415)
        await store.load()

        #expect(!probe.sawUnavailable)
        #expect(store.hasLoaded)
        #expect(store.savedAt == nil)
        #expect(store.lastUpdated == nil)
    }

    @Test func theSavedCopyKeepsNoPersonalCodeAndOnlyThisWeek() throws {
        let copy = ClockingSavedCopy(status: status(), timesheets: pastTimesheets.timesheets, today: "2026-11-11")
        let json = String(decoding: try JSONEncoder().encode(copy), as: UTF8.self)

        #expect(!json.contains("4829"))
        #expect(copy.thisWeek.map(\.date) == ["2026-11-11"])
    }
}

actor HeldAnswer {
    private var isRequested = false
    private var isReleased = false
    private var watching: [CheckedContinuation<Void, Never>] = []
    private var answering: [CheckedContinuation<Void, Never>] = []

    func hold() async {
        isRequested = true
        watching.forEach { $0.resume() }
        watching = []
        guard !isReleased else { return }
        await withCheckedContinuation { answering.append($0) }
    }

    func requested() async {
        guard !isRequested else { return }
        await withCheckedContinuation { watching.append($0) }
    }

    func release() {
        isReleased = true
        answering.forEach { $0.resume() }
        answering = []
    }
}

enum ClockingRequest: CaseIterable, Sendable {
    case status, timesheets, adjustments, shifts
}

@MainActor
struct ClockingLoadTests {
    private let held = HeldAnswer()

    private func answers(holding request: ClockingRequest) -> ClockingService {
        let held = held
        let answers = service(status: .success(status(hasShifts: true)))
        var holding = answers
        holding.status = {
            if request == .status { await held.hold() }
            return try await answers.status()
        }
        holding.timesheets = { from, to in
            if request == .timesheets { await held.hold() }
            return try await answers.timesheets(from, to)
        }
        holding.adjustments = { page in
            if request == .adjustments { await held.hold() }
            return try await answers.adjustments(page)
        }
        holding.shifts = {
            if request == .shifts { await held.hold() }
            return try await answers.shifts()
        }
        return holding
    }

    private func answers(first: @escaping @Sendable () async throws -> ClockingStatusResponse) -> ClockingService {
        let held = held
        let attempts = StatusAttempts()
        var answers = service()
        answers.status = {
            guard await attempts.next() == 1 else { return status() }
            await held.hold()
            return try await first()
        }
        return answers
    }

    @Test("Clocking opened while Home is loading still loads when Home closes")
    func clockingLoadsWhenHomeCloses() async {
        let store = ClockingStore(service: answers(first: {
            try Task.checkCancellation()
            return status()
        }), clock: { nowAt1415 })

        let home = Task { await store.load() }
        await held.requested()
        await store.load()
        home.cancel()
        await held.release()
        await home.value

        #expect(store.hasLoaded)
        #expect(store.enabledMethods == [.qrCode, .pin])
        #expect(store.loadError == nil)
    }

    @Test("Leaving the screen does not stop its load")
    func leavingTheScreenKeepsTheLoad() async {
        let store = ClockingStore(service: answers(first: {
            try Task.checkCancellation()
            return status()
        }), clock: { nowAt1415 })

        let home = Task { await store.load() }
        await held.requested()
        home.cancel()
        await held.release()
        await home.value

        #expect(store.hasLoaded)
    }

    @Test("An older answer never replaces a newer one")
    func olderAnswerIsDropped() async {
        let store = ClockingStore(service: answers(first: { status(sessions: [todaySessions[0]]) }), clock: { nowAt1415 })

        let older = Task { await store.load() }
        await held.requested()
        await store.load()
        await held.release()
        await older.value

        #expect(store.isClockedIn)
    }

    @Test("An older failure never hides a newer answer")
    func olderFailureIsDropped() async {
        let store = ClockingStore(service: answers(first: { throw APIError.offline }), clock: { nowAt1415 })

        let older = Task { await store.load() }
        await held.requested()
        await store.load()
        await held.release()
        await older.value

        #expect(store.hasLoaded)
        #expect(store.loadError == nil)
    }

    @Test("Signing out drops whatever is still on its way", arguments: ClockingRequest.allCases)
    func signingOutDropsTheLoad(_ request: ClockingRequest) async {
        let store = ClockingStore(service: answers(holding: request), clock: { nowAt1415 })

        let loading = Task { await store.load() }
        await held.requested()
        store.reset()
        await held.release()
        await loading.value

        #expect(!store.hasLoaded)
        #expect(store.employeeName == nil)
        #expect(store.pin == nil)
        #expect(store.pastDays.isEmpty)
        #expect(store.adjustmentRequests.isEmpty)
        #expect(store.shifts.isEmpty)
        #expect(store.loadError == nil)
    }

    @Test("Nothing is saved on the phone for a load that sign out stopped")
    func signingOutSavesNothing() async {
        let cache = ScreenCache(fileURL: FileManager.default.temporaryDirectory.appending(path: "screen-cache-\(UUID().uuidString).json"), now: { nowAt1415 })
        cache.signedIn(userID: 291)
        let store = ClockingStore(service: answers(holding: .timesheets), clock: { nowAt1415 }, cache: cache)

        let loading = Task { await store.load() }
        await held.requested()
        store.reset()
        await held.release()
        await loading.value

        #expect(cache.read(ClockingSavedCopy.self, key: ScreenCacheKey.clocking) == nil)
    }

    @Test("Nothing is asked while nobody is signed in")
    func signedOutAsksNothing() async {
        let asked = StatusAttempts()
        var signedOut = service()
        signedOut.status = {
            _ = await asked.next()
            return status()
        }
        signedOut.sessionToken = { nil }
        let store = ClockingStore(service: signedOut, clock: { nowAt1415 })

        await store.load()

        #expect(await asked.next() == 1)
        #expect(!store.hasLoaded)
        #expect(store.loadError == nil)
    }

    @Test("A failure from the last session is not shown after the next sign-in")
    func failureFromTheLastSessionIsDropped() async {
        let session = SessionToken("first")
        var answers = answers(first: { throw APIError.unauthorized })
        answers.sessionToken = { session.value }
        let store = ClockingStore(service: answers, clock: { nowAt1415 })

        let loading = Task { await store.load() }
        await held.requested()
        session.value = "second"
        await held.release()
        await loading.value

        #expect(store.loadError == nil)
        #expect(!store.hasLoaded)
    }

    @Test("An answer from the last session is not shown after the next sign-in", arguments: ClockingRequest.allCases)
    func answerFromTheLastSessionIsDropped(_ request: ClockingRequest) async {
        let session = SessionToken("first")
        var answers = answers(holding: request)
        answers.sessionToken = { session.value }
        let store = ClockingStore(service: answers, clock: { nowAt1415 })

        let loading = Task { await store.load() }
        await held.requested()
        session.value = "second"
        await held.release()
        await loading.value

        #expect(!store.hasLoaded)
        #expect(store.loadError == nil)
    }
}

final class SessionToken: @unchecked Sendable {
    private let lock = NSLock()
    private var current: String?

    init(_ value: String?) {
        current = value
    }

    var value: String? {
        get { lock.withLock { current } }
        set { lock.withLock { current = newValue } }
    }
}
