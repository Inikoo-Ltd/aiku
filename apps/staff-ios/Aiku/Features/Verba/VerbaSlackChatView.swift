import SwiftUI

struct VerbaSlackChatView: View {
    let channelID: Int
    let title: String
    @State private var store: VerbaSlackChatStore
    @Environment(\.scenePhase) private var scenePhase
    @FocusState private var isFocused: Bool
    private let hub = VerbaHubStore.shared

    init(channelID: Int, title: String, service: VerbaService = VerbaHubStore.shared.service) {
        self.channelID = channelID
        self.title = title
        _store = State(initialValue: VerbaSlackChatStore(channelID: channelID, service: service))
    }

    private var shownTitle: String { store.channel?.title ?? title }

    private var kicker: String? {
        guard let channel = store.channel else { return nil }
        var parts = [L10n.text(channel.isPrivate ? "Private" : "From Slack")]
        if channel.memberCount > 0 {
            parts.append(L10n.format("%lld members", channel.memberCount))
        }
        return parts.joined(separator: " · ")
    }

    private var channelLive: String? {
        store.channel?.liveChannel.map { "private-\($0)" }
    }

    private var desksLive: String? {
        let desks = hub.desks.liveChannel.map { "private-\($0)" }
        return desks == channelLive ? nil : desks
    }

    var body: some View {
        AppScreen(title: shownTitle, kicker: kicker, scrolls: false) {
            transcript
        } footer: {
            composer
        }
        .task(id: scenePhase == .active) {
            guard scenePhase == .active else { return }
            store.onRead = { channelID in VerbaHubStore.shared.markedSlackRead(channelID) }
            await store.load()
        }
        .liveReload(on: channelLive, events: [VerbaLiveEvent.slackMessage]) {
            await store.load()
        }
        .liveReload(on: desksLive, events: [VerbaLiveEvent.slackMessage]) {
            await store.load()
        }
    }

    private var transcript: some View {
        ScrollViewReader { proxy in
            ScrollView {
                LazyVStack(alignment: .leading, spacing: 0) {
                    if store.isSessionExpired {
                        VerbaSessionEnded().padding(16)
                    } else if let problem = store.loadError, store.messages.isEmpty {
                        InlineAlert(title: "This chat could not be loaded", problem: problem) {
                            LinkButton("Try again") { Task { await store.load() } }
                        }
                        .padding(16)
                    }
                    if !store.hasLoaded, store.loadError == nil, !store.isSessionExpired {
                        Card {
                            SkeletonRow()
                            SkeletonRow()
                            SkeletonRow()
                        }
                        .padding(16)
                    }
                    if store.hasOlder {
                        HStack {
                            if store.isLoadingOlder {
                                ProgressView()
                            } else {
                                LinkButton("Show older messages") { Task { await store.loadOlder() } }
                            }
                        }
                        .frame(maxWidth: .infinity, minHeight: 44)
                        .task(id: store.messages.first?.id) { await store.loadOlder() }
                    }
                    let messages = store.messages
                    ForEach(Array(messages.enumerated()), id: \.element.id) { index, message in
                        let previous = index > 0 ? messages[index - 1] : nil
                        let isNewDay = previous == nil || !VerbaFormat.isSameDay(previous?.sentAt, message.sentAt)
                        VStack(spacing: 0) {
                            if isNewDay, let day = VerbaFormat.dayLabel(message.sentAt) {
                                VerbaDayDivider(label: day)
                            }
                            VerbaSlackMessageRow(message: message, isRunStart: isNewDay || previous?.author.name != message.author.name || previous?.isSystem == true)
                        }
                        .id(message.id)
                    }
                }
                .padding(.vertical, 12)
                .frame(maxWidth: .infinity, alignment: .leading)
            }
            .defaultScrollAnchor(.bottom)
            .scrollDismissesKeyboard(.interactively)
            .refreshable { await store.load() }
            .onChange(of: store.messages.last?.id) { _, lastID in
                guard let lastID else { return }
                withAnimation(.easeOut(duration: 0.2)) {
                    proxy.scrollTo(lastID, anchor: .bottom)
                }
            }
            .onChange(of: store.messages.first?.id) { previousFirstID, _ in
                guard let previousFirstID else { return }
                proxy.scrollTo(previousFirstID, anchor: .top)
            }
        }
    }

