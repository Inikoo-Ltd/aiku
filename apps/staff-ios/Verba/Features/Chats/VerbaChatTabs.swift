import PhotosUI
import SwiftUI

struct VerbaChatFilesView: View {
    let chatID: String
    var onShowInChat: ((Int) -> Void)?
    @Environment(\.openURL) private var openURL
    @State private var filter: Filter = .all
    @State private var isOldestFirst = false
    @State private var search = ""
    @State private var items: [VerbaSharedItem] = []
    @State private var nextCursor: String?
    @State private var isLoading = false
    @State private var hasLoaded = false
    @State private var problem: String?
    @State private var openedPicture: VerbaSharedItem?
    @State private var sharedFile: VerbaSharedFile?
    @State private var downloadingID: String?
    private let store = VerbaStore.shared

    enum Filter: String, CaseIterable {
        case all = "All"
        case media = "Media"
        case files = "Files"
        case links = "Links"

        var serverKind: String {
            switch self {
            case .all: "all"
            case .media: "media"
            case .files: "files"
            case .links: "links"
            }
        }
    }

    var body: some View {
        ScrollView {
            VStack(alignment: .leading, spacing: 14) {
                HStack(spacing: 8) {
                    Image(systemName: "magnifyingglass")
                        .font(.system(size: 14))
                        .foregroundStyle(VerbaColor.muted)
                    TextField(L10n.text("Search"), text: $search)
                        .font(.system(size: 15))
                        .autocorrectionDisabled()
                        .textInputAutocapitalization(.never)
                        .accessibilityLabel(L10n.text("Search files and links"))
                }
                .padding(.horizontal, 12)
                .frame(height: 44)
                .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
                HStack(spacing: 6) {
                    ForEach(Filter.allCases, id: \.self) { choice in
                        Button {
                            filter = choice
                        } label: {
                            Text(L10n.text(choice.rawValue))
                                .font(.system(size: 13, weight: .semibold))
                                .foregroundStyle(filter == choice ? .white : VerbaColor.textSoft)
                                .padding(.horizontal, 12)
                                .frame(minHeight: 30)
                                .background(filter == choice ? VerbaColor.accent : VerbaColor.surfaceSoft, in: RoundedRectangle(cornerRadius: 6))
                        }
                        .buttonStyle(.plain)
                    }
                    Spacer(minLength: 0)
                    Menu {
                        Button(L10n.text("Newest")) { isOldestFirst = false }
                        Button(L10n.text("Oldest")) { isOldestFirst = true }
                    } label: {
                        HStack(spacing: 4) {
                            Text(L10n.text(isOldestFirst ? "Oldest" : "Newest"))
                            Image(systemName: "chevron.down").font(.system(size: 10))
                        }
                        .font(.system(size: 13, weight: .semibold))
                        .foregroundStyle(VerbaColor.textSoft)
                        .frame(minWidth: 44, minHeight: 44)
                    }
                    .accessibilityLabel(L10n.text("Sort"))
                }
                content
            }
            .padding(16)
        }
        .refreshable { await load(reset: true) }
        .task(id: [filter.rawValue, isOldestFirst ? "oldest" : "newest", search]) {
            if hasLoaded {
                try? await Task.sleep(for: .milliseconds(300))
                if Task.isCancelled { return }
            }
            await load(reset: true)
        }
        .verbaSheet(item: $openedPicture) { item in
            VerbaRemoteImage(url: item.url, contentMode: .fit)
                .frame(maxWidth: .infinity, minHeight: 320)
                .padding(16)
        }
        .sheet(item: $sharedFile) { file in
            VerbaShareSheet(url: file.url)
        }
    }

    @ViewBuilder
    private var content: some View {
        if let problem, !hasLoaded {
            VerbaLoadProblem(message: problem) {
                Task { await load(reset: true) }
            }
        } else if !hasLoaded {
            ProgressView().frame(maxWidth: .infinity).padding(40)
        } else if items.isEmpty {
            Text(emptyText)
                .font(.system(size: 14))
                .foregroundStyle(VerbaColor.muted)
                .frame(maxWidth: .infinity)
                .padding(.vertical, 32)
        } else {
            let media = items.filter { $0.kind == .media }
            let files = items.filter { $0.kind == .file }
            let links = items.filter { $0.kind == .link }
            if !media.isEmpty {
                heading(L10n.format("Media %1$lld", media.count))
                ForEach(Array(VerbaSharedItem.byMonth(media).enumerated()), id: \.offset) { _, group in
                    monthLabel(group.month)
                    LazyVGrid(columns: Array(repeating: GridItem(.flexible(), spacing: 8), count: 3), spacing: 8) {
                        ForEach(group.items) { item in
                            mediaTile(item)
                        }
                    }
                }
            }
            if !files.isEmpty {
                heading(L10n.format("Files %1$lld", files.count))
                ForEach(Array(VerbaSharedItem.byMonth(files).enumerated()), id: \.offset) { _, group in
                    monthLabel(group.month)
                    ForEach(group.items) { item in
                        fileRow(item)
                    }
                }
            }
            if !links.isEmpty {
                heading(L10n.format("Links %1$lld", links.count))
                ForEach(Array(VerbaSharedItem.byMonth(links).enumerated()), id: \.offset) { _, group in
                    monthLabel(group.month)
                    ForEach(group.items) { item in
                        linkRow(item)
                    }
                }
            }
            if let problem {
                Text(verbatim: problem)
                    .font(.system(size: 13))
                    .foregroundStyle(VerbaColor.muted)
            }
            if nextCursor != nil {
                Button {
                    Task { await load(reset: false) }
                } label: {
                    Group {
                        if isLoading {
                            ProgressView()
                        } else {
                            Text("Show more")
                                .font(.system(size: 13, weight: .bold))
                                .foregroundStyle(VerbaColor.textSoft)
                        }
                    }
                    .frame(maxWidth: .infinity, minHeight: 44)
                }
                .buttonStyle(.plain)
                .disabled(isLoading)
            }
        }
    }

