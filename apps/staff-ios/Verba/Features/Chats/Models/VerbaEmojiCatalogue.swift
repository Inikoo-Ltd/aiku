import Foundation

struct VerbaEmojiEntry: Hashable, Sendable {
    let emoji: String
    let name: String
    let group: Int
    let codes: [String]
    let tags: [String]
    let skins: [String]
    let version: Double
    let slackName: String?

    func withTone(_ tone: Int) -> String {
        tone > 0 && tone <= skins.count ? skins[tone - 1] : emoji
    }
}

struct VerbaEmojiCategory: Hashable, Sendable {
    let id: Int
    let title: String
    let icon: String
}

struct VerbaSkinTone: Hashable, Sendable {
    let tone: Int
    let hand: String
    let title: String
}

enum VerbaEmojiCatalogue {
    static let recentLimit = 32

    static let oftenUsed = ["✅", "👀", "🙌", "👍", "👎", "🙏", "❤️", "😂", "🎉", "🔥", "💯", "👏", "😊", "🤔", "😅", "😮"]

    static let categories = [
        VerbaEmojiCategory(id: 0, title: "Smileys and emotions", icon: "😀"),
        VerbaEmojiCategory(id: 1, title: "People and body", icon: "👋"),
        VerbaEmojiCategory(id: 3, title: "Animals and nature", icon: "🐻"),
        VerbaEmojiCategory(id: 4, title: "Food and drink", icon: "🍔"),
        VerbaEmojiCategory(id: 5, title: "Travel and places", icon: "✈️"),
        VerbaEmojiCategory(id: 6, title: "Activities", icon: "⚽"),
        VerbaEmojiCategory(id: 7, title: "Objects", icon: "💡"),
        VerbaEmojiCategory(id: 8, title: "Symbols", icon: "🔣"),
        VerbaEmojiCategory(id: 9, title: "Flags", icon: "🏁"),
    ]

    static let skinTones = [
        VerbaSkinTone(tone: 0, hand: "✋", title: "Default skin tone"),
        VerbaSkinTone(tone: 1, hand: "✋🏻", title: "Light skin tone"),
        VerbaSkinTone(tone: 2, hand: "✋🏼", title: "Medium-light skin tone"),
        VerbaSkinTone(tone: 3, hand: "✋🏽", title: "Medium skin tone"),
        VerbaSkinTone(tone: 4, hand: "✋🏾", title: "Medium-dark skin tone"),
        VerbaSkinTone(tone: 5, hand: "✋🏿", title: "Dark skin tone"),
    ]

    static let entries: [VerbaEmojiEntry] = {
        guard let url = Bundle.main.url(forResource: "VerbaEmoji", withExtension: "json"), let data = try? Data(contentsOf: url) else { return [] }
        return entries(from: data, newestVersion: newestShownVersion)
    }()

    private static let byEmoji: [String: (entry: VerbaEmojiEntry, tone: Int)] = {
        var found: [String: (entry: VerbaEmojiEntry, tone: Int)] = [:]
        for entry in entries {
            found[withoutVariation(entry.emoji)] = (entry, 0)
            for (index, skin) in entry.skins.enumerated() {
                found[withoutVariation(skin)] = (entry, index + 1)
            }
        }
        return found
    }()

    static var newestShownVersion: Double {
        ProcessInfo.processInfo.isOperatingSystemAtLeast(OperatingSystemVersion(majorVersion: 18, minorVersion: 4, patchVersion: 0)) ? 16 : 15.1
    }

    static func entries(from data: Data, newestVersion: Double) -> [VerbaEmojiEntry] {
        guard let rows = try? JSONSerialization.jsonObject(with: data) as? [[Any]] else { return [] }
        return rows.compactMap { row in
            guard row.count >= 8,
                  let emoji = row[0] as? String,
                  let name = row[1] as? String,
                  let group = row[2] as? Int,
                  let codes = row[3] as? String,
                  let tags = row[4] as? String,
                  let skins = row[5] as? String,
                  let version = (row[6] as? NSNumber)?.doubleValue,
                  let slackName = row[7] as? String,
                  version <= newestVersion else { return nil }
            return VerbaEmojiEntry(
                emoji: emoji,
                name: name,
                group: group,
                codes: codes.split(separator: " ").map(String.init),
                tags: tags.split(separator: " ").map(String.init),
                skins: skins.split(separator: " ").map(String.init),
                version: version,
                slackName: slackName.isEmpty ? nil : slackName
            )
        }
    }

    static func lookUp(_ emoji: String) -> (entry: VerbaEmojiEntry, tone: Int)? {
        byEmoji[withoutVariation(emoji)]
    }

    static func entries(of emojis: [String]) -> [VerbaEmojiEntry] {
        emojis.compactMap { lookUp($0)?.entry }
    }

    static func inCategory(_ id: Int) -> [VerbaEmojiEntry] {
        entries.filter { $0.group == id }
    }

    static func slackName(of emoji: String) -> String? {
        guard let found = lookUp(emoji), let name = found.entry.slackName else { return nil }
        return found.tone > 0 ? "\(name)::skin-tone-\(found.tone + 1)" : name
    }

    static func baseForm(of emoji: String) -> String {
        lookUp(emoji)?.entry.emoji ?? emoji
    }

    static func find(_ query: String, in candidates: [VerbaEmojiEntry] = entries, limit: Int = 160) -> [VerbaEmojiEntry] {
        var text = query.trimmingCharacters(in: .whitespaces).lowercased()
        if text.hasPrefix(":") { text.removeFirst() }
        if text.hasSuffix(":") { text.removeLast() }
        guard !text.isEmpty else { return [] }
        func rank(_ entry: VerbaEmojiEntry) -> Int {
            let name = entry.name.lowercased()
            if entry.codes.contains(text) { return 0 }
            if entry.codes.contains(where: { $0.hasPrefix(text) }) { return 1 }
            if name.hasPrefix(text) { return 2 }
            if entry.codes.contains(where: { $0.contains(text) }) { return 3 }
            if name.contains(text) { return 4 }
            if entry.tags.contains(where: { $0.hasPrefix(text) }) { return 5 }
            return 9
        }
        return candidates.enumerated()
            .map { (offset: $0.offset, entry: $0.element, rank: rank($0.element)) }
            .filter { $0.rank < 9 }
            .sorted { ($0.rank, $0.offset) < ($1.rank, $1.offset) }
            .prefix(limit)
            .map(\.entry)
    }

    static func isSearchWords(_ text: String) -> Bool {
        let allowed = CharacterSet.letters.union(.decimalDigits).union(CharacterSet(charactersIn: ":_+ -"))
        return text.unicodeScalars.allSatisfy { allowed.contains($0) }
    }

    static func remembering(_ emoji: String, in recent: [String]) -> [String] {
        let base = baseForm(of: emoji)
        return Array(([base] + recent.filter { $0 != base }).prefix(recentLimit))
    }

    private static func withoutVariation(_ emoji: String) -> String {
        emoji.replacingOccurrences(of: "\u{FE0F}", with: "")
    }
}
