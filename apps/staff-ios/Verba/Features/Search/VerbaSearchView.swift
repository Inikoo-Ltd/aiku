import SwiftUI

struct VerbaSearchView: View {
    @Environment(AppRouter.self) private var router
    @State private var query = ""
    @State private var filter = VerbaSearchFilter()
    @State private var showsDeskResults = false
    @State private var showsFilters = false
    @State private var pickedDay: PickedDay?

    private enum PickedDay: String, Identifiable {
        case after
        case before

        var id: String { rawValue }
    }
    @FocusState private var isFocused: Bool
    private let store = VerbaStore.shared

    init(chatID: String? = nil) {
        _filter = State(initialValue: VerbaSearchFilter(chatID: chatID))
    }

    var body: some View {
        VStack(spacing: 0) {
            HStack(spacing: 6) {
                VerbaIconButton(systemName: "arrow.left", label: "Back", tint: VerbaColor.text) {
                    router.back()
                }
                TextField(L10n.text("Search"), text: $query)
                    .font(.system(size: 15))
                    .focused($isFocused)
                    .submitLabel(.search)
            }
            .padding(.horizontal, 8)
            .frame(minHeight: 56)
            .overlay(alignment: .bottom) {
                Rectangle().fill(VerbaColor.line).frame(height: 1)
            }
            ScrollView {
                VStack(alignment: .leading, spacing: 8) {
                    if query.trimmingCharacters(in: .whitespaces).isEmpty, !filter.hasChoiceBeyondPlace, !showsFilters {
                        suggestions
                    } else {
                        results
                    }
                }
                .padding(16)
            }
        }
        .background(VerbaColor.surface)
        .verbaStatusBar(onDarkHeader: false)
        .onAppear { isFocused = true }
        .onChange(of: query) { showsDeskResults = false }
        .verbaSheet(item: $pickedDay) { which in
            VerbaSearchDaySheet(
                title: which == .after ? "After" : "Before",
                start: (which == .after ? filter.afterDay : filter.beforeDay) ?? .now,
                range: which == .after ? Date.distantPast...(filter.beforeDay ?? .now) : (filter.afterDay ?? .distantPast)...Date.now
            ) { day in
                if which == .after {
                    filter.afterDay = day
                    filter.after = .anyDate
                } else {
                    filter.beforeDay = day
                    filter.before = .anyDate
                }
                pickedDay = nil
            } onClose: {
                pickedDay = nil
            }
        }
        .task(id: SearchKey(query: query, filter: filter)) {
            try? await Task.sleep(for: .milliseconds(350))
            guard !Task.isCancelled else { return }
            await store.search(query, filter: filter)
        }
    }

    private var suggestions: some View {
        VStack(alignment: .leading, spacing: 8) {
            ScrollView(.horizontal, showsIndicators: false) {
                HStack(spacing: 6) {
                    chip("From me", systemImage: "person") { filter.isFromMe = true }
                    chip("Mentions me", systemImage: "at") { filter.mentionsMe = true }
                    chip("Has a file", systemImage: "paperclip") { filter.hasFile = true }
                    chip("Has a link", systemImage: "link") { filter.hasLink = true }
                }
            }
            heading("Unread")
            ForEach(store.chats.filter { $0.unread > 0 && !$0.isMuted && !$0.isQuiet }.prefix(3)) { chat in
                chatRow(chat)
            }
            heading("Recent places")
            ForEach(store.chats.filter { $0.kind == .ops }.prefix(2)) { chat in
                chatRow(chat)
            }
            heading("Filters")
            filterRow("From a specific person", systemImage: "person")
            filterRow("In a chat, V-Ops chat or V-Desk", systemImage: "number")
            filterRow("Has a file or a link", systemImage: "paperclip")
            filterRow("Mentions a specific person", systemImage: "at")
            filterRow("Before a date", systemImage: "calendar")
            filterRow("After a date", systemImage: "calendar")
        }
    }

    private var found: [(chatID: String, message: VerbaMessage)] {
        store.searchResults
    }

