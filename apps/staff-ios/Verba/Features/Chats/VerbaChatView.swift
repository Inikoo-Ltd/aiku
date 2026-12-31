import SwiftUI
import UIKit

struct VerbaChatView: View {
    let chatID: String
    var isTabRoot = false
    @Environment(AppRouter.self) private var router
    @Environment(ToastCenter.self) private var toasts
    @Environment(\.openURL) private var openURL
    @Environment(\.scenePhase) private var scenePhase
    @Environment(VerbaTabs.self) private var tabs
    @State private var tab: VerbaChatTab = .messages
    @State private var hasOpened = false
    @State private var olderPageAnchor: Int?
    @State private var isNearNewest = true
    @State private var highlightedID: Int?
    @State private var work = VerbaUnsentWork()
    @State private var restoredText = ""
    @State private var sheet: VerbaChatSheet?
    @State private var deskProblem: String?
    @State private var isSavingDesk = false
    @State private var confirmsArchive = false
    @State private var leavingChat: VerbaChat?
    @State private var showsOriginal: Set<Int> = []
    @State private var preview: VerbaPreviewStart?
    @State private var sharedFile: VerbaSharedFile?
    @State private var isPolishing = false
    @State private var hasPolishNotice = false
    @State private var deletingMessage: VerbaMessage?
    @FocusState private var isComposing: Bool
    private let store = VerbaStore.shared
    private let settings = VerbaSettings.shared

    var body: some View {
        let chat = store.chat(chatID)
        VStack(spacing: 0) {
            header(chat)
            if let chat, !chat.bookmarks.isEmpty {
                bookmarks(chat.bookmarks)
            }
            if let chat, chat.contextURL != nil || chat.task != nil {
                VerbaOpsContextStrip(label: chat.title, url: chat.contextURL, task: chat.task)
            }
            if let liveCall = VerbaCallCenter.shared.liveCall(inConversation: chat?.ulid) {
                VerbaCallLiveBanner(call: liveCall)
            }
            tabs(chat)
            switch tab {
            case .messages:
                if let join = store.closedUntilJoined(chat) {
                    VerbaOpsJoinNotice(join: join)
                } else {
                    messagesTab(chat)
                }
            case .files:
                VerbaChatFilesView(chatID: chatID) { messageID in
                    tab = .messages
                    store.jumpTargets[chatID] = messageID
                }
            case .stats:
                VerbaChatStatsView(chatID: chatID)
            case .team:
                VerbaTeamVotesView(chatID: chatID)
            case .history:
                VerbaChatHistoryView(chat: chat)
            case .people:
                VerbaChatPeopleView(chatID: chatID, people: (chat?.memberIDs ?? []).compactMap(store.person)) { person in
                    tabs.showProfile(person.id)
                } onLeft: {
                    toasts.show(L10n.text("You left the chat"))
                    router.back()
                }
            }
        }
        .background(VerbaColor.surface)
        .verbaStatusBar(onDarkHeader: false)
        .onChange(of: store.writeProblem) { _, problem in
            if let problem {
                toasts.show(problem.text, tone: .danger)
            }
        }
        .onChange(of: store.everyoneQuestion, initial: true) { _, question in
            if let question, question.chatID == chatID, question.threadID == nil {
                sheet = .notifyEveryone(.retry(question.messageID))
                store.everyoneQuestion = nil
            }
        }
        .verbaSheet(item: $sheet) { current in
            sheetContent(current, chat: chat)
        }
        .aikuConfirm(
            L10n.format("Archive #%@?", chat?.title ?? ""),
            isPresented: $confirmsArchive,
            message: L10n.text("Nobody can write in it any more, in Slack or Verba. Its messages stay readable."),
            confirmTitle: "Archive",
            isDestructive: true,
            onConfirm: archiveDesk
        )
        .aikuConfirm(
            L10n.format("Leave %@?", leavingChat.map(store.title(of:)) ?? ""),
            isPresented: Binding(get: { leavingChat != nil }, set: { if !$0 { leavingChat = nil } }),
            message: leavingChat?.leaveNote ?? "",
            confirmTitle: "Leave (chat)",
            isDestructive: true,
            onConfirm: leaveChosen
        )
        .aikuConfirm(
            "Delete message",
            isPresented: Binding(get: { deletingMessage != nil }, set: { if !$0 { deletingMessage = nil } }),
            message: L10n.text("Delete this message for everyone?"),
            confirmTitle: "Delete",
            isDestructive: true,
            onConfirm: confirmDelete
        )
        .fullScreenCover(item: $preview) { start in
            VerbaFilePreview(files: start.files, index: start.index) { preview = nil }
        }
        .sheet(item: $sharedFile) { file in
            VerbaShareSheet(url: file.url)
        }
        .onAppear {
            tabs.visibleChatID = chatID
            store.openedChat(chatID)
        }
        .task(id: chatID) {
            if !hasOpened {
                hasOpened = true
                store.startFromNewestPage(chatID)
            }
            restoreWork()
            if store.chat(chatID) == nil {
                await store.refresh()
                restoreWork()
            }
            await store.loadMessages(chatID)
        }
        .refreshable {
            await store.loadMessages(chatID)
        }
        .onChange(of: scenePhase) { _, phase in
            guard phase == .active else { return }
            store.returnedToChat()
            Task {
                await store.refresh()
                await store.loadMessages(chatID)
            }
        }
        .verbaReconnect {
            store.returnedToChat()
            await store.refresh()
            await store.loadMessages(chatID)
        }
        .verbaLiveReload(on: store.liveChannels, events: VerbaLiveEvent.conversation.union(VerbaLiveEvent.desk), matching: { VerbaLiveEvent.isAbout(store.chat(chatID), $0) || store.isAboutDirectSlack(chatID, $0) }) {
            await store.refresh()
            await store.loadMessages(chatID)
        }
        .task(id: VerbaTypingKey(chatID: chatID, channels: store.liveChannels)) {
            await listenForTyping()
        }
        .onChange(of: work) { before, now in
            store.keepUnsentWork(now, in: .chat(chatID))
            if now.text != before.text, now.text != restoredText, now.hasText {
                store.sendTyping(in: chatID)
            }
        }
        .onDisappear {
            if tabs.visibleChatID == chatID {
                tabs.visibleChatID = nil
            }
            store.closedChat(chatID)
            store.releaseKeptUnread(chatID)
        }
    }