    private var emptyText: String {
        let query = search.trimmingCharacters(in: .whitespaces)
        if !query.isEmpty { return L10n.format("Nothing matches “%@”", query) }
        return switch filter {
        case .all: L10n.text("Nothing shared here yet")
        case .media: L10n.text("No pictures or videos shared here yet")
        case .files: L10n.text("No files shared here yet")
        case .links: L10n.text("No links shared here yet")
        }
    }

    private func load(reset: Bool) async {
        guard let chat = store.chat(chatID), chat.ulid != nil || chat.slackChannelID != nil else {
            hasLoaded = true
            return
        }
        if reset {
            nextCursor = nil
            hasLoaded = false
        }
        isLoading = true
        defer { isLoading = false }
        do {
            let answer = try await VerbaAPI().filesAndLinks(ulid: chat.ulid, slackChannelID: chat.slackChannelID, kind: filter.serverKind, sort: isOldestFirst ? "oldest" : "newest", query: search.trimmingCharacters(in: .whitespaces), cursor: reset ? nil : nextCursor)
            let page: [VerbaSharedItem]
            if case .array(let rows) = answer["items"] ?? .null {
                page = rows.compactMap { VerbaRemote.shared($0, sharedBy: store.shownName(for: $0["shared_by"]?.string ?? "")) }
            } else {
                page = []
            }
            items = reset ? page : items + page.filter { item in !items.contains { $0.id == item.id } }
            nextCursor = answer["next_cursor"]?.cursorText
            problem = nil
            hasLoaded = true
        } catch where error.isCancellation {
            return
        } catch {
            problem = error.localizedDescription
        }
    }

    private func download(_ item: VerbaSharedItem) {
        guard downloadingID == nil else { return }
        downloadingID = item.id
        Task {
            defer { downloadingID = nil }
            guard let file = await VerbaSharedFile.download(item.url, named: item.fileName ?? item.title) else {
                problem = L10n.text("The file could not be downloaded.")
                return
            }
            sharedFile = file
        }
    }

    private func heading(_ title: String) -> some View {
        Text(verbatim: title.uppercased(with: L10n.formatLocale))
            .font(.system(size: 11, weight: .bold))
            .foregroundStyle(VerbaColor.muted)
    }

    @ViewBuilder
    private func monthLabel(_ month: Date?) -> some View {
        if let month {
            let isThisYear = Calendar.current.component(.year, from: month) == Calendar.current.component(.year, from: .now)
            Text(verbatim: DateTexts.text(month, pattern: L10n.datePattern(isThisYear ? "LLLL" : "LLLL yyyy"), locale: L10n.formatLocale))
                .font(.system(size: 13, weight: .semibold))
                .foregroundStyle(VerbaColor.text)
                .padding(.top, 4)
        }
    }

