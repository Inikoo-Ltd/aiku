import Foundation

enum VerbaQuickReplies {
    static func replies(to message: VerbaMessage?) -> [String] {
        guard let body = message?.body.lowercased(), !body.isEmpty else { return [] }
        if body.contains("thank") || body.contains("cheers") {
            return ["You're welcome", "No problem"]
        }
        if body.hasSuffix("?") {
            return ["Yes", "No", "I'll check"]
        }
        return []
    }

    static func isAcknowledgement(_ body: String) -> Bool {
        let acknowledgements: Set<String> = ["👍", "🙏", "👌", "ok", "okay"]
        return acknowledgements.contains(body.trimmingCharacters(in: .whitespacesAndNewlines).lowercased())
    }
}
