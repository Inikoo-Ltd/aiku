import SwiftUI

struct VerbaBrowseDesksSheet: View {
    enum Mode: Hashable {
        case browse, newPublic, newPrivate

        var title: String {
            switch self {
            case .browse: "Browse V·Desks"
            case .newPublic: "New public V·Desk"
            case .newPrivate: "New private V·Desk"
            }
        }
    }

    var startsWith: Mode = .browse
    let onOpen: (String) -> Void
    @Environment(\.dismiss) private var dismiss
    @Environment(ToastCenter.self) private var toasts
    @State private var mode: Mode = .browse
    @State private var query = ""
    @State private var name = ""
    @State private var topic = ""
    @State private var error: String?
    @State private var personQuery = ""
    @State private var personIDs: [Int] = []
    @State private var isWorking = false
    @State private var isLoadingDirectory = true
    @State private var needsSlackOnWeb = false
    @Environment(\.openURL) private var openURL
    private let store = VerbaStore.shared

    private var modes: [Mode] {
        store.canCreateDesks ? [.browse, .newPublic, .newPrivate] : [.browse, .newPublic]
    }

    var body: some View {
        VerbaSheet(title: "V·Desks") {
            HStack(spacing: 16) {
                ForEach(modes, id: \.self) { option in
                    Button {
                        mode = option
                        error = nil
                        needsSlackOnWeb = false
                    } label: {
                        Text(L10n.text(option.title))
                            .font(.system(size: 13, weight: mode == option ? .bold : .regular))
                            .foregroundStyle(mode == option ? VerbaColor.text : VerbaColor.muted)
                            .frame(minHeight: 36)
                            .overlay(alignment: .bottom) {
                                if mode == option {
                                    Rectangle().fill(VerbaColor.accent).frame(height: 2)
                                }
                            }
                    }
                    .buttonStyle(.plain)
                    .accessibilityAddTraits(mode == option ? .isSelected : [])
                }
            }
            .padding(.bottom, 8)
            if mode == .browse {
                browse
            } else {
                newDesk
            }
        }
        .onAppear { mode = modes.contains(startsWith) ? startsWith : .browse }
        .task {
            await store.loadDeskDirectory()
            isLoadingDirectory = false
        }
    }

    private var browse: some View {
        VStack(alignment: .leading, spacing: 8) {
            searchField
            if let problem = store.deskDirectoryProblem {
                Text(verbatim: problem).font(.system(size: 13)).foregroundStyle(VerbaColor.badge)
            }
            let openGroups = shownDesks.filter { $0.ulid != nil }
            let slackDesks = shownDesks.filter { $0.ulid == nil }
            if !openGroups.isEmpty {
                browseLabel("Open groups")
            }
            ForEach(openGroups) { desk in
                directoryRow(desk)
            }
            if !slackDesks.isEmpty {
                browseLabel("V·Desks")
            }
            ForEach(slackDesks) { desk in
                directoryRow(desk)
            }
            if isLoadingDirectory && store.deskDirectory.isEmpty {
                ProgressView().frame(maxWidth: .infinity).padding(.vertical, 12)
            }
            if shownDesks.isEmpty && shownListed.isEmpty && !isLoadingDirectory {
                Text("No V·Desks match.").font(.system(size: 14)).foregroundStyle(VerbaColor.muted).padding(.vertical, 12)
            }
            if !shownListed.isEmpty {
                browseLabel("Private V·Desks you can ask to join")
                ForEach(shownListed, id: \.id) { desk in
                    HStack(spacing: 10) {
                        VStack(alignment: .leading, spacing: 1) {
                            Label {
                                Text(verbatim: desk.name ?? "")
                            } icon: {
                                Image(systemName: "lock")
                            }
                            .font(.system(size: 14, weight: .bold))
                            .foregroundStyle(VerbaColor.text)
                            Text(L10n.format("%lld members", desk.memberCount ?? 0)).font(.system(size: 13)).foregroundStyle(VerbaColor.muted)
                        }
                        Spacer(minLength: 6)
                        if desk.requested == true {
                            Label("Asked", systemImage: "checkmark")
                                .font(.system(size: 13, weight: .semibold))
                                .foregroundStyle(VerbaColor.muted)
                        } else {
                            VerbaSecondaryButton(title: "Ask to join") { askToJoin(desk.id) }
                                .disabled(isWorking)
                        }
                    }
                    .frame(minHeight: 48)
                }
            }
            HStack {
                Spacer()
                VerbaSecondaryButton(title: "Cancel") { dismiss() }
            }
            .padding(.top, 6)
        }
    }

    private func browseLabel(_ title: String) -> some View {
        Text(L10n.text(title))
            .font(.system(size: 12, weight: .semibold))
            .foregroundStyle(VerbaColor.muted)
            .padding(.top, 8)
    }

