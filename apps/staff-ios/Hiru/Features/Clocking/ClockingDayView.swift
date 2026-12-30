import SwiftUI

struct ClockingDayView: View {
    @Environment(AppRouter.self) private var router
    @Environment(ToastCenter.self) private var toasts
    @Environment(Session.self) private var session
    @State private var store = ClockingStore.shared
    @State private var isAdjusting = false
    let date: String

    private var timesheet: ClockingTimesheetResponse? { store.dayTimesheets[date] }
    private var isToday: Bool { date == store.today.date }
    private var title: String {
        ClockingMapper.parseDay(date).map { CalendarText.format("EEE dd MMM yyyy", $0) } ?? date
    }

    var body: some View {
        AppScreen(title: title, kicker: L10n.format("Timesheet · %@", session.profile.name), showsTabBar: false, spacing: 16) {
            if let problem = store.dayProblems[date] {
                InlineAlert(tone: .danger, title: "Couldn’t load this day", problem: problem) {
                    LinkButton("Try again", size: 13) { Task { await store.loadDay(date) } }
                }
            }
            ForEach(store.adjustments(for: date)) { request in
                InlineAlert(tone: request.tone, icon: .bell, title: L10n.format("Clocking adjustment · %@", request.statusLabel ?? request.status ?? ""), message: request.summary)
            }
            if let timesheet {
                content(timesheet)
            } else if !store.loadedDays.contains(date), store.dayProblems[date] == nil {
                SkeletonRow().cardSurface()
                SkeletonRow().cardSurface()
            } else if store.dayProblems[date] == nil {
                EmptyState(icon: .clock, title: "No clockings on this day", message: "There is no timesheet for this day.")
            }
        } footer: {
            if timesheet?.hasPendingAdjustment == true {
                HStack(spacing: 8) {
                    StatusChip(Chip("Correction pending", .warn))
                    Text("HR checks it before it changes your timesheet.")
                        .font(.aiku(12))
                        .foregroundStyle(AikuColor.text3)
                        .frame(maxWidth: .infinity, alignment: .leading)
                }
                .padding(.vertical, 4)
                .accessibilityIdentifier("clocking.day.correctionPending")
            }
            if store.canRequestCorrection(on: date) {
                AikuButton("Request correction", icon: .bell, kind: .secondary) {
                    isAdjusting = true
                }
                .accessibilityIdentifier("clocking.day.adjust")
            }
            AikuButton("Back to history", kind: .tertiary, size: .small) {
                router.back()
            }
        }
        .aikuSheet(isPresented: $isAdjusting) {
            ClockingAdjustmentFlow(day: store.recordedDayFromServer(on: date)) { didRequest in
                isAdjusting = false
                if didRequest {
                    toasts.show("Adjustment requested · your manager will check it")
                    Task {
                        await store.loadDay(date)
                        await store.load()
                    }
                }
            }
        }
        .task {
            await store.loadDay(date)
            if !store.hasLoaded { await store.load() }
        }
        .screenRefreshable { await store.loadDay(date) }
    }

    @ViewBuilder
    private func content(_ timesheet: ClockingTimesheetResponse) -> some View {
        let sessions = timesheet.sessions ?? []
        let events = ClockingMapper.events(from: sessions, in: store.timeZone).sorted { $0.time < $1.time }
        let clockIns = timesheet.clockInCount ?? 0
        let clockOuts = timesheet.clockOutCount ?? 0
        let openTrackers = timesheet.numberOpenTimeTrackers ?? 0
        HStack(spacing: 8) {
            stat(ClockingFormat.duration(timesheet.workingSeconds + store.ongoingSeconds(on: date)), label: "Working")
            stat(timesheet.breaksSeconds > 0 ? ClockingFormat.duration(timesheet.breaksSeconds) : "—", label: "Breaks")
            stat("\(events.count)", label: "Clockings")
        }
        HStack(spacing: 8) {
            stat("\(clockIns) / \(clockOuts)", label: "Clock in / out", isWarning: clockOuts < clockIns)
            stat("\(openTrackers) / \(timesheet.numberTimeTrackers ?? 0)", label: "Trackers (open / all)", isWarning: openTrackers > 0)
        }
        if !sessions.isEmpty {
            SheetSectionLabel("Time trackers")
            Card {
                ForEach(Array(sessions.enumerated()), id: \.offset) { index, session in
                    if index > 0 { RowDivider() }
                    trackerRow(session)
                }
            }
        }
        if !events.isEmpty {
            SheetSectionLabel("Clockings")
            CardList(events) { event in
                eventRow(event)
            }
        }
        let placed = events.filter { $0.placeSummary != nil }
        if !placed.isEmpty {
            SheetSectionLabel("Where you clocked")
            Card {
                ForEach(Array(placed.enumerated()), id: \.offset) { index, event in
                    if index > 0 { RowDivider() }
                    KeyValueRow("\(event.kind.label) · \(ClockingFormat.shortTime(event.time))", event.placeSummary ?? "—")
                }
            }
        }
    }

