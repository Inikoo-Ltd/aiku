import Foundation

struct VerbaCustomEmojiMark: Hashable, Sendable {
    let name: String
    let occurrence: Int
}

enum VerbaCustomEmojiAttribute: AttributedStringKey {
    typealias Value = VerbaCustomEmojiMark
    static let name = "verbaCustomEmoji"
}

enum VerbaCustomEmoji {
    static let names = ["catjam", "cat-roomba"]
    private static let wholeCode = try? NSRegularExpression(pattern: #"^:([^\s:]+):$"#)
    private static let codeInText = try? NSRegularExpression(pattern: #":([a-z0-9_+-]+):"#)

    static func assetName(of name: String) -> String {
        "VerbaEmoji-" + name
    }

    static func code(of name: String) -> String {
        ":\(name):"
    }

    static func name(of emoji: String) -> String? {
        guard let wholeCode, let match = wholeCode.firstMatch(in: emoji, range: NSRange(emoji.startIndex..., in: emoji)), let name = Range(match.range(at: 1), in: emoji) else { return nil }
        return String(emoji[name])
    }

    static func pictureName(of emoji: String) -> String? {
        name(of: emoji).flatMap { names.contains($0) ? $0 : nil }
    }

    static func codes(in text: String) -> [(range: Range<String.Index>, name: String)] {
        guard let codeInText, text.contains(":") else { return [] }
        return codeInText.matches(in: text, range: NSRange(text.startIndex..., in: text)).compactMap { match in
            guard let whole = Range(match.range, in: text), let name = Range(match.range(at: 1), in: text), names.contains(String(text[name])) else { return nil }
            if whole.lowerBound > text.startIndex {
                let before = text[text.index(before: whole.lowerBound)]
                if before.isLetter || before.isNumber || before == "/" { return nil }
            }
            return (whole, String(text[name]))
        }
    }

    static func matching(_ query: String) -> [String] {
        let wanted = query.lowercased()
        guard wanted.count >= 2 else { return [] }
        return names.filter { $0.hasPrefix(wanted) } + names.filter { !$0.hasPrefix(wanted) && $0.contains(wanted) }
    }

    static func joined(_ emoji: String, after text: String) -> String {
        guard pictureName(of: emoji) != nil, let last = text.last, !last.isWhitespace else { return text + emoji }
        return text + " " + emoji
    }
}