    private func directoryRow(_ desk: VerbaDeskListing) -> some View {
        HStack(spacing: 10) {
            VStack(alignment: .leading, spacing: 1) {
                Text(verbatim: desk.isTeam || desk.ulid != nil ? desk.title : "# \(desk.title)").font(.system(size: 14, weight: .bold)).foregroundStyle(VerbaColor.text)
                Text(verbatim: deskLine(desk)).font(.system(size: 13)).foregroundStyle(VerbaColor.muted)
            }
            Spacer(minLength: 6)
            if desk.isMember {
                VerbaSecondaryButton(title: "Open (action)") { onOpen(desk.chatID) }
            } else {
                VerbaPrimaryButton(title: "Join", isCompact: true) { join(desk) }
                    .disabled(isWorking)
            }
        }
        .frame(minHeight: 48)
    }

    private var searchField: some View {
        VStack(alignment: .leading, spacing: 4) {
            Text("Find a V·Desk").font(.system(size: 13, weight: .bold)).foregroundStyle(VerbaColor.text)
            TextField(L10n.text("Name or topic"), text: $query)
                .font(.system(size: 14))
                .autocorrectionDisabled()
                .textInputAutocapitalization(.never)
                .padding(.horizontal, 12)
                .frame(height: 40)
                .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
        }
    }

