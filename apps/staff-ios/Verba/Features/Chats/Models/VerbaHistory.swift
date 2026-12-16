import Foundation

struct VerbaDatedMessage: Sendable {
    let date: Date?
    let message: VerbaMessage
}

struct VerbaHistory: Sendable {
    static let pageSize = 50

    var dates: [Int: Date] = [:]
    var oldestID: Int?
    var oldestDate: Date?
    var cursor: String?
    var hasOlder = false
    var slackOldestTS: String?
    var slackOldestDate: Date?
    var hasOlderSlack = false
    var isExtended = false
    var isSlackChat = false

    var canLoadOlder: Bool {
        hasOlder || hasOlderSlack
    }

    var loadsSlackNext: Bool {
        hasOlderSlack && (!hasOlder || (slackOldestDate ?? .distantPast) > (oldestDate ?? .distantPast))
    }

    func startsWhere(_ other: VerbaHistory?) -> Bool {
        oldestID == other?.oldestID && cursor == other?.cursor && slackOldestTS == other?.slackOldestTS
    }

    mutating func remember(_ rows: [VerbaDatedMessage]) {
        for row in rows {
            dates[row.message.id] = row.date
        }
    }

    mutating func recordSlack(_ page: VerbaAPIDirectSlackPage?) {
        let rows = page?.messages ?? []
        guard let oldest = rows.compactMap(\.ts).min() else {
            hasOlderSlack = false
            return
        }
        slackOldestTS = oldest
        slackOldestDate = rows.compactMap { VerbaRemote.date($0.sentAt) }.min()
        hasOlderSlack = page?.hasMore ?? false
    }

    func ordered(_ messages: [VerbaMessage]) -> [VerbaMessage] {
        messages.enumerated()
            .sorted { (dates[$0.element.id] ?? .distantFuture, $0.offset) < (dates[$1.element.id] ?? .distantFuture, $1.offset) }
            .map(\.element)
    }

    func olderThanPage(_ page: VerbaHistory, pageIDs: Set<Int>, in loaded: [VerbaMessage]) -> [VerbaMessage]? {
        for isSlack in [false, true] {
            let half = loaded.filter { isSlackHalf($0) == isSlack && dates[$0.id] != nil }
            let pageHasOlder = isSlack ? page.hasOlderSlack : page.hasOlder
            guard half.isEmpty || !pageHasOlder || half.contains(where: { pageIDs.contains($0.id) }) else { return nil }
        }
        return loaded.filter { message in
            guard !pageIDs.contains(message.id), let date = dates[message.id], let oldest = isSlackHalf(message) ? page.slackOldestDate : page.oldestDate else { return false }
            return date <= oldest
        }
    }

    private func isSlackHalf(_ message: VerbaMessage) -> Bool {
        message.isSlack && !isSlackChat
    }

    static func slackDate(_ ts: String?) -> Date? {
        ts.flatMap(Double.init).map(Date.init(timeIntervalSince1970:))
    }
}
