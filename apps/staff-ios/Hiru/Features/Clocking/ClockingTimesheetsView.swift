import SwiftUI

enum ClockingTimesheetsScope: Hashable, CaseIterable {
    case week
    case month

    var title: String {
        switch self {
        case .week: "Week"
        case .month: "Month"
        }
    }
}

struct ClockingTimesheetsView: View {
    @Environment(AppRouter.self) private var router
    @Environment(ToastCenter.self) private var toasts
    @Environment(Session.self) private var session
    @State private var store = ClockingStore.shared
    @State private var scope = ClockingTimesheetsScope.week
    @State private var requestedWeek: String?
    @State private var requestedMonth: CalendarMonth?
    @State private var isAdjusting = false

    private var weekStart: String { requestedWeek ?? store.thisWeekStart }
    private var month: CalendarMonth { requestedMonth ?? store.thisMonth }
    private var key: ClockingPeriodKey { scope == .week ? .week(starting: weekStart) : .month(month) }
    private var canGoNext: Bool { scope == .week ? weekStart < store.thisWeekStart : month < store.thisMonth }

    var body: some View {
        let key = key
        let summaries = store.summaries(for: key)
        AppScreen(title: "Timesheets", kicker: ClockingModuleText.kicker(store.organisationName ?? session.profile.organisation)) {
            ClockingSectionTabs(current: .timesheets) { isAdjusting = true }
        } content: {
            SegmentedControl(options: ClockingTimesheetsScope.allCases, selection: $scope) { $0.title }
                .accessibilityIdentifier("clocking.timesheets.scope")
            switcher
            if let problem = store.periodProblems[key] {
                InlineAlert(tone: .danger, title: "Couldn’t load timesheets", problem: problem) {
                    LinkButton("Try again", size: 13) { Task { await store.loadPeriod(key) } }
                }
            }
            if let summaries, let period = store.periods[key] {
                summary(key: key, period: period, summaries: summaries)
                if let statistics = period.statistics {
                    ClockingStatisticsGrid(statistics: statistics)
                }
                if summaries.isEmpty {
                    EmptyState(icon: .clock, title: scope == .week ? "No clockings this week" : "No clockings", message: "Days you clock in on appear here.")
                } else {
                    CardList(summaries) { day in
                        dayRow(day)
                    }
                }
            } else if store.periodProblems[key] == nil {
                SkeletonRow().cardSurface()
                SkeletonRow().cardSurface()
            }
            Text("Tap a day for its time trackers and clockings. To correct a clocking, request a clocking adjustment.")
                .font(.aiku(12))
                .foregroundStyle(AikuColor.text3)
                .padding(.horizontal, 4)
        }
        .aikuSheet(isPresented: $isAdjusting) {
            ClockingAdjustmentFlow { didRequest in
                isAdjusting = false
                if didRequest {
                    toasts.show("Adjustment requested · your manager will check it")
                }
            }
        }
        .task { if !store.hasLoaded { await store.load() } }
        .task(id: key) { await store.loadPeriod(key) }
        .liveReload(on: LiveChannelName.employeeClocking(employeeID: store.employeeID), events: LiveEventName.clocking) {
            await store.loadPeriod(key)
        }
        .screenRefreshable {
            await store.load()
            await store.loadPeriod(key)
        }
    }

    private var switcher: some View {
        HStack(spacing: 8) {
            Button(action: showPrevious) {
                AppIcon.back.image
                    .font(.system(size: 18, weight: .semibold))
                    .foregroundStyle(AikuColor.text2)
                    .frame(width: 44, height: 44)
                    .contentShape(Rectangle())
            }
            .buttonStyle(.plain)
            .accessibilityLabel(scope == .week ? L10n.text("Previous week") : L10n.text("Previous month"))
            VStack(spacing: 0) {
                Text(scope == .week ? weekTitle : monthTitle)
                    .font(.aiku(15, .bold))
                    .foregroundStyle(AikuColor.text)
                Text(ClockingMapper.rangeLabel(from: key.from, to: key.to))
                    .font(.aiku(12))
                    .foregroundStyle(AikuColor.text3)
            }
            .frame(maxWidth: .infinity)
            .accessibilityElement(children: .combine)
            Button(action: showNext) {
                AppIcon.chevronRight.image
                    .font(.system(size: 18, weight: .semibold))
                    .foregroundStyle(canGoNext ? AikuColor.text2 : AikuColor.faint)
                    .frame(width: 44, height: 44)
                    .contentShape(Rectangle())
            }
            .buttonStyle(.plain)
            .disabled(!canGoNext)
            .accessibilityLabel(scope == .week ? L10n.text("Next week") : L10n.text("Next month"))
        }
        .padding(4)
        .background(AikuColor.surface, in: RoundedRectangle(cornerRadius: 10))
        .overlay(RoundedRectangle(cornerRadius: 10).strokeBorder(AikuColor.border))
    }