    private func mediaTile(_ item: VerbaSharedItem) -> some View {
        Button {
            if let preview = item.previewURL, !preview.isEmpty {
                openedPicture = item
            } else {
                download(item)
            }
        } label: {
            Group {
                if let preview = item.previewURL {
                    VerbaRemoteImage(url: preview)
                } else {
                    ZStack {
                        VerbaColor.surfaceSoft
                        Image(systemName: "play.rectangle").font(.system(size: 22)).foregroundStyle(VerbaColor.muted)
                    }
                }
            }
            .aspectRatio(1, contentMode: .fill)
            .frame(minWidth: 0, maxWidth: .infinity)
            .clipShape(RoundedRectangle(cornerRadius: 8))
        }
        .buttonStyle(.plain)
        .accessibilityLabel(Text(verbatim: item.title))
        .overlay(alignment: .bottomTrailing) {
            if let show = showInChat(item) {
                Button(action: show) {
                    Image(systemName: "text.bubble")
                        .font(.system(size: 12, weight: .semibold))
                        .foregroundStyle(.white)
                        .frame(width: 26, height: 26)
                        .background(.black.opacity(0.55), in: Circle())
                        .frame(width: 44, height: 44)
                        .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
                .accessibilityLabel(L10n.text("Show in chat"))
            }
        }
        .contextMenu {
            if let show = showInChat(item) {
                Button(L10n.text("Show in chat"), systemImage: "text.bubble", action: show)
            }
        }
    }

    private func showInChat(_ item: VerbaSharedItem) -> (() -> Void)? {
        guard let onShowInChat, let messageID = item.messageID else { return nil }
        return { onShowInChat(messageID) }
    }

    @ViewBuilder
    private func showInChatButton(_ item: VerbaSharedItem) -> some View {
        if let show = showInChat(item) {
            Button(action: show) {
                Image(systemName: "text.bubble")
                    .font(.system(size: 15))
                    .foregroundStyle(VerbaColor.muted)
                    .frame(width: 44, height: 44)
                    .contentShape(Rectangle())
            }
            .buttonStyle(.plain)
            .accessibilityLabel(L10n.text("Show in chat"))
        }
    }

    private func fileRow(_ item: VerbaSharedItem) -> some View {
        HStack(spacing: 0) {
            fileButton(item)
            showInChatButton(item)
        }
        .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.line))
    }

    private func fileButton(_ item: VerbaSharedItem) -> some View {
        Button {
            download(item)
        } label: {
            HStack(spacing: 10) {
                Image(systemName: "doc")
                    .foregroundStyle(VerbaColor.muted)
                    .frame(width: 36, height: 36)
                    .background(VerbaColor.surfaceSoft, in: RoundedRectangle(cornerRadius: 6))
                VStack(alignment: .leading, spacing: 2) {
                    Text(verbatim: item.title).font(.system(size: 14, weight: .bold)).foregroundStyle(VerbaColor.text).lineLimit(1)
                    Text(verbatim: item.detail).font(.system(size: 12)).foregroundStyle(VerbaColor.muted).lineLimit(1)
                }
                Spacer()
                if downloadingID == item.id {
                    ProgressView()
                } else {
                    Image(systemName: "arrow.down.to.line").foregroundStyle(VerbaColor.muted)
                        .accessibilityLabel("Save to the phone")
                }
            }
            .padding(10)
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
    }

    private func linkRow(_ item: VerbaSharedItem) -> some View {
        HStack(spacing: 0) {
            linkButton(item)
            showInChatButton(item)
        }
        .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.line))
    }

    private func linkButton(_ item: VerbaSharedItem) -> some View {
        Button {
            if let url = URL(string: item.url) { openURL(url) }
        } label: {
            HStack(spacing: 10) {
                Image(systemName: "link")
                    .foregroundStyle(VerbaColor.link)
                    .frame(width: 36, height: 36)
                    .background(VerbaColor.mentionSoft, in: RoundedRectangle(cornerRadius: 6))
                VStack(alignment: .leading, spacing: 2) {
                    Text(verbatim: item.title).font(.system(size: 14, weight: .bold)).foregroundStyle(VerbaColor.text).lineLimit(2)
                    Text(verbatim: item.detail).font(.system(size: 12)).foregroundStyle(VerbaColor.muted).lineLimit(1)
                }
                Spacer()
            }
            .padding(10)
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
    }
}

struct VerbaSharedFile: Identifiable {
    let id = UUID()
    let url: URL

    private static var downloads: URL {
        FileManager.default.temporaryDirectory.appendingPathComponent("verba-files", isDirectory: true)
    }

    static func deleteDownloads() {
        try? FileManager.default.removeItem(at: downloads)
    }

    static func download(_ link: String, named name: String) async -> VerbaSharedFile? {
        guard let data = await VerbaImageLoader.data(for: link) else { return nil }
        let folder = downloads.appendingPathComponent(UUID().uuidString, isDirectory: true)
        let fileName = name.isEmpty ? (URL(string: link)?.lastPathComponent ?? "file") : name
        do {
            try FileManager.default.createDirectory(at: folder, withIntermediateDirectories: true)
            let file = folder.appendingPathComponent(fileName.replacingOccurrences(of: "/", with: "-"))
            try data.write(to: file, options: .completeFileProtection)
            return VerbaSharedFile(url: file)
        } catch {
            return nil
        }
    }
}

struct VerbaShareSheet: UIViewControllerRepresentable {
    let url: URL

    func makeUIViewController(context: Context) -> UIActivityViewController {
        UIActivityViewController(activityItems: [url], applicationActivities: nil)
    }

    func updateUIViewController(_ controller: UIActivityViewController, context: Context) {}
}

struct VerbaChatStatsView: View {
    let chatID: String
    @State private var range: Range = .thirtyDays
    @State private var stats: VerbaAPIChatStats?
    @State private var problem: String?
    private let store = VerbaStore.shared