    private var newDesk: some View {
        VStack(alignment: .leading, spacing: 8) {
            Text(L10n.text(mode == .newPrivate ? "Only the people invited can see it. Anyone in it can invite more people." : "Everyone in your organisation can find and join a public V·Desk."))
                .font(.system(size: 13))
                .foregroundStyle(VerbaColor.muted)
            VerbaFieldLabel(title: "Name")
            HStack(spacing: 4) {
                if mode != .newPrivate {
                    Text(verbatim: "#").foregroundStyle(VerbaColor.muted)
                }
                TextField(L10n.text(mode == .newPrivate ? "e.g. buying-team" : "e.g. returns-team"), text: $name)
                    .autocorrectionDisabled()
                    .textInputAutocapitalization(.never)
            }
            .font(.system(size: 15))
            .padding(.horizontal, 12)
            .frame(height: 42)
            .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(error == nil ? VerbaColor.lineStrong : VerbaColor.badge))
            if let error {
                Text(L10n.text(error)).font(.system(size: 13)).foregroundStyle(VerbaColor.badge)
            }
            if needsSlackOnWeb {
                Text("Connect your Slack on the web to create V·Desks.")
                    .font(.system(size: 14))
                    .foregroundStyle(VerbaColor.textSoft)
                    .fixedSize(horizontal: false, vertical: true)
                if let webURL = store.joinWebURL {
                    VerbaSecondaryButton(title: "Join on the web", systemImage: "arrow.up.right.square") {
                        openURL(webURL)
                    }
                }
            }
            if mode == .newPrivate {
                VerbaFieldLabel(title: "Purpose")
                TextField(L10n.text("What is it for?"), text: $topic)
                    .font(.system(size: 15))
                    .padding(.horizontal, 12)
                    .frame(height: 42)
                    .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
                VerbaFieldLabel(title: "People")
                peopleField
                ForEach(personSuggestions) { person in
                    Button {
                        personIDs.append(person.id)
                        personQuery = ""
                    } label: {
                        HStack(spacing: 10) {
                            VerbaAvatar(person, size: 28, showsPresence: false)
                            Text(verbatim: person.name).font(.system(size: 14)).foregroundStyle(VerbaColor.text)
                            Spacer()
                        }
                        .frame(minHeight: 44)
                        .contentShape(Rectangle())
                    }
                    .buttonStyle(.plain)
                }
            } else {
                VerbaFieldLabel(title: "Description (optional)")
                TextField(L10n.text("What is this V·Desk for?"), text: $topic)
                    .font(.system(size: 15))
                    .padding(.horizontal, 12)
                    .frame(height: 42)
                    .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
            }
            HStack(spacing: 8) {
                Spacer()
                VerbaSecondaryButton(title: "Cancel") { dismiss() }
                VerbaPrimaryButton(title: isWorking ? "Creating…" : "Create", isCompact: true, action: create)
                    .disabled(isWorking)
            }
            .padding(.top, 6)
        }
    }

    private var shownDesks: [VerbaDeskListing] {
        let trimmed = query.trimmingCharacters(in: .whitespaces).replacingOccurrences(of: "#", with: "")
        return store.deskDirectory.filter {
            trimmed.isEmpty || $0.title.localizedCaseInsensitiveContains(trimmed) || ($0.topic ?? "").localizedCaseInsensitiveContains(trimmed)
        }
    }

    private var shownListed: [VerbaAPIListedDesk] {
        let trimmed = query.trimmingCharacters(in: .whitespaces).replacingOccurrences(of: "#", with: "")
        return store.listedDesks.filter { trimmed.isEmpty || ($0.name ?? "").localizedCaseInsensitiveContains(trimmed) }
    }

    private func askToJoin(_ channelID: Int) {
        isWorking = true
        Task {
            let problem = await store.askToJoin(channelID)
            isWorking = false
            if let problem {
                toasts.show(problem, tone: .danger)
            } else {
                toasts.show("Its members were asked to add you")
            }
        }
    }

    private var personSuggestions: [VerbaPerson] {
        let needle = personQuery.trimmingCharacters(in: .whitespaces)
        guard !needle.isEmpty else { return [] }
        return store.coworkers
            .filter { !personIDs.contains($0.id) && $0.name.localizedCaseInsensitiveContains(needle) }
            .prefix(4)
            .map { $0 }
    }

    private var peopleField: some View {
        VStack(alignment: .leading, spacing: 6) {
            if !personIDs.isEmpty {
                ScrollView(.horizontal, showsIndicators: false) {
                    HStack(spacing: 6) {
                        ForEach(personIDs, id: \.self) { id in
                            if let person = store.person(id) {
                                personChip(person)
                            }
                        }
                    }
                }
            }
            TextField(L10n.text("Add someone…"), text: $personQuery)
                .autocorrectionDisabled()
                .font(.system(size: 15))
                .padding(.horizontal, 12)
                .frame(height: 44)
                .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
        }
    }

    private func personChip(_ person: VerbaPerson) -> some View {
        Button {
            personIDs.removeAll { $0 == person.id }
        } label: {
            HStack(spacing: 4) {
                Text(verbatim: person.name).font(.system(size: 13, weight: .semibold))
                Image(systemName: "xmark").font(.system(size: 10, weight: .semibold))
            }
            .foregroundStyle(VerbaColor.text)
            .padding(.horizontal, 8)
            .frame(height: 30)
            .background(VerbaColor.accentSoft, in: RoundedRectangle(cornerRadius: 6))
        }
        .buttonStyle(.plain)
        .accessibilityLabel(L10n.format("Remove %@", person.name))
    }

    private func deskLine(_ desk: VerbaDeskListing) -> String {
        let members = L10n.format("%lld members", desk.memberCount)
        if desk.isTeam { return "\(L10n.text("V·Team")) · \(members)" }
        guard let topic = desk.topic, !topic.isEmpty else { return members }
        return "\(topic) · \(members)"
    }

    private func join(_ desk: VerbaDeskListing) {
        isWorking = true
        Task {
            let problem: String? = if let ulid = desk.ulid {
                await store.joinOpenChannel(ulid: ulid)
            } else if let channelID = desk.slackChannelID {
                await store.joinDesk(slackChannelID: channelID)
            } else {
                nil
            }
            isWorking = false
            if let problem {
                toasts.show(problem, tone: .danger)
                return
            }
            toasts.show(L10n.format("You joined #%@", desk.title))
            onOpen(desk.chatID)
        }
    }

    private func create() {
        guard !(mode == .newPrivate ? name.trimmingCharacters(in: .whitespacesAndNewlines) : VerbaStore.deskName(name)).isEmpty else {
            error = "Give the V·Desk a name."
            return
        }
        if mode == .newPrivate && personIDs.isEmpty {
            error = "Add at least one other person."
            return
        }
        error = nil
        isWorking = true
        Task {
            let result = await store.createDesk(name: name, topic: topic, isPrivate: mode == .newPrivate, personIDs: personIDs)
            isWorking = false
            if result.needsSlackOnWeb {
                needsSlackOnWeb = true
                return
            }
            if let problem = result.problem {
                error = problem
                return
            }
            toasts.show(result.warning ?? L10n.format("#%@ created", mode == .newPrivate ? name.trimmingCharacters(in: .whitespacesAndNewlines) : VerbaStore.deskName(name)), tone: result.warning == nil ? .success : .warn)
            if let chatID = result.chatID {
                onOpen(chatID)
            }
        }
    }
}

struct VerbaDeskOptionsSheet: View {
    let chat: VerbaChat
    let onChangeTopic: () -> Void
    let onChangeDescription: () -> Void
    let onAddPeople: () -> Void
    let onRename: () -> Void
    let onBookmarks: () -> Void
    let onDetach: () -> Void
    let onLeave: () -> Void
    let onArchive: () -> Void
    @Environment(ToastCenter.self) private var toasts
    @State private var isChangingListing = false
    @State private var isChangingMute = false
    @State private var isJoining = false
    private let store = VerbaStore.shared

    private var canJoin: Bool {
        options?.canJoin == true
    }

    private var options: VerbaAPISlackDeskOptions? {
        store.deskOptions[chat.id]
    }

    private var canAddPeople: Bool {
        options.map { $0.canAddPeople == true } ?? !chat.isPrivateDesk
    }

    private var canChangeTopic: Bool {
        options.map { $0.canChangeTopic == true } ?? true
    }

    private var canRename: Bool {
        options.map { $0.canRename == true } ?? true
    }

    private var canMoveToVerba: Bool {
        options.map { $0.canMoveToVerba == true } ?? store.canDetach(chat)
    }

