import SwiftUI

struct VerbaDestination: View {
    let route: VerbaRoute

    var body: some View {
        switch route {
        case .chat(let ulid, let title): VerbaChatView(ulid: ulid, title: title)
        case .slackChat(let channelID, let title): VerbaSlackChatView(channelID: channelID, title: title)
        case .newChat: VerbaNewChatView()
        }
    }
}

extension VerbaHubStore {
    func preview(of conversation: VerbaConversation) -> String {
        let text: String
        if conversation.lastMessageIsVoice {
            text = L10n.text("Voice message")
        } else if let last = conversation.lastMessage?.trimmingCharacters(in: .whitespacesAndNewlines), !last.isEmpty {
            text = last
        } else if conversation.lastMessageAt == nil {
            return ""
        } else {
            text = L10n.text("Attachment")
        }
        guard let authorID = conversation.lastMessageUserId else { return text }
        if authorID == myID {
            return L10n.format("You: %@", text)
        }
        guard !conversation.isDirect, let author = conversation.participants.first(where: { $0.id == authorID }) else { return text }
        return "\(VerbaFormat.firstName(name(of: author.id, fallback: author.name))): \(text)"
    }
}

struct VerbaView: View {
    @Environment(AppRouter.self) private var router
    @Environment(ToastCenter.self) private var toasts
    @AppStorage("verba.section") private var section: VerbaSection = .verbs
    @State private var opsFilter: VerbaOpsFilter = .all
    @State private var deskFilter: VerbaDeskFilter = .all
    @State private var verbsQuery = ""
    @State private var desksQuery = ""
    private let hub = VerbaHubStore.shared

    var body: some View {
        AppScreen(
            title: "Verba",
            back: .none,
            actions: [HeaderAction(.plus, label: "New Verb") { router.open(VerbaRoute.newChat) }],
            spacing: 12
        ) {
            PillTabs(VerbaSection.allCases.map { PillTab(id: $0.rawValue, title: $0.title, badge: hub.unread(in: $0)) }, selectedID: section.rawValue) { tab in
                section = VerbaSection(rawValue: tab.id) ?? .verbs
            }
        } content: {
            if hub.isSessionExpired {
                VerbaSessionEnded()
            } else if !hub.hasLoaded {
                Card {
                    SkeletonRow()
                    SkeletonRow()
                    SkeletonRow()
                }
            } else {
                if let problem = hub.loadError, hub.conversations.isEmpty {
                    InlineAlert(title: "Verba could not be loaded", problem: problem) {
                        LinkButton("Try again") { Task { await hub.refresh() } }
                    }
                }
                joinNotice
                switch section {
                case .ops: opsSection
                case .verbs: verbsSection
                case .desks: desksSection
                }
            }
        }
        .task { await hub.refresh() }
        .screenRefreshable { await hub.refresh() }
    }

    @ViewBuilder
    private var joinNotice: some View {
        if let join = hub.settings?.join, join.isPending {
            InlineAlert(tone: .warn, title: "Join Verba", message: "Connect your Slack to Verba to write in direct messages and work chats.") {
                if let url = join.webUrl.flatMap(URL.init(string:)) {
                    Link(destination: url) {
                        Text("Join on the web")
                            .font(.aiku(14, .semibold))
                            .foregroundStyle(AikuColor.link)
                            .frame(minHeight: 44)
                    }
                }
            }
        }
    }

    @ViewBuilder
    private var opsSection: some View {
        FilterChipBar(options: VerbaOpsFilter.allCases, selection: $opsFilter, title: \.title)
        let shown = hub.sorted(hub.opsConversations.filter(opsFilter.includes))
        if shown.isEmpty {
            EmptyState(icon: .chat, title: "No work chats", message: "Chats on delivery notes, picking sessions, orders, tasks and tickets show here.")
        } else {
            conversationList(shown)
        }
    }