    enum Range: String, CaseIterable {
        case sevenDays = "7 days"
        case thirtyDays = "30 days"
        case allTime = "All time"

        var serverRange: String {
            switch self {
            case .sevenDays: "7d"
            case .thirtyDays: "30d"
            case .allTime: "all"
            }
        }
    }

    var body: some View {
        ScrollView {
            VStack(alignment: .leading, spacing: 12) {
                HStack(spacing: 6) {
                    ForEach(Range.allCases, id: \.self) { choice in
                        Button {
                            range = choice
                        } label: {
                            Text(L10n.text(choice.rawValue))
                                .font(.system(size: 13, weight: .semibold))
                                .foregroundStyle(range == choice ? .white : VerbaColor.textSoft)
                                .padding(.horizontal, 12)
                                .frame(minHeight: 30)
                                .background(range == choice ? VerbaColor.accent : VerbaColor.surfaceSoft, in: RoundedRectangle(cornerRadius: 6))
                        }
                        .buttonStyle(.plain)
                    }
                }
                content
            }
            .padding(16)
        }
        .refreshable { await load() }
        .task(id: range) { await load() }
    }

    @ViewBuilder
    private var content: some View {
        if let stats {
            if (stats.messages ?? 0) == 0 {
                Text("No messages in this period")
                    .font(.system(size: 14))
                    .foregroundStyle(VerbaColor.muted)
                    .frame(maxWidth: .infinity)
                    .padding(.vertical, 32)
            } else {
                VerbaStatsCalendar(stats: stats)
                LazyVGrid(columns: [GridItem(.flexible()), GridItem(.flexible())], spacing: 10) {
                    statCard("Messages", value: Self.number(stats.messages))
                    statCard("Words", value: Self.number(stats.words))
                    statCard("People", value: Self.number(stats.people))
                    statCard("Active days", value: Self.number(stats.activeDays))
                    statCard("Streak", value: Self.number(stats.streak), note: stats.bestStreak.map { L10n.format("best %lld", $0) })
                    if let busiest = stats.busiestDay, let label = Self.dayLabel(busiest.day) {
                        statCard("Busiest day", value: label, note: busiest.messages.map { L10n.format("%lld messages", $0) })
                    }
                    if let burst = stats.longestBurst, let messages = burst.messages {
                        statCard("Longest burst", value: Self.number(messages), note: burst.minutes.map { $0 < 1 ? L10n.text("in under a minute") : L10n.format("in %lld min", $0) })
                    }
                }
                if let hours = stats.hours, !hours.isEmpty {
                    VerbaStatsHours(hours: hours)
                }
                let people = stats.topPeople ?? []
                if !people.isEmpty {
                    let most = max(1, people.compactMap(\.messages).max() ?? 1)
                    Text("Who writes most")
                        .font(.system(size: 14, weight: .bold))
                        .foregroundStyle(VerbaColor.text)
                        .padding(.top, 6)
                    ForEach(Array(people.enumerated()), id: \.offset) { _, person in
                        writerBar(store.shownName(for: person.name ?? ""), count: person.messages ?? 0, share: CGFloat(person.messages ?? 0) / CGFloat(most))
                    }
                }
            }
        } else if let problem {
            VerbaLoadProblem(message: problem) {
                Task { await load() }
            }
        } else {
            ProgressView().frame(maxWidth: .infinity).padding(40)
        }
    }

    private func load() async {
        guard let chat = store.chat(chatID), chat.ulid != nil || chat.slackChannelID != nil else { return }
        do {
            stats = try await VerbaAPI().chatStats(ulid: chat.ulid, slackChannelID: chat.slackChannelID, range: range.serverRange)
            problem = nil
        } catch where error.isCancellation {
            return
        } catch {
            stats = nil
            problem = error.localizedDescription
        }
    }

    private static func number(_ value: Int?) -> String {
        (value ?? 0).formatted(.number.locale(L10n.formatLocale))
    }

    private static func dayLabel(_ day: String?) -> String? {
        guard let day else { return nil }
        let parser = DateFormatter()
        parser.locale = Locale(identifier: "en_US_POSIX")
        parser.dateFormat = "yyyy-MM-dd"
        guard let date = parser.date(from: day) else { return nil }
        let formatter = DateFormatter()
        formatter.locale = L10n.formatLocale
        formatter.setLocalizedDateFormatFromTemplate("EEE d MMM")
        return formatter.string(from: date)
    }

