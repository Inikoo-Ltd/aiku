import SwiftUI

struct VerbaChatListView: View {
    let section: VerbaSection
    @Environment(AppRouter.self) private var router
    @Environment(VerbaTabs.self) private var tabs
    @Environment(ToastCenter.self) private var toasts
    @State private var filter = ""
    @State private var collapsed: Set<VerbaListGroup> = [.archived]
    @State private var actionsChat: VerbaChat?
    @State private var wallpaperChat: VerbaChat?
    @State private var categoryChat: VerbaChat?
    @State private var leavingChat: VerbaChat?
    @State private var managedCategory: VerbaChatCategory?
    @State private var showsNewChat = false
    @State private var showsBrowseDesks = false
    private let store = VerbaStore.shared

    var body: some View {
        VStack(spacing: 0) {
            VerbaHeaderBar {
                HStack(spacing: 10) {
                    VerbaMeButton()
                    Label(L10n.text(headerTitle), systemImage: section.systemImage)
                        .font(.system(size: 18, weight: .bold))
                        .foregroundStyle(VerbaColor.sidebarStrong)
                        .labelStyle(.titleAndIcon)
                        .accessibilityAddTraits(.isHeader)
                }
            } trailing: {
                HStack(spacing: 0) {
                    VerbaIconButton(systemName: "magnifyingglass", label: "Search Verba") {
                        router.open(VerbaRoute.search)
                    }
                    VerbaIconButton(systemName: "envelope.open", label: "Mark all as read") {
                        Task {
                            if let problem = await store.markAllRead(in: section) {
                                toasts.show(problem, tone: .danger)
                            }
                        }
                    }
                    if section != .ops {
                        if section == .desks {
                            VerbaIconButton(systemName: "plus", label: "Browse V·Desks") {
                                showsBrowseDesks = true
                            }
                        } else {
                            VerbaIconButton(systemName: "square.and.pencil", label: "New Verb") {
                                showsNewChat = true
                            }
                        }
                    }
                }
            }
            ScrollView {
                VStack(alignment: .leading, spacing: 4) {
                    filterField
                        .padding(.bottom, 6)
                    ForEach(store.groups(in: section, filter: filter), id: \.group) { entry in
                        groupHeader(entry.group)
                        if !collapsed.contains(entry.group) || (entry.group == .archived && !filter.trimmingCharacters(in: .whitespaces).isEmpty) {
                            ForEach(entry.chats) { chat in
                                row(chat)
                            }
                            if entry.chats.isEmpty {
                                Text("Move a chat here from its menu.")
                                    .font(.system(size: 12))
                                    .foregroundStyle(VerbaColor.sidebarFaint)
                                    .padding(.horizontal, 8)
                                    .padding(.vertical, 4)
                            }
                            if entry.group == .verbs, let aikuUserID = askAikuUserID {
                                askAikuRow(aikuUserID)
                            }
                        }
                    }
                    if let aikuUserID = askAikuUserID, !store.groups(in: section, filter: filter).contains(where: { $0.group == .verbs }) {
                        askAikuRow(aikuUserID)
                    }
                    loadState
                }
                .padding(.horizontal, 10)
                .padding(.vertical, 12)
            }
            .refreshable { await store.refresh() }
            statusFooter
        }
        .background(VerbaColor.sidebar)
        .verbaStatusBar(onDarkHeader: true)
        .verbaSheet(item: $actionsChat) { chat in
            actions(for: chat)
        }
        .verbaSheet(item: $wallpaperChat) { chat in
            VerbaChatWallpaperSheet(chatID: chat.id) { wallpaperChat = nil }
        }
        .aikuConfirm(
            L10n.format("Leave %@?", leavingChat.map(store.title(of:)) ?? ""),
            isPresented: Binding(get: { leavingChat != nil }, set: { if !$0 { leavingChat = nil } }),
            message: leavingChat?.leaveNote ?? "",
            confirmTitle: "Leave (chat)",
            isDestructive: true,
            onConfirm: leaveChosen
        )
        .verbaSheet(item: $categoryChat) { chat in
            VerbaMoveToCategorySheet(chatID: chat.id, section: section) { categoryChat = nil }
        }
        .verbaSheet(item: $managedCategory) { category in
            VerbaManageCategorySheet(categoryID: category.id) { managedCategory = nil }
        }
        .onChange(of: store.categoriesProblem) { _, problem in
            if let problem {
                toasts.show(problem.text, tone: .danger)
            }
        }
        .verbaSheet(isPresented: $showsBrowseDesks) {
            VerbaBrowseDesksSheet { chatID in
                showsBrowseDesks = false
                router.open(VerbaRoute.chat(id: chatID))
            }
        }
        .verbaSheet(isPresented: $showsNewChat) {
            VerbaNewChatSheet { chatID in
                showsNewChat = false
                router.open(VerbaRoute.chat(id: chatID))
            }
        }
    }