    @ViewBuilder
    private var verbsSection: some View {
        SearchField(text: $verbsQuery, placeholder: "Find a coworker")
        let now = Date.now
        let query = verbsQuery.trimmingCharacters(in: .whitespacesAndNewlines)
        if !query.isEmpty {
            let people = hub.coworkers.filter { hub.name(of: $0.id, fallback: $0.name).localizedCaseInsensitiveContains(query) }.prefix(20)
            if !people.isEmpty {
                peopleRow(Array(people), now: now)
            }
        } else {
            let online = hub.coworkers.filter { $0.isOnline(at: now) }
            if !online.isEmpty {
                SectionHeading(L10n.format("Online now · %lld", online.count))
                peopleRow(Array(online.prefix(12)), now: now)
            }
        }
        let teams = hub.sorted(hub.verbConversations.filter { $0.team != nil && hub.matches($0, query: query) })
        if !teams.isEmpty {
            SectionHeading("Teams")
            conversationList(teams)
        }
        let directs = hub.sorted(hub.verbConversations.filter { $0.team == nil && hub.matches($0, query: query) })
        let slackDirects = hub.desks.directs.filter { query.isEmpty || $0.displayName.localizedCaseInsensitiveContains(query) }
        SectionHeading("Direct messages")
        if directs.isEmpty, slackDirects.isEmpty {
            EmptyState(icon: .chat, title: "No direct messages yet", message: "Start a New Verb to message a coworker.", actionTitle: "New Verb") {
                router.open(VerbaRoute.newChat)
            }
        } else {
            conversationList(directs)
            if !slackDirects.isEmpty {
                channelList(slackDirects)
            }
            LinkButton("New Verb") { router.open(VerbaRoute.newChat) }
                .frame(minHeight: 44)
        }
    }

    @ViewBuilder
    private var desksSection: some View {
        FilterChipBar(options: VerbaDeskFilter.allCases, selection: $deskFilter, title: \.title)
        SearchField(text: $desksQuery, placeholder: "Search every channel")
        let query = desksQuery.trimmingCharacters(in: .whitespacesAndNewlines)
        let source = query.isEmpty ? hub.deskChannels : hub.desks.everyChannel.filter { $0.displayName.localizedCaseInsensitiveContains(query) }
        let channels = hub.sortedChannels(source.filter { deskFilter == .all || (deskFilter == .private) == $0.isPrivate })
        let conversations = deskFilter == .private ? [VerbaConversation]() : hub.sorted(hub.deskConversations.filter { hub.matches($0, query: query) })
        if channels.isEmpty, conversations.isEmpty {
            EmptyState(icon: .hash, title: "No V·Desks", message: "Slack channels appear once you connect Slack.")
        } else {
            if !conversations.isEmpty {
                conversationList(conversations)
            }
            if !channels.isEmpty {
                channelList(channels)
            }
        }
    }

    private func peopleRow(_ people: [VerbaCoworker], now: Date) -> some View {
        ScrollView(.horizontal, showsIndicators: false) {
            HStack(spacing: 12) {
                ForEach(people) { person in
                    let name = hub.name(of: person.id, fallback: person.name)
                    Button {
                        openDirect(with: person.id, name: name)
                    } label: {
                        VStack(spacing: 4) {
                            VerbaPersonAvatar(name: name, url: person.avatar?.url, size: 48, isOnline: person.isOnline(at: now))
                            Text(verbatim: VerbaFormat.firstName(name))
                                .font(.aiku(12))
                                .foregroundStyle(AikuColor.text3)
                                .lineLimit(1)
                        }
                        .frame(width: 64)
                        .contentShape(Rectangle())
                    }
                    .buttonStyle(.plain)
                    .accessibilityLabel(name)
                }
            }
            .padding(.horizontal, 16)
        }
        .padding(.horizontal, -16)
    }

    private func conversationList(_ conversations: [VerbaConversation]) -> some View {
        Card {
            ForEach(Array(conversations.enumerated()), id: \.element.ulid) { index, conversation in
                if index > 0 {
                    RowDivider()
                }
                let title = hub.title(of: conversation)
                VerbaChatRow(
                    title: title,
                    preview: hub.preview(of: conversation),
                    time: VerbaFormat.listLabel(conversation.lastMessageAt),
                    unread: conversation.unreadCount,
                    isStarred: hub.starred.contains(conversation.starKey),
                    hasMention: conversation.hasMention,
                    tag: conversation.isOps ? VerbaFormat.contextLabel(conversation.contextType) : nil,
                    action: { router.open(VerbaRoute.chat(ulid: conversation.ulid, title: title)) },
                    toggleStar: { toggleStar(conversation.starKey) }
                ) {
                    VerbaConversationAvatar(conversation: conversation)
                }
                .accessibilityIdentifier("verba.chat.\(conversation.ulid)")
            }
        }
    }