    private var canLeave: Bool {
        options.map { $0.canLeave == true } ?? chat.isMember
    }

    private var canArchive: Bool {
        options.map { $0.canArchive == true } ?? true
    }

    var body: some View {
        VerbaSheet(title: "# \(chat.title)") {
            if canJoin {
                VerbaSheetRow(systemImage: "person.crop.circle.badge.plus", title: "Join") {
                    join()
                }
                .disabled(isJoining)
            }
            if canAddPeople {
                VerbaSheetRow(systemImage: "person.badge.plus", title: "Add people", action: onAddPeople)
            }
            if canChangeTopic {
                VerbaSheetRow(systemImage: "text.bubble", title: "Change topic", action: onChangeTopic)
                VerbaSheetRow(systemImage: "text.alignleft", title: "Change description", action: onChangeDescription)
            }
            if canRename {
                VerbaSheetRow(systemImage: "pencil", title: "Rename", action: onRename)
            }
            VerbaSheetRow(systemImage: "bookmark", title: "Bookmarks", action: onBookmarks)
            if chat.canMuteDesk {
                VerbaSheetRow(systemImage: chat.isMuted ? "bell" : "bell.slash", title: chat.isMuted ? "Unmute" : "Mute") {
                    toggleMute()
                }
                .disabled(isChangingMute)
                if chat.isMuted {
                    Text("Mentions here don't count or send notifications.")
                        .font(.system(size: 12))
                        .foregroundStyle(VerbaColor.muted)
                        .padding(.leading, 38)
                }
            }
            if chat.isPrivateDesk, let isListed = store.deskListed[chat.id] {
                VerbaSheetRow(systemImage: isListed ? "eye.slash" : "eye", title: isListed ? "Hide its name from the staff" : "Show its name to the staff") {
                    changeListing(to: !isListed)
                }
                .disabled(isChangingListing)
                Text(L10n.text(isListed ? "The staff can see this V·Desk's name and ask to join." : "Only its members can see this V·Desk."))
                    .font(.system(size: 12))
                    .foregroundStyle(VerbaColor.muted)
                    .padding(.leading, 38)
            }
            if canMoveToVerba {
                VerbaSheetRow(systemImage: "arrow.right", title: "Move to Verba", action: onDetach)
            }
            if canLeave || canArchive {
                VerbaSheetDivider()
            }
            if canLeave {
                VerbaSheetRow(systemImage: "rectangle.portrait.and.arrow.right", title: "Leave (chat)", action: onLeave)
            }
            if canArchive {
                VerbaSheetRow(systemImage: "archivebox", title: "Archive", tint: Color(hex: 0xB4233F), action: onArchive)
            }
        }
    }

    private func join() {
        guard let channelID = chat.slackChannelID else { return }
        isJoining = true
        Task {
            let problem = await store.joinDesk(slackChannelID: channelID)
            isJoining = false
            if let problem {
                toasts.show(problem, tone: .danger)
            } else {
                toasts.show(L10n.format("You joined #%@", chat.title))
                await store.loadMessages(chat.id)
            }
        }
    }

    private func toggleMute() {
        isChangingMute = true
        Task {
            let problem = await store.toggleDeskMute(chat.id)
            isChangingMute = false
            if let problem {
                toasts.show(problem, tone: .danger)
            }
        }
    }

    private func changeListing(to isListed: Bool) {
        isChangingListing = true
        Task {
            let problem = await store.setListed(isListed, in: chat.id)
            isChangingListing = false
            if let problem {
                toasts.show(problem, tone: .danger)
            } else {
                toasts.show(isListed ? "The staff can now see its name" : "Its name is hidden again")
            }
        }
    }
}

struct VerbaKeptDeskOptionsSheet: View {
    let chat: VerbaChat
    let onAttach: () -> Void
    let onLeave: () -> Void
    private let store = VerbaStore.shared

    var body: some View {
        VerbaSheet(title: "# \(chat.title)") {
            if chat.canAttachSlack {
                VerbaSheetRow(systemImage: "link", title: "Connect to Slack", action: onAttach)
            }
            if chat.canMute {
                VerbaSheetRow(systemImage: chat.isMuted ? "bell" : "bell.slash", title: chat.isMuted ? "Unmute" : "Mute") {
                    store.toggleMute(chat.id)
                }
            }
            if chat.isMember {
                VerbaSheetDivider()
                VerbaSheetRow(systemImage: "rectangle.portrait.and.arrow.right", title: "Leave (chat)", action: onLeave)
            }
        }
    }
}

struct VerbaBookmarksSheet: View {
    let chatID: String
    @State private var editing: VerbaBookmark?
    @State private var isAdding = false
    @State private var title = ""
    @State private var link = ""
    @State private var emoji = ""
    @State private var problem: String?
    @State private var isSaving = false
    @State private var removing: VerbaBookmark?
    private let store = VerbaStore.shared