    private var headerTitle: String {
        section == .desks ? "V·Desks" : section.title
    }

    @ViewBuilder
    private var loadState: some View {
        if let problem = store.loadProblem, !store.hasLoaded {
            VStack(spacing: 10) {
                Text(verbatim: problem)
                    .font(.system(size: 14))
                    .foregroundStyle(VerbaColor.sidebarFaint)
                    .multilineTextAlignment(.center)
                Button("Try again") {
                    Task { await store.refresh() }
                }
                .font(.system(size: 14, weight: .semibold))
                .foregroundStyle(VerbaColor.sidebarText)
                .frame(minHeight: 44)
            }
            .frame(maxWidth: .infinity)
            .padding(.top, 40)
        } else if !store.hasLoaded {
            ProgressView()
                .tint(VerbaColor.sidebarText)
                .frame(maxWidth: .infinity)
                .padding(.top, 40)
        }
    }

    private var filterField: some View {
        HStack(spacing: 8) {
            Image(systemName: "magnifyingglass")
                .font(.system(size: 14))
                .foregroundStyle(VerbaColor.sidebarFaint)
            TextField("", text: $filter, prompt: Text(L10n.format("Filter %@", L10n.text(headerTitle))).foregroundStyle(VerbaColor.sidebarFaint))
                .font(.system(size: 14))
                .foregroundStyle(VerbaColor.sidebarStrong)
                .tint(VerbaColor.sidebarStrong)
                .autocorrectionDisabled()
        }
        .padding(.horizontal, 10)
        .frame(height: 36)
        .background(VerbaColor.sidebarChip, in: RoundedRectangle(cornerRadius: 8))
    }