    private func statCard(_ title: String, value: String, note: String? = nil) -> some View {
        VStack(alignment: .leading, spacing: 4) {
            Text(L10n.text(title)).font(.system(size: 12)).foregroundStyle(VerbaColor.muted)
            Text(verbatim: value).font(.system(size: 22, weight: .heavy)).foregroundStyle(VerbaColor.text)
                .lineLimit(1)
                .minimumScaleFactor(0.6)
            if let note {
                Text(verbatim: note).font(.system(size: 11)).foregroundStyle(VerbaColor.muted)
            }
        }
        .padding(12)
        .frame(maxWidth: .infinity, alignment: .leading)
        .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.line))
    }

    private func writerBar(_ name: String, count: Int, share: CGFloat) -> some View {
        HStack(spacing: 10) {
            Text(verbatim: name).font(.system(size: 13)).lineLimit(1).frame(width: 110, alignment: .leading)
            GeometryReader { proxy in
                Capsule().fill(VerbaColor.accent).frame(width: max(4, proxy.size.width * share), height: 8)
                    .frame(maxHeight: .infinity, alignment: .center)
            }
            .frame(height: 16)
            Text(verbatim: Self.number(count)).font(.system(size: 12)).foregroundStyle(VerbaColor.muted)
        }
        .foregroundStyle(VerbaColor.text)
    }
}

struct VerbaChatPeopleView: View {
    let chatID: String
    let people: [VerbaPerson]
    let onOpen: (VerbaPerson) -> Void
    let onLeft: () -> Void
    @Environment(ToastCenter.self) private var toasts
    @State private var showsAddPeople = false
    @State private var confirmsLeave = false
    @State private var isWorking = false
    @State private var deskPeople: [VerbaPerson]?
    @State private var deskRoom: VerbaDeskRoom?
    @State private var weekStats: VerbaAPIChatStats?
    @State private var hasLoadedMembers = false
    @State private var showsAllMembers = false
    @State private var memberQuery = ""
    @State private var removing: VerbaPerson?
    @State private var photoItem: PhotosPickerItem?
    private let store = VerbaStore.shared
    private static let membersShown = 5

    private var chat: VerbaChat? { store.chat(chatID) }

    private var shown: [VerbaPerson] { deskPeople ?? people }

    private var listed: [VerbaPerson] {
        let words = memberQuery.trimmingCharacters(in: .whitespaces).lowercased()
        let found = shown.filter { words.isEmpty || $0.name.lowercased().contains(words) || $0.handle.lowercased().contains(words) }
        return showsAllMembers ? found : Array(found.prefix(Self.membersShown))
    }

    private var hasNoSlackMemberList: Bool {
        chat?.isSlack == true && chat?.isDesk == true && hasLoadedMembers && (deskPeople ?? []).isEmpty
    }

    private var creatorID: Int? { chat?.creatorID ?? deskRoom?.creatorID }

    private var confirmsRemove: Binding<Bool> {
        Binding(get: { removing != nil }, set: { if !$0 { removing = nil } })
    }

    var body: some View {
        ScrollView {
            VStack(alignment: .leading, spacing: 8) {
                if let chat, chat.isDesk {
                    deskFacts(chat)
                }
                if let chat, chat.isAikuDesk {
                    deskCard(chat)
                }
                if let chat, chat.canInvite {
                    controls(chat)
                }
                if let weekStats {
                    weekCard(weekStats)
                }
                if let chat, hasNoSlackMemberList {
                    slackMembersCard(chat)
                } else {
                    memberList
                }
                if let chat, chat.canLeave {
                    VerbaSecondaryButton(title: "Leave (chat)", systemImage: "rectangle.portrait.and.arrow.right") {
                        confirmsLeave = true
                    }
                    .disabled(isWorking)
                    .padding(.top, 8)
                }
            }
            .padding(16)
        }
        .task(id: chatID) {
            if chat?.isSlack == true {
                deskPeople = await store.slackMembers(chatID)
            }
            hasLoadedMembers = true
            deskRoom = await store.deskRoom(chatID)
            weekStats = await loadWeekStats()
        }
        .verbaSheet(isPresented: $showsAddPeople) {
            VerbaAddPeopleSheet(chatID: chatID) { showsAddPeople = false }
        }
        .aikuConfirm(
            L10n.format("Leave %@?", chat.map(store.title(of:)) ?? ""),
            isPresented: $confirmsLeave,
            message: chat?.leaveNote ?? "",
            confirmTitle: "Leave (chat)",
            isDestructive: true,
            onConfirm: leave
        )
        .aikuConfirm(
            L10n.format("Remove %@?", removing?.name ?? ""),
            isPresented: confirmsRemove,
            message: L10n.text("They keep the messages up to now and get back in only if invited again."),
            confirmTitle: "Remove",
            isDestructive: true,
            onConfirm: confirmRemove
        )
        .onChange(of: photoItem) { _, item in
            guard let item else { return }
            photoItem = nil
            setPhoto(from: item)
        }
    }

