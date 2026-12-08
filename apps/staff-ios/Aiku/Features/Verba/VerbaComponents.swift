import SwiftUI
import UIKit

struct VerbaRemoteImage: View {
    let url: String?
    var contentMode: ContentMode = .fill
    var maxPixels: CGFloat = 720
    @State private var image: UIImage?
    @State private var hasFailed = false

    var body: some View {
        ZStack {
            if let image {
                Image(uiImage: image)
                    .resizable()
                    .aspectRatio(contentMode: contentMode)
            } else {
                Rectangle()
                    .fill(AikuColor.surface2)
                    .overlay {
                        if hasFailed {
                            AppIcon.photo.image
                                .font(.system(size: 22))
                                .foregroundStyle(AikuColor.text4)
                        }
                    }
            }
        }
        .task(id: url) { await load() }
    }

    private func load() async {
        image = nil
        hasFailed = false
        guard let url, !url.isEmpty else {
            hasFailed = true
            return
        }
        let media = VerbaHubStore.shared.service.media
        do {
            let data = try await VerbaMediaCache.shared.data(for: url, load: media)
            guard let decoded = UIImage(data: data) else {
                hasFailed = true
                return
            }
            image = decoded.preparingThumbnail(of: Self.fitted(decoded.size, within: maxPixels)) ?? decoded
        } catch {
            hasFailed = !error.isCancellation
        }
    }

    private static func fitted(_ size: CGSize, within limit: CGFloat) -> CGSize {
        let longest = max(size.width, size.height)
        guard longest > limit, longest > 0 else { return size }
        let scale = limit / longest
        return CGSize(width: size.width * scale, height: size.height * scale)
    }
}

struct VerbaPersonAvatar: View {
    let name: String
    let url: String?
    var size: CGFloat = 40
    var isOnline = false

    var body: some View {
        ZStack {
            Circle().fill(AikuColor.soft)
            if let url, !url.isEmpty {
                VerbaRemoteImage(url: url, maxPixels: size * 3)
                    .clipShape(Circle())
            } else {
                Text(VerbaFormat.initials(name))
                    .font(.aiku(size * 0.36, .bold))
                    .foregroundStyle(AikuColor.softInk)
            }
        }
        .frame(width: size, height: size)
        .overlay(alignment: .bottomTrailing) {
            if isOnline {
                Circle()
                    .fill(AikuColor.success)
                    .frame(width: size * 0.26, height: size * 0.26)
                    .overlay(Circle().strokeBorder(AikuColor.bg, lineWidth: 2))
                    .accessibilityLabel("Online")
            }
        }
        .accessibilityHidden(!isOnline)
    }
}

struct VerbaTile: View {
    let icon: AppIcon
    var size: CGFloat = 40
    var fill: Color = AikuColor.soft
    var tint: Color = AikuColor.softInk

    var body: some View {
        icon.image
            .font(.system(size: size * 0.42, weight: .medium))
            .foregroundStyle(tint)
            .frame(width: size, height: size)
            .background(fill, in: RoundedRectangle(cornerRadius: size * 0.26))
            .accessibilityHidden(true)
    }
}

struct VerbaContextBadge: View {
    let contextType: String?
    var size: CGFloat = 40

    var body: some View {
        VerbaTile(icon: Self.icon(contextType), size: size)
    }

    static func icon(_ contextType: String?) -> AppIcon {
        switch contextType {
        case "DeliveryNote": .deliveryNote
        case "PickingSession": .trolley
        case "Order": .order
        case "StaffTask": .audit
        case "Ticket": .flag
        default: .chat
        }
    }
}

struct VerbaChannelBadge: View {
    let isPrivate: Bool
    var size: CGFloat = 40

    var body: some View {
        VerbaTile(icon: isPrivate ? .lock : .hash, size: size, fill: AikuColor.surface2, tint: AikuColor.text3)
    }
}

struct VerbaTeamBadge: View {
    let name: String
    let team: VerbaTeam
    var size: CGFloat = 40

    var body: some View {
        let fill = VerbaColour.parse(team.crest?.colour) ?? AikuColor.soft
        ZStack {
            RoundedRectangle(cornerRadius: size * 0.28).fill(fill)
            if let logo = team.logo?.url {
                VerbaRemoteImage(url: logo, maxPixels: size * 3)
                    .clipShape(RoundedRectangle(cornerRadius: size * 0.28))
            } else {
                Text(team.crest?.initials.flatMap { $0.isEmpty ? nil : $0 } ?? VerbaFormat.initials(name))
                    .font(.aiku(size * 0.36, .bold))
                    .foregroundStyle(team.crest?.colour == nil ? AikuColor.softInk : VerbaColour.textOn(team.crest?.colour))
            }
        }
        .frame(width: size, height: size)
        .accessibilityHidden(true)
    }
}