    @ViewBuilder
    private func messagesTab(_ chat: VerbaChat?) -> some View {
        if store.savedOnlyChatIDs.contains(chatID), store.chatProblems[chatID] != nil {
            Text("Offline. Showing saved messages; new ones appear when Verba reconnects.")
                .font(.system(size: 12))
                .foregroundStyle(VerbaColor.muted)
                .multilineTextAlignment(.center)
                .frame(maxWidth: .infinity)
                .padding(.horizontal, 16)
                .padding(.vertical, 6)
                .background(VerbaColor.surfaceSoft)
        }
        messageList(chat)
        if let typing = store.typingLine(in: chatID) {
            Text(verbatim: typing)
                .font(.system(size: 12).italic())
                .foregroundStyle(VerbaColor.muted)
                .frame(maxWidth: .infinity, alignment: .leading)
                .padding(.horizontal, 16)
                .padding(.bottom, 2)
                .accessibilityAddTraits(.updatesFrequently)
        }
        if store.directClosedUntilJoined(chat) == nil, let note = store.directSlackNote(of: chatID) {
            Label(note, systemImage: "number")
                .font(.system(size: 12))
                .foregroundStyle(VerbaColor.muted)
                .frame(maxWidth: .infinity, alignment: .leading)
                .padding(.horizontal, 16)
                .padding(.bottom, 2)
        }
        if let gaps = store.directGaps[chatID] {
            VerbaDirectGapsNotice(chatID: chatID, gaps: gaps)
        }
        if let sending = store.sendingNote(in: chatID) {
            Text(verbatim: sending)
                .font(.system(size: 12))
                .foregroundStyle(VerbaColor.muted)
                .frame(maxWidth: .infinity, alignment: .leading)
                .padding(.horizontal, 16)
                .padding(.bottom, 2)
                .accessibilityAddTraits(.updatesFrequently)
        }
        if let chat, chat.kind == .slackDirect, chat.isArchived == false, let personID = chat.otherPersonID {
            VerbaOutsideHoursNotice(personID: personID, name: store.title(of: chat))
        } else if let chat, let personID = chat.directPersonID {
            VerbaOutsideHoursNotice(personID: personID, name: store.title(of: chat), showsLeave: false)
        }
        if chat?.kind == .alerts {
            alertsFooter
        } else if chat?.isArchived == true, chat?.isSlack == true {
            HStack(spacing: 8) {
                Image(systemName: "archivebox")
                Text("Archived")
            }
            .font(.system(size: 14))
            .foregroundStyle(VerbaColor.muted)
            .frame(maxWidth: .infinity, minHeight: 44)
        } else if let join = store.directClosedUntilJoined(chat) {
            VerbaDirectJoinNotice(join: join)
        } else if let chat, chat.isSlack, store.deskCanWrite[chatID] == false {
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
            VerbaComposer(
                placeholder: L10n.format("Message %@", composerName(chat)),
                draft: $work.text,
                replyingTo: $work.quote,
                onPolish: polishAction,
                isPolishing: isPolishing,
                polishTitle: settings.composerMode.title,
                isFocused: $isComposing,
                onSendLater: {
                    openSendLater()
                },
                onAttach: { sheet = .attach },
                onEmoji: { sheet = .emoji },
                onGif: { sheet = .gif },
                mentionCandidates: mentionCandidates(chat),
                pendingFiles: $work.files,
                quickReplies: chat?.isDesk == true ? [] : VerbaQuickReplies.replies(to: lastMessageFromOthers()),
                onQuickReply: { reply in
                    work.text += (work.text.isEmpty ? "" : " ") + L10n.text(reply)
                    isComposing = true
                },
                onSendVoice: voiceAction,
                slackPeople: store.mentionables(in: chatID, parentID: parentID),
                slackChannels: store.channelMentionables(in: chatID, parentID: parentID),
                chosenMentions: $work.mentions,
                textLimit: store.textLimit(in: chatID, parentID: parentID),
                fileLimit: store.fileCountLimit(in: chatID, parentID: parentID)
            ) {
                sendDraft()
            }
        }
    }

    private var parentID: Int? {
        work.quote?.messageID
    }

    private func restoreWork() {
        guard work.isEmpty else { return }
        store.takeSlackDirectDraft(into: chatID)
        let kept = store.unsentWork(in: .chat(chatID))
        restoredText = kept.text
        work = kept
    }

    private func header(_ chat: VerbaChat?) -> some View {
        HStack(spacing: 10) {
            if isTabRoot {
                VerbaMeButton(isOnDark: false)
                    .padding(.leading, -8)
            } else {
                VerbaIconButton(systemName: "arrow.left", label: "Back", tint: VerbaColor.text) {
                    router.back()
                }
                .padding(.leading, -8)
            }
            titleBlock(chat)
                .layoutPriority(1)
            Spacer(minLength: 0)
            if let chat, chat.kind != .alerts {
                VerbaIconButton(systemName: chat.isStarred ? "star.fill" : "star", label: chat.isStarred ? "Remove from Starred" : "Add to Starred", tint: chat.isStarred ? VerbaColor.star : VerbaColor.muted) {
                    store.toggleStar(chat.id)
                }
                .frame(width: 34)
                if chat.canAttachSlack && !chat.isDesk {
                    VerbaIconButton(systemName: "link", label: "Connect to Slack", tint: VerbaColor.muted) {
                        sheet = .attachSlack
                    }
                    .frame(width: 34)
                }
                if chat.isDesk {
                    VerbaIconButton(systemName: "magnifyingglass", label: "Search in this V·Desk", tint: VerbaColor.muted) {
                        router.open(VerbaRoute.searchIn(chatID: chatID))
                    }
                    .frame(width: 34)
                    VerbaIconButton(systemName: "pin", label: "Pinned messages", tint: VerbaColor.muted) {
                        sheet = .pinned
                    }
                    .frame(width: 34)
                    VerbaIconButton(systemName: "ellipsis", label: "V·Desk options", tint: VerbaColor.muted) {
                        sheet = .deskOptions
                    }
                    .frame(width: 34)
                }
                if Self.canCall(in: chat) {
                    VerbaIconButton(systemName: "phone", label: "Call", tint: VerbaColor.muted) {
                        startCall(in: chat, isVideo: false)
                    }
                    .frame(width: 34)
                    VerbaIconButton(systemName: "video", label: "Video call", tint: VerbaColor.muted) {
                        startCall(in: chat, isVideo: true)
                    }
                    .frame(width: 34)
                }
            }
            if let chat, !chat.isDesk, chat.pinnedCount > 0 || !store.pinned(in: chatID).isEmpty {
                VerbaIconButton(systemName: "pin", label: "Pinned messages", tint: VerbaColor.muted) {
                    sheet = .pinned
                }
                .frame(width: 34)
            }
            if chat?.isDesk != true {
                VerbaIconButton(systemName: "magnifyingglass", label: "Search in chat", tint: VerbaColor.muted) {
                    router.open(VerbaRoute.searchIn(chatID: chatID))
                }
                .frame(width: 34)
                if let chat, chat.kind != .alerts {
                    VerbaIconButton(systemName: "ellipsis", label: "Chat options", tint: VerbaColor.muted) {
                        sheet = .chatMenu
                    }
                    .frame(width: 34)
                }
                if chat?.canMute == true {
                    VerbaIconButton(systemName: chat?.isMuted == true ? "bell.slash" : "bell", label: "Notifications for this chat", tint: VerbaColor.muted) {
                        store.toggleMute(chatID)
                    }
                    .frame(width: 34)
                }
            }
        }
        .padding(.horizontal, 12)
        .frame(minHeight: 56)
    }