    @ViewBuilder
    private var memberList: some View {
        Text(L10n.format("%lld people · %lld online", shown.count, shown.filter(\.isOnline).count))
            .font(.system(size: 12))
            .foregroundStyle(VerbaColor.muted)
        if showsAllMembers {
            TextField(L10n.text("Search members"), text: $memberQuery)
                .font(.system(size: 15))
                .autocorrectionDisabled()
                .textInputAutocapitalization(.never)
                .padding(.horizontal, 12)
                .frame(minHeight: 44)
                .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
        }
        ForEach(listed) { person in
            Button {
                onOpen(person)
            } label: {
                row(person)
            }
            .buttonStyle(.plain)
            .disabled(person.isApp)
            .overlay(alignment: .trailing) {
                if canRemove(person) {
                    removeButton(person)
                }
            }
        }
        if !showsAllMembers && shown.count > Self.membersShown {
            Button {
                showsAllMembers = true
            } label: {
                Text(L10n.format("See all %1$lld members", shown.count))
                    .font(.system(size: 14, weight: .semibold))
                    .foregroundStyle(VerbaColor.link)
                    .frame(minHeight: 44)
            }
            .buttonStyle(.plain)
        }
    }

    private func loadWeekStats() async -> VerbaAPIChatStats? {
        guard let chat, chat.kind != .alerts, chat.ulid != nil || chat.slackChannelID != nil else { return nil }
        return try? await VerbaAPI().chatStats(ulid: chat.ulid, slackChannelID: chat.slackChannelID, range: "7d")
    }