    private var results: some View {
        let all = found
        let outsideDesks = all.filter { store.chat($0.chatID)?.isDesk != true }
        let inDesks = all.filter { store.chat($0.chatID)?.isDesk == true }
        let shown = showsDeskResults || outsideDesks.isEmpty ? outsideDesks + inDesks : outsideDesks
        return VStack(alignment: .leading, spacing: 10) {
            filterChips
            if filter.isFromMe {
                Text("From me searches your Verba messages only.")
                    .font(.system(size: 13))
                    .foregroundStyle(VerbaColor.muted)
            }
            if VerbaSearchWords.isTooShort(query) {
                Text("Type at least 3 letters")
                    .font(.system(size: 14))
                    .foregroundStyle(VerbaColor.muted)
            }
            nameMatches
            if VerbaSearchWords.isTooShort(query) {
                EmptyView()
            } else if let problem = store.searchProblem {
                Text(verbatim: problem)
                    .font(.system(size: 14))
                    .foregroundStyle(VerbaColor.muted)
            } else if store.isSearching, all.isEmpty {
                ProgressView()
                    .frame(maxWidth: .infinity)
            } else if all.isEmpty {
                Text("Nothing found")
                    .font(.system(size: 14))
                    .foregroundStyle(VerbaColor.muted)
            }
            ForEach(Array(shown.enumerated()), id: \.element.message.id) { index, item in
                if index == 0 || shown[index - 1].chatID != item.chatID {
                    heading(place(item.chatID, message: item.message))
                }
                resultRow(chatID: item.chatID, message: item.message)
            }
            if !showsDeskResults, !inDesks.isEmpty, !outsideDesks.isEmpty {
                Button {
                    showsDeskResults = true
                } label: {
                    Text("Show more from V·Desks")
                        .font(.system(size: 13, weight: .bold))
                        .foregroundStyle(VerbaColor.muted)
                        .frame(minHeight: 44)
                }
                .buttonStyle(.plain)
            } else if store.deskSearch != nil {
                Button {
                    Task { await store.loadOlderDeskResults() }
                } label: {
                    HStack(spacing: 6) {
                        if store.isLoadingOlderDeskResults {
                            ProgressView().controlSize(.small)
                        } else {
                            Image(systemName: "chevron.down").font(.system(size: 11, weight: .bold))
                        }
                        Text("Older results")
                    }
                    .font(.system(size: 13, weight: .bold))
                    .foregroundStyle(VerbaColor.muted)
                    .frame(maxWidth: .infinity, minHeight: 44)
                }
                .buttonStyle(.plain)
                .disabled(store.isLoadingOlderDeskResults)
                .accessibilityIdentifier("verba.search.older")
            }
        }
    }

    private func resultRow(chatID: String, message: VerbaMessage) -> some View {
        Button {
            store.jumpTargets[chatID] = message.id
            router.replace(with: VerbaRoute.chat(id: chatID))
        } label: {
            HStack(alignment: .top, spacing: 10) {
                if let author = store.person(message.authorID) {
                    VerbaAvatar(author, size: 32, showsPresence: false)
                }
                VStack(alignment: .leading, spacing: 3) {
                    ViewThatFits(in: .horizontal) {
                        HStack(spacing: 6) {
                            metaLine(chatID: chatID, message: message)
                        }
                        VStack(alignment: .leading, spacing: 1) {
                            metaLine(chatID: chatID, message: message)
                        }
                    }
                    Text(highlighted(message.body))
                        .font(.system(size: 14))
                        .multilineTextAlignment(.leading)
                }
                .foregroundStyle(VerbaColor.text)
                Spacer(minLength: 0)
            }
            .padding(12)
            .overlay(RoundedRectangle(cornerRadius: 10).strokeBorder(VerbaColor.line))
        }
        .buttonStyle(.plain)
    }

    @ViewBuilder
    private func metaLine(chatID: String, message: VerbaMessage) -> some View {
        Text(verbatim: store.person(message.authorID)?.name ?? "").font(.system(size: 14, weight: .black))
        Text(verbatim: place(chatID, message: message)).font(.system(size: 12)).foregroundStyle(VerbaColor.muted)
        Text(L10n.format("%@ at %@", VerbaRemote.dayTitle(message.day), message.time)).font(.system(size: 12)).foregroundStyle(VerbaColor.faint)
    }

    private func place(_ chatID: String, message: VerbaMessage) -> String {
        guard let chat = store.chat(chatID) else { return "" }
        switch chat.kind {
        case .ops: return "V·Ops · \(chat.title)"
        case .direct, .slackDirect:
            switch VerbaSearchWords.place(isDirect: true, isMine: message.authorID == VerbaStore.meID, otherName: store.title(of: chat)) {
            case .verbsWith(let name): return L10n.format("Verbs with %@", name)
            case .verbsWithYou: return L10n.text("Verbs with you")
            case .named: return store.title(of: chat)
            }
        case .desk: return "#\(chat.title)"
        default: return store.title(of: chat)
        }
    }