    @ViewBuilder
    private func titleBlock(_ chat: VerbaChat?) -> some View {
        let titles = VStack(alignment: .leading, spacing: 1) {
            Text(verbatim: chat.map(titleText) ?? "")
                .font(.system(size: 16, weight: .bold))
                .foregroundStyle(VerbaColor.text)
                .lineLimit(1)
            kicker(chat)
                .lineLimit(1)
        }
        let content = HStack(spacing: 10) {
            if let personID = chat?.directPersonID, let person = store.person(personID) {
                VerbaAvatar(person, size: 34, showsPresence: false)
            }
            if let chat, chat.kind == .group, let imageURL = chat.imageURL {
                ViewThatFits(in: .horizontal) {
                    HStack(spacing: 10) {
                        VerbaDeskPhoto(name: chat.title, url: imageURL, size: 34)
                        titles
                    }
                    titles
                }
            } else {
                titles
            }
        }
        if let personID = chat?.directPersonID {
            Button {
                tabs.showProfile(personID)
            } label: {
                content.contentShape(Rectangle())
            }
            .buttonStyle(.plain)
            .accessibilityHint(Text(L10n.text("Opens the profile")))
        } else {
            content
        }
    }

    private func startCall(in chat: VerbaChat, isVideo: Bool) {
        VerbaCallCenter.shared.start(in: chat, isVideo: isVideo)
    }

    private static func canCall(in chat: VerbaChat) -> Bool {
        chat.directPersonID != nil || chat.kind == .group || chat.kind == .team
    }

    private func callBack(in chat: VerbaChat?) -> ((Bool) -> Void)? {
        guard let chat, store.callsEnabled, Self.canCall(in: chat) else { return nil }
        return { isVideo in startCall(in: chat, isVideo: isVideo) }
    }

    private func openThreadOrigin(of message: VerbaMessage) {
        Task {
            if let parentID = await store.threadParentID(of: message, in: chatID) {
                openThread(parentID)
            } else {
                toasts.show(L10n.text("This thread is no longer available."), tone: .warn)
            }
        }
    }

    private func openThread(_ messageID: Int) {
        router.open(VerbaRoute.thread(chatID: chatID, messageID: messageID))
    }

    private func titleText(_ chat: VerbaChat) -> String {
        chat.isDesk ? "# \(chat.title)" : store.title(of: chat)
    }

    @ViewBuilder
    private func kicker(_ chat: VerbaChat?) -> some View {
        if let chat {
            switch chat.kind {
            case .direct(let personID):
                if let person = store.person(personID) {
                    HStack(spacing: 4) {
                        Circle().fill(person.isQuiet ? VerbaColor.quiet : person.isOnline ? VerbaColor.online : VerbaColor.faint).frame(width: 7, height: 7)
                        Text(verbatim: [person.presenceLabel, person.shownStatus].compactMap { $0 }.joined(separator: " · "))
                            .truncationMode(.tail)
                    }
                    .font(.system(size: 12))
                    .foregroundStyle(VerbaColor.muted)
                }
            case .ops:
                Text("V·Ops chat").font(.system(size: 12)).foregroundStyle(VerbaColor.muted)
            case .alerts:
                Text("V·Ops chat").font(.system(size: 12)).foregroundStyle(VerbaColor.muted)
            case .desk:
                Text(verbatim: [L10n.format("V-Desk · %lld members", chat.memberCount), chat.isSlack ? L10n.text("From Slack") : nil].compactMap { $0 }.joined(separator: " · ")).font(.system(size: 12)).foregroundStyle(VerbaColor.muted)
            case .group, .team:
                Text(L10n.format("%lld people", chat.memberCount)).font(.system(size: 12)).foregroundStyle(VerbaColor.muted)
            case .slackDirect:
                Text(verbatim: ["Slack", chat.topic].compactMap { $0 }.joined(separator: " · ")).font(.system(size: 12)).foregroundStyle(VerbaColor.muted)
            }
        }
    }

    private func listenForTyping() async {
        let channels = store.liveChannels
        guard !channels.isEmpty else { return }
        let live = LiveUpdates.shared
        let listeners = channels.map { channel in
            Task { @MainActor in
                for await event in live.events(on: channel) {
                    if event.event == VerbaLiveEvent.typing {
                        VerbaStore.shared.noteTyping(VerbaLiveEvent.payload(event))
                    } else if event.event == VerbaLiveEvent.message {
                        VerbaStore.shared.stopTyping(VerbaLiveEvent.payload(event))
                    }
                }
            }
        }
        while !Task.isCancelled {
            try? await Task.sleep(for: .seconds(2))
            store.expireTypists()
        }
        listeners.forEach { $0.cancel() }
    }

    private func bookmarks(_ list: [VerbaBookmark]) -> some View {
        ScrollView(.horizontal, showsIndicators: false) {
            HStack(spacing: 6) {
                ForEach(list) { bookmark in
                    Button {
                        if let url = bookmark.url {
                            openURL(url)
                        }
                    } label: {
                        Label {
                            Text(verbatim: bookmark.title)
                                .lineLimit(1)
                        } icon: {
                            if let emoji = bookmark.emoji {
                                Text(verbatim: emoji)
                            } else {
                                Image(systemName: bookmark.url == nil ? "bookmark" : "link")
                            }
                        }
                        .font(.system(size: 12, weight: .semibold))
                        .foregroundStyle(VerbaColor.textSoft)
                        .padding(.horizontal, 10)
                        .frame(minHeight: 32)
                        .overlay(RoundedRectangle(cornerRadius: 6).strokeBorder(VerbaColor.lineStrong))
                        .contentShape(Rectangle())
                    }
                    .buttonStyle(.plain)
                    .disabled(bookmark.url == nil)
                    .accessibilityHint(bookmark.url == nil ? "" : L10n.text("Opens the link"))
                }
            }
            .padding(.horizontal, 14)
        }
        .padding(.bottom, 6)
    }