    var body: some View {
        VerbaSheet(title: "Bookmarks") {
            if isAdding || editing != nil {
                form
            } else {
                list
            }
        }
        .aikuConfirm(
            "Remove this bookmark?",
            isPresented: Binding(get: { removing != nil }, set: { if !$0 { removing = nil } }),
            message: "It is removed from the V·Desk in Slack too.",
            confirmTitle: "Remove",
            isDestructive: true
        ) {
            if let removing {
                remove(removing)
            }
        }
    }

    private var bookmarks: [VerbaBookmark] {
        store.chat(chatID)?.bookmarks ?? []
    }

    private var list: some View {
        VStack(alignment: .leading, spacing: 6) {
            if bookmarks.isEmpty {
                Text("No bookmarks yet.")
                    .font(.system(size: 14))
                    .foregroundStyle(VerbaColor.muted)
                    .padding(.vertical, 8)
            }
            ForEach(bookmarks) { bookmark in
                HStack(spacing: 10) {
                    Group {
                        if let emoji = bookmark.emoji {
                            Text(verbatim: emoji).font(.system(size: 16))
                        } else {
                            Image(systemName: bookmark.url == nil ? "bookmark" : "link").foregroundStyle(VerbaColor.muted)
                        }
                    }
                    .frame(width: 22)
                    VStack(alignment: .leading, spacing: 1) {
                        Text(verbatim: bookmark.title)
                            .font(.system(size: 14, weight: .semibold))
                            .foregroundStyle(VerbaColor.text)
                            .lineLimit(1)
                        if let url = bookmark.url {
                            Text(verbatim: url.absoluteString)
                                .font(.system(size: 12))
                                .foregroundStyle(VerbaColor.muted)
                                .lineLimit(1)
                        }
                    }
                    Spacer(minLength: 6)
                    Button {
                        start(bookmark)
                    } label: {
                        Image(systemName: "pencil").frame(width: 40, height: 44)
                    }
                    .accessibilityLabel("Edit bookmark")
                    Button {
                        removing = bookmark
                    } label: {
                        Image(systemName: "trash").foregroundStyle(VerbaColor.badge).frame(width: 40, height: 44)
                    }
                    .accessibilityLabel("Remove bookmark")
                }
                .buttonStyle(.plain)
            }
            if let problem {
                Text(verbatim: problem).font(.system(size: 13)).foregroundStyle(VerbaColor.badge)
            }
            VerbaSecondaryButton(title: "Add a bookmark", systemImage: "plus") { start(nil) }
                .padding(.top, 6)
        }
    }

    private var form: some View {
        VStack(alignment: .leading, spacing: 8) {
            VerbaFieldLabel(title: "Title")
            field(L10n.text("e.g. Returns policy"), text: $title)
            VerbaFieldLabel(title: "Link")
            field("https://", text: $link)
                .keyboardType(.URL)
            VerbaFieldLabel(title: "Emoji name (optional)")
            field("books", text: $emoji)
            if let problem {
                Text(verbatim: problem).font(.system(size: 13)).foregroundStyle(VerbaColor.badge)
            }
            HStack(spacing: 8) {
                Spacer()
                VerbaSecondaryButton(title: "Cancel") {
                    editing = nil
                    isAdding = false
                    problem = nil
                }
                VerbaPrimaryButton(title: isSaving ? "Saving…" : "Save", isCompact: true) { save() }
                    .disabled(!canSave || isSaving)
                    .opacity(canSave && !isSaving ? 1 : 0.5)
            }
            .padding(.top, 8)
        }
    }

    private func field(_ placeholder: String, text: Binding<String>) -> some View {
        TextField(placeholder, text: text)
            .font(.system(size: 14))
            .autocorrectionDisabled()
            .textInputAutocapitalization(.never)
            .padding(.horizontal, 12)
            .frame(height: 42)
            .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
    }

    private var canSave: Bool {
        let trimmedLink = link.trimmingCharacters(in: .whitespaces).lowercased()
        return !title.trimmingCharacters(in: .whitespaces).isEmpty && (trimmedLink.hasPrefix("https://") || trimmedLink.hasPrefix("http://"))
    }

    private func start(_ bookmark: VerbaBookmark?) {
        problem = nil
        editing = bookmark
        isAdding = bookmark == nil
        title = bookmark?.title ?? ""
        link = bookmark?.url?.absoluteString ?? ""
        emoji = bookmark?.emojiName ?? ""
    }

    private func save() {
        isSaving = true
        problem = nil
        Task {
            let failure = await store.saveBookmark(editing?.id, title: title, link: link, emoji: emoji, in: chatID)
            isSaving = false
            if let failure {
                problem = failure
                return
            }
            editing = nil
            isAdding = false
        }
    }

    private func remove(_ bookmark: VerbaBookmark) {
        problem = nil
        Task {
            problem = await store.removeBookmark(bookmark.id, in: chatID)
        }
    }
}

