import Foundation

enum VerbaChecklist {
    static let open = "- [ ] "
    static let done = "- [x] "

    struct Block: Equatable, Identifiable {
        let id: Int
        var lineCount: Int
        var isCheck: Bool
        var isDone: Bool
        var content: String

        func contains(line: Int) -> Bool {
            line >= id && line < id + lineCount
        }
    }

    static func lines(_ text: String) -> [String] {
        text.split(separator: "\n", omittingEmptySubsequences: false).map(String.init)
    }

    static func isCheck(_ line: String) -> Bool {
        line.hasPrefix(open) || line.hasPrefix(done)
    }

    static func content(of line: String) -> String {
        isCheck(line) ? String(line.dropFirst(open.count)) : line
    }

    static func blocks(_ text: String) -> [Block] {
        var blocks: [Block] = []
        for (index, line) in lines(text).enumerated() {
            if isCheck(line) {
                blocks.append(Block(id: index, lineCount: 1, isCheck: true, isDone: line.hasPrefix(done), content: content(of: line)))
            } else if let last = blocks.last, !last.isCheck {
                blocks[blocks.count - 1].content += "\n" + line
                blocks[blocks.count - 1].lineCount += 1
            } else {
                blocks.append(Block(id: index, lineCount: 1, isCheck: false, isDone: false, content: line))
            }
        }
        return blocks
    }

    static func replacing(_ block: Block, with replacement: [String], in text: String) -> String {
        var all = lines(text)
        all.replaceSubrange(block.id..<min(block.id + block.lineCount, all.count), with: replacement)
        return all.joined(separator: "\n")
    }

    static func line(_ content: String, done isDone: Bool) -> String {
        (isDone ? done : open) + content
    }
}

extension VerbaNotePlain {
    private var shownLines: [String] {
        VerbaChecklist.lines(text).map { VerbaChecklist.content(of: $0).trimmingCharacters(in: .whitespaces) }.filter { !$0.isEmpty }
    }

    var listTitle: String? {
        if !title.trimmingCharacters(in: .whitespaces).isEmpty { return title }
        return secret ? nil : shownLines.first
    }

    var listPreview: String? {
        guard !secret else { return nil }
        let hasTitle = !title.trimmingCharacters(in: .whitespaces).isEmpty
        return shownLines.dropFirst(hasTitle ? 0 : 1).first
    }

    func matches(_ query: String) -> Bool {
        let words = query.trimmingCharacters(in: .whitespaces)
        if words.isEmpty { return true }
        return title.localizedStandardContains(words) || (!secret && text.localizedStandardContains(words))
    }
}

enum VerbaPassphrase {
    static func wordList(in bundle: Bundle = .main) -> [String] {
        guard let url = bundle.url(forResource: "words", withExtension: "json"), let data = try? Data(contentsOf: url) else { return [] }
        return (try? JSONDecoder().decode([String].self, from: data)) ?? []
    }

    static func sevenWords(from words: [String] = wordList()) -> String {
        (0..<7).compactMap { _ in words.randomElement() }.joined(separator: " ")
    }
}