    @ViewBuilder
    private var composer: some View {
        if !store.canWrite {
            Text(verbatim: store.channel?.write.reason ?? L10n.text("You cannot write in this chat"))
                .font(.aiku(13))
                .foregroundStyle(AikuColor.text3)
                .frame(maxWidth: .infinity, alignment: .leading)
        } else {
            if let problem = store.sendError {
                FieldError(problem)
            }
            HStack(alignment: .bottom, spacing: 6) {
                FieldBox(isFocused: isFocused, height: 44, growsVertically: true) {
                    TextField(L10n.format("Message %@", shownTitle), text: $store.draft, axis: .vertical)
                        .font(.aiku(15))
                        .foregroundStyle(AikuColor.text)
                        .lineLimit(1...6)
                        .focused($isFocused)
                        .padding(.horizontal, 14)
                        .padding(.vertical, 10)
                        .accessibilityLabel("Message")
                }
                Button {
                    Task { await store.send() }
                } label: {
                    Group {
                        if store.isSending {
                            ProgressView()
                        } else {
                            AppIcon.send.image.font(.system(size: 18, weight: .semibold))
                        }
                    }
                    .foregroundStyle(store.canSend ? AikuColor.link : AikuColor.faint)
                    .frame(width: 44, height: 44)
                    .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
                .disabled(!store.canSend)
                .accessibilityLabel("Send")
            }
        }
    }
}

struct VerbaSlackMessageRow: View {
    let message: VerbaSlackMessage
    let isRunStart: Bool

    var body: some View {
        if message.isSystem {
            Text(verbatim: message.text)
                .font(.aiku(12).italic())
                .foregroundStyle(AikuColor.text3)
                .padding(.horizontal, 16)
                .padding(.vertical, 4)
        } else {
            HStack(alignment: .top, spacing: 10) {
                if isRunStart {
                    VerbaPersonAvatar(name: message.author.name ?? "", url: message.author.avatar?.url, size: 36)
                } else {
                    Color.clear.frame(width: 36, height: 1)
                }
                VStack(alignment: .leading, spacing: 2) {
                    if isRunStart {
                        HStack(spacing: 6) {
                            Text(verbatim: message.author.name ?? "")
                                .font(.aiku(14, .bold))
                                .foregroundStyle(AikuColor.text)
                                .lineLimit(1)
                            Text(verbatim: VerbaFormat.clock(message.sentAt))
                                .font(.aiku(12))
                                .foregroundStyle(AikuColor.text4)
                        }
                    }
                    if message.isDeleted {
                        Text("This message was deleted")
                            .font(.aiku(15).italic())
                            .foregroundStyle(AikuColor.text4)
                    } else {
                        Text(verbatim: message.text)
                            .font(.aiku(15))
                            .foregroundStyle(AikuColor.text)
                            .fixedSize(horizontal: false, vertical: true)
                            .textSelection(.enabled)
                    }
                    if !message.reactions.isEmpty {
                        FlowLayout(spacing: 6, lineSpacing: 4) {
                            ForEach(Array(message.reactions.enumerated()), id: \.offset) { _, reaction in
                                Text(verbatim: "\(reaction.label) \(reaction.count)")
                                    .font(.aiku(12))
                                    .foregroundStyle(AikuColor.text3)
                                    .padding(.horizontal, 8)
                                    .padding(.vertical, 2)
                                    .background(AikuColor.surface, in: Capsule())
                                    .overlay(Capsule().strokeBorder(AikuColor.border))
                            }
                        }
                    }
                    if message.replyCount > 0 {
                        Text(L10n.format("%lld replies", message.replyCount))
                            .font(.aiku(12, .semibold))
                            .foregroundStyle(AikuColor.link)
                    }
                }
                .frame(maxWidth: .infinity, alignment: .leading)
            }
            .padding(.horizontal, 14)
            .padding(.top, isRunStart ? 8 : 1)
            .accessibilityElement(children: .combine)
        }
    }
}
