import SwiftUI

enum VerbaMessageText {
    private static let marks = try? NSRegularExpression(pattern: #"`([^`\n]+)`|(?<![\w*])\*([^*\s](?:[^*\n]*[^*\s])?)\*(?![\w*])|(?<![\w_])_([^_\s](?:[^_\n]*[^_\s])?)_(?![\w_])|(?<![\w~])~([^~\s](?:[^~\n]*[^~\s])?)~(?![\w~])"#)
    private static let links = try? NSDataDetector(types: NSTextCheckingResult.CheckingType.link.rawValue)
    private static let intents: [InlinePresentationIntent] = [.code, .stronglyEmphasized, .emphasized, .strikethrough]

    static func styled(_ text: String, marks: Bool) -> AttributedString {
        var styled = marks ? withBlocks(text) : AttributedString(text)
        colourMentions(in: &styled)
        linkAddresses(in: &styled)
        return styled
    }

    private static func withBlocks(_ text: String) -> AttributedString {
        let parts = text.components(separatedBy: "```")
        guard parts.count > 2 else { return withMarks(text, intent: []) }
        var result = AttributedString()
        for (index, part) in parts.enumerated() {
            if index.isMultiple(of: 2) || index == parts.count - 1 && parts.count.isMultiple(of: 2) {
                result += withMarks(index.isMultiple(of: 2) ? part : "```" + part, intent: [])
            } else {
                var block = AttributedString(part.trimmingCharacters(in: .newlines))
                block.inlinePresentationIntent = .code
                result += block
            }
        }
        return result
    }

    private static func withMarks(_ text: String, intent: InlinePresentationIntent) -> AttributedString {
        var result = AttributedString()
        let whole = NSRange(text.startIndex..., in: text)
        var from = text.startIndex
        for match in marks?.matches(in: text, range: whole) ?? [] {
            guard let range = Range(match.range, in: text), range.lowerBound >= from else { continue }
            result += plain(String(text[from..<range.lowerBound]), intent: intent)
            for group in 1...4 {
                guard let inner = Range(match.range(at: group), in: text) else { continue }
                let marked = intent.union(intents[group - 1])
                result += group == 1 ? plain(String(text[inner]), intent: marked) : withMarks(String(text[inner]), intent: marked)
            }
            from = range.upperBound
        }
        return result + plain(String(text[from...]), intent: intent)
    }

    private static func plain(_ text: String, intent: InlinePresentationIntent) -> AttributedString {
        var piece = AttributedString(text)
        if !intent.isEmpty {
            piece.inlinePresentationIntent = intent
        }
        return piece
    }

    private static func colourMentions(in styled: inout AttributedString) {
        var searchStart = styled.startIndex
        while let atRange = styled[searchStart...].range(of: "@") {
            var end = atRange.upperBound
            while end < styled.endIndex, styled.characters[end].isLetter {
                end = styled.index(afterCharacter: end)
            }
            if end > atRange.upperBound {
                styled[atRange.lowerBound..<end].foregroundColor = VerbaColor.link
                styled[atRange.lowerBound..<end].backgroundColor = VerbaColor.mentionSoft
            }
            searchStart = end
        }
    }

    private static func linkAddresses(in styled: inout AttributedString) {
        let text = String(styled.characters)
        for match in links?.matches(in: text, range: NSRange(text.startIndex..., in: text)) ?? [] {
            guard let url = match.url, ["http", "https", "mailto"].contains(url.scheme?.lowercased() ?? ""),
                  let range = Range(match.range, in: text), let place = Range(range, in: styled) else { continue }
            styled[place].link = url
            styled[place].underlineStyle = .single
        }
    }
}