struct VerbaDeskAddPeopleSheet: View {
    let chatID: String
    let title: String
    let onDone: () -> Void
    let onClose: () -> Void
    @State private var query = ""
    @State private var picked: [VerbaSlackInvitee] = []
    @State private var problem: String?
    @State private var isSaving = false
    private let store = VerbaStore.shared

    private var suggestions: [VerbaSlackInvitee] {
        let needle = query.trimmingCharacters(in: .whitespaces)
        guard !needle.isEmpty else { return [] }
        return Array((store.deskInvitees[chatID] ?? []).filter { person in
            !picked.contains(person) && person.name.localizedCaseInsensitiveContains(needle)
        }.prefix(20))
    }

    var body: some View {
        VerbaSheet(title: L10n.format("Add people to #%@", title)) {
            if let reason = store.deskWriteReasons[chatID] {
                Text(verbatim: reason)
                    .font(.system(size: 13))
                    .foregroundStyle(VerbaColor.muted)
                    .fixedSize(horizontal: false, vertical: true)
            }
            VerbaFieldLabel(title: "People")
            if !picked.isEmpty {
                FlowLayout(spacing: 6, lineSpacing: 6) {
                    ForEach(picked) { person in
                        Button {
                            picked.removeAll { $0 == person }
                        } label: {
                            HStack(spacing: 4) {
                                Text(verbatim: person.name)
                                Image(systemName: "xmark").font(.system(size: 10, weight: .bold))
                            }
                            .font(.system(size: 13, weight: .semibold))
                            .foregroundStyle(VerbaColor.text)
                            .padding(.horizontal, 10)
                            .frame(minHeight: 32)
                            .background(VerbaColor.surfaceSoft, in: RoundedRectangle(cornerRadius: 6))
                        }
                        .buttonStyle(.plain)
                        .accessibilityLabel(L10n.format("Remove %@", person.name))
                    }
                }
            }
            TextField(L10n.text("Type a name"), text: $query)
                .font(.system(size: 14))
                .autocorrectionDisabled()
                .padding(.horizontal, 12)
                .frame(height: 42)
                .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
            if (store.deskInvitees[chatID] ?? []).allSatisfy({ picked.contains($0) }) {
                Text("Nobody else to add")
                    .font(.system(size: 14))
                    .foregroundStyle(VerbaColor.muted)
                    .padding(.vertical, 8)
            }
            ForEach(suggestions) { person in
                Button {
                    picked.append(person)
                    query = ""
                } label: {
                    Text(verbatim: person.name)
                        .font(.system(size: 15))
                        .foregroundStyle(VerbaColor.text)
                        .frame(maxWidth: .infinity, minHeight: 44, alignment: .leading)
                        .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
            }
            if let problem {
                Text(verbatim: problem).font(.system(size: 13)).foregroundStyle(VerbaColor.badge)
            }
            HStack(spacing: 8) {
                Spacer()
                VerbaSecondaryButton(title: "Cancel", action: onClose)
                VerbaPrimaryButton(title: isSaving ? "Saving…" : "Add", isCompact: true) { add() }
                    .disabled(picked.isEmpty || isSaving)
                    .opacity(picked.isEmpty || isSaving ? 0.5 : 1)
            }
            .padding(.top, 10)
        }
    }

    private func add() {
        isSaving = true
        problem = nil
        Task {
            let failure = await store.inviteToDesk(chatID, slackUserIDs: picked.map(\.id))
            isSaving = false
            if let failure {
                problem = failure
            } else {
                onDone()
            }
        }
    }
}

struct VerbaTextEditSheet: View {
    let title: String
    let label: String
    let initial: String
    var allowsEmpty = false
    var isMultiline = false
    var problem: String? = nil
    var isSaving = false
    var textLimit: VerbaTextLimit?
    var maxLength: Int?
    let onSave: (String) -> Void
    let onClose: () -> Void
    @State private var text = ""
    @FocusState private var isFocused: Bool

    var body: some View {
        VerbaSheet(title: title) {
            if !label.isEmpty {
                VerbaFieldLabel(title: label)
            }
            TextField(L10n.text(label.isEmpty ? title : label), text: $text, axis: isMultiline ? .vertical : .horizontal)
                .font(.system(size: 14))
                .lineLimit(isMultiline ? 2...6 : 1...1)
                .focused($isFocused)
                .padding(.horizontal, 12)
                .padding(.vertical, 10)
                .frame(minHeight: 42)
                .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(problem == nil ? VerbaColor.accent : VerbaColor.badge, lineWidth: 1.5))
            if let textLimit, let note = textLimit.note(for: text) {
                Text(verbatim: note)
                    .font(.system(size: 12))
                    .foregroundStyle(textLimit.isTooLong(text) ? VerbaColor.badge : VerbaColor.muted)
            }
            if let problem {
                Text(verbatim: problem).font(.system(size: 13)).foregroundStyle(VerbaColor.badge)
            }
            HStack(spacing: 8) {
                Spacer()
                VerbaSecondaryButton(title: "Cancel", action: onClose)
                VerbaPrimaryButton(title: isSaving ? "Saving…" : "Save", isCompact: true) { onSave(text) }
                    .disabled(!canSave || isSaving)
                    .opacity(canSave && !isSaving ? 1 : 0.5)
            }
            .padding(.top, 10)
        }
        .onAppear {
            text = initial
            isFocused = true
        }
        .onChange(of: text) { _, value in
            if let maxLength, value.count > maxLength {
                text = String(value.prefix(maxLength))
            }
        }
    }

