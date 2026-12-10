import Foundation

enum VerbaSample {
    static let statusPresets: [VerbaStatusPreset] = [
        VerbaStatusPreset(emoji: "📅", text: "In a meeting", clearsAfter: "1 hour"),
        VerbaStatusPreset(emoji: "🚗", text: "Commuting", clearsAfter: "30 minutes"),
        VerbaStatusPreset(emoji: "🍽️", text: "At lunch", clearsAfter: "1 hour"),
        VerbaStatusPreset(emoji: "🏡", text: "Working from home", clearsAfter: "Today"),
        VerbaStatusPreset(emoji: "🤒", text: "Off sick", clearsAfter: "Today"),
        VerbaStatusPreset(emoji: "🌴", text: "On holiday", clearsAfter: "Don't clear"),
    ]

    static let quickReactions = ["✅", "👀", "🙌"]
}
