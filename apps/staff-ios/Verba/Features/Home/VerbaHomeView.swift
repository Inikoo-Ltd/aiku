import SwiftUI

struct VerbaHomeView: View {
    @Environment(AppRouter.self) private var router
    @Environment(VerbaTabs.self) private var tabs
    @Environment(ToastCenter.self) private var toasts
    @State private var callPicker: VerbaCallPersonSheet.Kind?
    @State private var showsNewMeeting = false
    @State private var category = "All"
    @State private var peopleQuery = ""
    @State private var showsNewChat = false
    @State private var showsBrowseDesks = false
    @State private var summaryCall: VerbaCallEntry?
    @Environment(\.openURL) private var openURL
    private let store = VerbaStore.shared
    private static let storyCardsShown = 3

    var body: some View {
        VStack(spacing: 0) {
            VerbaHeaderBar {
                HStack(spacing: 10) {
                    VerbaMeButton()
                    Text("Home")
                        .font(.system(size: 18, weight: .bold))
                        .foregroundStyle(VerbaColor.sidebarStrong)
                        .accessibilityAddTraits(.isHeader)
                }
            } trailing: {
                VerbaIconButton(systemName: "magnifyingglass", label: "Search Verba") {
                    router.open(VerbaRoute.search)
                }
            }
            ScrollView {
                VStack(alignment: .leading, spacing: 16) {
                    Text(L10n.format("%@, %@", greeting, store.me.firstName))
                        .font(.system(size: 24, weight: .heavy))
                        .foregroundStyle(VerbaColor.text)
                    if let join = store.hubJoin {
                        VerbaHubJoinCard(join: join)
                    }
                    HStack(spacing: 10) {
                        homeAction("New Verb", systemImage: "square.and.pencil") { showsNewChat = true }
                        homeAction("Browse V-Desks", systemImage: "number") { showsBrowseDesks = true }
                    }
                    HStack(spacing: 10) {
                        homeShortcut("Activity", detail: L10n.text("Mentions and thread replies"), systemImage: "bell", count: store.activityUnread, identifier: "verba.home.activity") {
                            router.open(VerbaRoute.activity)
                        }
                        homeShortcut("Calls", detail: callsDetail, systemImage: "phone", count: store.callsBadge, identifier: "verba.home.calls") {
                            router.open(VerbaRoute.calls)
                        }
                    }
                    homeAction("My notes", systemImage: "note.text") { router.open(VerbaRoute.notes) }
                        .accessibilityIdentifier("verba.home.notes")
                    if store.callsEnabled {
                        HStack(spacing: 10) {
                            homeAction("Call", systemImage: "phone") { callPicker = .voice }
                            homeAction("Video call", systemImage: "video") { callPicker = .video }
                            homeAction("Meeting", systemImage: "person.2") { showsNewMeeting = true }
                                .accessibilityLabel(Text(L10n.text("New meeting")))
                        }
                    }
                    highlights
                    peopleCard
                }
                .padding(16)
            }
            .background(VerbaColor.canvas)
            .refreshable {
                async let home: Void = store.loadHome()
                async let counts: Void = store.loadCounts()
                _ = await (home, counts)
            }
            .safeAreaInset(edge: .bottom, spacing: 0) {
                VerbaUpdateCard()
            }
        }
        .verbaStatusBar(onDarkHeader: true)
        .verbaReconnect {
            async let home: Void = store.loadHome()
            async let counts: Void = store.loadCounts()
            _ = await (home, counts)
        }
        .task {
            if store.identity == nil {
                await store.refresh()
            }
            async let home: Void = store.loadHome()
            async let counts: Void = store.loadCounts()
            _ = await (home, counts)
        }
        .verbaSheet(isPresented: $showsBrowseDesks) {
            VerbaBrowseDesksSheet { chatID in
                showsBrowseDesks = false
                router.open(VerbaRoute.chat(id: chatID))
            }
        }
        .verbaSheet(item: $summaryCall) { call in
            VerbaCallSummarySheet(call: call) { summaryCall = nil }
        }
        .verbaSheet(item: $callPicker) { kind in
            VerbaCallPersonSheet(kind: kind) { callPicker = nil }
        }
        .verbaSheet(isPresented: $showsNewMeeting) {
            VerbaNewMeetingSheet { showsNewMeeting = false }
                .environment(toasts)
        }
        .verbaSheet(isPresented: $showsNewChat) {
            VerbaNewChatSheet { chatID in
                showsNewChat = false
                router.open(VerbaRoute.chat(id: chatID))
            }
        }
    }