    private func groupHeader(_ group: VerbaListGroup) -> some View {
        HStack(spacing: 0) {
            Button {
                if collapsed.contains(group) {
                    collapsed.remove(group)
                } else {
                    collapsed.insert(group)
                }
            } label: {
                HStack(spacing: 6) {
                    Image(systemName: collapsed.contains(group) ? "chevron.right" : "chevron.down")
                        .font(.system(size: 9, weight: .bold))
                    if case .category(let category) = group {
                        Text(verbatim: category.name)
                            .font(.system(size: 13, weight: .semibold))
                            .lineLimit(1)
                    } else {
                        Text(L10n.text(group.title))
                            .font(.system(size: 13, weight: .semibold))
                    }
                    Spacer()
                }
                .foregroundStyle(VerbaColor.sidebarText)
                .padding(.horizontal, 6)
                .frame(minHeight: 34)
                .contentShape(Rectangle())
            }
            .buttonStyle(.plain)
            if case .category(let category) = group {
                Button {
                    managedCategory = category
                } label: {
                    Image(systemName: "ellipsis")
                        .font(.system(size: 14, weight: .semibold))
                        .foregroundStyle(VerbaColor.sidebarText)
                        .frame(width: 44, height: 34)
                        .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
                .accessibilityLabel(Text(L10n.format("Category %@", category.name)))
                .accessibilityIdentifier("verba.category.\(category.id)")
            }
        }
        .padding(.top, 6)
    }

    private func row(_ chat: VerbaChat) -> some View {
        let isUnread = (chat.unread > 0 || chat.hasMention) && !chat.isMuted && !chat.hasFaintNew
        return HStack(spacing: 10) {
            leading(chat)
                .frame(width: 22)
            Text(verbatim: store.title(of: chat))
                .font(.system(size: 15, weight: isUnread ? .bold : .regular))
                .foregroundStyle(chat.isMuted ? VerbaColor.sidebarFaint : (isUnread ? VerbaColor.sidebarStrong : VerbaColor.sidebarText))
                .lineLimit(1)
            if case .direct(let personID) = chat.kind {
                VerbaStatusEmoji(person: store.person(personID), size: 12)
            }
            Spacer(minLength: 8)
            if store.hasDraft(in: chat) {
                Image(systemName: "pencil")
                    .font(.system(size: 13))
                    .foregroundStyle(VerbaColor.sidebarFaint)
                    .accessibilityLabel(Text(L10n.text("Draft")))
            }
            if chat.isMuted {
                Image(systemName: "bell.slash")
                    .font(.system(size: 13))
                    .foregroundStyle(VerbaColor.sidebarFaint)
            } else if chat.hasMention {
                VerbaCountBadge(count: chat.badgeCount, isMention: true)
            } else if chat.badgeCount > 0 {
                VerbaCountBadge(count: chat.badgeCount)
            } else if chat.hasFaintNew {
                Circle()
                    .fill(VerbaColor.sidebarStrong.opacity(0.85))
                    .frame(width: 7, height: 7)
                    .accessibilityLabel(Text(L10n.text("Unread")))
            }
        }
        .padding(.horizontal, 8)
        .frame(minHeight: 40)
        .contentShape(Rectangle())
        .onTapGesture { open(chat) }
        .onLongPressGesture(minimumDuration: 0.4) { actionsChat = chat }
        .accessibilityElement(children: .combine)
        .accessibilityAddTraits(.isButton)
        .accessibilityAction { open(chat) }
        .accessibilityAction(named: Text(L10n.text("More actions"))) { actionsChat = chat }
        .accessibilityIdentifier("verba.chat.\(chat.id)")
    }

    private var askAikuUserID: Int? {
        section == .verbs && filter.trimmingCharacters(in: .whitespaces).isEmpty ? store.aikuUserID : nil
    }

    private func askAikuRow(_ aikuUserID: Int) -> some View {
        Button {
            Task {
                let answer = await store.startChat(with: [aikuUserID])
                if let chatID = answer.chatID {
                    router.open(VerbaRoute.chat(id: chatID))
                } else if let problem = answer.problem {
                    toasts.show(problem, tone: .danger)
                }
            }
        } label: {
            HStack(spacing: 10) {
                Image(systemName: "at")
                    .font(.system(size: 14, weight: .semibold))
                    .foregroundStyle(VerbaColor.sidebarText)
                    .frame(width: 22)
                Text("Ask Aiku")
                    .font(.system(size: 15))
                    .foregroundStyle(VerbaColor.sidebarText)
                Spacer(minLength: 8)
            }
            .padding(.horizontal, 8)
            .frame(minHeight: 44)
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityIdentifier("verba.chats.askAiku")
    }

    private func markUnread(_ chat: VerbaChat) {
        Task { @MainActor in
            do {
                try await store.markUnread(chat.id, keepWhileOpen: false)
            } catch where error.isCancellation {
                return
            } catch {
                toasts.show(error.localizedDescription, tone: .danger)
            }
        }
    }

    private func open(_ chat: VerbaChat) {
        router.open(VerbaRoute.chat(id: chat.id))
    }

    @ViewBuilder
    private func leading(_ chat: VerbaChat) -> some View {
        switch chat.kind {
        case .direct(let personID):
            if let person = store.person(personID) {
                VerbaAvatar(person, size: 20, ringColour: VerbaColor.sidebar)
            }
        case .group where chat.imageURL != nil:
            VerbaDeskPhoto(name: chat.title, url: chat.imageURL, size: 20)
        case .group where chat.isNamedGroup:
            Image(systemName: "lock")
                .font(.system(size: 14))
                .foregroundStyle(VerbaColor.sidebarFaint)
        case .group:
            Text(verbatim: "\(chat.memberCount)")
                .font(.system(size: 13, weight: .bold))
                .foregroundStyle(VerbaColor.sidebarText)
        case .alerts:
            Image(systemName: "light.beacon.max")
                .font(.system(size: 14))
                .foregroundStyle(VerbaColor.badge)
        case .desk(let isPrivate):
            Image(systemName: isPrivate ? "lock" : "number")
                .font(.system(size: 14))
                .foregroundStyle(VerbaColor.sidebarFaint)
        case .slackDirect:
            Image(systemName: "bubble.left.and.bubble.right")
                .font(.system(size: 12))
                .foregroundStyle(VerbaColor.sidebarFaint)
        case .ops, .team:
            Image(systemName: "number")
                .font(.system(size: 14))
                .foregroundStyle(VerbaColor.sidebarFaint)
        }
    }

    private var statusFooter: some View {
        Button {
            tabs.showsStatus = true
        } label: {
            HStack(spacing: 8) {
                Circle().fill(store.me.isQuiet ? VerbaColor.quiet : VerbaColor.online).frame(width: 8, height: 8)
                Text(verbatim: store.me.status ?? L10n.text("Set a status"))
                    .font(.system(size: 13))
                    .foregroundStyle(VerbaColor.sidebarText)
                Spacer()
            }
            .padding(.horizontal, 16)
            .frame(minHeight: 44)
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .overlay(alignment: .top) {
            Rectangle().fill(VerbaColor.sidebarBorder).frame(height: 1)
        }
    }

    private func leaveChosen() {
        guard let chat = leavingChat else { return }
        leavingChat = nil
        Task {
            if let problem = await store.leaveConversation(chat.id) {
                toasts.show(problem, tone: .danger)
            } else {
                toasts.show(L10n.text("You left the chat"))
            }
        }
    }

    private func actions(for chat: VerbaChat) -> some View {
        VerbaSheet {
            HStack(spacing: 10) {
                leading(chat)
                Text(verbatim: store.title(of: chat))
                    .font(.system(size: 16, weight: .bold))
                    .foregroundStyle(VerbaColor.text)
            }
            .padding(.bottom, 4)
            VerbaSheetDivider()
            VerbaSheetRow(systemImage: "bubble.left.and.bubble.right", title: "Open (action)") {
                actionsChat = nil
                router.open(VerbaRoute.chat(id: chat.id))
            }
            if chat.unread > 0 || chat.hasMention || (chat.ulid == nil && chat.slackChannelID == nil) {
                VerbaSheetRow(systemImage: "envelope.open", title: "Mark as read") {
                    actionsChat = nil
                    Task {
                        if let problem = await store.markAsRead(chat.id) {
                            toasts.show(problem, tone: .danger)
                        }
                    }
                }
            } else {
                VerbaSheetRow(systemImage: "envelope.badge", title: "Mark as unread") {
                    actionsChat = nil
                    markUnread(chat)
                }
            }
            VerbaSheetRow(systemImage: chat.isStarred ? "star.slash" : "star", title: chat.isStarred ? "Remove from Starred" : "Add to Starred") {
                store.toggleStar(chat.id)
                actionsChat = nil
            }
            if store.categoryKey(of: chat) != nil {
                VerbaSheetRow(systemImage: "folder", title: "Move to category") {
                    actionsChat = nil
                    Task { @MainActor in
                        try? await Task.sleep(for: .milliseconds(400))
                        categoryChat = chat
                    }
                }
            }
            if chat.canMute {
                VerbaSheetRow(systemImage: chat.isMuted ? "bell" : "bell.slash", title: chat.isMuted ? "Unmute" : "Mute") {
                    store.toggleMute(chat.id)
                    actionsChat = nil
                }
            }
            if chat.canMuteDesk {
                VerbaSheetRow(systemImage: chat.isMuted ? "bell" : "bell.slash", title: chat.isMuted ? "Unmute" : "Mute") {
                    actionsChat = nil
                    Task {
                        if let problem = await store.toggleDeskMute(chat.id) {
                            toasts.show(problem, tone: .danger)
                        }
                    }
                }
            }
            if chat.ulid != nil || chat.slackChannelID != nil {
                VerbaSheetRow(systemImage: "paintpalette", title: "Wallpaper for this chat") {
                    actionsChat = nil
                    Task { @MainActor in
                        try? await Task.sleep(for: .milliseconds(400))
                        wallpaperChat = chat
                    }
                }
            }
            if chat.ulid != nil {
                VerbaSheetRow(systemImage: chat.isWatching ? "eye.slash" : "eye", title: chat.isWatching ? "Stop watching" : "Watch: always in my list") {
                    store.toggleWatching(chat.id)
                    actionsChat = nil
                }
            }
            if chat.canArchive || chat.canLeave {
                VerbaSheetDivider()
                if chat.canArchive {
                    VerbaSheetRow(systemImage: "archivebox", title: "Archive") {
                        actionsChat = nil
                        Task {
                            if let problem = await store.archiveConversation(chat.id) {
                                toasts.show(problem, tone: .danger)
                            } else {
                                toasts.show(L10n.format("%@ archived. It comes back when someone writes.", store.title(of: chat)))
                            }
                        }
                    }
                }
                if chat.canLeave {
                    VerbaSheetRow(systemImage: "rectangle.portrait.and.arrow.right", title: "Leave (chat)") {
                        actionsChat = nil
                        Task { @MainActor in
                            try? await Task.sleep(for: .milliseconds(400))
                            leavingChat = chat
                        }
                    }
                }
            }
        }
    }
}

extension VerbaListGroup {
    var title: String {
        switch self {
        case .alerts: "Alerts"
        case .teams: "V-Teams"
        case .starred: "Starred"
        case .category(let category): category.name
        case .work: "Chats about work"
        case .verbs: "Verbs"
        case .groups: "Group chats"
        case .general: "Public channels"
        case .privateDesks: "Private channels"
        case .archived: "Archived"
        }
    }
}
