import Foundation

enum VerbaRoute: Hashable, Codable, Sendable {
    case chat(ulid: String, title: String)
    case slackChat(channelID: Int, title: String)
    case newChat
}