    private var greeting: String {
        let hour = Calendar.current.component(.hour, from: .now)
        switch hour {
        case 5..<12: return L10n.text("Good morning")
        case 12..<18: return L10n.text("Good afternoon")
        default: return L10n.text("Good evening")
        }
    }

    private var callsDetail: String {
        guard store.callsEnabled else { return L10n.text("Calls are turned off") }
        return store.missedCalls > 0 ? L10n.format("%lld missed calls", store.missedCalls) : L10n.text("No missed calls")
    }

    private func homeShortcut(_ title: String, detail: String, systemImage: String, count: Int, identifier: String, action: @escaping () -> Void) -> some View {
        Button(action: action) {
            HStack(spacing: 10) {
                Image(systemName: systemImage)
                    .font(.system(size: 15))
                    .foregroundStyle(VerbaColor.textSoft)
                    .frame(width: 32, height: 32)
                    .background(VerbaColor.canvas, in: RoundedRectangle(cornerRadius: 8))
                VStack(alignment: .leading, spacing: 1) {
                    Text(L10n.text(title))
                        .font(.system(size: 14, weight: .semibold))
                        .foregroundStyle(VerbaColor.text)
                    Text(verbatim: detail)
                        .font(.system(size: 12))
                        .foregroundStyle(VerbaColor.muted)
                }
                .lineLimit(1)
                Spacer(minLength: 0)
                if count > 0 {
                    VerbaCountBadge(count: count)
                }
            }
            .padding(.horizontal, 10)
            .frame(maxWidth: .infinity, minHeight: 52)
            .background(VerbaColor.surface, in: RoundedRectangle(cornerRadius: 8))
            .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityElement(children: .ignore)
        .accessibilityLabel(Text(count > 0 ? "\(L10n.text(title)), \(detail), \(count)" : "\(L10n.text(title)), \(detail)"))
        .accessibilityAddTraits(.isButton)
        .accessibilityIdentifier(identifier)
    }

    private func homeAction(_ title: String, systemImage: String, action: @escaping () -> Void) -> some View {
        Button(action: action) {
            Label(L10n.text(title), systemImage: systemImage)
                .font(.system(size: 14, weight: .semibold))
                .lineLimit(1)
                .minimumScaleFactor(0.8)
                .padding(.horizontal, 6)
                .foregroundStyle(VerbaColor.text)
                .frame(maxWidth: .infinity, minHeight: 40)
                .background(VerbaColor.surface, in: RoundedRectangle(cornerRadius: 8))
                .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
        }
        .buttonStyle(.plain)
    }

    private var highlights: some View {
        VStack(alignment: .leading, spacing: 10) {
            Text("Highlights")
                .font(.system(size: 16, weight: .bold))
                .foregroundStyle(VerbaColor.text)
            if categories.count > 2 {
                ScrollView(.horizontal, showsIndicators: false) {
                    HStack(spacing: 6) {
                        ForEach(categories, id: \.self) { name in
                            Button {
                                category = name
                            } label: {
                                Text(L10n.text(name))
                                    .font(.system(size: 13, weight: .semibold))
                                    .foregroundStyle(category == name ? VerbaColor.sidebarStrong : VerbaColor.textSoft)
                                    .padding(.horizontal, 12)
                                    .frame(minHeight: 30)
                                    .background(category == name ? VerbaColor.sidebar : VerbaColor.surface, in: Capsule())
                                    .overlay(Capsule().strokeBorder(category == name ? .clear : VerbaColor.lineStrong))
                            }
                            .buttonStyle(.plain)
                        }
                    }
                }
            }
            let shown = store.stories.filter { !$0.isCelebration && (category == "All" || categories.count <= 2 || $0.category == category) }
            let ordered = shown.filter(\.isImportant) + shown.filter { !$0.isImportant }
            if let problem = store.homeProblem, !store.hasLoadedHome {
                VerbaLoadProblem(message: problem) {
                    Task { await store.loadHome() }
                }
            } else if !store.hasLoadedHome {
                ProgressView().frame(maxWidth: .infinity).padding(24)
            } else if ordered.isEmpty {
                Text("Nothing new this week yet.")
                    .font(.system(size: 14))
                    .foregroundStyle(VerbaColor.muted)
                    .padding(.vertical, 8)
            }
            ForEach(ordered.prefix(Self.storyCardsShown)) { story in
                Button {
                    open(story)
                } label: {
                    storyCard(story)
                }
                .buttonStyle(.plain)
            }
            ForEach(ordered.dropFirst(Self.storyCardsShown)) { story in
                Button {
                    open(story)
                } label: {
                    storyLine(story)
                }
                .buttonStyle(.plain)
            }
            let celebrations = store.stories.filter(\.isCelebration)
            if !celebrations.isEmpty {
                VStack(alignment: .leading, spacing: 8) {
                    Label(L10n.text("Celebrations"), systemImage: "birthday.cake")
                        .font(.system(size: 11, weight: .bold))
                        .textCase(.uppercase)
                        .foregroundStyle(Color(hex: 0xBE185D))
                    ForEach(celebrations) { story in
                        HStack(spacing: 10) {
                            VStack(alignment: .leading, spacing: 2) {
                                Text(verbatim: story.headline)
                                    .font(.system(size: 14, weight: .semibold))
                                    .foregroundStyle(VerbaColor.text)
                                    .lineLimit(2)
                                Text(verbatim: [store.shownName(for: story.author), story.place, VerbaRemote.dayTitle(story.day)].filter { !$0.isEmpty }.joined(separator: " · "))
                                    .font(.system(size: 12))
                                    .foregroundStyle(VerbaColor.muted)
                                    .lineLimit(1)
                            }
                            Spacer(minLength: 0)
                            if let personID = story.celebratedPersonID(among: store.coworkers.filter { $0.id != VerbaStore.meID }) {
                                VerbaSecondaryButton(title: "Send wishes", systemImage: "gift") { openDirect(with: personID) }
                            }
                        }
                        .padding(10)
                        .background(Color(hex: 0xEC4899).opacity(0.08), in: RoundedRectangle(cornerRadius: 8))
                    }
                }
                .padding(12)
                .frame(maxWidth: .infinity, alignment: .leading)
                .background(VerbaColor.surface, in: RoundedRectangle(cornerRadius: 10))
                .overlay(RoundedRectangle(cornerRadius: 10).strokeBorder(VerbaColor.line))
            }
        }
    }

    private func open(_ story: VerbaStory) {
        switch VerbaLinkTarget.of(story.url) {
        case .chat(let ulid, let messageID):
            let chatID = store.chatID(forULID: ulid) ?? ulid
            if let messageID {
                store.jumpTargets[chatID] = messageID
            }
            router.open(VerbaRoute.chat(id: chatID))
        case .slack(let channelID):
            router.open(VerbaRoute.chat(id: store.chatID(forSlackChannel: channelID) ?? "slack-\(channelID)"))
        case .callSummary(let callUlid):
            summaryCall = store.calls.first { $0.callUlid == callUlid }
                ?? VerbaCallEntry(id: 0, title: L10n.text("Call summary"), initials: "", colourSeed: 0, isVideo: false, outcome: .noAnswer, time: "", callUlid: callUlid)
        case .meeting, nil:
            if let link = story.url, let url = URL(string: link) {
                openURL(url)
            }
        }
    }

    private func openDirect(with personID: Int) {
        if let chatID = store.homePeopleChats[personID], store.chat(chatID) != nil {
            router.open(VerbaRoute.chat(id: chatID))
            return
        }
        Task {
            let answer = await store.startChat(with: [personID])
            if let chatID = answer.chatID {
                router.open(VerbaRoute.chat(id: chatID))
            } else if let problem = answer.problem {
                toasts.show(problem, tone: .danger)
            }
        }
    }

    private func storyLine(_ story: VerbaStory) -> some View {
        HStack(alignment: .top, spacing: 12) {
            VerbaAvatar(initials: VerbaDeskPhoto.initials(of: story.author.isEmpty ? story.place : story.author), colourSeed: story.id, size: 32)
            (Text(verbatim: story.headline).bold().foregroundColor(VerbaColor.text) + Text(verbatim: story.blurb.isEmpty ? "" : " \(story.blurb)").foregroundColor(VerbaColor.textSoft))
                .font(.system(size: 14))
                .lineLimit(3)
                .frame(maxWidth: .infinity, alignment: .leading)
            Text(verbatim: VerbaRemote.dayTitle(story.day))
                .font(.system(size: 12))
                .foregroundStyle(VerbaColor.muted)
        }
        .padding(8)
        .contentShape(Rectangle())
    }

    private func storyCard(_ story: VerbaStory) -> some View {
        VStack(alignment: .leading, spacing: 6) {
            if let imageURL = story.imageURL {
                VerbaRemoteImage(url: imageURL)
                    .frame(maxWidth: .infinity)
                    .frame(height: 160)
                    .clipShape(RoundedRectangle(cornerRadius: 8))
                    .padding(.bottom, 4)
            }
            HStack(spacing: 6) {
                if story.isImportant {
                    Text("Important")
                        .font(.system(size: 11, weight: .bold))
                        .textCase(.uppercase)
                        .foregroundStyle(VerbaColor.badge)
                        .padding(.horizontal, 6)
                        .padding(.vertical, 2)
                        .background(VerbaColor.dangerSoft, in: RoundedRectangle(cornerRadius: 4))
                }
                Text(verbatim: "\(L10n.text(story.category)) · \(VerbaRemote.dayTitle(story.day))")
                    .font(.system(size: 12))
                    .foregroundStyle(VerbaColor.muted)
            }
            Text(verbatim: story.headline)
                .font(.system(size: 15, weight: .bold))
                .foregroundStyle(VerbaColor.text)
            Text(verbatim: story.blurb)
                .font(.system(size: 13))
                .foregroundStyle(VerbaColor.textSoft)
            Text(verbatim: [store.shownName(for: story.author), story.place].filter { !$0.isEmpty }.joined(separator: " · "))
                .font(.system(size: 12))
                .foregroundStyle(VerbaColor.muted)
        }
        .padding(12)
        .frame(maxWidth: .infinity, alignment: .leading)
        .background(VerbaColor.surface, in: RoundedRectangle(cornerRadius: 10))
        .overlay(RoundedRectangle(cornerRadius: 10).strokeBorder(VerbaColor.line))
    }

    private var categories: [String] {
        let order = ["Announcements", "Operations", "People", "Product", "Sales", "Other"]
        let present = Set(store.stories.filter { !$0.isCelebration }.map(\.category))
        return ["All"] + order.filter(present.contains)
    }

    private var peopleCard: some View {
        let query = peopleQuery.trimmingCharacters(in: .whitespaces)
        let starred = store.homeStarredPeopleIDs.compactMap(store.person)
        let starredIDs = Set(starred.map(\.id))
        let recent = Array(store.recentPeopleIDs.filter { !starredIDs.contains($0) }.compactMap(store.person).prefix(8))
        let found = Array(store.coworkers.filter { $0.name.localizedCaseInsensitiveContains(query) }.prefix(20))
        return VStack(alignment: .leading, spacing: 10) {
            Label("People", systemImage: "person.2")
                .font(.system(size: 15, weight: .bold))
                .foregroundStyle(VerbaColor.text)
            TextField(L10n.text("Find someone"), text: $peopleQuery)
                .font(.system(size: 14))
                .padding(.horizontal, 10)
                .frame(height: 36)
                .overlay(RoundedRectangle(cornerRadius: 6).strokeBorder(VerbaColor.lineStrong))
            if query.isEmpty {
                teamRow
                peopleGroup("Starred", systemImage: "star.fill", people: starred)
                peopleGroup("Recent", systemImage: nil, people: recent)
            } else {
                peopleGroup(nil, systemImage: nil, people: found)
            }
        }
        .padding(12)
        .background(VerbaColor.surface, in: RoundedRectangle(cornerRadius: 10))
        .overlay(RoundedRectangle(cornerRadius: 10).strokeBorder(VerbaColor.line))
    }

    @ViewBuilder
    private var teamRow: some View {
        let team = store.team
        if !team.isEmpty {
            HStack(spacing: 4) {
                Image(systemName: "person.3").font(.system(size: 10))
                Text("My team")
            }
            .font(.system(size: 12, weight: .semibold))
            .foregroundStyle(VerbaColor.muted)
            ScrollView(.horizontal, showsIndicators: false) {
                HStack(alignment: .top, spacing: 8) {
                    ForEach(team) { person in
                        Button {
                            openDirect(with: person.id)
                        } label: {
                            VStack(spacing: 4) {
                                VerbaAvatar(person, size: 40)
                                Text(verbatim: person.firstName)
                                    .font(.system(size: 12))
                                    .foregroundStyle(VerbaColor.textSoft)
                                    .lineLimit(1)
                            }
                            .frame(width: 60)
                            .padding(.vertical, 4)
                            .contentShape(Rectangle())
                        }
                        .buttonStyle(.plain)
                        .accessibilityLabel(Text(verbatim: person.name))
                    }
                }
            }
        }
    }

    @ViewBuilder
    private func peopleGroup(_ title: String?, systemImage: String?, people: [VerbaPerson]) -> some View {
        if let title, !people.isEmpty {
            HStack(spacing: 4) {
                if let systemImage {
                    Image(systemName: systemImage).font(.system(size: 10))
                }
                Text(L10n.text(title))
            }
            .font(.system(size: 12, weight: .semibold))
            .foregroundStyle(VerbaColor.muted)
        }
        ForEach(people) { person in
            Button {
                openDirect(with: person.id)
            } label: {
                HStack(spacing: 10) {
                    VerbaAvatar(person, size: 26, showsPresence: false)
                    VStack(alignment: .leading, spacing: 1) {
                        HStack(spacing: 4) {
                            Text(verbatim: person.name)
                                .font(.system(size: 14, weight: .semibold))
                                .foregroundStyle(VerbaColor.text)
                                .lineLimit(1)
                            VerbaStatusEmoji(person: person, size: 12)
                        }
                        if let status = person.shownStatus {
                            Text(verbatim: status)
                                .font(.system(size: 12))
                                .foregroundStyle(VerbaColor.muted)
                                .lineLimit(1)
                        }
                    }
                    Spacer()
                    if store.peopleWithDraft.contains(person.id) {
                        Image(systemName: "pencil")
                            .font(.system(size: 12))
                            .foregroundStyle(VerbaColor.muted)
                            .accessibilityLabel(Text(L10n.text("Draft")))
                    }
                    Circle()
                        .fill(person.isQuiet ? VerbaColor.quiet : person.isOnline ? VerbaColor.online : VerbaColor.lineStrong)
                        .frame(width: 8, height: 8)
                        .accessibilityLabel(Text(verbatim: person.presenceLabel))
                }
                .frame(minHeight: 44)
                .contentShape(Rectangle())
            }
            .buttonStyle(.plain)
        }
    }
}

struct VerbaCallPersonSheet: View {
    enum Kind: String, Identifiable {
        case voice, video