    private var canSave: Bool {
        let trimmed = text.trimmingCharacters(in: .whitespacesAndNewlines)
        return trimmed != initial && (allowsEmpty || !trimmed.isEmpty) && textLimit?.isTooLong(text) != true
    }
}

struct VerbaEditedVersionsSheet: View {
    let message: VerbaMessage
    let chatID: String
    @State private var versions: [VerbaEditedVersion] = []
    @State private var problem: String?
    @State private var isLoading = true

    var body: some View {
        VerbaSheet(title: "Edited versions") {
            version(label: L10n.text("Now"), text: message.body)
            if isLoading, versions.isEmpty {
                ProgressView()
                    .frame(maxWidth: .infinity, minHeight: 60)
            } else if let problem {
                Text(verbatim: problem)
                    .font(.system(size: 13))
                    .foregroundStyle(VerbaColor.badge)
            } else if versions.isEmpty {
                Text("No earlier versions were kept.")
                    .font(.system(size: 13))
                    .foregroundStyle(VerbaColor.muted)
            }
            ForEach(Array(versions.enumerated()), id: \.offset) { index, earlier in
                VerbaSheetDivider()
                version(label: label(for: earlier, isFirst: index == versions.count - 1), text: earlier.text)
            }
        }
        .task(id: message.id) {
            do {
                versions = try await VerbaStore.shared.editedVersions(of: message.id, in: chatID)
                problem = nil
            } catch {
                problem = error.localizedDescription
            }
            isLoading = false
        }
    }

    private func label(for version: VerbaEditedVersion, isFirst: Bool) -> String {
        let name = L10n.text(isFirst ? "First version" : "Earlier")
        guard let replacedAt = version.replacedAt else { return name }
        let formatter = DateFormatter()
        formatter.locale = L10n.formatLocale
        formatter.setLocalizedDateFormatFromTemplate("d MMM HH:mm")
        return L10n.format("%@ · replaced %@", name, formatter.string(from: replacedAt))
    }

    private func version(label: String, text: String) -> some View {
        VStack(alignment: .leading, spacing: 3) {
            Text(verbatim: label).font(.system(size: 11, weight: .bold)).foregroundStyle(VerbaColor.muted)
            Text(verbatim: text).font(.system(size: 15)).foregroundStyle(VerbaColor.text)
        }
        .padding(.vertical, 4)
    }
}

struct VerbaReactorsSheet: View {
    let message: VerbaMessage
    @State private var chosenEmoji: String?
    private let store = VerbaStore.shared

    var body: some View {
        VerbaSheet(title: L10n.text("Reactions")) {
            ScrollView(.horizontal, showsIndicators: false) {
                HStack(spacing: 6) {
                    ForEach(message.reactions, id: \.emoji) { reaction in
                        tab(reaction)
                    }
                }
            }
            if let chosen {
                let names = store.reactorNames(of: chosen)
                ForEach(Array(names.enumerated()), id: \.offset) { _, name in
                    Text(verbatim: name)
                        .font(.system(size: 14, weight: .bold))
                        .foregroundStyle(VerbaColor.text)
                        .frame(maxWidth: .infinity, minHeight: 34, alignment: .leading)
                }
                let unnamed = max(0, chosen.count - names.count)
                if unnamed > 0 {
                    Text(verbatim: L10n.format("%lld people not in Verba", unnamed))
                        .font(.system(size: 13))
                        .foregroundStyle(VerbaColor.muted)
                        .frame(maxWidth: .infinity, minHeight: 34, alignment: .leading)
                }
            }
        }
    }

    private var chosen: VerbaReaction? {
        message.reactions.first { $0.emoji == chosenEmoji } ?? message.reactions.first
    }

    private func tab(_ reaction: VerbaReaction) -> some View {
        let isChosen = reaction.emoji == chosen?.emoji
        return Button {
            chosenEmoji = reaction.emoji
        } label: {
            HStack(spacing: 4) {
                VerbaEmojiGlyph(emoji: reaction.emoji)
                Text(verbatim: "\(reaction.count)")
                    .font(.system(size: 13, weight: .semibold))
                    .foregroundStyle(isChosen ? VerbaColor.link : VerbaColor.textSoft)
            }
            .padding(.horizontal, 12)
            .frame(minHeight: 44)
            .background(isChosen ? VerbaColor.mentionSoft : VerbaColor.surfaceSoft, in: Capsule())
            .overlay(Capsule().strokeBorder(isChosen ? VerbaColor.link.opacity(0.5) : VerbaColor.line))
        }
        .buttonStyle(.plain)
        .accessibilityAddTraits(isChosen ? .isSelected : [])
    }
}