    private func deskFacts(_ chat: VerbaChat) -> some View {
        let loadedTopic = store.deskTopics[chatID]
        let topic = Self.shownText(chat.isSlack ? (loadedTopic ?? chat.topic) : nil)
        let description = Self.shownText(chat.isSlack ? (loadedTopic == nil ? nil : store.deskPurposes[chatID]) : chat.topic)
        return VStack(alignment: .leading, spacing: 8) {
            HStack(spacing: 6) {
                VerbaTag(text: L10n.text(chat.isPrivateDesk ? "Private" : "Public"))
                if chat.isSlack {
                    VerbaTag(text: L10n.text("From Slack"))
                }
            }
            if topic != nil || description != nil {
                VStack(alignment: .leading, spacing: 4) {
                    if let topic {
                        Text(verbatim: topic)
                            .font(.system(size: 15, weight: .semibold))
                            .foregroundStyle(VerbaColor.text)
                    }
                    if let description {
                        Text(verbatim: description)
                            .font(.system(size: 14))
                            .foregroundStyle(VerbaColor.muted)
                    }
                }
                .frame(maxWidth: .infinity, alignment: .leading)
                .padding(12)
                .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.line))
            }
            if chat.isSlack {
                Text("Brought over from the company Slack. Messages written here also appear in Slack.")
                    .font(.system(size: 13))
                    .foregroundStyle(VerbaColor.muted)
            }
        }
        .padding(.bottom, 4)
    }

    private static func shownText(_ text: String?) -> String? {
        guard let trimmed = text?.trimmingCharacters(in: .whitespacesAndNewlines), !trimmed.isEmpty else { return nil }
        return trimmed
    }

    private func slackMembersCard(_ chat: VerbaChat) -> some View {
        VStack(alignment: .leading, spacing: 4) {
            if chat.memberCount > 0 {
                Text(L10n.format("%1$lld members in Slack", chat.memberCount))
                    .font(.system(size: 14, weight: .semibold))
                    .foregroundStyle(VerbaColor.text)
            }
            Text("Slack does not share who is in channels brought over to Verba, so there is no member list here, only the number.")
                .font(.system(size: 13))
                .foregroundStyle(VerbaColor.muted)
        }
        .frame(maxWidth: .infinity, alignment: .leading)
        .padding(12)
        .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.line))
    }

    private func deskCard(_ chat: VerbaChat) -> some View {
        HStack(spacing: 14) {
            VerbaDeskPhoto(name: chat.title, url: chat.imageURL, size: 64)
                .overlay(alignment: .bottomTrailing) {
                    if chat.canManage {
                        PhotosPicker(selection: $photoItem, matching: .images) {
                            Image(systemName: "camera.fill")
                                .font(.system(size: 12))
                                .foregroundStyle(.white)
                                .frame(width: 28, height: 28)
                                .background(VerbaColor.accent, in: Circle())
                                .overlay(Circle().strokeBorder(VerbaColor.surface, lineWidth: 2))
                                .frame(width: 44, height: 44)
                                .contentShape(Rectangle())
                        }
                        .disabled(isWorking)
                        .offset(x: 12, y: 12)
                        .accessibilityLabel(Text(L10n.text(chat.imageURL == nil ? "Add a photo" : "Change the photo")))
                    }
                }
            VStack(alignment: .leading, spacing: 3) {
                Text(verbatim: chat.title)
                    .font(.system(size: 16, weight: .bold))
                    .foregroundStyle(VerbaColor.text)
                if let creatorID, let creator = store.person(creatorID) {
                    Text(L10n.format("Created by %@", creator.name))
                        .font(.system(size: 12))
                        .foregroundStyle(VerbaColor.muted)
                }
                if chat.canManage, chat.imageURL != nil {
                    Button {
                        removePhoto()
                    } label: {
                        Text("Remove the photo")
                            .font(.system(size: 13))
                            .underline()
                            .foregroundStyle(VerbaColor.muted)
                            .frame(minHeight: 32)
                    }
                    .buttonStyle(.plain)
                    .disabled(isWorking)
                }
            }
            Spacer(minLength: 0)
        }
        .padding(.bottom, 8)
    }

    private func canRemove(_ person: VerbaPerson) -> Bool {
        chat?.canManage == true && person.id != VerbaStore.meID && person.id != creatorID
    }

    private func removeButton(_ person: VerbaPerson) -> some View {
        Button {
            removing = person
        } label: {
            Image(systemName: "person.badge.minus")
                .font(.system(size: 15))
                .foregroundStyle(VerbaColor.muted)
                .frame(width: 44, height: 44)
                .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .disabled(isWorking)
        .padding(.trailing, 6)
        .accessibilityLabel(Text(L10n.format("Remove %@ from this V·Desk", person.name)))
    }

    private func confirmRemove() {
        guard let person = removing else { return }
        removing = nil
        run {
            await store.removeMember(person.id, from: chatID)
        }
    }

    private func setMembersCanInvite(_ value: Bool) {
        run {
            await store.setMembersCanInvite(value, in: chatID)
        }
    }

    private func setPhoto(from item: PhotosPickerItem) {
        run {
            guard let data = try? await item.loadTransferable(type: Data.self), let photo = VerbaDeskPhoto.upload(from: data) else {
                return L10n.text("Could not save the photo. Try a JPG or PNG under 2 MB.")
            }
            return await store.setDeskPhoto(photo, in: chatID)
        }
    }

    private func removePhoto() {
        run {
            await store.removeDeskPhoto(in: chatID)
        }
    }

    private func run(_ action: @escaping () async -> String?) {
        isWorking = true
        Task {
            let problem = await action()
            isWorking = false
            if let problem {
                toasts.show(problem, tone: .danger)
            }
        }
    }

    private func controls(_ chat: VerbaChat) -> some View {
        VStack(alignment: .leading, spacing: 10) {
            VerbaPrimaryButton(title: "Add people", isCompact: true) {
                showsAddPeople = true
            }
            .disabled(isWorking)
            Toggle(isOn: Binding(get: { chat.isOpenChannel }, set: { setAccess($0) })) {
                VStack(alignment: .leading, spacing: 2) {
                    Text("Open to everyone")
                        .font(.system(size: 14, weight: .semibold))
                        .foregroundStyle(VerbaColor.text)
                    Text(chat.isOpenChannel ? "Anyone in Verba can find and join it." : "Only the people added can see it.")
                        .font(.system(size: 12))
                        .foregroundStyle(VerbaColor.muted)
                }
            }
            .tint(VerbaColor.primary)
            .disabled(isWorking)
            if chat.canManage {
                Toggle(isOn: Binding(get: { chat.membersCanInvite != false }, set: { setMembersCanInvite($0) })) {
                    VStack(alignment: .leading, spacing: 2) {
                        Text("Members can invite people")
                            .font(.system(size: 14, weight: .semibold))
                            .foregroundStyle(VerbaColor.text)
                        Text(chat.membersCanInvite != false ? "Anyone in it can invite people and open it." : "Only you invite people and open it.")
                            .font(.system(size: 12))
                            .foregroundStyle(VerbaColor.muted)
                    }
                }
                .tint(VerbaColor.primary)
                .disabled(isWorking)
            }
        }
        .padding(12)
        .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.line))
        .padding(.bottom, 4)
    }

    private func weekCard(_ stats: VerbaAPIChatStats) -> some View {
        Text(VerbaWeekLine.text(messages: stats.messages ?? 0, people: stats.people ?? 0))
            .font(.system(size: 14))
            .foregroundStyle(VerbaColor.text)
            .frame(maxWidth: .infinity, alignment: .leading)
            .padding(12)
            .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.line))
    }

    private func setAccess(_ isOpen: Bool) {
        isWorking = true
        Task {
            let problem = await store.setAccess(of: chatID, isOpen: isOpen)
            isWorking = false
            if let problem {
                toasts.show(problem, tone: .danger)
            } else {
                toasts.show(L10n.text(isOpen ? "Anyone in Verba can join now" : "Only the people in it can see it now"))
            }
        }
    }

    private func leave() {
        isWorking = true
        Task {
            let problem = await store.leaveConversation(chatID)
            isWorking = false
            if let problem {
                toasts.show(problem, tone: .danger)
            } else {
                onLeft()
            }
        }
    }

    private func row(_ person: VerbaPerson) -> some View {
        HStack(spacing: 12) {
            VerbaAvatar(person, size: 40)
            VStack(alignment: .leading, spacing: 2) {
                HStack(spacing: 4) {
                    Text(verbatim: person.id == VerbaStore.meID ? "\(person.name) (\(L10n.text("you")))" : person.name)
                        .font(.system(size: 15, weight: .bold))
                        .foregroundStyle(VerbaColor.text)
                    VerbaStatusEmoji(person: person)
                    if person.isApp, chat?.isSlack == true {
                        VerbaTag(text: L10n.text("Bot"))
                    }
                }
                Text(verbatim: "@\(person.handle)")
                    .font(.system(size: 12))
                    .foregroundStyle(VerbaColor.muted)
                if let status = person.shownStatus {
                    Text(verbatim: status).font(.system(size: 12)).foregroundStyle(VerbaColor.textSoft)
                }
            }
            Spacer()
            if let creatorID, creatorID == person.id {
                Text("Creator")
                    .font(.system(size: 11, weight: .semibold))
                    .foregroundStyle(VerbaColor.accent)
                    .padding(.horizontal, 6)
                    .padding(.vertical, 2)
                    .background(VerbaColor.accentSoft, in: RoundedRectangle(cornerRadius: 4))
            } else if canRemove(person) {
                Color.clear.frame(width: 32, height: 32)
            }
        }
        .padding(12)
        .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.line))
        .contentShape(Rectangle())
    }
}