    @ViewBuilder
    private var nameMatches: some View {
        let words = query.trimmingCharacters(in: .whitespaces)
        if words.count >= 2 {
            let chats = store.chats.filter { $0.kind != .alerts && $0.isMember && store.title(of: $0).localizedCaseInsensitiveContains(words) }.prefix(5)
            let people = store.coworkers.filter { $0.id != VerbaStore.meID && $0.name.localizedCaseInsensitiveContains(words) }.prefix(5)
            if !chats.isEmpty {
                heading("Chats")
                ForEach(Array(chats)) { chat in
                    chatRow(chat)
                }
            }
            if !people.isEmpty {
                heading("People")
                ForEach(Array(people)) { person in
                    Button {
                        Task {
                            guard let chatID = await store.directChat(with: person.id) else { return }
                            router.replace(with: VerbaRoute.chat(id: chatID))
                        }
                    } label: {
                        HStack(spacing: 10) {
                            VerbaAvatar(person, size: 30)
                            Text(verbatim: person.name).font(.system(size: 14, weight: .bold)).foregroundStyle(VerbaColor.text)
                            Spacer()
                        }
                        .frame(minHeight: 44)
                        .contentShape(Rectangle())
                    }
                    .buttonStyle(.plain)
                }
            }
        }
    }

    private var filterChips: some View {
        ScrollView(.horizontal, showsIndicators: false) {
            HStack(spacing: 6) {
                Menu {
                    Button(L10n.text("Everywhere")) { filter.chatID = nil }
                    ForEach(store.chats.filter { $0.kind != .alerts }) { chat in
                        Button(store.title(of: chat)) { filter.chatID = chat.id }
                    }
                } label: {
                    filterChip(label: "In (place)", value: filter.chatID.flatMap(store.chat).map(store.title(of:)) ?? L10n.text("Everywhere"), isSet: filter.chatID != nil)
                }
                Menu {
                    Button(L10n.text("Anyone")) { filter.personID = nil }
                    ForEach(store.people.filter { $0.id > 0 && !$0.isGuest }) { person in
                        Button(person.name) {
                            filter.personID = person.id
                            filter.isFromMe = false
                        }
                    }
                } label: {
                    filterChip(label: "From", value: filter.personID.flatMap(store.person)?.name ?? L10n.text("Anyone"), isSet: filter.personID != nil)
                }
                toggleChip("From me", isOn: filter.isFromMe) {
                    filter.isFromMe.toggle()
                    if filter.isFromMe {
                        filter.personID = nil
                    }
                }
                Menu {
                    ForEach(VerbaSearchFilter.After.allCases, id: \.self) { option in
                        Button(L10n.text(option.rawValue)) {
                            filter.after = option
                            filter.afterDay = nil
                        }
                    }
                    Button(L10n.text("Pick a date")) { pickedDay = .after }
                } label: {
                    filterChip(label: "After", value: filter.afterDay.map { VerbaRemote.dayText($0) } ?? L10n.text(filter.after.rawValue), isSet: filter.after != .anyDate || filter.afterDay != nil)
                }
                Menu {
                    ForEach(VerbaSearchFilter.Before.allCases, id: \.self) { option in
                        Button(L10n.text(option.rawValue)) {
                            filter.before = option
                            filter.beforeDay = nil
                        }
                    }
                    Button(L10n.text("Pick a date")) { pickedDay = .before }
                } label: {
                    filterChip(label: "Before", value: filter.beforeDay.map { VerbaRemote.dayText($0) } ?? L10n.text(filter.before.rawValue), isSet: filter.before != .anyDate || filter.beforeDay != nil)
                }
                toggleChip("Has a file", isOn: filter.hasFile) {
                    filter.hasFile.toggle()
                }
                toggleChip("Has a link", isOn: filter.hasLink) {
                    filter.hasLink.toggle()
                }
                toggleChip("Mentions me", isOn: filter.mentionsMe) {
                    filter.mentionsMe.toggle()
                }
            }
        }
    }

    private func filterChip(label: String, value: String, isSet: Bool) -> some View {
        HStack(spacing: 5) {
            Text(L10n.text(label)).fontWeight(.bold).foregroundStyle(VerbaColor.muted)
            Text(verbatim: value).foregroundStyle(isSet ? VerbaColor.text : VerbaColor.faint)
        }
        .font(.system(size: 13))
        .padding(.horizontal, 12)
        .frame(minHeight: 34)
        .background(isSet ? VerbaColor.accentSoft : .clear, in: Capsule())
        .overlay(Capsule().strokeBorder(VerbaColor.lineStrong))
        .contentShape(Capsule())
    }

