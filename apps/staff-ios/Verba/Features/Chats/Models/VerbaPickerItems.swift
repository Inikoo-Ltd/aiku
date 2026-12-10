import Foundation

struct VerbaEmojiGroup: Hashable, Sendable {
    let title: String
    let emoji: [String]
}

struct VerbaPreviewFile: Identifiable, Hashable, Sendable {
    let id: Int
    let name: String
    let kind: String
    let size: String?

    var isImage: Bool { kind == "Image" }
}

enum VerbaPickerItems {
    static let emojiGroups = [
        VerbaEmojiGroup(title: "Often used", emoji: ["✅", "👀", "🙌", "👍", "👎", "🙏", "❤️", "😂", "🎉", "🔥", "💯", "👏", "😊", "🤔", "😅", "😮"]),
        VerbaEmojiGroup(title: "Faces", emoji: ["😀", "😃", "😄", "😁", "😆", "🙂", "😉", "😍", "😎", "🤩", "😐", "😴"]),
        VerbaEmojiGroup(title: "Hands", emoji: ["👋", "🤝", "✌️", "👌", "💪", "🤞", "👆", "👉"]),
        VerbaEmojiGroup(title: "Work", emoji: ["📦", "🚚", "🏷️", "📋", "📌", "📅", "⏰", "💡"]),
        VerbaEmojiGroup(title: "Things", emoji: ["☕", "🍕", "🎂", "🌴", "⚽", "🎵", "📷", "🔑"]),
    ]

    static let gifs = ["thumbs up", "on it", "thank you", "celebrate", "high five", "coffee", "boxes", "truck", "waiting", "yes", "no", "facepalm"]

    static func firstEmoji(in text: String) -> String? {
        text.first { character in
            guard let first = character.unicodeScalars.first else { return false }
            return first.properties.isEmojiPresentation || (first.properties.isEmoji && character.unicodeScalars.count > 1)
        }.map(String.init)
    }

    static func previewFiles(in messages: [VerbaMessage]) -> [VerbaPreviewFile] {
        messages.compactMap { message in
            switch message.attachment {
            case .photo(let label): VerbaPreviewFile(id: message.id, name: label, kind: "Image", size: nil)
            case .file(let name, let kind, let size): VerbaPreviewFile(id: message.id, name: name, kind: kind, size: size)
            default: nil
            }
        }
    }
}
