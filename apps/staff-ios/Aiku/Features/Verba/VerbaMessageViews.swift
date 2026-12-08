import SwiftUI

enum VerbaTick: Equatable {
    case sent
    case delivered
    case read

    static func of(_ message: VerbaMessage, in conversation: VerbaConversation?, myID: Int) -> VerbaTick {
        guard let sentAt = VerbaFormat.date(message.createdAt) else { return .sent }
        let others = (conversation?.participants ?? []).filter { $0.id != myID }
        guard !others.isEmpty else { return .sent }
        if others.allSatisfy({ (VerbaFormat.date($0.lastReadAt) ?? .distantPast) >= sentAt }) {
            return .read
        }
        if others.allSatisfy({ (VerbaFormat.date($0.lastDeliveredAt) ?? .distantPast) >= sentAt }) {
            return .delivered
        }
        return .sent
    }

    var icon: AppIcon {
        switch self {
        case .sent: .check
        case .delivered: .checkCircle
        case .read: .checkDouble
        }
    }

    var label: String {
        switch self {
        case .sent: "Sent"
        case .delivered: "Delivered"
        case .read: "Read"
        }
    }
}

struct VerbaMessageRow: View {
    let message: VerbaMessage
    let conversation: VerbaConversation?
    let isRunStart: Bool
    let isTranslated: Bool
    let openingFileID: String?
    let onActions: () -> Void
    let onReact: (String) -> Void
    let onToggleTranslation: () -> Void
    let onOpenQuote: (Int) -> Void
    let onOpenFile: (VerbaFile) -> Void
    private let hub = VerbaHubStore.shared

    private var isMine: Bool { message.userId == hub.myID }
    private var settings: VerbaSettings? { hub.settings }
    private var isBubbles: Bool { settings?.isBubbles == true }
    private var isOnRight: Bool { isMine && isBubbles && settings?.isOwnOnRight == true }
    private var ownBubbleHex: String? { settings?.wallpaper.stored.bubbleColour }
    private var ownBubble: Color { VerbaColour.parse(ownBubbleHex) ?? AikuColor.soft }
    private var onBubbleText: Color { VerbaColour.parse(ownBubbleHex) == nil ? AikuColor.text : VerbaColour.textOn(ownBubbleHex) }
    private var textColour: Color { isMine && isBubbles ? onBubbleText : AikuColor.text }

    private var name: String {
        if isMine, let chatName = settings?.chatName, !chatName.isEmpty { return chatName }
        return hub.name(of: message.userId, fallback: message.userName)
    }

    private var avatarURL: String? {
        hub.avatarURL(of: message.userId) ?? conversation?.participants.first { $0.id == message.userId }?.avatar?.url
    }

    var body: some View {
        VStack(alignment: isOnRight ? .trailing : .leading, spacing: 4) {
            if isBubbles {
                bubbleLayout
            } else {
                rowLayout
            }
            reactions
        }
        .frame(maxWidth: .infinity, alignment: isOnRight ? .trailing : .leading)
        .contentShape(Rectangle())
        .onLongPressGesture(minimumDuration: 0.35) { onActions() }
        .accessibilityElement(children: .contain)
        .accessibilityAction(named: Text(L10n.text("Message actions")), onActions)
    }

    private var rowLayout: some View {
        HStack(alignment: .top, spacing: 10) {
            avatar(size: 36)
            VStack(alignment: .leading, spacing: 2) {
                if isRunStart {
                    HStack(spacing: 6) {
                        Text(verbatim: name)
                            .font(.aiku(14, .bold))
                            .foregroundStyle(AikuColor.text)
                            .lineLimit(1)
                        Text(verbatim: VerbaFormat.clock(message.createdAt))
                            .font(.aiku(12))
                            .foregroundStyle(AikuColor.text4)
                        importantFlag
                    }
                }
                HStack(alignment: .bottom, spacing: 6) {
                    content
                    if !isRunStart {
                        Text(verbatim: VerbaFormat.clock(message.createdAt))
                            .font(.aiku(11))
                            .foregroundStyle(AikuColor.faint)
                    }
                    ticks
                }
            }
            .frame(maxWidth: .infinity, alignment: .leading)
        }
        .padding(.horizontal, 14)
        .padding(.top, isRunStart ? 8 : 1)
    }