enum VerbaWeekLine {
    @MainActor
    static func text(messages: Int, people: Int) -> String {
        L10n.format("This week: %1$@ from %2$@", L10n.format("%lld messages", messages), L10n.format("%lld people", people))
    }
}

struct VerbaAddPeopleSheet: View {
    let chatID: String
    let onClose: () -> Void
    @Environment(ToastCenter.self) private var toasts
    @State private var search = ""
    @State private var picked: Set<Int> = []
    @State private var isWorking = false
    @State private var problem: String?
    private let store = VerbaStore.shared

    private var candidates: [VerbaPerson] {
        let members = Set(store.chat(chatID)?.memberIDs ?? [])
        let words = search.trimmingCharacters(in: .whitespaces).lowercased()
        return store.people
            .filter { $0.id > 0 && $0.id != VerbaStore.meID && $0.id != VerbaStore.aikuID && !$0.isApp && !members.contains($0.id) }
            .filter { words.isEmpty || $0.name.lowercased().contains(words) || $0.handle.lowercased().contains(words) }
            .sorted { $0.name.localizedCaseInsensitiveCompare($1.name) == .orderedAscending }
    }

    var body: some View {
        VerbaSheet(title: "Add people") {
            TextField(L10n.text("Find a person"), text: $search)
                .font(.system(size: 15))
                .padding(.horizontal, 12)
                .frame(minHeight: 44)
                .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
            if let problem {
                Text(verbatim: problem)
                    .font(.system(size: 13))
                    .foregroundStyle(VerbaColor.badge)
            }
            if candidates.isEmpty {
                Text("Nobody else to add")
                    .font(.system(size: 14))
                    .foregroundStyle(VerbaColor.muted)
                    .padding(.vertical, 8)
            }
            ScrollView {
                VStack(spacing: 0) {
                    ForEach(candidates.prefix(60)) { person in
                        Button {
                            if picked.contains(person.id) {
                                picked.remove(person.id)
                            } else {
                                picked.insert(person.id)
                            }
                        } label: {
                            HStack(spacing: 10) {
                                VerbaAvatar(person, size: 32, showsPresence: false)
                                Text(verbatim: person.name)
                                    .font(.system(size: 15))
                                    .foregroundStyle(VerbaColor.text)
                                Spacer()
                                Image(systemName: picked.contains(person.id) ? "checkmark.circle.fill" : "circle")
                                    .foregroundStyle(picked.contains(person.id) ? VerbaColor.primary : VerbaColor.faint)
                            }
                            .frame(minHeight: 48)
                            .contentShape(Rectangle())
                        }
                        .buttonStyle(.plain)
                        .accessibilityAddTraits(picked.contains(person.id) ? .isSelected : [])
                    }
                }
            }
            .frame(maxHeight: 360)
            HStack {
                Spacer()
                VerbaSecondaryButton(title: "Cancel", action: onClose)
                VerbaPrimaryButton(title: picked.isEmpty ? L10n.text("Add") : L10n.format("Add %lld", picked.count), isCompact: true) {
                    add()
                }
                .disabled(picked.isEmpty || isWorking)
            }
            .padding(.top, 8)
        }
    }

    private func add() {
        isWorking = true
        problem = nil
        Task {
            let answer = await store.addMembers(Array(picked), to: chatID)
            isWorking = false
            if let failure = answer.problem {
                problem = failure
                return
            }
            if let notice = answer.notice {
                toasts.show(notice, tone: .info)
            } else {
                toasts.show(L10n.text("People added"))
            }
            onClose()
        }
    }
}
