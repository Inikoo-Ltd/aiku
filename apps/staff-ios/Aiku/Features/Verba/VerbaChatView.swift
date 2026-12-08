import QuickLook
import SwiftUI

struct VerbaChatView: View {
    static let pollInterval: Duration = .seconds(10)

    let ulid: String
    let title: String
    @State private var store: VerbaChatStore
    @State private var actionsFor: VerbaMessage?
    @State private var forwardFor: VerbaMessage?
    @State private var previewURL: URL?
    @State private var openingFileID: String?
    @Environment(\.scenePhase) private var scenePhase
    @Environment(AuthStore.self) private var authStore
    @Environment(ToastCenter.self) private var toasts
    @Environment(AppRouter.self) private var router
    private let hub = VerbaHubStore.shared

    init(ulid: String, title: String, service: VerbaService = VerbaHubStore.shared.service) {
        self.ulid = ulid
        self.title = title
        _store = State(initialValue: VerbaChatStore(ulid: ulid, service: service))
    }

    private var conversation: VerbaConversation? { hub.conversation(ulid) }
    private var shownTitle: String { conversation.map(hub.title(of:)) ?? title }
    private var personalChannel: String? { LiveChannelName.personal(signedInUserID: authStore.userID) }

    var body: some View {
        AppScreen(title: shownTitle, kicker: kicker, scrolls: false) {
            transcript
        } footer: {
            VerbaComposer(store: store, participants: mentionable, placeholder: L10n.format("Message %@", VerbaFormat.firstName(shownTitle)))
        }
        .task(id: scenePhase == .active) {
            guard scenePhase == .active else { return }
            store.onRead = { ulid in VerbaHubStore.shared.markedRead(ulid) }
            await store.refreshNewest()
            while !Task.isCancelled, !store.isSessionExpired {
                do {
                    try await Task.sleep(for: Self.pollInterval)
                } catch {
                    return
                }
                if !LiveUpdates.shared.isConnected {
                    await store.refreshNewest()
                }
            }
        }
        .task(id: personalChannel) {
            guard let personalChannel else { return }
            for await event in LiveUpdates.shared.events(on: personalChannel) where VerbaLiveEvent.chat.contains(event.event) {
                if event.event == VerbaLiveEvent.delivered {
                    Task { await hub.refresh() }
                }
                await store.receive(event, myID: hub.myID)
            }
        }
        .aikuSheet(item: $actionsFor) { message in
            VerbaMessageActionsSheet(
                message: message,
                canTranslate: message.translation != nil && message.userId != hub.myID,
                onReact: { emoji in react(message, emoji) },
                onReply: { store.replyTo = message },
                onForward: {
                    Task {
                        try? await Task.sleep(for: .milliseconds(450))
                        forwardFor = message
                    }
                },
                onTranslate: { store.toggleTranslation(message) },
                onCopy: {
                    UIPasteboard.general.string = message.body
                    toasts.show(L10n.text("Copied"), tone: .info)
                },
                close: { actionsFor = nil }
            )
        }
        .aikuSheet(item: $forwardFor) { message in
            VerbaForwardSheet { target in
                forwardFor = nil
                Task {
                    let isDone = await store.forward(message, to: target.ulid)
                    toasts.show(L10n.text(isDone ? "Forwarded" : "The message was not forwarded"), tone: isDone ? .success : .danger)
                }
            }
        }
        .quickLookPreview($previewURL)
    }

    private var kicker: String? {
        guard let conversation else { return nil }
        if conversation.isOps {
            return VerbaFormat.contextLabel(conversation.contextType)
        }
        if conversation.isDirect {
            guard let other = hub.otherParticipant(in: conversation), let person = hub.coworker(other.id) else { return nil }
            let parts = [person.isOnline(at: .now) ? L10n.text("Online") : nil, person.status?.label].compactMap { $0 }
            return parts.isEmpty ? nil : parts.joined(separator: " · ")
        }
        return L10n.format("%lld members", conversation.participants.count)
    }

    private var mentionable: [VerbaParticipant] {
        (conversation?.participants ?? []).filter { $0.id != hub.myID && !($0.handle ?? "").isEmpty }
    }

