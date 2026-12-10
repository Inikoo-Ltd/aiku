import Foundation

enum VerbaSample {
    static let stories: [VerbaStory] = [
        VerbaStory(id: 1, category: "Operations", day: "Tuesday 2 December", headline: "Christmas cut-off dates for every carrier", blurb: "Last pickups and what to tell customers who order late.", author: "Raul", place: "V-Desk #warehouse", hasPicture: true),
    ]

    static let updates: [VerbaUpdate] = [
        VerbaUpdate(id: 1, initials: "SK", colourSeed: 0, lead: "New returns label", rest: "now prints from the packing bench.", day: "Today"),
        VerbaUpdate(id: 2, initials: "MT", colourSeed: 1, lead: "Málaga office", rest: "moves to the new building on Monday.", day: "Yesterday"),
    ]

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
