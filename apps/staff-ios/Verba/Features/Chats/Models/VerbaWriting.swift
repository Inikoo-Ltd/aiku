import Foundation

struct VerbaMentionable: Identifiable, Hashable, Codable, Sendable {
    let id: String
    let label: String
}

enum VerbaSlackMentions {
    static let everyoneConfirmAbove = 6
    static let suggestionLimit = 6
    static let channelSuggestionLimit = 8
    static let channelPrefix = "#"
    private static let mark = "\u{E000}"
    private static let everyoneIDs = ["!here", "!channel"]

    static func matching(_ query: String, in people: [VerbaMentionable]) -> [VerbaMentionable] {
        Array(people.lazy.filter { query.isEmpty || $0.label.localizedCaseInsensitiveContains(query) }.prefix(suggestionLimit))
    }

    static func matchingChannels(_ query: String, in channels: [VerbaMentionable]) -> [VerbaMentionable] {
        let wanted = query.lowercased()
        return Array(channels.lazy.filter { channel in
            let name = channel.label.lowercased()
            return name.hasPrefix(wanted) || name.split(whereSeparator: { $0 == " " || $0 == "_" || $0 == "-" }).contains { $0.hasPrefix(wanted) }
        }.prefix(channelSuggestionLimit))
    }

    static func typed(_ mention: VerbaMentionable) -> String {
        (isChannel(mention) ? channelPrefix : "@") + mention.label
    }

    static func isChannel(_ mention: VerbaMentionable) -> Bool {
        mention.id.hasPrefix(channelPrefix)
    }

    static func stillChosen(_ chosen: [VerbaMentionable], in text: String) -> [VerbaMentionable] {
        chosen.filter { text.contains(typed($0)) }
    }

    static func encoded(_ text: String, chosen: [VerbaMentionable]) -> String {
        let people = chosen.sorted { $0.label.count > $1.label.count }
        var result = ""
        var rest = Substring(text.replacingOccurrences(of: mark, with: ""))
        while let at = rest.firstIndex(where: { $0 == "@" || $0 == "#" }) {
            result += String(rest[..<at])
            let sign = rest[at]
            let after = rest[rest.index(after: at)...]
            if let person = people.first(where: { (isChannel($0) == (sign == "#")) && isNamed($0, at: after) }) {
                result += token(of: person)
                rest = after.dropFirst(person.label.count)
            } else {
                result.append(sign)
                rest = after
            }
        }
        return result + String(rest)
    }

    static func asksEveryone(_ encoded: String, memberCount: Int?) -> Bool {
        guard everyoneIDs.contains(where: { encoded.contains(mark + $0 + mark) }) else { return false }
        let members = memberCount ?? 0
        return members == 0 || members > everyoneConfirmAbove
    }

    static func boxText(_ stored: String, people: [VerbaMentionable]) -> (text: String, chosen: [VerbaMentionable]) {
        guard stored.contains("<@") || stored.contains("<!") || stored.contains("<#") else { return (stored, []) }
        var text = stored
        var chosen: [VerbaMentionable] = []
        for person in people {
            let code = "<\(slackCode(of: person))>"
            let name = typed(person)
            guard text.contains(code), !text.contains(name) else { continue }
            let named = text.replacingOccurrences(of: code, with: name)
            let sent = encoded(named, chosen: chosen + [person])
            guard sent.components(separatedBy: token(of: person)).count == text.components(separatedBy: code).count else { continue }
            text = named
            chosen.append(person)
        }
        return (text, chosen)
    }

    private static func slackCode(of person: VerbaMentionable) -> String {
        person.id.hasPrefix("!") || isChannel(person) ? person.id : "@" + person.id
    }

    private static func token(of person: VerbaMentionable) -> String {
        mark + slackCode(of: person) + mark
    }

    private static func isNamed(_ person: VerbaMentionable, at text: Substring) -> Bool {
        guard !person.label.isEmpty, text.hasPrefix(person.label) else { return false }
        guard let next = text.dropFirst(person.label.count).first else { return true }
        return !next.isLetter && !next.isNumber && next != "_"
    }
}

enum VerbaTextLimit: Sendable {
    case verba
    case slack

    var characters: Int {
        self == .slack ? 40_000 : 5_000
    }

    private var shownFrom: Int {
        self == .slack ? 36_000 : 4_000
    }

    static func count(_ text: String) -> Int {
        text.trimmingCharacters(in: .whitespacesAndNewlines).unicodeScalars.count
    }

    func isTooLong(_ text: String) -> Bool {
        Self.count(text) > characters
    }

    @MainActor
    func note(for text: String) -> String? {
        let count = Self.count(text)
        guard count >= shownFrom else { return nil }
        let locale = L10n.formatLocale
        let shownCount = count.formatted(.number.locale(locale))
        let shownLimit = characters.formatted(.number.locale(locale))
        return count > characters
            ? L10n.format("Too long to send: %@ of %@ characters. Shorten it or send it in parts.", shownCount, shownLimit)
            : L10n.format("%@ of %@ characters. Longer messages cannot be sent.", shownCount, shownLimit)
    }
}