    private func toggleChip(_ title: String, isOn: Bool, action: @escaping () -> Void) -> some View {
        Button(action: action) {
            Text(L10n.text(title))
                .font(.system(size: 13))
                .foregroundStyle(VerbaColor.text)
                .padding(.horizontal, 12)
                .frame(minHeight: 34)
                .background(isOn ? VerbaColor.accentSoft : .clear, in: Capsule())
                .overlay(Capsule().strokeBorder(VerbaColor.lineStrong))
                .contentShape(Capsule())
        }
        .buttonStyle(.plain)
        .accessibilityAddTraits(isOn ? .isSelected : [])
    }

    private func highlighted(_ text: String) -> AttributedString {
        var attributed = AttributedString(text)
        for word in VerbaSearchFilter.words(in: query) {
            var searchStart = attributed.startIndex
            while let range = attributed[searchStart...].range(of: word, options: .caseInsensitive) {
                attributed[range].backgroundColor = VerbaColor.cautionSoft
                attributed[range].inlinePresentationIntent = .stronglyEmphasized
                searchStart = range.upperBound
            }
        }
        return attributed
    }

    private func chip(_ title: String, systemImage: String, action: @escaping () -> Void) -> some View {
        Button(action: action) {
            Label(L10n.text(title), systemImage: systemImage)
                .font(.system(size: 13, weight: .semibold))
                .foregroundStyle(VerbaColor.textSoft)
                .padding(.horizontal, 10)
                .frame(minHeight: 30)
                .overlay(RoundedRectangle(cornerRadius: 6).strokeBorder(VerbaColor.lineStrong))
                .contentShape(RoundedRectangle(cornerRadius: 6))
        }
        .buttonStyle(.plain)
    }

    private func heading(_ title: String) -> some View {
        Text(L10n.text(title).uppercased())
            .font(.system(size: 11, weight: .bold))
            .foregroundStyle(VerbaColor.muted)
            .padding(.top, 10)
    }

    private func chatRow(_ chat: VerbaChat) -> some View {
        Button {
            router.replace(with: VerbaRoute.chat(id: chat.id))
        } label: {
            HStack(spacing: 10) {
                if let personID = chat.directPersonID, let person = store.person(personID) {
                    VerbaAvatar(person, size: 30, showsPresence: false)
                } else {
                    Image(systemName: "number")
                        .foregroundStyle(VerbaColor.muted)
                        .frame(width: 30, height: 30)
                        .background(VerbaColor.surfaceSoft, in: RoundedRectangle(cornerRadius: 6))
                }
                Text(verbatim: store.title(of: chat)).font(.system(size: 14, weight: .bold)).foregroundStyle(VerbaColor.text)
                Spacer()
                if chat.badgeCount > 0 {
                    VerbaCountBadge(count: chat.badgeCount)
                }
            }
            .frame(minHeight: 44)
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
    }

    private func filterRow(_ title: String, systemImage: String) -> some View {
        Button {
            showsFilters = true
        } label: {
            HStack(spacing: 10) {
                Image(systemName: systemImage).foregroundStyle(VerbaColor.muted).frame(width: 24)
                Text(L10n.text(title)).font(.system(size: 14)).foregroundStyle(VerbaColor.text)
                Spacer()
            }
            .frame(minHeight: 40)
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
    }
}

private struct SearchKey: Equatable {
    let query: String
    let filter: VerbaSearchFilter
}

struct VerbaSearchDaySheet: View {
    let title: String
    let range: ClosedRange<Date>
    let onPick: (Date) -> Void
    let onClose: () -> Void
    @State private var chosen: Date

    init(title: String, start: Date, range: ClosedRange<Date>, onPick: @escaping (Date) -> Void, onClose: @escaping () -> Void) {
        self.title = title
        self.range = range
        self.onPick = onPick
        self.onClose = onClose
        _chosen = State(initialValue: min(max(start, range.lowerBound), range.upperBound))
    }

    var body: some View {
        VerbaSheet(title: title) {
            DatePicker(L10n.text(title), selection: $chosen, in: range, displayedComponents: .date)
                .datePickerStyle(.graphical)
                .labelsHidden()
                .tint(VerbaColor.accent)
                .environment(\.locale, L10n.formatLocale)
            HStack(spacing: 10) {
                Spacer()
                VerbaSecondaryButton(title: "Cancel", action: onClose)
                VerbaPrimaryButton(title: "Done", isCompact: true) { onPick(chosen) }
                    .accessibilityIdentifier("verba.search.day.save")
            }
            .padding(.top, 10)
        }
    }
}