    private func tabs(_ chat: VerbaChat?) -> some View {
        let shown = VerbaChatTab.allCases.filter { item in
            switch item {
            case .people: true
            case .history: chat?.hasHistory == true
            case .team: chat?.kind == .team
            default: true
            }
        }
        return HStack(spacing: 0) {
            ForEach(shown, id: \.self) { item in
                Button {
                    tab = item
                } label: {
                    VStack(spacing: 2) {
                        Image(systemName: item.systemImage).font(.system(size: 14))
                        Text(L10n.text(item.title)).font(.system(size: 11, weight: tab == item ? .bold : .regular))
                    }
                    .foregroundStyle(tab == item ? VerbaColor.text : VerbaColor.muted)
                    .frame(maxWidth: .infinity, minHeight: 44)
                    .overlay(alignment: .bottom) {
                        Rectangle().fill(tab == item ? VerbaColor.accent : .clear).frame(height: 2)
                    }
                    .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
                .accessibilityAddTraits(tab == item ? .isSelected : [])
            }
        }
        .overlay(alignment: .bottom) {
            Rectangle().fill(VerbaColor.line).frame(height: 1)
        }
    }

    private func messageList(_ chat: VerbaChat?) -> some View {
        let list = store.messages[chatID] ?? []
        let lines = memberLines(chat, in: list)
        return ScrollViewReader { proxy in
            ScrollView {
                LazyVStack(alignment: .leading, spacing: 0) {
                    if let problem = store.chatProblems[chatID], list.isEmpty {
                        VStack(spacing: 10) {
                            Text(verbatim: problem)
                                .font(.system(size: 14))
                                .foregroundStyle(VerbaColor.muted)
                                .multilineTextAlignment(.center)
                            VerbaSecondaryButton(title: "Try again") {
                                Task { await store.loadMessages(chatID) }
                            }
                        }
                        .frame(maxWidth: .infinity)
                        .padding(.top, 60)
                        .padding(.horizontal, 24)
                    } else if list.isEmpty, store.messages[chatID] == nil {
                        ProgressView()
                            .frame(maxWidth: .infinity)
                            .padding(.top, 60)
                    } else if list.isEmpty {
                        Text("No messages yet. Say hello.")
                            .font(.system(size: 14))
                            .foregroundStyle(VerbaColor.muted)
                            .frame(maxWidth: .infinity)
                            .padding(.top, 60)
                    }
                    if let history = store.histories[chatID], history.canLoadOlder {
                        olderMessagesRow(history, first: list.first?.id)
                    }
                    ForEach(Array(list.enumerated()), id: \.element.id) { index, message in
                        let previous = index > 0 ? list[index - 1] : nil
                        if previous?.day != message.day {
                            daySeparator(message.day)
                        }
                        memberLineRows(lines[index])
                        if store.firstNewMessageIDs[chatID] == message.id {
                            newMessagesLine
                        }
                        VerbaMessageRow(
                            message: message,
                            author: store.person(message.authorID),
                            startsRun: startsRun(message, after: previous) || !lines[index].isEmpty,
                            showsOriginal: showsOriginal.contains(message.id) == VerbaSettings.shared.translatesMessages,
                            onToggleOriginal: { toggleOriginal(message.id) },
                            onReact: { emoji in store.toggleReaction(emoji, on: message.id, in: chatID) },
                            onApprove: { approve in store.decideApproval(of: message.id, in: chatID, approve: approve) },
                            onLongPress: { sheet = .actions(message) },
                            onOpenProfile: { tabs.showProfile(message.authorID) },
                            onOpenThread: { openThread(message.id) },
                            onOpenAttachment: { openPreview(message.id) },
                            onDownload: { download(message) },
                            onOpenExtraFile: { position in openPreview(message.id, position: position) },
                            onDownloadExtraFile: { position in download(message, position: position) },
                            onAlertAction: { action in alertAction(action, on: message) },
                            onOpenReceipts: { sheet = .receipts(message) },
                            onRetry: { store.retry(message.id, in: chatID) },
                            onDiscard: { store.discardUnsent(message.id, in: chatID) },
                            isWorking: store.workingCards.contains(message.id),
                            replyAuthors: replyAuthors(of: message.id),
                            recordChips: store.recordChips(for: message.id, in: chatID),
                            recordCards: store.recordCards(for: message, in: chatID),
                            onAsk: { ask in openAsk(ask) },
                            onShareAnswer: { store.shareAnswer(of: message.id, in: chatID) },
                            repeatsGap: previous?.isGap == true && previous?.day == message.day,
                            onOpenQuote: { quotedID in store.jumpTargets[chatID] = quotedID },
                            onSwipeReply: message.isDeleted || message.alert != nil ? nil : { reply(to: message, in: chat) },
                            onSwipeForward: canForward(message) ? { sheet = .forward(message) } : nil,
                            onCallBack: callBack(in: chat),
                            threadOrigin: store.threadParentPreview(of: message, in: chatID),
                            onOpenThreadOrigin: message.threadParentTS == nil ? nil : { openThreadOrigin(of: message) }
                        )
                        .background(highlightedID == message.id ? VerbaColor.mentionSoft : Color.clear)
                        .id(message.id)
                    }
                    memberLineRows(lines[list.count])
                    Color.clear
                        .frame(height: 1)
                        .onAppear { isNearNewest = true }
                        .onDisappear { isNearNewest = false }
                }
                .padding(.bottom, 8)
            }
            .defaultScrollAnchor(.bottom)
            .scrollDismissesKeyboard(.interactively)
            .background(VerbaWallpaper(pattern: chat?.wallpaper?.pattern ?? settings.wallpaperPattern, colourHex: chat?.wallpaper?.colourHex ?? settings.wallpaperHex))
            .task(id: store.jumpTargets[chatID]) {
                guard let target = store.jumpTargets[chatID] else { return }
                let found = await store.reveal(target, in: chatID)
                guard !Task.isCancelled else { return }
                store.jumpTargets[chatID] = nil
                guard found else {
                    toasts.show(L10n.text("That message is too far back to show here"))
                    return
                }
                olderPageAnchor = nil
                try? await Task.sleep(for: .milliseconds(150))
                proxy.scrollTo(target, anchor: .center)
                highlightedID = target
                try? await Task.sleep(for: .milliseconds(2500))
                if highlightedID == target {
                    highlightedID = nil
                }
            }
            .onChange(of: list.first?.id) { previousFirstID, _ in
                guard let anchor = olderPageAnchor, anchor == previousFirstID, list.contains(where: { $0.id == anchor }) else { return }
                olderPageAnchor = nil
                Task { @MainActor in
                    proxy.scrollTo(anchor, anchor: UnitPoint(x: 0.5, y: 0.15))
                }
            }
            .onChange(of: list.last?.id) { _, lastID in
                guard let lastID, isNearNewest || list.last?.authorID == VerbaStore.meID else { return }
                Task { @MainActor in
                    withAnimation { proxy.scrollTo(lastID, anchor: .bottom) }
                }
            }
        }
    }

    private func startsRun(_ message: VerbaMessage, after previous: VerbaMessage?) -> Bool {
        guard let previous, !previous.isGap, message.alert == nil else { return true }
        return previous.authorID != message.authorID || previous.day != message.day
    }

    private func olderMessagesRow(_ history: VerbaHistory, first: Int?) -> some View {
        let hasProblem = store.olderProblemChatIDs.contains(chatID)
        return VerbaLoadMoreRow(title: "Show older messages", isLoading: !hasProblem) {
            loadOlder(keeping: first)
        }
        .task(id: VerbaOlderPage(oldestID: history.oldestID, cursor: history.cursor, slackTS: history.slackOldestTS)) {
            try? await Task.sleep(for: .milliseconds(400))
            guard !Task.isCancelled, !hasProblem else { return }
            loadOlder(keeping: first)
        }
    }

    private func loadOlder(keeping first: Int?) {
        olderPageAnchor = first
        Task {
            await store.loadOlderMessages(chatID)
        }
    }

    private func memberLines(_ chat: VerbaChat?, in list: [VerbaMessage]) -> [[String]] {
        var groups = Array(repeating: [String](), count: list.count + 1)
        guard let chat, !chat.isSlack, !chat.memberEvents.isEmpty, store.messages[chatID] != nil else { return groups }
        let shownFrom = store.histories[chatID]?.canLoadOlder == true ? list.first?.sentAt : nil
        var index = 0
        for event in chat.memberEvents.sorted(by: { ($0.at ?? .distantPast) < ($1.at ?? .distantPast) }) {
            guard let at = event.at, let line = store.memberEventLine(event) else { continue }
            if let shownFrom, at < shownFrom { continue }
            while index < list.count, let sentAt = list[index].sentAt, sentAt <= at {
                index += 1
            }
            groups[index].append(line)
        }
        return groups
    }

    @ViewBuilder
    private func memberLineRows(_ lines: [String]) -> some View {
        if !lines.isEmpty {
            VStack(spacing: 0) {
                ForEach(Array(lines.enumerated()), id: \.offset) { _, line in
                    Text(verbatim: line)
                        .font(.system(size: 12))
                        .foregroundStyle(VerbaColor.muted)
                        .multilineTextAlignment(.center)
                        .frame(maxWidth: .infinity)
                        .padding(.horizontal, 24)
                        .padding(.vertical, 4)
                }
            }
            .padding(.vertical, 6)
        }
    }

    private var newMessagesLine: some View {
        HStack(spacing: 6) {
            Rectangle().fill(VerbaColor.badge).frame(height: 1)
            Text("New")
                .font(.system(size: 12, weight: .bold))
                .foregroundStyle(VerbaColor.badge)
        }
        .padding(.horizontal, 14)
        .padding(.vertical, 6)
        .accessibilityElement(children: .ignore)
        .accessibilityLabel(Text("New messages"))
    }

    private func daySeparator(_ day: String) -> some View {
        ZStack {
            Rectangle().fill(VerbaColor.line).frame(height: 1)
            Text(verbatim: VerbaRemote.dayTitle(day))
                .font(.system(size: 12, weight: .semibold))
                .foregroundStyle(VerbaColor.text)
                .padding(.horizontal, 12)
                .frame(minHeight: 24)
                .background(VerbaColor.surface, in: Capsule())
                .overlay(Capsule().strokeBorder(VerbaColor.lineStrong))
        }
        .padding(.horizontal, 14)
        .padding(.vertical, 10)
    }


    private var alertsFooter: some View {
        Text("Only Aiku posts new messages in Alerts. Press Reply on an alert to talk about it.")
            .font(.system(size: 13))
            .foregroundStyle(VerbaColor.muted)
            .frame(maxWidth: .infinity, alignment: .leading)
            .padding(12)
            .background(VerbaColor.surfaceSoft, in: RoundedRectangle(cornerRadius: 8))
            .padding(12)
    }

    @ViewBuilder
    private func sheetContent(_ current: VerbaChatSheet, chat: VerbaChat?) -> some View {
        switch current {
        case .actions(let message):
            VerbaMessageActions(
                message: message,
                hasTranslation: message.translation != nil,
                showsOriginal: showsOriginal.contains(message.id) == VerbaSettings.shared.translatesMessages,
                isCopyOnly: message.isSlack && chat?.isSlack != true,
                onReact: { emoji in
                    store.toggleReaction(emoji, on: message.id, in: chatID)
                    sheet = nil
                },
                onReply: {
                    sheet = nil
                    reply(to: message, in: chat)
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
                onReplyInThread: chat?.kind == .alerts ? nil : {
                    sheet = nil
                    openThread(message.id)
                },
                onForward: canForward(message) ? { sheet = .forward(message) } : nil,
                onCreateTask: { sheet = .createTask(message) },
                onMoreReactions: { sheet = .reactions(message) },
                onRaiseTicket: { sheet = .raiseTicket(message) },
                onAddToTicket: { sheet = .addToTicket(message) },
                onRemind: { date in remind(about: message, at: date) },
                onRemindAtTime: { sheet = .remindAt(message) },
                isDesk: chat?.isDesk == true,
                onTogglePin: canPin(chat) ? {
                    store.togglePin(message.id, in: chatID)
                    sheet = nil
                    toasts.show(L10n.text(message.isPinned ? "Unpinned" : chat?.isDesk == true ? "Pinned to this V·Desk" : "Pinned"))
                } : nil,
                onEditedVersions: hasEditedVersions(message) ? { sheet = .editedVersions(message) } : nil,
                onEdit: store.canEdit(message, in: chatID) ? { openEdit(message) } : nil,
                onDelete: store.canDelete(message, in: chatID) ? { deleteMessage(message) } : nil,
                onReceipts: message.readBy.isEmpty && message.deliveredTo.isEmpty ? nil : { sheet = .receipts(message) },
                onMarkUnread: store.canMarkUnread(message, in: chatID) ? { markUnread(from: message) } : nil,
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
                onSeeReactions: { sheet = .reactors(message) }
            )
        case .deskOptions:
            if let chat, chat.isSlack {
                VerbaDeskOptionsSheet(
                    chat: chat,
                    onChangeTopic: { sheet = .changeTopic },
                    onChangeDescription: { sheet = .changeDescription },
                    onAddPeople: { sheet = .addPeople },
                    onRename: { sheet = .rename },
                    onBookmarks: { sheet = .bookmarks },
                    onDetach: { sheet = .detachSlack },
                    onLeave: { askToLeave(chat) },
                    onArchive: {
                        sheet = nil
                        confirmsArchive = true
                    }
                )
            } else if let chat {
                VerbaKeptDeskOptionsSheet(
                    chat: chat,
                    onAttach: { sheet = .attachSlack },
                    onLeave: { askToLeave(chat) }
                )
            }
        case .attachSlack:
            if let chat {
                VerbaAttachSlackSheet(chat: chat) { sheet = nil }
            }
        case .detachSlack:
            if let chat {
                VerbaDetachSlackSheet(chat: chat) { sheet = nil }
            }
        case .changeTopic:
            VerbaTextEditSheet(title: "Change topic", label: "Topic", initial: store.deskTopics[chatID] ?? chat?.topic ?? "", allowsEmpty: true, problem: deskProblem, isSaving: isSavingDesk, onSave: { topic in
                saveDesk(success: L10n.text("Topic changed")) { await store.changeDeskTopic(chatID, to: topic) }
            }, onClose: closeDeskEdit)
        case .changeDescription:
            VerbaTextEditSheet(title: "Change description", label: "Description", initial: store.deskPurposes[chatID] ?? "", allowsEmpty: true, isMultiline: true, problem: deskProblem, isSaving: isSavingDesk, onSave: { purpose in
                saveDesk(success: L10n.text("Description changed")) { await store.changeDeskPurpose(chatID, to: String(purpose.prefix(250))) }
            }, onClose: closeDeskEdit)
        case .addPeople:
            VerbaDeskAddPeopleSheet(chatID: chatID, title: chat?.title ?? "", onDone: {
                sheet = nil
                toasts.show(L10n.text("People added"))
            }, onClose: { sheet = nil })
        case .rename:
            VerbaTextEditSheet(title: "Rename", label: "Name", initial: chat?.title ?? "", problem: deskProblem, isSaving: isSavingDesk, onSave: { name in
                renameDesk(to: name)
            }, onClose: closeDeskEdit)
        case .pinned:
            VerbaPinnedSheet(chatID: chatID, onOpen: { messageID in
                sheet = nil
                tab = .messages
                store.jumpTargets[chatID] = messageID
            }, onUnpin: canPin(chat) ? { messageID in
                store.togglePin(messageID, in: chatID)
            } : nil, onClose: { sheet = nil })
        case .editMessage(let message):
            VerbaEditMessageSheet(message: message, chatID: chatID, onClose: { sheet = nil })
        case .bookmarks:
            VerbaBookmarksSheet(chatID: chatID)
        case .editedVersions(let message):
            VerbaEditedVersionsSheet(message: store.message(message.id, in: chatID) ?? message, chatID: chatID)
        case .receipts(let message):
            VerbaReceiptsSheet(message: message)
        case .reactors(let message):
            VerbaReactorsSheet(message: store.message(message.id, in: chatID) ?? message)
        case .reactions(let message):
            VerbaEmojiPickerSheet(offersCustom: true) { emoji in
                store.toggleReaction(emoji, on: message.id, in: chatID)
                sheet = nil
            }
        case .emoji:
            VerbaEmojiPickerSheet(offersCustom: true) { emoji in
                work.text = VerbaCustomEmoji.joined(emoji, after: work.text)
                sheet = nil
            }
        case .gif:
            VerbaGifPickerSheet { gif in
                store.send(VerbaOutgoing(gifURL: gif.url, quote: work.quote), to: chatID)
                work.quote = nil
                sheet = nil
            }
        case .attach:
            VerbaAttachSheet(room: store.fileCountLimit(in: chatID, parentID: parentID) - work.files.count) { files, leftOut, unreadable, isPasted in
                sheet = nil
                if let problem = store.attach(files, leftOut: leftOut, unreadable: unreadable, to: &work, in: chatID, parentID: parentID) {
                    toasts.show(problem, tone: .warn)
                } else if !isPasted, VerbaSettings.shared.sendsFilesOnDrop {
                    sendDraft()
                }
            }
        case .raiseTicket(let message):
            VerbaRaiseTicketSheet(message: message, chatID: chatID, authorName: authorName(message.authorID), onRaised: { reference in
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
        case .forward(let message):
            VerbaForwardSheet(message: message, currentChatID: chatID, onForwarded: { place in
                sheet = nil
                toasts.show(L10n.format("Forwarded to %@", place))
            }, onClose: { sheet = nil })
        case .createTask(let message):
            VerbaCreateTaskSheet(message: message, chatID: chatID, authorName: authorName(message.authorID), onCreated: { reference in
                sheet = nil
                toasts.show(reference.isEmpty ? L10n.text("Task created") : L10n.format("Task %@ created", reference))
            }, onClose: { sheet = nil })
        case .sendLater:
            VerbaSendLaterSheet(chatID: chatID, onPick: { date in scheduleDraft(at: date) }, onShowScheduled: { sheet = .scheduled })
        case .scheduled:
            VerbaScheduledMessagesSheet(onChangeTime: { sheet = .changeTime($0) }, onChangeText: { sheet = .changeScheduledText($0) }, onClose: { sheet = nil })
        case .changeScheduledText(let id):
            VerbaScheduledTextSheet(id: id, onClose: { sheet = .scheduled })
        case .notifyEveryone(let step):
            VerbaNotifyEveryoneSheet(onConfirm: { notifyEveryone(step) }, onClose: { sheet = nil })
        case .changeTime(let id):
            VerbaSendLaterSheet(chatID: chatID, title: "Change time", changingID: id, onPick: { date in
                sheet = .scheduled
                Task {
                    if await store.reschedule(id, to: date) {
                        toasts.show(L10n.text("Time changed"))
                    }
                }
            })
        case .chatMenu:
            VerbaSheet(title: chat.map(titleText) ?? "") {
                VerbaSheetRow(systemImage: "clock", title: "Scheduled messages") { sheet = .scheduled }
                if let personID = chat?.directPersonID, personID != VerbaStore.meID {
                    VerbaSheetRow(systemImage: "pencil", title: "Set nickname") {
                        sheet = nil
                        tabs.showProfile(personID)
                    }
                }
                if chat?.ulid != nil || chat?.slackChannelID != nil {
                    VerbaSheetRow(systemImage: "paintpalette", title: "Wallpaper for this chat") { sheet = .wallpaper }
                }
            }
        case .wallpaper:
            VerbaChatWallpaperSheet(chatID: chatID) { sheet = nil }
        }
    }

    private func mentionCandidates(_ chat: VerbaChat?) -> [VerbaPerson] {
        let memberIDs = chat?.memberIDs ?? []
        var seen = Set<Int>()
        guard !memberIDs.isEmpty else { return store.people.filter { seen.insert($0.id).inserted } }
        return (memberIDs + [VerbaStore.aikuID]).compactMap { id in
            guard seen.insert(id).inserted else { return nil }
            return store.person(id)
        }
    }

    private func lastMessageFromOthers() -> VerbaMessage? {
        guard let last = store.messages[chatID]?.last(where: { !$0.isDeleted && !$0.isGap && $0.alert == nil }) else { return nil }
        if last.authorID != VerbaStore.meID {
            return last
        }
        return store.messages[chatID]?.last { $0.authorID != VerbaStore.meID && !$0.isDeleted && !$0.isGap && $0.alert == nil }
            .flatMap { other in
                let mineAfter = store.messages[chatID]?.filter { $0.id > other.id && $0.authorID == VerbaStore.meID } ?? []
                return mineAfter.contains { !VerbaQuickReplies.isAcknowledgement($0.body) } ? nil : other
            }
    }

    private func markUnread(from message: VerbaMessage) {
        sheet = nil
        Task { @MainActor in
            do {
                try await store.markUnread(chatID, from: message.id, keepWhileOpen: true)
            } catch where error.isCancellation {
                return
            } catch {
                toasts.show(error.localizedDescription, tone: .danger)
            }
        }
    }

    private func deleteMessage(_ message: VerbaMessage) {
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

    private func reply(to message: VerbaMessage, in chat: VerbaChat?) {
        if chat?.isSlack == true {
            openThread(message.id)
        } else {
            work.quote = VerbaQuote(author: authorName(message.authorID), text: message.body, messageID: message.id)
            isComposing = true
        }
    }

    private func canForward(_ message: VerbaMessage) -> Bool {
        guard !message.isDeleted, !message.isGap, message.delivery != .sending, message.delivery != .failed else { return false }
        return message.isSlack ? store.canForwardSlack(message, in: chatID) : true
    }

    private func canPin(_ chat: VerbaChat?) -> Bool {
        guard let chat, chat.isSlack else { return true }
        return store.deskCanWrite[chatID] != false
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

    private func notifyEveryone(_ step: VerbaEveryoneStep) {
        sheet = nil
        switch step {
        case .send: sendDraft(notifiesEveryone: true)
        case .schedule(let date): scheduleDraft(at: date, notifiesEveryone: true)
        case .retry(let messageID): store.retry(messageID, in: chatID, notifiesEveryone: true)
        }
    }

    private func renameDesk(to name: String) {
        guard let chat = store.chat(chatID) else { return }
        let newName = VerbaStore.deskName(name)
        guard newName != chat.title else {
            closeDeskEdit()
            return
        }
        saveDesk(success: L10n.format("Renamed to #%@", newName)) { await store.renameDesk(chatID, to: newName) }
    }

    private func saveDesk(success: String, _ change: @escaping () async -> String?) {
        guard !isSavingDesk else { return }
        isSavingDesk = true
        deskProblem = nil
        Task {
            let problem = await change()
            isSavingDesk = false
            if let problem {
                deskProblem = problem
            } else {
                closeDeskEdit()
                toasts.show(success)
            }
        }
    }

    private func closeDeskEdit() {
        sheet = nil
        deskProblem = nil
    }

    private func askToLeave(_ chat: VerbaChat) {
        sheet = nil
        Task { @MainActor in
            try? await Task.sleep(for: .milliseconds(400))
            leavingChat = chat
        }
    }

    private func leaveChosen() {
        guard let chat = leavingChat else { return }
        leavingChat = nil
        if chat.isSlackDesk {
            leaveDesk(chat)
        } else {
            leaveKeptDesk(chat)
        }
    }

    private func leaveDesk(_ chat: VerbaChat) {
        Task {
            if let problem = await store.leaveDesk(chat.id) {
                toasts.show(problem, tone: .danger)
                return
            }
            router.back()
            guard let channelID = chat.slackChannelID else { return }
            toasts.show(L10n.format("You left #%@", chat.title), actionTitle: L10n.text("Undo")) {
                Task {
                    if let problem = await VerbaStore.shared.joinDesk(slackChannelID: channelID) {
                        toasts.show(problem, tone: .danger)
                    }
                }
            }
        }
    }

    private func leaveKeptDesk(_ chat: VerbaChat) {
        Task {
            if let problem = await store.leaveConversation(chat.id) {
                toasts.show(problem, tone: .danger)
                return
            }
            router.back()
            guard chat.isOpenChannel, let ulid = chat.ulid else {
                toasts.show(L10n.text("You left the chat"))
                return
            }
            toasts.show(L10n.format("You left #%@", chat.title), actionTitle: L10n.text("Undo")) {
                Task {
                    if let problem = await VerbaStore.shared.joinOpenChannel(ulid: ulid) {
                        toasts.show(problem, tone: .danger)
                    }
                }
            }
        }
    }

    private func archiveDesk() {
        guard let chat = store.chat(chatID) else { return }
        Task {
            if let problem = await store.archiveDesk(chat.id) {
                toasts.show(problem, tone: .danger)
                return
            }
            router.back()
            toasts.show(L10n.format("#%@ archived", chat.title))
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

    private func openPreview(_ messageID: Int, position: Int = 0) {
        let files = VerbaPickerItems.previewFiles(in: store.messages[chatID] ?? [])
        guard let index = files.firstIndex(where: { $0.messageID == messageID && $0.position == position }) else { return }
        preview = VerbaPreviewStart(files: files, index: index)
    }

    private func openAsk(_ ask: VerbaRecordAsk) {
        Task {
            guard let target = await store.openContext(ask), target != chatID else { return }
            router.open(VerbaRoute.chat(id: target))
        }
    }

    private func hasEditedVersions(_ message: VerbaMessage) -> Bool {
        if !message.earlierVersions.isEmpty { return true }
        return message.isEdited && store.chat(chatID)?.isSlack == true
    }

    private var voiceAction: ((VerbaRecordedVoice) -> Void)? {
        guard let chat = store.chat(chatID), chat.isSlack || chat.ulid != nil else { return nil }
        return { voice in
            store.send(VerbaOutgoing(voice: voice, quote: work.quote), to: chatID)
            work.quote = nil
        }
    }

    private var polishAction: (() -> Void)? {
        guard let chat = store.chat(chatID) else { return nil }
        if case .direct = chat.kind {
            return { polishDraft() }
        }
        guard chat.isSlack else { return nil }
        return { polishDraft() }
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
        guard !store.textLimit(in: chatID, parentID: parentID).isTooLong(work.text) else { return }
        sheet = .sendLater
    }

    private func sendDraft(notifiesEveryone: Bool = false) {
        if hasPolishNotice {
            hasPolishNotice = false
            toasts.dismiss()
        }
        guard !store.textLimit(in: chatID, parentID: parentID).isTooLong(work.text) else { return }
        if let problem = store.filesProblem(work.files, in: chatID, parentID: parentID) {
            toasts.show(problem, tone: .warn)
            return
        }
        let outgoing = VerbaOutgoing(work, notifiesEveryone: notifiesEveryone)
        guard !outgoing.isEmpty else { return }
        if !notifiesEveryone, store.asksEveryone(outgoing, in: chatID, parentID: parentID) {
            sheet = .notifyEveryone(.send)
            return
        }
        store.send(outgoing, to: chatID)
        work = VerbaUnsentWork()
        store.keepUnsentWork(work, in: .chat(chatID))
    }

    private func polishDraft() {
        let text = work.text
        let mentions = work.mentions
        let sendsAfter = settings.composerMode == .polishAndSend
        guard !text.trimmingCharacters(in: .whitespacesAndNewlines).isEmpty, !isPolishing else { return }
        isPolishing = true
        Task {
            defer { isPolishing = false }
            do {
                let result = try await store.polish(text)
                guard work.text == text else { return }
                if result.status == "polished", let polished = result.text, !polished.isEmpty {
                    work.text = polished
                    if !sendsAfter {
                        hasPolishNotice = true
                        toasts.show(L10n.text("Polished: read it before sending"), tone: .info, actionTitle: L10n.text("Undo"), sticky: true) {
                            hasPolishNotice = false
                            if work.text == polished {
                                work.text = text
                                work.mentions = mentions
                            }
                        }
                    }
                } else if result.status == "kept" {
                    toasts.show(L10n.text("Could not polish this without changing what it says, so it stays as you wrote it."), tone: .info)
                }
                if sendsAfter {
                    sendDraft()
                }
            } catch {
                toasts.show(error.localizedDescription, tone: .danger)
            }
        }
    }

    private func download(_ message: VerbaMessage, position: Int = 0) {
        guard let file = VerbaPickerItems.previewFiles(in: [message]).first(where: { $0.position == position }), let url = file.url else {
            toasts.show(L10n.text("The file could not be downloaded."), tone: .danger)
            return
        }
        Task {
            if let downloaded = await VerbaSharedFile.download(url, named: file.name) {
                sharedFile = downloaded
            } else {
                toasts.show(L10n.text("The file could not be downloaded."), tone: .danger)
            }
        }
    }

    private func alertAction(_ action: VerbaAlertAction, on message: VerbaMessage) {
        switch action {
        case .take: store.takeAlert(message.id, in: chatID)
        case .resolve: store.resolveAlert(message.id, in: chatID)
        case .reply: openThread(message.id)
        }
    }

    private func scheduleDraft(at date: Date, notifiesEveryone: Bool = false) {
        let scheduled = work
        sheet = nil
        Task {
            switch await store.schedule(VerbaOutgoing(scheduled, notifiesEveryone: notifiesEveryone), to: chatID, at: date) {
            case .done:
                let left = store.unsentWork(in: .chat(chatID)).left(after: scheduled)
                store.keepUnsentWork(left, in: .chat(chatID))
                work = left
                toasts.show(L10n.format("Scheduled for %@.", VerbaSchedule.label(date)))
            case .asksEveryone:
                sheet = .notifyEveryone(.schedule(date))
            case .refused(let reason):
                toasts.show(reason, tone: .danger)
            }
        }
    }

    private func composerName(_ chat: VerbaChat?) -> String {
        guard let chat else { return "" }
        return chat.isDesk ? "#\(chat.title)" : store.title(of: chat)
    }

    private func replyAuthors(of messageID: Int) -> [VerbaPerson] {
        var seen: [Int] = []
        for reply in store.replies(to: messageID).reversed() where !seen.contains(reply.authorID) {
            seen.append(reply.authorID)
        }
        return seen.compactMap(store.person)
    }

    private func authorName(_ id: Int) -> String {
        store.person(id)?.name ?? ""
    }

    private func toggleOriginal(_ id: Int) {
        if showsOriginal.contains(id) {
            showsOriginal.remove(id)
        } else {
            showsOriginal.insert(id)
        }
    }
}

enum VerbaChatTab: CaseIterable, Hashable {
    case messages
    case files
    case stats
    case people
    case history
    case team

    var title: String {
        switch self {
        case .team: "V·Team"
        case .history: "History"
        case .messages: "Messages"
        case .files: "Files & links"
        case .stats: "Stats"
        case .people: "People"
        }
    }

    var systemImage: String {
        switch self {
        case .messages: "text.bubble"
        case .files: "folder"
        case .stats: "chart.bar"
        case .people: "person.2"
        case .history: "clock.arrow.circlepath"
        case .team: "person.3"
        }
    }
}

enum VerbaEveryoneStep: Hashable {
    case send
    case schedule(Date)
    case retry(Int)
}

enum VerbaChatSheet: Identifiable {
    case actions(VerbaMessage)
    case forward(VerbaMessage)
    case createTask(VerbaMessage)
    case sendLater
    case scheduled
    case changeTime(Int)
    case changeScheduledText(Int)
    case notifyEveryone(VerbaEveryoneStep)
    case reactions(VerbaMessage)
    case emoji
    case gif
    case attach
    case raiseTicket(VerbaMessage)
    case addToTicket(VerbaMessage)
    case remindAt(VerbaMessage)
    case deskOptions
    case attachSlack
    case detachSlack
    case changeTopic
    case changeDescription
    case addPeople
    case rename
    case pinned
    case bookmarks
    case editMessage(VerbaMessage)
    case editedVersions(VerbaMessage)
    case reactors(VerbaMessage)
    case receipts(VerbaMessage)
    case chatMenu
    case wallpaper

    var id: String {
        switch self {
        case .actions(let message): "actions-\(message.id)"
        case .forward(let message): "forward-\(message.id)"
        case .createTask(let message): "task-\(message.id)"
        case .sendLater: "sendLater"
        case .scheduled: "scheduled"
        case .changeTime(let id): "changeTime-\(id)"
        case .changeScheduledText(let id): "changeScheduledText-\(id)"
        case .notifyEveryone: "notifyEveryone"
        case .reactions(let message): "reactions-\(message.id)"
        case .emoji: "emoji"
        case .gif: "gif"
        case .attach: "attach"
        case .raiseTicket(let message): "raiseTicket-\(message.id)"
        case .addToTicket(let message): "addToTicket-\(message.id)"
        case .remindAt(let message): "remindAt-\(message.id)"
        case .deskOptions: "deskOptions"
        case .attachSlack: "attachSlack"
        case .detachSlack: "detachSlack"
        case .changeTopic: "changeTopic"
        case .changeDescription: "changeDescription"
        case .addPeople: "addPeople"
        case .rename: "rename"
        case .pinned: "pinned"
        case .bookmarks: "bookmarks"
        case .editMessage(let message): "edit-\(message.id)"
        case .editedVersions(let message): "editedVersions-\(message.id)"
        case .reactors(let message): "reactors-\(message.id)"
        case .receipts(let message): "receipts-\(message.id)"
        case .chatMenu: "chatMenu"
        case .wallpaper: "wallpaper"
        }
    }
}

struct VerbaPreviewStart: Identifiable {
    let files: [VerbaPreviewFile]
    let index: Int

    var id: String { files[index].id }
}

private struct VerbaOlderPage: Hashable {
    let oldestID: Int?
    let cursor: String?
    let slackTS: String?
}

private struct VerbaTypingKey: Equatable {
    let chatID: String
    let channels: [String]
}

struct VerbaDirectGapsNotice: View {
    let chatID: String
    let gaps: VerbaAPIDirectGaps
    @State private var askingID: Int?
    @State private var problems: [Int: String] = [:]
    private let store = VerbaStore.shared

    var body: some View {
        VStack(alignment: .leading, spacing: 6) {
            if gaps.mine == true {
                Text(verbatim: gaps.workspace.map { L10n.format("Your messages from %@ are not in Verba yet. Bring them from your profile on the web, under Slack.", $0) } ?? L10n.text("Your messages are not in Verba yet. Bring them from your profile on the web, under Slack."))
            }
            ForEach(gaps.others ?? [], id: \.userId) { other in
                let name = store.person(other.userId)?.name ?? other.name ?? ""
                HStack(spacing: 8) {
                    Text(verbatim: gaps.workspace.map { L10n.format("%@'s messages from %@ are not in Verba yet.", name, $0) } ?? L10n.format("%@'s messages are not in Verba yet.", name))
                        .frame(maxWidth: .infinity, alignment: .leading)
                    if other.asked == true {
                        Label(L10n.format("Asked %@", name), systemImage: "checkmark")
                            .foregroundStyle(VerbaColor.online)
                    } else {
                        Button {
                            ask(other.userId)
                        } label: {
                            Label(L10n.format("Ask %@ to bring them", name), systemImage: "paperplane")
                                .foregroundStyle(VerbaColor.link)
                                .frame(minHeight: 44)
                        }
                        .buttonStyle(.plain)
                        .disabled(askingID != nil)
                    }
                }
                if let problem = problems[other.userId] {
                    Text(verbatim: problem).foregroundStyle(VerbaColor.badge)
                }
            }
        }
        .font(.system(size: 12))
        .foregroundStyle(VerbaColor.muted)
        .padding(.horizontal, 16)
        .padding(.vertical, 4)
    }

    private func ask(_ userID: Int) {
        askingID = userID
        problems[userID] = nil
        Task {
            problems[userID] = await store.askToBring(userID, in: chatID)
            askingID = nil
        }
    }
}
