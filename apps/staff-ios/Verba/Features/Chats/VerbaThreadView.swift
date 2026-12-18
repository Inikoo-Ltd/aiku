import SwiftUI
import UIKit

struct VerbaThreadView: View {
    let chatID: String
    let messageID: Int
    @Environment(AppRouter.self) private var router
    @Environment(VerbaTabs.self) private var tabs
    @Environment(ToastCenter.self) private var toasts
    @State private var draft = ""
    @State private var alsoSendToChannel = false
    @State private var actionsMessage: VerbaMessage?
    @State private var showsOriginal: Set<Int> = []
    @State private var isLoadingMore = false
    @FocusState private var isComposing: Bool
    private let store = VerbaStore.shared

    var body: some View {
        VStack(spacing: 0) {
            header
            if let parent = store.message(messageID, in: chatID) {
                replyList(parent)
                composer
            } else {
                Spacer()
                Text("This thread is no longer available.")
                    .font(.system(size: 14))
                    .foregroundStyle(VerbaColor.muted)
                Spacer()
            }
        }
        .background(VerbaColor.surface)
        .verbaStatusBar(onDarkHeader: false)
        .onAppear {
            if store.replies(to: messageID).isEmpty && !isDeskThread {
                isComposing = true
            }
        }
        .task {
            await store.loadThread(of: messageID, in: chatID)
        }
        .verbaLiveReload(on: deskLiveChannels, events: VerbaLiveEvent.desk, matching: { VerbaLiveEvent.isAbout(store.chat(chatID), $0) }) {
            await store.loadThread(of: messageID, in: chatID)
        }
        .onChange(of: store.writeProblem) { _, problem in
            if let problem {
                toasts.show(problem.text, tone: .danger)
            }
        }
        .verbaSheet(item: $actionsMessage) { message in
            VerbaMessageActions(
                message: message,
                hasTranslation: message.translation != nil,
                showsOriginal: showsOriginal.contains(message.id) == VerbaSettings.shared.translatesMessages,
                onReact: { emoji in
                    react(emoji, on: message)
                    actionsMessage = nil
                },
                onReply: {
                    actionsMessage = nil
                    isComposing = true
                },
                onCopy: {
                    UIPasteboard.general.string = message.body
                    actionsMessage = nil
                    toasts.show("Copied")
                },
                onTranslate: {
                    toggleOriginal(message.id)
                    actionsMessage = nil
                },
                onDismiss: { actionsMessage = nil },
                onRemind: { date in remind(about: message, at: date) },
                isThreadReply: true
            )
        }
    }

    private var header: some View {
        HStack(spacing: 10) {
            VStack(alignment: .leading, spacing: 1) {
                Text("Thread")
                    .font(.system(size: 17, weight: .bold))
                    .foregroundStyle(VerbaColor.text)
                Text(verbatim: chatName)
                    .font(.system(size: 12))
                    .foregroundStyle(VerbaColor.muted)
                    .lineLimit(1)
            }
            Spacer(minLength: 0)
            VerbaIconButton(systemName: "xmark", label: "Close thread", tint: VerbaColor.muted) {
                router.back()
            }
            .frame(width: 34)
        }
        .padding(.horizontal, 16)
        .frame(minHeight: 56)
        .overlay(alignment: .bottom) {
            Rectangle().fill(VerbaColor.line).frame(height: 1)
        }
    }

    private var chatName: String {
        guard let chat = store.chat(chatID) else { return "" }
        return chat.isDesk ? "#\(chat.title)" : store.title(of: chat)
    }

    private func replyList(_ parent: VerbaMessage) -> some View {
        let replies = store.replies(to: messageID)
        return ScrollViewReader { proxy in
            ScrollView {
                LazyVStack(alignment: .leading, spacing: 0) {
                    row(parent, startsRun: true, isParent: true)
                    repliesDivider(replies.count)
                    ForEach(Array(replies.enumerated()), id: \.element.id) { index, reply in
                        let previous = index > 0 ? replies[index - 1] : nil
                        row(reply, startsRun: previous?.authorID != reply.authorID, isParent: false)
                            .id(reply.id)
                    }
                    if store.threadCursors[messageID] != nil {
                        VerbaLoadMoreRow(title: "Show more replies", isLoading: isLoadingMore) {
                            loadMoreReplies()
                        }
                    }
                }
                .padding(.bottom, 10)
            }
            .scrollDismissesKeyboard(.interactively)
            .onChange(of: replies.count) { _, _ in
                if let last = replies.last {
                    withAnimation { proxy.scrollTo(last.id, anchor: .bottom) }
                }
            }
        }
    }