enum VerbaWritingPlace: Hashable, Sendable {
    case chat(String)
    case thread(chatID: String, messageID: Int)

    var key: String {
        switch self {
        case .chat(let chatID): Self.chatKey(chatID)
        case .thread(let chatID, let messageID): "\(Self.chatKey(chatID)).thread.\(messageID)"
        }
    }

    private static func chatKey(_ chatID: String) -> String {
        chatID.hasPrefix("slack-") ? String(chatID.dropFirst("slack-".count)) : chatID
    }
}

struct VerbaUnsentWork: Equatable, Sendable {
    var text = ""
    var mentions: [VerbaMentionable] = []
    var files: [VerbaPendingFile] = []
    var quote: VerbaQuote?
    var alsoToChannel = false

    var hasText: Bool {
        !text.trimmingCharacters(in: .whitespacesAndNewlines).isEmpty
    }

    var isEmpty: Bool {
        text.isEmpty && files.isEmpty && quote == nil && !alsoToChannel
    }

    func left(after sent: VerbaUnsentWork) -> VerbaUnsentWork {
        var left = self
        let words = sent.text.trimmingCharacters(in: .whitespacesAndNewlines)
        let typed = String(text.drop(while: \.isWhitespace))
        if typed.hasPrefix(words) {
            left.text = String(typed.dropFirst(words.count).drop(while: \.isWhitespace))
        }
        left.mentions = VerbaSlackMentions.stillChosen(mentions, in: left.text)
        left.files = files.filter { !sent.files.contains($0) }
        if quote == sent.quote {
            left.quote = nil
        }
        left.alsoToChannel = false
        return left
    }
}

struct VerbaOutgoing: Sendable {
    let key = UUID().uuidString
    var text = ""
    var mentions: [VerbaMentionable] = []
    var files: [VerbaPendingFile] = []
    var voice: VerbaRecordedVoice?
    var gifURL: String?
    var quote: VerbaQuote?
    var alsoToChannel = false
    var notifiesEveryone = false

    init(_ work: VerbaUnsentWork, notifiesEveryone: Bool = false) {
        text = work.text.trimmingCharacters(in: .whitespacesAndNewlines)
        mentions = work.mentions
        files = work.files
        quote = work.quote
        alsoToChannel = work.alsoToChannel && work.files.isEmpty
        self.notifiesEveryone = notifiesEveryone
    }

    init(voice: VerbaRecordedVoice, quote: VerbaQuote? = nil) {
        self.voice = voice
        self.quote = quote
    }

    init(gifURL: String, quote: VerbaQuote? = nil) {
        self.gifURL = gifURL
        self.quote = quote
        text = gifURL
    }

    var isEmpty: Bool {
        text.isEmpty && files.isEmpty && voice == nil
    }

    var slackText: String {
        VerbaSlackMentions.encoded(text, chosen: mentions)
    }

    var attachment: VerbaAttachment? {
        if let voice { return .voice(seconds: Int(voice.seconds.rounded())) }
        if let gifURL { return .gif(name: URL(string: gifURL)?.lastPathComponent ?? "GIF") }
        return files.first?.attachment
    }
}

enum VerbaSendingNote {
    static func key(sending attachments: [VerbaAttachment]) -> String? {
        if attachments.contains(where: { if case .voice = $0 { true } else { false } }) {
            return "Sending voice note…"
        }
        if attachments.contains(where: { if case .gif = $0 { false } else { true } }) {
            return "Sending… big files can take a minute"
        }
        return nil
    }
}

enum VerbaWriteOutcome: Sendable {
    case done
    case asksEveryone
    case refused(String)
}

struct VerbaEveryoneQuestion: Identifiable, Equatable, Sendable {
    let id = UUID()
    let messageID: Int
    let chatID: String
    var threadID: Int?
}

extension Error {
    var asksEveryone: Bool {
        guard let error = self as? APIError, case .validation(_, _, let fields) = error else { return false }
        return fields["notify_everyone"] != nil
    }

    var isForbidden: Bool {
        switch self as? APIError {
        case .rejected(_, statusCode: 403), .http(statusCode: 403): true
        default: false
        }
    }

    var isTooLarge: Bool {
        switch self as? APIError {
        case .rejected(_, statusCode: 413), .http(statusCode: 413): true
        default: false
        }
    }

    var isMovedToSlack: Bool {
        guard let error = self as? APIError, case .validation(_, _, let fields) = error else { return false }
        return fields["slack"] != nil
    }

    func shownReason(orElse sentence: String) -> String {
        if let blocked = self as? VerbaSendBlocked { return blocked.reason ?? sentence }
        guard let error = self as? APIError else { return sentence }
        switch error {
        case .validation, .tooManyAttempts, .offline, .unauthorized: return error.localizedDescription
        case .rejected(_, let statusCode): return statusCode == 404 ? sentence : error.localizedDescription
        case .http, .invalidResponse, .unexpectedBody: return sentence
        }
    }
}
