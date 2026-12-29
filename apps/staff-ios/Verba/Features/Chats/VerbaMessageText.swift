import SwiftUI
import UIKit

enum VerbaMessageText {
    private static let marks = try? NSRegularExpression(pattern: #"`([^`\n]+)`|\[([^\[\]\n]+)\]\((https?://[^\s()<>"]+)\)|(?<![\w*])\*\*(?=\S)([^\n]*?\S)\*\*(?![\w*])|(?<![\w_])__(?=\S)([^\n]*?\S)__(?![\w_])|(?<![\w~])~~(?=\S)([^\n]*?\S)~~(?![\w~])|(?<![\w*])\*([^*\s](?:[^*\n]*[^*\s])?)\*(?![\w*])|(?<![\w_])_([^_\s](?:[^_\n]*[^_\s])?)_(?![\w_])|(?<![\w~])~([^~\s](?:[^~\n]*[^~\s])?)~(?![\w~])"#)
    private static let emphasisGroups: [(group: Int, intent: InlinePresentationIntent)] = [(4, .stronglyEmphasized), (5, .stronglyEmphasized), (6, .strikethrough), (7, .stronglyEmphasized), (8, .emphasized), (9, .strikethrough)]
    private static let quoteLine = try? NSRegularExpression(pattern: #"^>\s?(.*)$"#)
    private static let ruleLine = try? NSRegularExpression(pattern: #"^\s{0,3}([-*_])(\s*\1){2,}\s*$"#)
    private static let headingLine = try? NSRegularExpression(pattern: #"^\s{0,3}(#{1,6})\s+(.+?)\s*#*\s*$"#)
    private static let bulletLine = try? NSRegularExpression(pattern: #"^(\s*)[-*+]\s+(.*)$"#)
    private static let numberedLine = try? NSRegularExpression(pattern: #"^(\s*)(\d{1,9}[.)])\s+(.*)$"#)
    private static let links = try? NSDataDetector(types: NSTextCheckingResult.CheckingType.link.rawValue)
    private static let linkSchemes: Set<String> = ["http", "https", "mailto"]
    private static let slackBlockTypes: Set<String> = ["paragraph", "pre", "quote", "list", "header", "fields", "context", "buttons", "divider", "attachment"]
    private static let rule = String(repeating: "─", count: 16)

    static func styled(_ text: String, marks: Bool) -> AttributedString {
        var styled = marks ? withBlocks(text) : AttributedString(text)
        colourMentions(in: &styled)
        linkAddresses(in: &styled)
        markCustomEmoji(in: &styled)
        return styled
    }

    static func markCustomEmoji(in styled: inout AttributedString) {
        let plain = String(styled.characters)
        for found in VerbaCustomEmoji.codes(in: plain) {
            let start = plain.distance(from: plain.startIndex, to: found.range.lowerBound)
            let lower = styled.characters.index(styled.startIndex, offsetBy: start)
            let upper = styled.characters.index(lower, offsetBy: found.name.count + 2)
            let piece = styled[lower..<upper]
            guard piece.link == nil, !piece.runs.contains(where: { $0.inlinePresentationIntent?.contains(.code) == true }) else { continue }
            styled[lower..<upper][VerbaCustomEmojiAttribute.self] = VerbaCustomEmojiMark(name: found.name, occurrence: start)
        }
    }

    static func customEmojiNames(in styled: AttributedString) -> [String] {
        styled.runs.compactMap { $0[VerbaCustomEmojiAttribute.self]?.name }
    }

    static func text(_ styled: AttributedString, glyph: (String) -> UIImage?) -> Text {
        var result = Text(verbatim: "")
        var pending = AttributedString()
        for run in styled.runs {
            if let mark = run[VerbaCustomEmojiAttribute.self], let image = glyph(mark.name) {
                result = result + Text(pending) + Text(Image(uiImage: image)).accessibilityLabel(Text(verbatim: VerbaCustomEmoji.code(of: mark.name))).baselineOffset(-4)
                pending = AttributedString()
            } else {
                pending += AttributedString(styled[run.range])
            }
        }
        return result + Text(pending)
    }

    static func slackStyled(_ nodes: VerbaJSON) -> AttributedString {
        var styled = slackSequence(items(nodes), intent: [])
        linkAddresses(in: &styled)
        return styled
    }

    private static func withBlocks(_ text: String) -> AttributedString {
        let parts = text.components(separatedBy: "```")
        guard parts.count > 2 else { return withLines(text) }
        var result = AttributedString()
        for (index, part) in parts.enumerated() {
            if index.isMultiple(of: 2) || index == parts.count - 1 && parts.count.isMultiple(of: 2) {
                result += withLines(index.isMultiple(of: 2) ? part : "```" + part)
            } else {
                var block = AttributedString(part.trimmingCharacters(in: .newlines))
                block.inlinePresentationIntent = .code
                result += block
            }
        }
        return result
    }

    private static func withLines(_ text: String) -> AttributedString {
        var result = AttributedString()
        for (index, line) in text.components(separatedBy: "\n").enumerated() {
            if index > 0 {
                result += AttributedString("\n")
            }
            result += styledLine(line)
        }
        return result
    }

    private static func styledLine(_ line: String) -> AttributedString {
        if let quote = groups(quoteLine, in: line) {
            return barred(withMarks(quote[1], intent: []))
        }
        if groups(ruleLine, in: line) != nil {
            return ruleText()
        }
        if let heading = groups(headingLine, in: line) {
            var title = withMarks(heading[2], intent: .stronglyEmphasized)
            title.font = .system(size: headingSize(level: heading[1].count), weight: .bold)
            return title
        }
        if let bullet = groups(bulletLine, in: line) {
            return AttributedString(bullet[1]) + muted("• ") + withMarks(bullet[2], intent: [])
        }
        if let numbered = groups(numberedLine, in: line) {
            var number = muted(numbered[2])
            number.font = .system(size: 15).monospacedDigit()
            return AttributedString(numbered[1]) + number + AttributedString(" ") + withMarks(numbered[3], intent: [])
        }
        return withMarks(line, intent: [])
    }

    private static func headingSize(level: Int) -> CGFloat {
        switch level {
        case 1: 19.5
        case 2: 17.25
        default: 15
        }
    }

    private static func withMarks(_ text: String, intent: InlinePresentationIntent) -> AttributedString {
        var result = AttributedString()
        let whole = NSRange(text.startIndex..., in: text)
        var from = text.startIndex
        for match in marks?.matches(in: text, range: whole) ?? [] {
            guard let range = Range(match.range, in: text), range.lowerBound >= from else { continue }
            result += plain(String(text[from..<range.lowerBound]), intent: intent)
            if let code = Range(match.range(at: 1), in: text) {
                result += plain(String(text[code]), intent: intent.union(.code))
            } else if let label = Range(match.range(at: 2), in: text), let address = Range(match.range(at: 3), in: text) {
                result += linked(plain(String(text[label]), intent: intent), to: String(text[address]))
            } else if let emphasis = emphasisGroups.first(where: { Range(match.range(at: $0.group), in: text) != nil }),
                      let inner = Range(match.range(at: emphasis.group), in: text) {
                result += withMarks(String(text[inner]), intent: intent.union(emphasis.intent))
            }
            from = range.upperBound
        }
        return result + plain(String(text[from...]), intent: intent)
    }

    private static func slackSequence(_ nodes: [VerbaJSON], intent: InlinePresentationIntent) -> AttributedString {
        var result = AttributedString()
        var previousIsBlock = false
        for (index, node) in nodes.enumerated() {
            let isBlock = slackBlockTypes.contains(node["type"]?.string ?? "")
            if index > 0, isBlock || previousIsBlock {
                result += AttributedString("\n")
            }
            result += slackNode(node, intent: intent)
            previousIsBlock = isBlock
        }
        return result
    }

    private static func slackNode(_ node: VerbaJSON, intent: InlinePresentationIntent) -> AttributedString {
        let children = items(node["children"] ?? node["elements"] ?? node["nodes"])
        switch node["type"]?.string {
        case "text":
            return plain(node["text"]?.string ?? "", intent: intent)
        case "br":
            return AttributedString("\n")
        case "bold":
            return slackSequence(children, intent: intent.union(.stronglyEmphasized))
        case "italic":
            return slackSequence(children, intent: intent.union(.emphasized))
        case "strike":
            return slackSequence(children, intent: intent.union(.strikethrough))
        case "code", "pre":
            return plain(node["text"]?.string ?? "", intent: intent.union(.code))
        case "link":
            let address = node["url"]?.string ?? ""
            return linked(plain(node["text"]?.string ?? node["label"]?.string ?? address, intent: intent), to: address)
        case "user":
            return mention("@" + (node["name"]?.string ?? "unknown"), dimmed: node["outside"]?.bool == true)
        case "channel":
            return mention("#" + (node["name"]?.string ?? "unknown"), dimmed: false)
        case "group":
            return mention(node["label"]?.string ?? "@group", dimmed: false)
        case "broadcast":
            return mention("@" + (node["range"]?.string ?? ""), dimmed: false)
        case "emoji":
            if node["unicode"]?.string == nil, let name = node["name"]?.string, VerbaCustomEmoji.names.contains(name) {
                var code = plain(VerbaCustomEmoji.code(of: name), intent: intent)
                code[VerbaCustomEmojiAttribute.self] = VerbaCustomEmojiMark(name: name, occurrence: Int.random(in: 0..<Int.max))
                return code
            }
            return plain(node["unicode"]?.string ?? ":\(node["name"]?.string ?? ""):", intent: intent)
        case "quote":
            return barred(slackSequence(children, intent: intent))
        case "header":
            return slackSequence(children, intent: intent.union(.stronglyEmphasized))
        case "context":
            var context = slackSequence(children, intent: intent)
            context.font = .system(size: 13)
            return dim(context)
        case "divider":
            return ruleText()
        case "buttons":
            return muted(items(node["labels"]).compactMap(\.string).map { "[\($0)]" }.joined(separator: " "))
        case "fields":
            return joinedLines(items(node["items"]).map { slackSequence(items($0), intent: intent) })
        case "list":
            let isOrdered = node["ordered"]?.bool == true
            let start = node["start"]?.int ?? 1
            return joinedLines(items(node["items"]).enumerated().map { index, item in
                muted(isOrdered ? "\(start + index). " : "• ") + slackSequence(items(item), intent: intent)
            })
        case "attachment":
            var lines: [AttributedString] = []
            if let author = node["author"]?.string, !author.isEmpty {
                lines.append(muted(author))
            }
            if let title = node["title"]?.string, !title.isEmpty {
                let bold = plain(title, intent: intent.union(.stronglyEmphasized))
                lines.append(node["title_url"]?.string.map { linked(bold, to: $0) } ?? bold)
            }
            let blocks = items(node["blocks"])
            if !blocks.isEmpty {
                lines.append(slackSequence(blocks, intent: intent))
            }
            let footer = items(node["footer"])
            if !footer.isEmpty {
                lines.append(dim(slackSequence(footer, intent: intent)))
            }
            return barred(joinedLines(lines))
        default:
            return slackSequence(children, intent: intent)
        }
    }

    private static func items(_ value: VerbaJSON?) -> [VerbaJSON] {
        if case .array(let values)? = value { return values }
        return []
    }

    private static func joinedLines(_ lines: [AttributedString]) -> AttributedString {
        var result = AttributedString()
        for (index, line) in lines.enumerated() {
            if index > 0 {
                result += AttributedString("\n")
            }
            result += line
        }
        return result
    }

    private static func groups(_ pattern: NSRegularExpression?, in line: String) -> [String]? {
        guard let match = pattern?.firstMatch(in: line, range: NSRange(line.startIndex..., in: line)) else { return nil }
        return (0..<match.numberOfRanges).map { index in
            Range(match.range(at: index), in: line).map { String(line[$0]) } ?? ""
        }
    }

    private static func plain(_ text: String, intent: InlinePresentationIntent) -> AttributedString {
        var piece = AttributedString(text)
        if !intent.isEmpty {
            piece.inlinePresentationIntent = intent
        }
        return piece
    }

    private static func linked(_ label: AttributedString, to address: String) -> AttributedString {
        guard let url = URL(string: address), linkSchemes.contains(url.scheme?.lowercased() ?? "") else { return label }
        var piece = label
        piece.link = url
        piece.underlineStyle = .single
        return piece
    }

    private static func mention(_ text: String, dimmed: Bool) -> AttributedString {
        var piece = AttributedString(text)
        piece.foregroundColor = dimmed ? VerbaColor.faint : VerbaColor.link
        piece.backgroundColor = VerbaColor.mentionSoft
        return piece
    }

    private static func muted(_ text: String) -> AttributedString {
        var piece = AttributedString(text)
        piece.foregroundColor = VerbaColor.muted
        return piece
    }

    private static func dim(_ text: AttributedString) -> AttributedString {
        var piece = text
        for run in piece.runs where run.link == nil {
            piece[run.range].foregroundColor = VerbaColor.muted
        }
        return piece
    }

    private static func ruleText() -> AttributedString {
        var line = AttributedString(rule)
        line.foregroundColor = VerbaColor.faint
        return line
    }

    private static func barred(_ text: AttributedString) -> AttributedString {
        var bar = AttributedString("▎ ")
        bar.foregroundColor = VerbaColor.faint
        let dimmed = dim(text)
        var result = bar
        var lineStart = dimmed.startIndex
        var index = lineStart
        while index < dimmed.endIndex {
            let next = dimmed.index(afterCharacter: index)
            if dimmed.characters[index] == "\n" {
                result += AttributedString(dimmed[lineStart..<next]) + bar
                lineStart = next
            }
            index = next
        }
        return result + AttributedString(dimmed[lineStart...])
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
            guard let url = match.url, linkSchemes.contains(url.scheme?.lowercased() ?? ""),
                  let range = Range(match.range, in: text), let place = Range(range, in: styled) else { continue }
            styled[place].link = url
            styled[place].underlineStyle = .single
        }
    }
}