    private func stat(_ value: String, label: String, isWarning: Bool = false) -> some View {
        VStack(spacing: 2) {
            Text(value)
                .font(.aiku(18, .bold))
                .foregroundStyle(isWarning ? AikuColor.warnInk : AikuColor.text)
                .lineLimit(1)
                .minimumScaleFactor(0.7)
            Text(L10n.text(label))
                .font(.aiku(11))
                .foregroundStyle(AikuColor.text3)
                .lineLimit(1)
                .minimumScaleFactor(0.8)
        }
        .padding(.horizontal, 4)
        .padding(.vertical, 10)
        .frame(maxWidth: .infinity)
        .background(isWarning ? AikuColor.warnSoft : AikuColor.surface, in: RoundedRectangle(cornerRadius: 10))
        .overlay(RoundedRectangle(cornerRadius: 10).strokeBorder(isWarning ? AikuColor.warnBd : AikuColor.border))
        .accessibilityElement(children: .combine)
    }

    private func trackerRow(_ session: ClockingSessionResponse) -> some View {
        let isOngoing = session.isOpen && isToday
        let start = ClockingMapper.secondsSinceMidnight(session.startsAt ?? session.clockIn?.clockedAt, in: store.timeZone)
        let end = ClockingMapper.secondsSinceMidnight(session.endsAt ?? session.clockOut?.clockedAt, in: store.timeZone)
        let endLabel = end.map(ClockingFormat.shortTime) ?? (isOngoing ? L10n.text("now") : "—")
        let kind = isOngoing ? "Clock in · ongoing" : (session.isOpen ? "Clock in · no clock out" : "Clock in → clock out")
        let seconds = session.duration ?? (isOngoing ? start.map { max(store.now - $0, 0) } : nil)
        let chip: Chip = if session.isError || (session.isOpen && !isToday) {
            Chip("Error", .danger)
        } else if session.status == "closed" || !session.isOpen {
            Chip("Closed", .success)
        } else {
            Chip("Open", .info)
        }
        return HStack(spacing: 12) {
            VStack(alignment: .leading, spacing: 2) {
                Text("\(start.map(ClockingFormat.shortTime) ?? "—") → \(endLabel)")
                    .font(.aiku(15, .bold))
                    .monospacedDigit()
                    .foregroundStyle(AikuColor.text)
                Text(L10n.text(kind))
                    .font(.aiku(13))
                    .foregroundStyle(AikuColor.text3)
            }
            .frame(maxWidth: .infinity, alignment: .leading)
            VStack(alignment: .trailing, spacing: 4) {
                Text(seconds.map(ClockingFormat.duration) ?? "—")
                    .font(.aiku(14, .bold))
                    .foregroundStyle(AikuColor.text)
                StatusChip(chip)
            }
        }
        .padding(.horizontal, 16)
        .padding(.vertical, 12)
        .accessibilityElement(children: .combine)
    }

    private func eventRow(_ event: ClockingEvent) -> some View {
        HStack(spacing: 12) {
            Text("—")
                .font(.aiku(11))
                .foregroundStyle(AikuColor.text3)
                .frame(width: 40, height: 40)
                .background(AikuColor.surface2, in: Circle())
                .overlay(Circle().strokeBorder(AikuColor.border))
                .accessibilityHidden(true)
            VStack(alignment: .leading, spacing: 2) {
                Text(ClockingFormat.shortTime(event.time))
                    .font(.aiku(15, .bold))
                    .monospacedDigit()
                    .foregroundStyle(AikuColor.text)
                Text(event.typeSummary)
                    .font(.aiku(12))
                    .foregroundStyle(AikuColor.text3)
                if let note = event.note?.trimmingCharacters(in: .whitespacesAndNewlines), !note.isEmpty {
                    Text(L10n.format("Note: %@", note))
                        .font(.aiku(12))
                        .foregroundStyle(AikuColor.text2)
                }
            }
            .frame(maxWidth: .infinity, alignment: .leading)
        }
        .padding(.horizontal, 16)
        .padding(.vertical, 10)
        .accessibilityElement(children: .combine)
    }
}