struct VerbaReceiptsSheet: View {
    let message: VerbaMessage
    private let store = VerbaStore.shared

    var body: some View {
        VerbaSheet(title: L10n.format("Seen by %1$lld of %2$lld", message.readBy.count, total)) {
            if !message.readBy.isEmpty {
                heading(L10n.format("Read · %lld", message.readBy.count))
                ForEach(message.readBy, id: \.self, content: row)
            }
            if !message.readBy.isEmpty, !message.deliveredTo.isEmpty {
                VerbaSheetDivider()
            }
            if !message.deliveredTo.isEmpty {
                heading(L10n.format("Delivered, not read yet · %lld", message.deliveredTo.count))
                ForEach(message.deliveredTo, id: \.self, content: row)
            }
            if total == 0 {
                Text("Not delivered to anyone yet.").font(.system(size: 14)).foregroundStyle(VerbaColor.muted)
            }
        }
    }

    private var total: Int { message.readBy.count + message.deliveredTo.count }

    private func heading(_ text: String) -> some View {
        Text(verbatim: text)
            .font(.system(size: 11, weight: .bold))
            .foregroundStyle(VerbaColor.muted)
            .padding(.top, 4)
    }

    @ViewBuilder
    private func row(_ receipt: VerbaReceipt) -> some View {
        if let person = store.person(receipt.personID) {
            HStack(spacing: 8) {
                VerbaAvatar(person, size: 22, showsPresence: false)
                Text(verbatim: person.name).font(.system(size: 14, weight: .bold)).foregroundStyle(VerbaColor.text)
                Spacer()
                Text(verbatim: receipt.time).font(.system(size: 12)).foregroundStyle(VerbaColor.faint)
            }
            .frame(minHeight: 34)
        }
    }
}

struct VerbaPinnedSheet: View {
    let chatID: String
    let onOpen: (Int) -> Void
    let onUnpin: ((Int) -> Void)?
    let onClose: () -> Void
    private let store = VerbaStore.shared
    @State private var isLoading = true

    var body: some View {
        let pinned = store.pinned(in: chatID)
        VStack(alignment: .leading, spacing: 8) {
            HStack {
                Text(L10n.format("Pinned (%lld)", pinned.count))
                    .font(.system(size: 17, weight: .black))
                    .foregroundStyle(VerbaColor.text)
                Spacer()
                VerbaIconButton(systemName: "xmark", label: "Close", tint: VerbaColor.muted, action: onClose)
            }
            if let problem = store.pinnedProblems[chatID] {
                Text(verbatim: problem)
                    .font(.system(size: 14))
                    .foregroundStyle(VerbaColor.badge)
                    .padding(.vertical, 4)
            }
            if pinned.isEmpty, isLoading {
                ProgressView()
                    .frame(maxWidth: .infinity)
                    .padding(.vertical, 12)
            } else if pinned.isEmpty {
                Text("Nothing is pinned here yet. Hold a message and choose Pin to channel.")
                    .font(.system(size: 14))
                    .foregroundStyle(VerbaColor.muted)
                    .padding(.vertical, 8)
            }
            ForEach(pinned) { message in
                Button {
                    onOpen(message.id)
                } label: {
                    HStack(alignment: .top, spacing: 10) {
                        if let author = store.person(message.authorID) {
                            VerbaAvatar(author, size: 32, showsPresence: false)
                        }
                        VStack(alignment: .leading, spacing: 2) {
                            HStack(spacing: 6) {
                                Text(verbatim: store.person(message.authorID)?.name ?? "").font(.system(size: 14, weight: .bold))
                                Text(verbatim: message.day == "Today" ? message.time : VerbaRemote.dayTitle(message.day)).font(.system(size: 12)).foregroundStyle(VerbaColor.muted)
                            }
                            .foregroundStyle(VerbaColor.text)
                            Text(verbatim: message.body).font(.system(size: 15)).foregroundStyle(VerbaColor.text).multilineTextAlignment(.leading)
                        }
                        Spacer(minLength: 0)
                    }
                    .padding(10)
                    .frame(maxWidth: .infinity, alignment: .leading)
                    .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.line))
                    .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
                .contextMenu {
                    if let onUnpin {
                        Button(L10n.text("Unpin"), systemImage: "pin.slash") { onUnpin(message.id) }
                    }
                }
            }
        }
        .padding(.horizontal, 20)
        .padding(.top, 20)
        .padding(.bottom, 12)
        .task {
            await store.loadPinned(in: chatID)
            isLoading = false
        }
    }
}