    private func channelList(_ channels: [VerbaSlackChannel]) -> some View {
        Card {
            ForEach(Array(channels.enumerated()), id: \.element.id) { index, channel in
                if index > 0 {
                    RowDivider()
                }
                VerbaChatRow(
                    title: channel.displayName,
                    preview: channel.lastMessage ?? "",
                    time: VerbaFormat.listLabel(channel.lastMessageAt),
                    unread: channel.isDirect ? channel.unreadCount : channel.unreadMentions,
                    isStarred: hub.starred.contains(channel.starKey),
                    hasMention: channel.unreadMentions > 0,
                    tag: channel.isPrivate && !channel.isDirect ? "Private" : "From Slack",
                    action: { router.open(VerbaRoute.slackChat(channelID: channel.id, title: channel.displayName)) },
                    toggleStar: channel.isDirect ? nil : { toggleStar(channel.starKey) }
                ) {
                    if channel.isDirect, let otherID = channel.otherUserId {
                        VerbaPersonAvatar(name: channel.displayName, url: hub.avatarURL(of: otherID))
                    } else {
                        VerbaChannelBadge(isPrivate: channel.isPrivate)
                    }
                }
                .accessibilityIdentifier("verba.desk.\(channel.id)")
            }
        }
    }

    private func toggleStar(_ key: String) {
        Task {
            guard let isStarred = await hub.toggleStar(key) else {
                toasts.show(L10n.text("The change was not saved"), tone: .danger)
                return
            }
            toasts.show(L10n.text(isStarred ? "Starred" : "Star taken off"), tone: .info, actionTitle: L10n.text("Undo")) {
                Task { await hub.toggleStar(key) }
            }
        }
    }

    private func openDirect(with userID: Int, name: String) {
        Task {
            do {
                let conversation = try await hub.openDirect(with: userID)
                router.open(VerbaRoute.chat(ulid: conversation.ulid, title: name))
            } catch {
                toasts.show(L10n.text("The chat could not be started"), tone: .danger)
            }
        }
    }
}

struct VerbaNewChatView: View {
    @Environment(AppRouter.self) private var router
    @Environment(ToastCenter.self) private var toasts
    @State private var query = ""
    @State private var openingID: Int?
    private let hub = VerbaHubStore.shared

    var body: some View {
        AppScreen(title: "New Verb", spacing: 12) {
            SearchField(text: $query, placeholder: "Search people")
            let now = Date.now
            let trimmed = query.trimmingCharacters(in: .whitespacesAndNewlines)
            let people = hub.coworkers.filter { $0.id != hub.myID && (trimmed.isEmpty || hub.name(of: $0.id, fallback: $0.name).localizedCaseInsensitiveContains(trimmed)) }
            if !hub.hasLoaded {
                Card {
                    SkeletonRow()
                    SkeletonRow()
                }
            } else if people.isEmpty {
                EmptyState(icon: .person, title: "No one found", message: "Check the name and try again.")
            } else {
                Card {
                    ForEach(Array(people.enumerated()), id: \.element.id) { index, person in
                        if index > 0 {
                            RowDivider()
                        }
                        let name = hub.name(of: person.id, fallback: person.name)
                        VerbaChatRow(
                            title: name,
                            preview: person.status?.label ?? "",
                            time: "",
                            action: { open(person.id, name: name) }
                        ) {
                            VerbaPersonAvatar(name: name, url: person.avatar?.url, isOnline: person.isOnline(at: now))
                        }
                        .disabled(openingID != nil)
                        .overlay(alignment: .trailing) {
                            if openingID == person.id {
                                ProgressView().padding(.trailing, 14)
                            }
                        }
                    }
                }
            }
        }
        .task {
            if !hub.hasLoaded {
                await hub.refresh()
            }
        }
    }

    private func open(_ userID: Int, name: String) {
        openingID = userID
        Task {
            defer { openingID = nil }
            do {
                let conversation = try await hub.openDirect(with: userID)
                router.replace(with: VerbaRoute.chat(ulid: conversation.ulid, title: name))
            } catch {
                toasts.show(L10n.text("The chat could not be started"), tone: .danger)
            }
        }
    }
}
