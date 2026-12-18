import SwiftUI

enum VerbaStatsHeat {
    static let weeksShown = 26

    static func colour(_ level: Int) -> Color {
        switch level {
        case 1: Color(hex: 0xF6D2B8)
        case 2: Color(hex: 0xEEAA7C)
        case 3: Color(hex: 0xE08048)
        case 4: Color(hex: 0xC2571F)
        default: VerbaColor.surfaceSoft
        }
    }

    static func level(_ count: Int, most: Int) -> Int {
        count <= 0 || most <= 0 ? 0 : max(1, Int((4.0 * Double(count) / Double(most)).rounded(.up)))
    }

    static var calendar: Calendar {
        var calendar = Calendar(identifier: .gregorian)
        calendar.firstWeekday = 2
        return calendar
    }

    static func date(_ day: String?) -> Date? {
        guard let parts = day?.split(separator: "-").compactMap({ Int($0) }), parts.count == 3 else { return nil }
        return calendar.date(from: DateComponents(year: parts[0], month: parts[1], day: parts[2]))
    }

    static func weekdayName(_ isoWeekday: Int) -> String {
        var calendar = calendar
        calendar.locale = L10n.formatLocale
        return calendar.shortWeekdaySymbols[isoWeekday % 7]
    }
}

struct VerbaStatsCalendar: View {
    let stats: VerbaAPIChatStats

    private struct Cell: Hashable {
        let date: Date
        let count: Int
        let level: Int
        let inRange: Bool
        let isLast: Bool
    }

    private var weeks: [[Cell]] {
        let calendar = VerbaStatsHeat.calendar
        guard let end = VerbaStatsHeat.date(stats.to) else { return [] }
        var counts: [Date: Int] = [:]
        for day in stats.days ?? [] {
            if let date = VerbaStatsHeat.date(day.day) {
                counts[date] = day.messages ?? 0
            }
        }
        let most = counts.values.max() ?? 0
        var start = VerbaStatsHeat.date(stats.from) ?? end
        if let shownFrom = calendar.date(byAdding: .day, value: 1 - VerbaStatsHeat.weeksShown * 7, to: end), start < shownFrom {
            start = shownFrom
        }
        let offset = (calendar.component(.weekday, from: start) + 5) % 7
        guard var cursor = calendar.date(byAdding: .day, value: -offset, to: start) else { return [] }
        var weeks: [[Cell]] = []
        while cursor <= end, weeks.count <= VerbaStatsHeat.weeksShown {
            var week: [Cell] = []
            for _ in 0..<7 {
                let count = counts[cursor] ?? 0
                week.append(Cell(date: cursor, count: count, level: VerbaStatsHeat.level(count, most: most), inRange: cursor >= start && cursor <= end, isLast: cursor == end))
                cursor = calendar.date(byAdding: .day, value: 1, to: cursor) ?? cursor.addingTimeInterval(86_400)
            }
            weeks.append(week)
        }
        return weeks
    }

    var body: some View {
        let weeks = weeks
        let isDense = weeks.count > 8
        let side: CGFloat = isDense ? 10 : 20
        let gap: CGFloat = isDense ? 2 : 6
        HStack(spacing: gap) {
            ForEach(Array(weeks.enumerated()), id: \.offset) { _, week in
                VStack(spacing: gap) {
                    ForEach(week, id: \.date) { cell in
                        RoundedRectangle(cornerRadius: isDense ? 2 : 5)
                            .fill(VerbaStatsHeat.colour(cell.level))
                            .frame(width: side, height: side)
                            .overlay(RoundedRectangle(cornerRadius: isDense ? 2 : 5).strokeBorder(VerbaStatsHeat.colour(4), lineWidth: cell.isLast ? 1 : 0))
                            .opacity(cell.inRange ? 1 : 0)
                    }
                }
            }
        }
        .frame(maxWidth: .infinity)
        .padding(12)
        .background(VerbaColor.surfaceSoft.opacity(0.5), in: RoundedRectangle(cornerRadius: 8))
        .accessibilityElement(children: .ignore)
        .accessibilityLabel(Text("Messages per day"))
    }
}

struct VerbaStatsHours: View {
    let hours: [[Int]]

    var body: some View {
        var counts: [Int: Int] = [:]
        for row in hours where row.count == 3 {
            counts[row[0] * 100 + row[1]] = row[2]
        }
        let most = counts.values.max() ?? 0
        return VStack(alignment: .leading, spacing: 6) {
            Text("When people chat")
                .font(.system(size: 14, weight: .bold))
                .foregroundStyle(VerbaColor.text)
            VStack(alignment: .leading, spacing: 2) {
                ForEach(1...7, id: \.self) { weekday in
                    HStack(spacing: 2) {
                        Text(verbatim: VerbaStatsHeat.weekdayName(weekday))
                            .font(.system(size: 10))
                            .foregroundStyle(VerbaColor.muted)
                            .frame(width: 30, alignment: .leading)
                        ForEach(0..<24, id: \.self) { hour in
                            RoundedRectangle(cornerRadius: 2)
                                .fill(VerbaStatsHeat.colour(VerbaStatsHeat.level(counts[weekday * 100 + hour] ?? 0, most: most)))
                                .frame(maxWidth: .infinity)
                                .frame(height: 11)
                        }
                    }
                }
                HStack(spacing: 2) {
                    Color.clear.frame(width: 30, height: 1)
                    ForEach(0..<24, id: \.self) { hour in
                        Text(verbatim: hour.isMultiple(of: 6) ? String(hour) : "")
                            .font(.system(size: 9))
                            .foregroundStyle(VerbaColor.faint)
                            .frame(maxWidth: .infinity)
                    }
                }
            }
            .accessibilityHidden(true)
        }
        .padding(.top, 6)
    }
}