    private var bubbleLayout: some View {
        HStack(alignment: .top, spacing: 8) {
            if isOnRight {
                Spacer(minLength: 48)
            } else {
                avatar(size: 32)
            }
            VStack(alignment: .trailing, spacing: 3) {
                VStack(alignment: .leading, spacing: 3) {
                    if isRunStart {
                        HStack(spacing: 6) {
                            Text(verbatim: name)
                                .font(.aiku(13, .bold))
                                .lineLimit(1)
                            Text(verbatim: VerbaFormat.clock(message.createdAt))
                                .font(.aiku(11))
                                .opacity(0.7)
                            importantFlag
                        }
                        .foregroundStyle(textColour)
                    }
                    content
                }
                HStack(spacing: 4) {
                    if !isRunStart {
                        Text(verbatim: VerbaFormat.clock(message.createdAt))
                            .font(.aiku(11))
                            .foregroundStyle(textColour.opacity(0.7))
                    }
                    ticks
                }
            }
            .padding(.horizontal, 12)
            .padding(.vertical, 8)
            .frame(maxWidth: 300, alignment: .leading)
            .background(isMine ? ownBubble : AikuColor.surface, in: RoundedRectangle(cornerRadius: 14))
            .overlay(RoundedRectangle(cornerRadius: 14).strokeBorder(isMine ? .clear : AikuColor.border))
            if isOnRight {
                avatar(size: 32)
            } else {
                Spacer(minLength: 48)
            }
        }
        .padding(.horizontal, 12)
        .padding(.top, isRunStart ? 8 : 2)
    }

    @ViewBuilder
    private func avatar(size: CGFloat) -> some View {
        if isRunStart {
            VerbaPersonAvatar(name: name, url: avatarURL, size: size)
        } else {
            Color.clear.frame(width: size, height: 1)
        }
    }

    @ViewBuilder
    private var importantFlag: some View {
        if message.isImportant {
            HStack(spacing: 2) {
                AppIcon.flag.image.font(.system(size: 10))
                Text("Important").font(.aiku(11, .semibold))
            }
            .foregroundStyle(AikuColor.danger)
        }
    }

    @ViewBuilder
    private var ticks: some View {
        if isMine {
            let tick = VerbaTick.of(message, in: conversation, myID: hub.myID)
            tick.icon.image
                .font(.system(size: 11, weight: .semibold))
                .foregroundStyle(tick == .read ? AikuColor.link : AikuColor.text4)
                .accessibilityLabel(L10n.text(tick.label))
        }
    }

    private var content: some View {
        VStack(alignment: .leading, spacing: 4) {
            if message.isForwarded {
                HStack(spacing: 4) {
                    AppIcon.forward.image.font(.system(size: 10))
                    Text("Forwarded").font(.aiku(11))
                }
                .foregroundStyle(textColour.opacity(0.6))
            }
            if let quote = message.replyTo {
                Button {
                    onOpenQuote(quote.id)
                } label: {
                    VStack(alignment: .leading, spacing: 1) {
                        Text(verbatim: hub.name(of: quote.userId ?? 0, fallback: quote.userName ?? ""))
                            .font(.aiku(12, .bold))
                            .foregroundStyle(AikuColor.link)
                        Text(verbatim: quote.text)
                            .font(.aiku(12))
                            .foregroundStyle(AikuColor.text3)
                            .lineLimit(2)
                    }
                    .padding(.horizontal, 8)
                    .padding(.vertical, 4)
                    .overlay(alignment: .leading) {
                        Rectangle().fill(AikuColor.link).frame(width: 3)
                    }
                    .background(AikuColor.bg.opacity(0.7), in: RoundedRectangle(cornerRadius: 8))
                }
                .buttonStyle(.plain)
            }
            if let image = message.gifUrl ?? message.image?.url {
                VerbaRemoteImage(url: image, contentMode: .fit)
                    .frame(maxWidth: 260, maxHeight: 260)
                    .clipShape(RoundedRectangle(cornerRadius: 10))
                    .accessibilityLabel("Photo")
            }
            if !message.imageAttachments.isEmpty {
                ScrollView(.horizontal, showsIndicators: false) {
                    HStack(spacing: 6) {
                        ForEach(message.imageAttachments) { file in
                            Button {
                                onOpenFile(file)
                            } label: {
                                VerbaRemoteImage(url: file.url)
                                    .frame(width: 120, height: 120)
                                    .clipShape(RoundedRectangle(cornerRadius: 10))
                                    .overlay {
                                        if openingFileID == file.id {
                                            ProgressView()
                                        }
                                    }
                            }
                            .buttonStyle(.plain)
                            .accessibilityLabel(file.name)
                        }
                    }
                }
            }
            ForEach(message.fileAttachments) { file in
                fileChip(file, icon: file.isVideo ? .video : .document, title: file.name, detail: file.size.map(VerbaFormat.size))
            }
            if let voice = VerbaFiles.voiceFile(of: message) {
                fileChip(voice, icon: .waveform, title: L10n.text("Voice message"), detail: message.voice?.duration.map(Self.duration))
            }
            if let body = shownBody, message.gifUrl == nil {
                Text(highlighted(body))
                    .font(.aiku(15))
                    .foregroundStyle(textColour)
                    .fixedSize(horizontal: false, vertical: true)
                    .textSelection(.enabled)
            }
            if message.translation != nil, !isMine {
                Button(action: onToggleTranslation) {
                    Text(L10n.text(isTranslated ? "Translated · Show original" : "Show translation"))
                        .font(.aiku(12))
                        .foregroundStyle(AikuColor.link)
                        .frame(minHeight: 28)
                }
                .buttonStyle(.plain)
            }
        }
    }

