import SwiftUI
import UIKit

struct VerbaThreadView: View {
    let chatID: String
    let messageID: Int
    @Environment(AppRouter.self) private var router
    @Environment(VerbaTabs.self) private var tabs
    @Environment(ToastCenter.self) private var toasts
    @State private var work = VerbaUnsentWork()
    @State private var noQuote: VerbaQuote?
    @State private var sheet: VerbaThreadSheet?
    @State private var showsOriginal: Set<Int> = []
    @State private var isLoadingMore = false
    @State private var deletingMessage: VerbaMessage?
    @FocusState private var isComposing: Bool
    private let store = VerbaStore.shared

    var body: some View {
        VStack(spacing: 0) {
            header
            if let join = store.closedUntilJoined(store.chat(chatID)) {
                VerbaOpsJoinNotice(join: join)
            } else if let parent = store.message(messageID, in: chatID) {
                replyList(parent)
                if let join = store.directClosedUntilJoined(store.chat(chatID)) {
                    VerbaDirectJoinNotice(join: join)
                } else if !canWrite {
                    Text(verbatim: store.deskWriteReasons[chatID] ?? L10n.text("You cannot write in this chat"))
                        .font(.system(size: 13))
                        .foregroundStyle(VerbaColor.muted)
                        .frame(maxWidth: .infinity, alignment: .leading)
                        .padding(.horizontal, 16)
                        .padding(.vertical, 12)
                        .overlay(alignment: .top) {
                            Rectangle().fill(VerbaColor.line).frame(height: 1)
                        }
                } else {
                    composer
                }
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
            store.openedThread(of: messageID, in: chatID)
            if store.replies(to: messageID).isEmpty && !isDeskThread {
                isComposing = true
            }
        }
        .onDisappear {
            store.closedThread(of: messageID, in: chatID)
        }
        .verbaReconnect {
            await store.loadThread(of: messageID, in: chatID)
        }
        .task {
            if work.isEmpty {
                work = store.unsentWork(in: place)
            }
            await store.loadThread(of: messageID, in: chatID)
        }
        .onChange(of: work) { _, now in
            store.keepUnsentWork(now, in: place)
        }
        .onChange(of: store.everyoneQuestion, initial: true) { _, question in
            if let question, question.chatID == chatID, question.threadID == messageID {
                sheet = .notifyEveryone(.retry(question.messageID))
                store.everyoneQuestion = nil
            }
        }
        .verbaLiveReload(on: deskLiveChannels, events: VerbaLiveEvent.desk, matching: { VerbaLiveEvent.isAbout(store.chat(chatID), $0) }) {
            await store.loadThread(of: messageID, in: chatID)
        }
        .onChange(of: store.writeProblem) { _, problem in
            if let problem {
                toasts.show(problem.text, tone: .danger)
            }
        }
        .verbaSheet(item: $sheet) { current in
            sheetContent(current)
        }
        .aikuConfirm(
            "Delete message",
            isPresented: Binding(get: { deletingMessage != nil }, set: { if !$0 { deletingMessage = nil } }),
            message: L10n.text("Delete this message for everyone?"),
            confirmTitle: "Delete",
            isDestructive: true,
            onConfirm: confirmDelete
        )
    }

    private var canWrite: Bool {
        !(isDeskThread && store.deskCanWrite[chatID] == false)
    }

    private var place: VerbaWritingPlace {
        .thread(chatID: chatID, messageID: messageID)
    }

    @ViewBuilder
    private func sheetContent(_ current: VerbaThreadSheet) -> some View {
        switch current {
        case .actions(let message):
            VerbaMessageActions(
                message: message,
                hasTranslation: message.translation != nil,
                showsOriginal: showsOriginal.contains(message.id) == VerbaSettings.shared.translatesMessages,
                onReact: { emoji in
                    react(emoji, on: message)
                    sheet = nil
                },
                onReply: {
                    sheet = nil
                    isComposing = true
                },
                onCopy: {
                    UIPasteboard.general.string = message.body
                    sheet = nil
                    toasts.show("Copied")
                },
                onTranslate: {
                    toggleOriginal(message.id)
                    sheet = nil
                },
                onDismiss: { sheet = nil },
                onForward: message.isSlack && !store.canForwardSlack(message, in: chatID) ? nil : { sheet = .forward(message) },
                onCreateTask: isDeskThread ? { sheet = .createTask(message) } : nil,
                onMoreReactions: { sheet = .reactions(message) },
                onRaiseTicket: isDeskThread ? { sheet = .raiseTicket(message) } : nil,
                onAddToTicket: isDeskThread ? { sheet = .addToTicket(message) } : nil,
                onRemind: { date in remind(about: message, at: date) },
                onRemindAtTime: { sheet = .remindAt(message) },
                isDesk: isDeskThread,
                isThreadReply: !isDeskThread,
                onTogglePin: isDeskThread && canWrite && !message.isDeleted ? {
                    store.togglePin(message.id, in: chatID)
                    sheet = nil
                    toasts.show(L10n.text(message.isPinned ? "Unpinned" : "Pinned to this V·Desk"))
                } : nil,
                onEditedVersions: isDeskThread && message.isEdited ? { sheet = .editedVersions(message) } : nil,
                onEdit: isDeskThread && store.canEdit(message, in: chatID) ? { openEdit(message) } : nil,
                onDelete: isDeskThread && store.canDelete(message, in: chatID) ? { askDelete(message) } : nil,
                onCopyImage: VerbaPickerItems.pictureToCopy(in: message).map { picture in
                    {
                        sheet = nil
                        Task {
                            if await VerbaImageCopy.copy(picture) {
                                toasts.show(L10n.text("Image copied"))
                            } else {
                                toasts.show(L10n.text("Could not copy the image"), tone: .danger)
                            }
                        }
                    }
                },
                onSeeReactions: { sheet = .reactors(message) },
                isInThread: true
            )
        case .reactions(let message):
            VerbaEmojiPickerSheet(offersCustom: true, groups: VerbaPickerItems.reactionGroups) { emoji in
                react(emoji, on: message)
                sheet = nil
            }
        case .createTask(let message):
            VerbaCreateTaskSheet(message: message, chatID: chatID, authorName: store.person(message.authorID)?.name ?? "", onCreated: { reference in
                sheet = nil
                toasts.show(reference.isEmpty ? L10n.text("Task created") : L10n.format("Task %@ created", reference))
            }, onClose: { sheet = nil })
        case .raiseTicket(let message):
            VerbaRaiseTicketSheet(message: message, chatID: chatID, authorName: store.person(message.authorID)?.name ?? "", onRaised: { reference in
                sheet = nil
                toasts.show(L10n.format("Ticket %@ raised", reference))
            }, onClose: { sheet = nil })
        case .addToTicket(let message):
            VerbaAddToTicketSheet(message: message, chatID: chatID, onAdded: { reference in
                sheet = nil
                toasts.show(L10n.format("Added to %@", reference))
            }, onClose: { sheet = nil })
        case .remindAt(let message):
            VerbaRemindSheet(onPick: { date in remind(about: message, at: date) }, onClose: { sheet = nil })
        case .editMessage(let message):
            VerbaEditMessageSheet(message: message, chatID: chatID, onClose: { sheet = nil })
        case .editedVersions(let message):
            VerbaEditedVersionsSheet(message: message, chatID: chatID)
        case .reactors(let message):
            VerbaReactorsSheet(message: message)
        case .forward(let message):
            VerbaForwardSheet(message: message, currentChatID: chatID, onForwarded: { place in
                sheet = nil
                toasts.show(L10n.format("Forwarded to %@", place))
            }, onClose: { sheet = nil })
        case .attach:
            VerbaAttachSheet(room: store.fileCountLimit(in: chatID, parentID: messageID) - work.files.count) { files, leftOut, unreadable in
                sheet = nil
                if let problem = store.attach(files, leftOut: leftOut, unreadable: unreadable, to: &work, in: chatID, parentID: messageID) {
                    toasts.show(problem, tone: .warn)
                } else if VerbaSettings.shared.sendsFilesOnDrop {
                    sendReply()
                }
            }
        case .emoji:
            VerbaEmojiPickerSheet(offersCustom: true) { emoji in
                work.text = VerbaCustomEmoji.joined(emoji, after: work.text)
                sheet = nil
            }
        case .gif:
            VerbaGifPickerSheet { gif in
                sheet = nil
                send(VerbaOutgoing(gifURL: gif.url))
            }
        case .sendLater:
            VerbaSendLaterSheet(chatID: chatID, onPick: { date in schedule(at: date) }, onShowScheduled: { sheet = .scheduled })
        case .scheduled:
            VerbaScheduledMessagesSheet(onChangeTime: { sheet = .changeTime($0) }, onChangeText: { sheet = .changeScheduledText($0) }, onClose: { sheet = nil })
        case .changeTime(let id):
            VerbaSendLaterSheet(chatID: chatID, title: "Change time", changingID: id, onPick: { date in
                sheet = .scheduled
                Task {
                    if await store.reschedule(id, to: date) {
                        toasts.show(L10n.text("Time changed"))
                    }
                }
            })
        case .changeScheduledText(let id):
            VerbaScheduledTextSheet(id: id, onClose: { sheet = .scheduled })
        case .notifyEveryone(let step):
            VerbaNotifyEveryoneSheet(onConfirm: { notifyEveryone(step) }, onClose: { sheet = nil })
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
            onLongPress: { sheet = .actions(message) },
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
        VStack(alignment: .leading, spacing: 0) {
            if let sending = store.sendingNote(in: chatID, threadOf: messageID) {
                Text(verbatim: sending)
                    .font(.system(size: 12))
                    .foregroundStyle(VerbaColor.muted)
                    .padding(.horizontal, 16)
                    .padding(.bottom, 2)
            }
            if isDeskThread, work.files.isEmpty {
                Button {
                    work.alsoToChannel.toggle()
                } label: {
                    HStack(spacing: 8) {
                        Image(systemName: work.alsoToChannel ? "checkmark.square.fill" : "square")
                            .font(.system(size: 18))
                            .foregroundStyle(work.alsoToChannel ? VerbaColor.primary : VerbaColor.muted)
                        Text("Also send to channel")
                            .font(.system(size: 14))
                            .foregroundStyle(VerbaColor.text)
                    }
                    .frame(minHeight: 44)
                    .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
                .accessibilityAddTraits(work.alsoToChannel ? .isSelected : [])
                .padding(.horizontal, 16)
            }
            VerbaComposer(
                placeholder: L10n.text("Reply…"),
                draft: $work.text,
                replyingTo: $noQuote,
                isFocused: $isComposing,
                onSendLater: openSendLater,
                onAttach: { sheet = .attach },
                onEmoji: { sheet = .emoji },
                onGif: { sheet = .gif },
                mentionCandidates: mentionCandidates,
                pendingFiles: $work.files,
                onSendVoice: { voice in send(VerbaOutgoing(voice: voice)) },
                slackPeople: store.mentionables(in: chatID, parentID: messageID),
                slackChannels: store.channelMentionables(in: chatID, parentID: messageID),
                chosenMentions: $work.mentions,
                textLimit: textLimit,
                fileLimit: store.fileCountLimit(in: chatID, parentID: messageID)
            ) {
                sendReply()
            }
        }
        .overlay(alignment: .top) {
            Rectangle().fill(VerbaColor.line).frame(height: 1)
        }
    }

    private var textLimit: VerbaTextLimit {
        store.textLimit(in: chatID, parentID: messageID)
    }

    private var mentionCandidates: [VerbaPerson] {
        let memberIDs = store.chat(chatID)?.memberIDs ?? []
        return memberIDs.isEmpty ? store.people : memberIDs.compactMap(store.person)
    }

    private func loadMoreReplies() {
        guard !isLoadingMore else { return }
        isLoadingMore = true
        Task {
            await store.loadThread(of: messageID, in: chatID, more: true)
            isLoadingMore = false
        }
    }

    private func openEdit(_ message: VerbaMessage) {
        Task {
            do {
                sheet = .editMessage(try await store.editable(message, in: chatID))
            } catch {
                sheet = nil
                toasts.show(error.shownReason(orElse: L10n.text("The message could not be opened for editing. Try again.")), tone: .danger)
            }
        }
    }

    private func askDelete(_ message: VerbaMessage) {
        sheet = nil
        Task { @MainActor in
            try? await Task.sleep(for: .milliseconds(400))
            deletingMessage = message
        }
    }

    private func confirmDelete() {
        guard let message = deletingMessage else { return }
        deletingMessage = nil
        Task {
            if let problem = await store.delete(message.id, in: chatID) {
                toasts.show(problem, tone: .danger)
            } else {
                toasts.show("Message deleted")
            }
        }
    }

    private func remind(about message: VerbaMessage, at date: Date) {
        sheet = nil
        Task {
            if let problem = await store.remind(about: message.id, in: chatID, at: date) {
                toasts.show(problem, tone: .danger)
            } else {
                toasts.show(L10n.format("I'll remind you %@.", VerbaSchedule.label(date)))
            }
        }
    }

    private func sendReply(notifiesEveryone: Bool = false) {
        guard !textLimit.isTooLong(work.text) else { return }
        if let problem = store.filesProblem(work.files, in: chatID, parentID: messageID) {
            toasts.show(problem, tone: .warn)
            return
        }
        let outgoing = VerbaOutgoing(work, notifiesEveryone: notifiesEveryone)
        guard !outgoing.isEmpty else { return }
        if !notifiesEveryone, store.asksEveryone(outgoing, in: chatID, parentID: messageID) {
            sheet = .notifyEveryone(.send)
            return
        }
        if send(outgoing) {
            work = VerbaUnsentWork()
        }
    }

    @discardableResult
    private func send(_ outgoing: VerbaOutgoing) -> Bool {
        guard store.reply(outgoing, to: messageID, in: chatID) else {
            toasts.show(L10n.text("The message was not sent."), tone: .danger)
            return false
        }
        return true
    }

    private func openSendLater() {
        guard work.hasText else {
            sheet = .scheduled
            return
        }
        guard work.files.isEmpty else {
            toasts.show(L10n.text("Files cannot be scheduled yet, only text."), tone: .warn)
            return
        }
        guard !textLimit.isTooLong(work.text) else { return }
        sheet = .sendLater
    }

    private func schedule(at date: Date, notifiesEveryone: Bool = false) {
        let scheduled = work
        sheet = nil
        Task {
            switch await store.schedule(VerbaOutgoing(scheduled, notifiesEveryone: notifiesEveryone), to: chatID, at: date, threadID: messageID) {
            case .done:
                let left = store.unsentWork(in: place).left(after: scheduled)
                store.keepUnsentWork(left, in: place)
                work = left
                toasts.show(L10n.format("Scheduled for %@.", VerbaSchedule.label(date)))
            case .asksEveryone:
                sheet = .notifyEveryone(.schedule(date))
            case .refused(let reason):
                toasts.show(reason, tone: .danger)
            }
        }
    }

    private func notifyEveryone(_ step: VerbaEveryoneStep) {
        sheet = nil
        switch step {
        case .send: sendReply(notifiesEveryone: true)
        case .schedule(let date): schedule(at: date, notifiesEveryone: true)
        case .retry(let replyID): store.retryReply(replyID, to: messageID, in: chatID, notifiesEveryone: true)
        }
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

enum VerbaThreadSheet: Identifiable {
    case actions(VerbaMessage)
    case forward(VerbaMessage)
    case attach
    case emoji
    case gif
    case sendLater
    case scheduled
    case changeTime(Int)
    case changeScheduledText(Int)
    case notifyEveryone(VerbaEveryoneStep)
    case reactions(VerbaMessage)
    case createTask(VerbaMessage)
    case raiseTicket(VerbaMessage)
    case addToTicket(VerbaMessage)
    case remindAt(VerbaMessage)
    case editMessage(VerbaMessage)
    case editedVersions(VerbaMessage)
    case reactors(VerbaMessage)

    var id: String {
        switch self {
        case .reactions(let message): "reactions-\(message.id)"
        case .createTask(let message): "task-\(message.id)"
        case .raiseTicket(let message): "ticket-\(message.id)"
        case .addToTicket(let message): "addTicket-\(message.id)"
        case .remindAt(let message): "remind-\(message.id)"
        case .editMessage(let message): "edit-\(message.id)"
        case .editedVersions(let message): "versions-\(message.id)"
        case .reactors(let message): "reactors-\(message.id)"
        case .actions(let message): "actions-\(message.id)"
        case .forward(let message): "forward-\(message.id)"
        case .attach: "attach"
        case .emoji: "emoji"
        case .gif: "gif"
        case .sendLater: "sendLater"
        case .scheduled: "scheduled"
        case .changeTime(let id): "changeTime-\(id)"
        case .changeScheduledText(let id): "changeScheduledText-\(id)"
        case .notifyEveryone: "notifyEveryone"
        }
    }
}
