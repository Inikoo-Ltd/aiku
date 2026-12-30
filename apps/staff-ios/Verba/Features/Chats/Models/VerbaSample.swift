import Foundation

enum VerbaSample {
    static let statusPresets: [VerbaStatusPreset] = [
        VerbaStatusPreset(emoji: "📅", text: "In a meeting", clearsAfter: .oneHour),
        VerbaStatusPreset(emoji: "🚗", text: "Commuting", clearsAfter: .thirtyMinutes),
        VerbaStatusPreset(emoji: "🍽️", text: "At lunch", clearsAfter: .oneHour),
        VerbaStatusPreset(emoji: "🏡", text: "Working from home", clearsAfter: .today),
        VerbaStatusPreset(emoji: "🤒", text: "Off sick", clearsAfter: .today),
        VerbaStatusPreset(emoji: "🌴", text: "On holiday", clearsAfter: .never),
    ]

    static let quickReactions = ["👍", "❤️", "😂", "😮", "🙏", "✅"]
}
