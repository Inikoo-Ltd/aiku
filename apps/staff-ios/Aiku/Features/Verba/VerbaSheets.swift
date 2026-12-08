import SwiftUI

struct VerbaMessageActionsSheet: View {
    let message: VerbaMessage
    let canTranslate: Bool
    let onReact: (String) -> Void
    let onReply: () -> Void
    let onForward: () -> Void
    let onTranslate: () -> Void
    let onCopy: () -> Void
    let close: () -> Void
    @State private var isPickingReaction = false
    @State private var reactionGroup = 0

    private var title: String {
        let body = message.body?.trimmingCharacters(in: .whitespacesAndNewlines) ?? ""
        return body.isEmpty ? L10n.text("Message actions") : String(body.prefix(80))
    }

    var body: some View {
        SheetScaffold(title: title) {
            if isPickingReaction {
                reactionPicker
            } else {
                quickReactions
                RowDivider()
                VStack(spacing: 0) {
                    action(.reply, "Reply", run: onReply)
                    action(.forward, "Forward", run: onForward)
                    if canTranslate {
                        action(.translate, "Translate", run: onTranslate)
                    }
                    if !(message.body ?? "").isEmpty {
                        action(.copy, "Copy text", run: onCopy)
                    }
                }
            }
        }
    }

    private var quickReactions: some View {
        HStack(spacing: 0) {
            ForEach(VerbaReactions.quick, id: \.self) { emoji in
                emojiButton(emoji, size: 26)
                    .frame(maxWidth: .infinity)
            }
            Button {
                isPickingReaction = true
            } label: {
                AppIcon.plus.image
                    .font(.system(size: 18, weight: .medium))
                    .foregroundStyle(AikuColor.text3)
                    .frame(width: 44, height: 44)
                    .background(AikuColor.surface2, in: Circle())
            }
            .buttonStyle(.plain)
            .accessibilityLabel("More reactions")
        }
    }

    private var reactionPicker: some View {
        VStack(alignment: .leading, spacing: 12) {
            FilterChipBar(options: Array(VerbaReactions.groups.indices), selection: $reactionGroup, title: { VerbaReactions.groups[$0].title })
            LazyVGrid(columns: Array(repeating: GridItem(.flexible(), spacing: 4), count: 6), spacing: 4) {
                ForEach(VerbaReactions.groups[reactionGroup].emojis, id: \.self) { emoji in
                    emojiButton(emoji, size: 26)
                }
            }
        }
    }

    private func emojiButton(_ emoji: String, size: CGFloat) -> some View {
        Button {
            close()
            onReact(emoji)
        } label: {
            Text(verbatim: emoji)
                .font(.system(size: size))
                .frame(width: 48, height: 48)
                .contentShape(Circle())
        }
        .buttonStyle(.plain)
        .accessibilityLabel(emoji)
    }

    private func action(_ icon: AppIcon, _ label: String, run: @escaping () -> Void) -> some View {
        Button {
            close()
            run()
        } label: {
            HStack(spacing: 14) {
                icon.image
                    .font(.system(size: 18))
                    .foregroundStyle(AikuColor.text3)
                    .frame(width: 24)
                Text(L10n.text(label))
                    .font(.aiku(15))
                    .foregroundStyle(AikuColor.text)
                Spacer(minLength: 0)
            }
            .frame(minHeight: 48)
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
    }
}

struct VerbaForwardSheet: View {
    static let maxTargets = 40

    let onPick: (VerbaConversation) -> Void
    @State private var query = ""
    private let hub = VerbaHubStore.shared

    var body: some View {
        SheetScaffold(title: "Forward to") {
            SearchField(text: $query, placeholder: "Search chats")
            let targets = hub.sorted(hub.conversations.filter { $0.myLeftAt == nil })
                .filter { query.isEmpty || hub.title(of: $0).localizedCaseInsensitiveContains(query) }
                .prefix(Self.maxTargets)
            ScrollView {
                VStack(spacing: 0) {
                    ForEach(Array(targets)) { conversation in
                        Button {
                            onPick(conversation)
                        } label: {
                            HStack(spacing: 12) {
                                VerbaConversationAvatar(conversation: conversation, size: 32)
                                Text(verbatim: hub.title(of: conversation))
                                    .font(.aiku(15))
                                    .foregroundStyle(AikuColor.text)
                                    .lineLimit(1)
                                Spacer(minLength: 0)
                            }
                            .frame(minHeight: 48)
                            .contentShape(Rectangle())
                        }
                        .buttonStyle(.plain)
                    }
                }
            }
            .frame(maxHeight: 360)
        }
    }
}