    private var transcript: some View {
        ScrollViewReader { proxy in
            ScrollView {
                LazyVStack(alignment: .leading, spacing: 0) {
                    transcriptContent(proxy)
                }
                .padding(.vertical, 12)
                .frame(maxWidth: .infinity, alignment: .leading)
            }
            .defaultScrollAnchor(.bottom)
            .scrollDismissesKeyboard(.interactively)
            .refreshable { await store.refreshNewest() }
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
    private func transcriptContent(_ proxy: ScrollViewProxy) -> some View {
        if store.isSessionExpired {
            VerbaSessionEnded().padding(16)
        } else if let problem = store.loadError, store.messages.isEmpty {
            InlineAlert(title: "This chat could not be loaded", problem: problem) {
                LinkButton("Try again") { Task { await store.load() } }
            }
            .padding(16)
        }
        if let conversation, conversation.isOps {
            recordHeader(conversation)
        }
        if !store.hasLoaded, store.loadError == nil, !store.isSessionExpired {
            Card {
                SkeletonRow()
                SkeletonRow()
                SkeletonRow()
            }
            .padding(16)
        } else if store.hasLoaded, store.messages.isEmpty {
            Text("No messages yet. Say hello.")
                .font(.aiku(14))
                .foregroundStyle(AikuColor.text3)
                .frame(maxWidth: .infinity)
                .padding(24)
        }
        if store.hasOlder {
            olderMessagesRow
        }
        let messages = store.messages
        ForEach(Array(messages.enumerated()), id: \.element.id) { index, message in
            let previous = index > 0 ? messages[index - 1] : nil
            let isNewDay = previous == nil || !VerbaFormat.isSameDay(previous?.createdAt, message.createdAt)
            VStack(spacing: 0) {
                if isNewDay, let day = VerbaFormat.dayLabel(message.createdAt) {
                    VerbaDayDivider(label: day)
                }
                VerbaMessageRow(
                    message: message,
                    conversation: conversation,
                    isRunStart: isNewDay || previous?.userId != message.userId || previous?.isCallEntry == true,
                    isTranslated: store.translatedIDs.contains(message.id),
                    openingFileID: openingFileID,
                    onActions: { actionsFor = message },
                    onReact: { emoji in react(message, emoji) },
                    onToggleTranslation: { store.toggleTranslation(message) },
                    onOpenQuote: { quoteID in
                        withAnimation { proxy.scrollTo(quoteID, anchor: .center) }
                    },
                    onOpenFile: openFile
                )
            }
            .id(message.id)
        }
        if !store.typists.isEmpty {
            Text(L10n.format("%@ is typing…", store.typists.map { VerbaFormat.firstName(hub.name(of: $0.userID, fallback: $0.name)) }.joined(separator: ", ")))
                .font(.aiku(12))
                .foregroundStyle(AikuColor.text3)
                .padding(.horizontal, 16)
                .padding(.top, 6)
        }
    }

    private var olderMessagesRow: some View {
        HStack(spacing: 8) {
            if store.isLoadingOlder {
                ProgressView()
            } else {
                LinkButton("Show older messages") {
                    Task { await store.loadOlder() }
                }
            }
        }
        .frame(maxWidth: .infinity, minHeight: 44)
        .task(id: store.messages.first?.id) {
            await store.loadOlder()
        }
    }

    private func recordHeader(_ conversation: VerbaConversation) -> some View {
        HStack(spacing: 12) {
            VerbaContextBadge(contextType: conversation.contextType, size: 36)
            VStack(alignment: .leading, spacing: 1) {
                Text(verbatim: conversation.contextLabel ?? hub.title(of: conversation))
                    .font(.aiku(15, .bold))
                    .foregroundStyle(AikuColor.text)
                    .lineLimit(1)
                Text(VerbaFormat.contextLabel(conversation.contextType))
                    .font(.aiku(12))
                    .foregroundStyle(AikuColor.text3)
            }
            .frame(maxWidth: .infinity, alignment: .leading)
            if let route = recordRoute(conversation) {
                LinkButton("Open") { route() }
                    .frame(minHeight: 44)
            }
        }
        .padding(.horizontal, 16)
        .padding(.vertical, 10)
        .background(AikuColor.surface)
        .overlay(alignment: .bottom) {
            Rectangle().fill(AikuColor.border).frame(height: 1)
        }
    }

    private func recordRoute(_ conversation: VerbaConversation) -> (() -> Void)? {
        guard let id = conversation.contextId else { return nil }
        switch conversation.contextType {
        case "DeliveryNote": return { router.open(GoodsOutRoute.deliveryNoteID(id: id)) }
        case "PickingSession": return { router.open(DispatchRoute.pickingSessionID(id: id)) }
        default: return nil
        }
    }

    private func react(_ message: VerbaMessage, _ emoji: String) {
        Task { await store.react(message, emoji: emoji, myID: hub.myID) }
    }

    private func openFile(_ file: VerbaFile) {
        guard openingFileID == nil, !file.url.isEmpty else { return }
        openingFileID = file.id
        Task {
            defer { openingFileID = nil }
            do {
                previewURL = try await VerbaFiles.download(file, service: hub.service)
            } catch APIError.offline {
                toasts.show(L10n.text("No connection. Try again with internet."), tone: .danger)
            } catch where error.isCancellation {
                return
            } catch {
                toasts.show(L10n.format("Couldn’t open %@", file.name), tone: .danger)
            }
        }
    }
}

struct VerbaDayDivider: View {
    let label: String

    var body: some View {
        Text(verbatim: label)
            .font(.aiku(12, .semibold))
            .foregroundStyle(AikuColor.text3)
            .padding(.horizontal, 10)
            .padding(.vertical, 3)
            .background(AikuColor.surface, in: Capsule())
            .overlay(Capsule().strokeBorder(AikuColor.border))
            .frame(maxWidth: .infinity)
            .padding(.vertical, 8)
            .accessibilityAddTraits(.isHeader)
    }
}