struct VerbaConversationAvatar: View {
    let conversation: VerbaConversation
    var size: CGFloat = 40
    private let hub = VerbaHubStore.shared

    var body: some View {
        if conversation.isOps {
            VerbaContextBadge(contextType: conversation.contextType, size: size)
        } else if conversation.isDirect, let other = hub.otherParticipant(in: conversation) {
            VerbaPersonAvatar(
                name: hub.name(of: other.id, fallback: other.name),
                url: hub.avatarURL(of: other.id) ?? other.avatar?.url,
                size: size,
                isOnline: hub.coworker(other.id)?.isOnline(at: .now) == true
            )
        } else if let team = conversation.team {
            VerbaTeamBadge(name: conversation.name ?? "", team: team, size: size)
        } else {
            VerbaTile(icon: conversation.isOpen ? .hash : .person, size: size)
        }
    }
}

struct VerbaTag: View {
    let text: String

    var body: some View {
        Text(L10n.text(text))
            .font(.aiku(11, .semibold))
            .foregroundStyle(AikuColor.text3)
            .lineLimit(1)
            .padding(.horizontal, 6)
            .padding(.vertical, 1)
            .overlay(RoundedRectangle(cornerRadius: 6).strokeBorder(AikuColor.border))
    }
}

struct VerbaChatRow<Leading: View>: View {
    let title: String
    let preview: String
    let time: String
    var unread = 0
    var isStarred = false
    var hasMention = false
    var tag: String?
    let action: () -> Void
    var toggleStar: (() -> Void)?
    @ViewBuilder var leading: Leading

    var body: some View {
        Button(action: action) {
            HStack(spacing: 12) {
                leading
                VStack(alignment: .leading, spacing: 2) {
                    HStack(spacing: 6) {
                        if isStarred {
                            AppIcon.starFill.image
                                .font(.system(size: 12))
                                .foregroundStyle(AikuColor.warn)
                                .accessibilityLabel("Starred")
                        }
                        Text(verbatim: title)
                            .font(.aiku(15, unread > 0 ? .bold : .semibold))
                            .foregroundStyle(AikuColor.text)
                            .lineLimit(1)
                        if let tag {
                            VerbaTag(text: tag)
                        }
                    }
                    if !preview.isEmpty {
                        Text(verbatim: preview)
                            .font(.aiku(13))
                            .foregroundStyle(AikuColor.text3)
                            .lineLimit(1)
                    }
                }
                .frame(maxWidth: .infinity, alignment: .leading)
                VStack(alignment: .trailing, spacing: 4) {
                    Text(verbatim: time)
                        .font(.aiku(12, unread > 0 ? .semibold : .regular))
                        .foregroundStyle(unread > 0 ? AikuColor.link : AikuColor.text4)
                    HStack(spacing: 4) {
                        if hasMention {
                            Text(verbatim: "@")
                                .font(.aiku(12, .bold))
                                .foregroundStyle(AikuColor.dangerDot)
                                .accessibilityLabel("Mentions you")
                        }
                        if unread > 0 {
                            CountBadge(count: unread)
                        }
                    }
                }
            }
            .padding(.horizontal, 14)
            .padding(.vertical, 10)
            .frame(minHeight: 64)
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .contextMenu {
            if let toggleStar {
                Button(action: toggleStar) {
                    Label(L10n.text(isStarred ? "Unstar" : "Star"), systemImage: (isStarred ? AppIcon.star : AppIcon.starFill).rawValue)
                }
            }
        }
        .accessibilityElement(children: .combine)
        .accessibilityAction(named: Text(L10n.text(isStarred ? "Unstar" : "Star"))) {
            toggleStar?()
        }
    }
}

enum VerbaColour {
    static func parse(_ hex: String?) -> Color? {
        guard let hex, hex.hasPrefix("#"), hex.count == 7, let value = UInt32(hex.dropFirst(), radix: 16) else { return nil }
        return Color(hex: value)
    }

    static func isDark(_ hex: String?) -> Bool {
        guard let hex, hex.hasPrefix("#"), hex.count == 7, let value = UInt32(hex.dropFirst(), radix: 16) else { return false }
        let red = Double((value >> 16) & 0xFF) / 255
        let green = Double((value >> 8) & 0xFF) / 255
        let blue = Double(value & 0xFF) / 255
        return 0.2126 * red + 0.7152 * green + 0.0722 * blue < 0.45
    }

    static func textOn(_ hex: String?) -> Color {
        isDark(hex) ? .white : AikuColor.text
    }
}

struct VerbaSessionEnded: View {
    @Environment(\.signOut) private var signOut

    var body: some View {
        InlineAlert(title: "Your session has ended", message: "Sign in again to keep chatting.") {
            LinkButton("Sign in again") { signOut() }
        }
    }
}