    private var shownBody: String? {
        let text = isTranslated ? (message.translation ?? message.body) : message.body
        guard let text = text?.trimmingCharacters(in: .whitespacesAndNewlines), !text.isEmpty else { return nil }
        return text
    }

    private func highlighted(_ text: String) -> AttributedString {
        var attributed = AttributedString(text)
        let handles = (conversation?.participants ?? []).filter { message.mentions.contains($0.id) }.compactMap(\.handle)
        for handle in handles where !handle.isEmpty {
            var searchRange = attributed.startIndex..<attributed.endIndex
            while let found = attributed[searchRange].range(of: "@\(handle)", options: .caseInsensitive) {
                attributed[found].foregroundColor = AikuColor.link
                attributed[found].backgroundColor = AikuColor.soft
                searchRange = found.upperBound..<attributed.endIndex
            }
        }
        return attributed
    }

    private func fileChip(_ file: VerbaFile, icon: AppIcon, title: String, detail: String?) -> some View {
        Button {
            onOpenFile(file)
        } label: {
            HStack(spacing: 8) {
                if openingFileID == file.id {
                    ProgressView().controlSize(.small)
                } else {
                    icon.image
                        .font(.system(size: 16))
                        .foregroundStyle(AikuColor.link)
                }
                VStack(alignment: .leading, spacing: 1) {
                    Text(verbatim: title)
                        .font(.aiku(13, .semibold))
                        .foregroundStyle(textColour)
                        .lineLimit(1)
                        .truncationMode(.middle)
                    if let detail {
                        Text(verbatim: detail)
                            .font(.aiku(11))
                            .foregroundStyle(textColour.opacity(0.7))
                    }
                }
            }
            .padding(.horizontal, 10)
            .padding(.vertical, 8)
            .frame(minHeight: 44)
            .background(AikuColor.bg.opacity(0.7), in: RoundedRectangle(cornerRadius: 10))
        }
        .buttonStyle(.plain)
        .disabled(openingFileID != nil)
        .accessibilityLabel(L10n.format("Open %@", title))
    }

    @ViewBuilder
    private var reactions: some View {
        if !message.reactions.isEmpty {
            FlowLayout(spacing: 6, lineSpacing: 4) {
                ForEach(message.reactions.keys.sorted(), id: \.self) { emoji in
                    let people = message.reactions[emoji] ?? []
                    let isOwn = people.contains(hub.myID)
                    Button {
                        onReact(emoji)
                    } label: {
                        HStack(spacing: 4) {
                            Text(verbatim: emoji).font(.system(size: 14))
                            Text(verbatim: "\(people.count)")
                                .font(.aiku(12, .semibold))
                                .foregroundStyle(isOwn ? AikuColor.softInk : AikuColor.text3)
                        }
                        .padding(.horizontal, 8)
                        .frame(minHeight: 28)
                        .background(isOwn ? AikuColor.soft : AikuColor.surface, in: Capsule())
                        .overlay(Capsule().strokeBorder(isOwn ? AikuColor.softBd : AikuColor.border))
                    }
                    .buttonStyle(.plain)
                    .accessibilityLabel("\(emoji) \(people.count)")
                    .accessibilityAddTraits(isOwn ? .isSelected : [])
                }
            }
            .padding(.leading, isOnRight ? 0 : (isBubbles ? 52 : 60))
            .padding(.trailing, isOnRight ? 52 : 14)
        }
    }

    static func duration(_ seconds: Double) -> String {
        let total = max(Int(seconds.rounded()), 0)
        return String(format: "%d:%02d", total / 60, total % 60)
    }
}
