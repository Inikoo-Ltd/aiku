import SwiftUI

struct VerbaChatListView: View {
    let section: VerbaSection
    @Environment(AppRouter.self) private var router
    @Environment(VerbaTabs.self) private var tabs
    @Environment(ToastCenter.self) private var toasts
    @State private var filter = ""
    @State private var actionsChat: VerbaChat?
    @State private var wallpaperChat: VerbaChat?
    @State private var categoryChat: VerbaChat?
    @State private var leavingChat: VerbaChat?
    @State private var managedCategory: VerbaChatCategory?
    @State private var showsNewChat = false
    @State private var showsBrowseDesks = false
    @State private var showsNewDesk = false
    @State private var opsFilter: VerbaOpsFilter = .all
    @State private var deskFilter: VerbaDeskFilter = .all
    @State private var swipingChatID: String?
    @State private var swipeWidth: CGFloat = 0
    private let store = VerbaStore.shared
    private let settings = VerbaSettings.shared
    private static let onlineShown = 12
    private static let peopleResults = 20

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
                    if store.hasUnread(in: section) {
                        VerbaIconButton(systemName: "envelope.open", label: "Mark all as read") {
                            Task {
                                if let problem = await store.markAllRead(in: section) {
                                    toasts.show(problem, tone: .danger)
                                }
                            }
                        }
                    }
                    if section != .ops {
                        if section == .desks {
                            VerbaIconButton(systemName: "plus", label: "New V·Desk") {
                                showsNewDesk = true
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
                    if let join = store.hubJoin {
                        VerbaHubJoinCard(join: join)
                            .padding(.bottom, 8)
                    }
                    if section == .ops {
                        opsChips
                    }
                    if section == .desks {
                        deskChips
                        Button {
                            showsBrowseDesks = true
                        } label: {
                            Text("Browse V·Desks")
                                .font(.system(size: 14, weight: .semibold))
                                .foregroundStyle(VerbaColor.sidebarStrong)
                                .padding(.horizontal, 6)
                                .frame(minHeight: 44)
                        }
                        .buttonStyle(.plain)
                    }
                    filterField
                        .padding(.bottom, 6)
                    if section == .verbs {
                        peopleBlock
                    }
                    let groups = store.groups(in: section, filter: filter, opsFilter: opsFilter, deskFilter: deskFilter)
                    if store.hasLoaded, groups.allSatisfy({ $0.chats.isEmpty }), filter.trimmingCharacters(in: .whitespaces).isEmpty {
                        emptyState
                    }
                    ForEach(groups, id: \.group) { entry in
                        if entry.group != .notes {
                            groupHeader(entry.group, unread: entry.chats.reduce(0) { $0 + $1.badgeCount })
                        }
                        if entry.group == .notes || VerbaFolds.isShown(entry.group, in: section, changed: settings.changedChatFolds, filter: filter) {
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
                    if let aikuUserID = askAikuUserID, !groups.contains(where: { $0.group == .verbs }) {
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
        .verbaSheet(isPresented: $showsNewDesk) {
            VerbaBrowseDesksSheet(startsWith: .newPublic) { chatID in
                showsNewDesk = false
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

    private var opsChips: some View {
        ScrollView(.horizontal, showsIndicators: false) {
            HStack(spacing: 6) {
                ForEach(VerbaOpsFilter.allCases, id: \.self) { option in
                    chip(option.title, isChosen: opsFilter == option) { opsFilter = option }
                }
            }
            .padding(.horizontal, 2)
        }
        .padding(.bottom, 8)
    }

    private var deskChips: some View {
        HStack(spacing: 6) {
            ForEach(VerbaDeskFilter.allCases, id: \.self) { option in
                chip(option.title, isChosen: deskFilter == option) { deskFilter = option }
            }
            Spacer(minLength: 0)
        }
        .padding(.horizontal, 2)
        .padding(.bottom, 8)
    }

    private func chip(_ title: String, isChosen: Bool, action: @escaping () -> Void) -> some View {
        Button(action: action) {
            Text(L10n.text(title))
                .font(.system(size: 13, weight: isChosen ? .bold : .regular))
                .foregroundStyle(isChosen ? VerbaColor.sidebarActiveText : VerbaColor.sidebarText)
                .padding(.horizontal, 12)
                .frame(minHeight: 32)
                .background(isChosen ? VerbaColor.sidebarActive : VerbaColor.sidebarChip, in: Capsule())
                .contentShape(Capsule())
        }
        .buttonStyle(.plain)
        .accessibilityAddTraits(isChosen ? .isSelected : [])
    }

    @ViewBuilder
    private var peopleBlock: some View {
        let query = filter.trimmingCharacters(in: .whitespaces)
        if query.isEmpty {
            let online = store.onlineNow
            if !online.isEmpty {
                Text(L10n.format("Online now · %lld", online.count))
                    .font(.system(size: 13, weight: .semibold))
                    .foregroundStyle(VerbaColor.sidebarText)
                    .padding(.horizontal, 6)
                    .padding(.top, 4)
                peopleRow(Array(online.prefix(Self.onlineShown)))
            }
        } else {
            let shownPeople = Set(store.chats(in: .verbs).compactMap { $0.directPersonID ?? ($0.kind == .slackDirect ? $0.otherPersonID : nil) })
            let found = store.peopleFound(query, excluding: shownPeople)
            if !found.isEmpty {
                peopleRow(Array(found.prefix(Self.peopleResults)))
            }
        }
    }

    private func peopleRow(_ people: [VerbaPerson]) -> some View {
        ScrollView(.horizontal, showsIndicators: false) {
            HStack(alignment: .top, spacing: 12) {
                ForEach(people) { person in
                    Button {
                        openDirect(with: person)
                    } label: {
                        VStack(spacing: 4) {
                            VerbaAvatar(person, size: 48, ringColour: VerbaColor.sidebar)
                            Text(verbatim: person.firstName)
                                .font(.system(size: 12))
                                .foregroundStyle(VerbaColor.sidebarText)
                                .lineLimit(1)
                        }
                        .frame(width: 64)
                        .padding(.vertical, 4)
                        .contentShape(Rectangle())
                    }
                    .buttonStyle(.plain)
                    .accessibilityLabel(Text(verbatim: person.name))
                }
            }
            .padding(.horizontal, 6)
        }
        .padding(.bottom, 4)
    }

    private func openDirect(with person: VerbaPerson) {
        Task {
            let answer = await store.startChat(with: [person.id])
            if let chatID = answer.chatID {
                router.open(VerbaRoute.chat(id: chatID))
            } else if let problem = answer.problem {
                toasts.show(problem, tone: .danger)
            }
        }
    }

    @ViewBuilder
    private var emptyState: some View {
        let copy: (icon: String, title: String, body: String) = switch section {
        case .ops: ("cart", "No work chats", "Chats on delivery notes, picking sessions, orders, tasks and tickets show here.")
        case .desks: ("number", "No V·Desks", "Slack channels appear once you connect Slack.")
        default: ("bubble.left.and.bubble.right", "No direct messages yet", "Start a New Verb to message a coworker.")
        }
        VStack(spacing: 8) {
            Image(systemName: copy.icon)
                .font(.system(size: 28))
                .foregroundStyle(VerbaColor.sidebarFaint)
            Text(L10n.text(copy.title))
                .font(.system(size: 15, weight: .bold))
                .foregroundStyle(VerbaColor.sidebarStrong)
            Text(L10n.text(copy.body))
                .font(.system(size: 13))
                .foregroundStyle(VerbaColor.sidebarText)
                .multilineTextAlignment(.center)
        }
        .frame(maxWidth: .infinity)
        .padding(.vertical, 28)
        .padding(.horizontal, 16)
    }

    private var filterField: some View {
        HStack(spacing: 8) {
            Image(systemName: "magnifyingglass")
                .font(.system(size: 14))
                .foregroundStyle(VerbaColor.sidebarFaint)
            TextField("", text: $filter, prompt: Text(section == .verbs ? L10n.text("Find a coworker") : L10n.format("Filter %@", L10n.text(headerTitle))).foregroundStyle(VerbaColor.sidebarFaint))
                .font(.system(size: 14))
                .foregroundStyle(VerbaColor.sidebarStrong)
                .tint(VerbaColor.sidebarStrong)
                .autocorrectionDisabled()
        }
        .padding(.horizontal, 10)
        .frame(height: 36)
        .background(VerbaColor.sidebarChip, in: RoundedRectangle(cornerRadius: 8))
    }

    private func groupHeader(_ group: VerbaListGroup, unread: Int) -> some View {
        let isFolded = VerbaFolds.isFolded(group, in: section, changed: settings.changedChatFolds)
        return HStack(spacing: 0) {
            Button {
                settings.changedChatFolds = VerbaFolds.toggled(group, in: section, changed: settings.changedChatFolds)
            } label: {
                HStack(spacing: 6) {
                    Image(systemName: isFolded ? "chevron.right" : "chevron.down")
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
                    if isFolded, unread > 0 {
                        VerbaCountBadge(count: unread)
                    }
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
        let isUnread = (chat.unread > 0 || chat.hasMention) && !chat.isMuted && !chat.isQuiet && !chat.hasFaintNew
        let preview = store.listPreview(of: chat)
        let time = VerbaRemote.listTime(chat.lastMessageAt)
        let isSwiping = swipingChatID == chat.id
        return HStack(spacing: 10) {
            leading(chat)
                .frame(width: 22)
            VStack(alignment: .leading, spacing: 2) {
                HStack(spacing: 6) {
                    if chat.isStarred {
                        Image(systemName: "star.fill")
                            .font(.system(size: 11))
                            .foregroundStyle(VerbaColor.star)
                            .accessibilityLabel(Text(L10n.text("Starred")))
                    }
                    Text(verbatim: store.title(of: chat))
                        .font(.system(size: 15, weight: isUnread ? .bold : .regular))
                        .foregroundStyle(chat.isMuted ? VerbaColor.sidebarFaint : (isUnread ? VerbaColor.sidebarStrong : VerbaColor.sidebarText))
                        .lineLimit(1)
                        .layoutPriority(1)
                    if case .direct(let personID) = chat.kind {
                        VerbaStatusEmoji(person: store.person(personID), size: 12)
                    }
                    if chat.hasFaintNew && !chat.isMuted && chat.badgeCount == 0 {
                        Circle()
                            .fill(VerbaColor.sidebarStrong.opacity(0.85))
                            .frame(width: 7, height: 7)
                            .accessibilityLabel(Text(L10n.text("Unread")))
                    }
                    if let tag = tag(of: chat) {
                        VerbaTag(text: tag, isOnSidebar: true)
                    }
                }
                if !preview.isEmpty {
                    Text(verbatim: preview)
                        .font(.system(size: 13))
                        .foregroundStyle(VerbaColor.sidebarFaint)
                        .lineLimit(1)
                }
            }
            Spacer(minLength: 8)
            VStack(alignment: .trailing, spacing: 4) {
                if !time.isEmpty {
                    Text(verbatim: time)
                        .font(.system(size: 12, weight: isUnread ? .semibold : .regular))
                        .foregroundStyle(isUnread ? VerbaColor.sidebarStrong : VerbaColor.sidebarFaint)
                }
                HStack(spacing: 4) {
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
                    }
                }
            }
        }
        .padding(.horizontal, 8)
        .frame(minHeight: preview.isEmpty ? 40 : 54)
        .background(VerbaColor.sidebar)
        .offset(x: isSwiping ? swipeWidth : 0)
        .background(alignment: swipeWidth > 0 ? .leading : .trailing) {
            if isSwiping {
                Image(systemName: chat.isStarred ? "star.slash" : "star.fill")
                    .font(.system(size: 16, weight: .semibold))
                    .foregroundStyle(VerbaColor.star)
                    .padding(.horizontal, 18)
            }
        }
        .contentShape(Rectangle())
        .onTapGesture { open(chat) }
        .onLongPressGesture(minimumDuration: 0.4) { actionsChat = chat }
        .simultaneousGesture(canSwipeToStar(chat) ? starSwipe(chat) : nil)
        .accessibilityElement(children: .combine)
        .accessibilityAddTraits(.isButton)
        .accessibilityAction { open(chat) }
        .accessibilityAction(named: Text(L10n.text("More actions"))) { actionsChat = chat }
        .accessibilityAction(named: Text(L10n.text(chat.isStarred ? "Remove from Starred" : "Add to Starred"))) { toggleStarWithUndo(chat) }
        .accessibilityIdentifier("verba.chat.\(chat.id)")
    }

    private func tag(of chat: VerbaChat) -> String? {
        if chat.kind == .ops {
            return L10n.text(VerbaContextLabel.key(of: chat.contextType))
        }
        guard chat.isSlack, !chat.isNotes else { return nil }
        return L10n.text(chat.isPrivateDesk ? "Private" : "From Slack")
    }

    private func canSwipeToStar(_ chat: VerbaChat) -> Bool {
        chat.kind != .alerts && chat.kind != .slackDirect && (chat.ulid != nil || chat.slackChannelID != nil)
    }

    private func starSwipe(_ chat: VerbaChat) -> some Gesture {
        DragGesture(minimumDistance: 24)
            .onChanged { value in
                guard abs(value.translation.width) > abs(value.translation.height) * 2 else { return }
                swipingChatID = chat.id
                swipeWidth = max(-90, min(90, value.translation.width))
            }
            .onEnded { value in
                let isStarSwipe = swipingChatID == chat.id && abs(value.translation.width) > 80
                withAnimation(.easeOut(duration: 0.2)) {
                    swipingChatID = nil
                    swipeWidth = 0
                }
                if isStarSwipe {
                    toggleStarWithUndo(chat)
                }
            }
    }

    private func toggleStarWithUndo(_ chat: VerbaChat) {
        store.toggleStar(chat.id)
        toasts.show(L10n.text(chat.isStarred ? "Star taken off" : "Starred"), tone: .info, actionTitle: "Undo") {
            store.toggleStar(chat.id)
        }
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
        case .slackDirect where chat.isNotes:
            Image(systemName: "note.text")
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
            if !chat.isQuiet {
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
        case .notes: "Personal notes"
        case .teams: "V-Teams"
        case .starred: "Starred"
        case .category(let category): category.name
        case .work: "Chats about work"
        case .verbs: "Verbs"
        case .groups: "Group chats"
        case .joined: "Joined channels"
        case .general: "Public channels"
        case .privateDesks: "Private channels"
        case .archived: "Archived"
        }
    }
}