    private var weekTitle: String {
        switch ClockingMapper.weeksAgo(start: weekStart, thisWeekStart: store.thisWeekStart) {
        case 0?: L10n.text("This week")
        case 1?: L10n.text("Last week")
        case let weeks?: L10n.format("%lld weeks ago", weeks)
        case nil: weekStart
        }
    }

    private var monthTitle: String {
        if month == store.thisMonth { return L10n.text("This month") }
        if month == store.thisMonth.adding(-1) { return L10n.text("Last month") }
        return ClockingTimesheetsText.monthTitle(month)
    }

    private func showPrevious() {
        switch scope {
        case .week: requestedWeek = ClockingTimesheetsText.week(weekStart, adding: -1)
        case .month: requestedMonth = month.adding(-1)
        }
    }

    private func showNext() {
        guard canGoNext else { return }
        switch scope {
        case .week: requestedWeek = ClockingTimesheetsText.week(weekStart, adding: 1)
        case .month: requestedMonth = month.adding(1)
        }
    }

    private func summary(key: ClockingPeriodKey, period: ClockingTimesheetsResponse, summaries: [ClockingTimesheetSummary]) -> some View {
        VStack(alignment: .leading, spacing: 12) {
            HStack(alignment: .firstTextBaseline) {
                Text("Working time")
                Spacer()
                if let target = period.targetSeconds {
                    Text(L10n.format("Target %@", ClockingFormat.duration(target)))
                }
            }
            .font(.aiku(13))
            .foregroundStyle(AikuColor.text3)
            Text(ClockingFormat.duration(store.workingSeconds(for: key)))
                .font(.aiku(30, .bold))
                .monospacedDigit()
                .foregroundStyle(AikuColor.text)
            if key.kind == .week {
                HStack(alignment: .bottom, spacing: 6) {
                    ForEach(Array(ClockingWeek.weekdays.enumerated()), id: \.offset) { index, weekday in
                        bar(weekday: weekday, day: summaries.first { $0.date == ClockingTimesheetsText.week(key.from, addingDays: index) })
                    }
                }
                .frame(height: 72)
                .accessibilityElement(children: .ignore)
                .accessibilityLabel("Hours per day")
            }
            HStack(spacing: 16) {
                let breaksTotal = summaries.reduce(0) { $0 + $1.breaksSeconds }
                let breaks = breaksTotal > 0 ? ClockingFormat.duration(breaksTotal) : "—"
                Text.emphasising(breaks, in: L10n.format("Breaks %@", breaks))
                Text.emphasising("\(summaries.count)", in: L10n.format("Days %@", "\(summaries.count)"))
            }
            .font(.aiku(12))
            .foregroundStyle(AikuColor.text3)
        }
        .padding(16)
        .cardSurface()
    }

    private func bar(weekday: String, day: ClockingTimesheetSummary?) -> some View {
        let hours = Double(day.map { store.workingSeconds($0) } ?? 0) / 3600
        let fraction = min(hours / 9, 1)
        return VStack(spacing: 4) {
            Spacer(minLength: 0)
            UnevenRoundedRectangle(topLeadingRadius: 4, topTrailingRadius: 4)
                .fill(barColor(day))
                .frame(height: max(3, 52 * fraction))
            Text(CalendarGrid.narrowWeekday(weekday))
                .font(.aiku(11))
                .foregroundStyle(AikuColor.text3)
        }
        .frame(maxWidth: .infinity)
    }

    private func barColor(_ day: ClockingTimesheetSummary?) -> Color {
        guard let day else { return AikuColor.divider }
        switch day.status {
        case .error: return AikuColor.danger
        case .open: return AikuColor.primary
        case .ok: return AikuColor.success
        }
    }