        var id: String { rawValue }
    }

    let kind: Kind
    let onClose: () -> Void
    @State private var query = ""
    private let store = VerbaStore.shared

    var body: some View {
        VerbaSheet(title: kind == .video ? "Video call" : "Call") {
            TextField(L10n.text("Type a name"), text: $query)
                .font(.system(size: 15))
                .autocorrectionDisabled()
                .padding(.horizontal, 12)
                .frame(height: 42)
                .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
            VStack(spacing: 0) {
                ForEach(people) { person in
                    Button {
                        onClose()
                        VerbaCallCenter.shared.call(person.id, isVideo: kind == .video)
                    } label: {
                        HStack(spacing: 12) {
                            VerbaAvatar(person, size: 28)
                            Text(verbatim: person.name).font(.system(size: 15)).foregroundStyle(VerbaColor.text).lineLimit(1)
                            VerbaStatusEmoji(person: person)
                            Spacer()
                            Image(systemName: kind == .video ? "video" : "phone")
                                .font(.system(size: 15))
                                .foregroundStyle(VerbaColor.primary)
                        }
                        .frame(minHeight: 44)
                        .contentShape(Rectangle())
                    }
                    .buttonStyle(.plain)
                }
            }
            HStack {
                Spacer()
                VerbaSecondaryButton(title: "Cancel", action: onClose)
            }
            .padding(.top, 6)
        }
    }

    private var people: [VerbaPerson] {
        let words = query.trimmingCharacters(in: .whitespacesAndNewlines)
        return Array(store.coworkers.filter { words.isEmpty || $0.name.localizedCaseInsensitiveContains(words) }.prefix(8))
    }
}
