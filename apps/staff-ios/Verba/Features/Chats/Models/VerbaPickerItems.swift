import Foundation

struct VerbaEmojiGroup: Hashable, Sendable {
    let title: String
    let emoji: [String]
}

struct VerbaPreviewFile: Identifiable, Hashable, Sendable {
    let messageID: Int
    var position = 0
    let name: String
    let kind: String
    let size: String?
    var url: String?

    var isImage: Bool { kind == "Image" }
    var id: String { "\(messageID)-\(position)" }
}

enum VerbaPickerItems {
    static let emojiGroups = [
        VerbaEmojiGroup(title: "Often used", emoji: ["✅", "👀", "🙌", "👍", "👎", "🙏", "❤️", "😂", "🎉", "🔥", "💯", "👏", "😊", "🤔", "😅", "😮"]),
        VerbaEmojiGroup(title: "Faces", emoji: ["😀", "😃", "😄", "😁", "😆", "🙂", "😉", "😍", "😎", "🤩", "😐", "😴"]),
        VerbaEmojiGroup(title: "Hands", emoji: ["👋", "🤝", "✌️", "👌", "💪", "🤞", "👆", "👉"]),
        VerbaEmojiGroup(title: "Work", emoji: ["📦", "🚚", "🏷️", "📋", "📌", "📅", "⏰", "💡"]),
        VerbaEmojiGroup(title: "Things", emoji: ["☕", "🍕", "🎂", "🌴", "⚽", "🎵", "📷", "🔑"]),
    ]

    static let reactionGroups = [
        VerbaEmojiGroup(title: "Smileys", emoji: ["😀", "😃", "😄", "😁", "😆", "😅", "🤣", "😂", "🙂", "😉", "😊", "😇", "🥰", "😍", "😘", "😋", "😜", "🤪", "🤨", "🧐", "😎", "🥳", "😏", "😒", "😞", "😔", "😢", "😭", "😤", "😠", "🤯", "😳", "🥶", "😱", "🤗", "🤔", "🤫", "😴", "🤤", "🙄"]),
        VerbaEmojiGroup(title: "Gestures", emoji: ["👍", "👎", "👏", "🙌", "🙏", "👀", "💪", "🤝", "✌️", "🤞", "👌", "🤙", "👋", "🫡", "✋", "🤷", "🤦", "🫶"]),
        VerbaEmojiGroup(title: "Work", emoji: ["✅", "❌", "⚠️", "🔥", "💯", "🎉", "📦", "🚚", "🏷️", "📋", "🔧", "🧹", "⏰", "📞", "💬", "🛒", "✍️", "🔍", "🚀", "⭐", "💡", "🧠", "😮‍💨", "☕"]),
        VerbaEmojiGroup(title: "Hearts", emoji: ["❤️", "🧡", "💛", "💚", "💙", "💜", "🖤", "🤍", "💔", "💕"]),
    ]

    static func firstEmoji(in text: String) -> String? {
        text.first { character in
            guard let first = character.unicodeScalars.first else { return false }
            return first.properties.isEmojiPresentation || (first.properties.isEmoji && character.unicodeScalars.count > 1)
        }.map(String.init)
    }

    static func pictureToCopy(in message: VerbaMessage) -> String? {
        let pictures = previewFiles(in: [message]).filter(\.isImage).compactMap(\.url)
        return pictures.count == 1 ? pictures.first : nil
    }

    static func previewFiles(in messages: [VerbaMessage]) -> [VerbaPreviewFile] {
        messages.flatMap { message in
            let first: VerbaPreviewFile? = switch message.attachment {
            case .photo(let label): VerbaPreviewFile(messageID: message.id, name: label, kind: "Image", size: nil, url: message.fileURL ?? message.imageURL)
            case .file(let name, let kind, let size): VerbaPreviewFile(messageID: message.id, name: name, kind: kind, size: size, url: message.fileURL)
            default: nil
            }
            let more = message.moreFiles.enumerated().map { index, file in
                VerbaPreviewFile(messageID: message.id, position: index + 1, name: file.name, kind: file.isImage ? "Image" : file.kind, size: file.isImage ? nil : file.size, url: file.fileURL ?? file.imageURL)
            }
            return (first.map { [$0] } ?? []) + more
        }
    }
}