    private func dayRow(_ day: ClockingTimesheetSummary) -> some View {
        Button {
            router.open(ClockingRoute.day(date: day.date))
        } label: {
            HStack(spacing: 12) {
                VStack(spacing: 0) {
                    Text(day.weekday.uppercased(with: L10n.formatLocale))
                        .font(.aiku(11, .bold))
                        .lineLimit(1)
                        .minimumScaleFactor(0.7)
                        .foregroundStyle(AikuColor.text3)
                    Text(day.dayOfMonth)
                        .font(.aiku(18, .bold))
                        .foregroundStyle(AikuColor.text)
                }
                .frame(width: 44)
                VStack(alignment: .leading, spacing: 2) {
                    Text(day.rangeLabel)
                        .font(.aiku(14, .semibold))
                        .monospacedDigit()
                        .foregroundStyle(AikuColor.text)
                    Text(day.summary)
                        .font(.aiku(12))
                        .foregroundStyle(summaryColor(day))
                    if day.hasPendingAdjustment {
                        StatusChip(Chip("Correction pending", .warn))
                            .padding(.top, 2)
                    }
                }
                .frame(maxWidth: .infinity, alignment: .leading)
                Text(ClockingFormat.duration(store.workingSeconds(day)))
                    .font(.aiku(15, .bold))
                    .monospacedDigit()
                    .foregroundStyle(AikuColor.text)
            }
            .padding(.horizontal, 16)
            .padding(.vertical, 12)
            .frame(minHeight: 44)
            .background(day.status == .error ? AikuColor.dangerSoft : AikuColor.surface)
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityIdentifier("clocking.day.\(day.date)")
    }

    private func summaryColor(_ day: ClockingTimesheetSummary) -> Color {
        switch day.status {
        case .error: AikuColor.danger
        case .open: AikuColor.link
        case .ok: AikuColor.text3
        }
    }
}

enum ClockingTimesheetsText {
    static func week(_ start: String, adding weeks: Int) -> String {
        week(start, addingDays: weeks * 7)
    }

    static func week(_ start: String, addingDays days: Int) -> String {
        guard let first = ClockingMapper.parseDay(start) else { return start }
        return ClockingMapper.dayString(first.addingTimeInterval(Double(days) * 86_400), in: TimeZone(identifier: "UTC")!)
    }

    static func monthTitle(_ month: CalendarMonth) -> String {
        guard let first = ClockingMapper.parseDay(month.firstDay) else { return month.param }
        let text = CalendarText.format("LLLL yyyy", first)
        return text.prefix(1).uppercased(with: L10n.formatLocale) + text.dropFirst()
    }
}

struct ClockingStatisticsGrid: View {
    let statistics: ClockingStatistics

    private var figures: [(label: String, count: Int, tone: Tone)] {
        [
            ("On time", statistics.onTime, .success),
            ("Late clock in", statistics.lateClockIn, .warn),
            ("Early clock out", statistics.earlyClockOut, .warn),
            ("No clock out", statistics.noClockOut, .warn),
            ("Invalid", statistics.invalid, .danger),
            ("Absent", statistics.absent, .danger),
            ("Total logs", statistics.total, .neutral),
        ]
    }

    var body: some View {
        LazyVGrid(columns: Array(repeating: GridItem(.flexible(), spacing: 8), count: 3), spacing: 8) {
            ForEach(figures, id: \.label) { figure in
                tile(figure)
            }
        }
        .accessibilityIdentifier("clocking.timesheets.statistics")
    }

    private func tile(_ figure: (label: String, count: Int, tone: Tone)) -> some View {
        let isHighlighted = figure.count > 0 && figure.tone != .neutral
        return VStack(spacing: 2) {
            Text("\(figure.count)")
                .font(.aiku(18, .bold))
                .monospacedDigit()
                .foregroundStyle(isHighlighted ? figure.tone.foreground : AikuColor.text)
            Text(L10n.text(figure.label))
                .font(.aiku(11))
                .multilineTextAlignment(.center)
                .foregroundStyle(AikuColor.text3)
                .fixedSize(horizontal: false, vertical: true)
        }
        .padding(.horizontal, 6)
        .padding(.vertical, 10)
        .frame(maxWidth: .infinity, maxHeight: .infinity)
        .background(isHighlighted ? figure.tone.background : AikuColor.surface, in: RoundedRectangle(cornerRadius: 10))
        .overlay(RoundedRectangle(cornerRadius: 10).strokeBorder(AikuColor.border))
        .accessibilityElement(children: .combine)
    }
}