    private func row(_ message: VerbaMessage, startsRun: Bool, isParent: Bool) -> some View {
        var shown = message
        if isParent {
            shown.replyCount = 0
        }
        return VerbaMessageRow(
            message: shown,
            author: store.person(message.authorID),
            startsRun: startsRun,
            showsOriginal: showsOriginal.contains(message.id) == VerbaSettings.shared.translatesMessages,
            onToggleOriginal: { toggleOriginal(message.id) },
            onReact: { emoji in react(emoji, on: message) },
            onApprove: { approve in store.decideApproval(of: message.id, in: chatID, approve: approve) },
            onLongPress: { actionsMessage = message },
            onOpenProfile: { tabs.showProfile(message.authorID) },
            onAlertAction: { action in
                switch action {
                case .take: store.takeAlert(message.id, in: chatID)
                case .resolve: store.resolveAlert(message.id, in: chatID)
                case .reply: break
                }
            },
            onRetry: isParent ? nil : { store.retryReply(message.id, to: messageID, in: chatID) },
            onDiscard: isParent ? nil : { store.discardUnsentReply(message.id, to: messageID) },
            isWorking: store.workingCards.contains(message.id),
            recordChips: store.recordChips(for: message.id, in: chatID),
            recordCards: store.recordCards(for: message, in: chatID)
        )
    }

    @ViewBuilder
    private func repliesDivider(_ count: Int) -> some View {
        if let problem = store.threadProblems[messageID] {
            Text(verbatim: problem)
                .font(.system(size: 13))
                .foregroundStyle(VerbaColor.badge)
                .padding(.horizontal, 16)
                .padding(.top, 14)
        } else if count == 0 {
            Text("No replies yet. Start the thread below.")
                .font(.system(size: 13))
                .foregroundStyle(VerbaColor.muted)
                .padding(.horizontal, 16)
                .padding(.top, 14)
        } else {
            replyCountLine(count)
        }
    }

    private func replyCountLine(_ count: Int) -> some View {
        HStack(spacing: 10) {
            Text(L10n.format("%lld replies", count))
                .font(.system(size: 12))
                .foregroundStyle(VerbaColor.muted)
                .fixedSize()
            Rectangle().fill(VerbaColor.line).frame(height: 1)
        }
        .padding(.horizontal, 16)
        .padding(.top, 14)
        .padding(.bottom, 2)
    }

    private var composer: some View {
        VStack(alignment: .leading, spacing: 10) {
            TextField(L10n.text("Reply…"), text: $draft, axis: .vertical)
                .font(.system(size: 15))
                .lineLimit(2...5)
                .focused($isComposing)
                .padding(10)
                .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(isComposing ? VerbaColor.accent : VerbaColor.lineStrong))
                .accessibilityIdentifier("verba.thread.reply")
            HStack(spacing: 10) {
                if isDeskThread {
                Button {
                    alsoSendToChannel.toggle()
                } label: {
                    HStack(spacing: 8) {
                        Image(systemName: alsoSendToChannel ? "checkmark.square.fill" : "square")
                            .font(.system(size: 18))
                            .foregroundStyle(alsoSendToChannel ? VerbaColor.primary : VerbaColor.muted)
                        Text("Also send to channel")
                            .font(.system(size: 14))
                            .foregroundStyle(VerbaColor.text)
                    }
                    .frame(minHeight: 44)
                    .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
                .accessibilityAddTraits(alsoSendToChannel ? .isSelected : [])
                }
                Spacer(minLength: 0)
                VerbaPrimaryButton(title: "Reply", isCompact: true) {
                    sendReply()
                }
                .disabled(draft.trimmingCharacters(in: .whitespacesAndNewlines).isEmpty)
                .opacity(draft.trimmingCharacters(in: .whitespacesAndNewlines).isEmpty ? 0.5 : 1)
                .accessibilityIdentifier("verba.thread.send")
            }
        }
        .padding(.horizontal, 12)
        .padding(.top, 10)
        .padding(.bottom, 8)
        .overlay(alignment: .top) {
            Rectangle().fill(VerbaColor.line).frame(height: 1)
        }
    }

    private func loadMoreReplies() {
        guard !isLoadingMore else { return }
        isLoadingMore = true
        Task {
            await store.loadThread(of: messageID, in: chatID, more: true)
            isLoadingMore = false
        }
    }

    private func remind(about message: VerbaMessage, at date: Date) {
        actionsMessage = nil
        Task {
            if let problem = await store.remind(about: message.id, in: chatID, at: date) {
                toasts.show(problem, tone: .danger)
            } else {
                toasts.show(L10n.format("I'll remind you %@.", VerbaSchedule.label(date)))
            }
        }
    }

    private func sendReply() {
        store.reply(draft, to: messageID, in: chatID, alsoSendToChannel: alsoSendToChannel)
        draft = ""
        alsoSendToChannel = false
    }

    private func react(_ emoji: String, on message: VerbaMessage) {
        if message.id == messageID {
            store.toggleReaction(emoji, on: message.id, in: chatID)
        } else {
            store.toggleReplyReaction(emoji, on: message.id, parentID: messageID, in: chatID)
        }
    }

    private var isDeskThread: Bool {
        store.isDeskThread(messageID, in: chatID)
    }

    private var deskLiveChannels: [String] {
        isDeskThread ? store.liveChannels : []
    }

    private func toggleOriginal(_ id: Int) {
        if showsOriginal.contains(id) {
            showsOriginal.remove(id)
        } else {
            showsOriginal.insert(id)
        }
    }
}
