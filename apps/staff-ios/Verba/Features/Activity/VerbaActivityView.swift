import SwiftUI

struct VerbaActivityView: View {
    @Environment(AppRouter.self) private var router
    @State private var filter: Filter = .all
    @State private var summaryCall: VerbaCallEntry?
    @State private var query = ""
    @State private var showsOnlyUnread = false
    private let store = VerbaStore.shared

    enum Filter: String, CaseIterable {
        case all = "All"
        case verbs = "Verbs"
        case mentions = "Mentions"
        case threads = "Threads"

        var serverKind: String {
            switch self {
            case .all: "all"
            case .verbs: "dms"
            case .mentions: "mentions"
            case .threads: "threads"
            }
        }
    }

    var body: some View {
        VStack(spacing: 0) {
            HStack(spacing: 10) {
                VerbaIconButton(systemName: "arrow.left", label: "Back", tint: VerbaColor.text) {
                    router.back()
                }
                Text("Activity")
                    .font(.system(size: 22, weight: .heavy))
                    .foregroundStyle(VerbaColor.text)
                    .accessibilityAddTraits(.isHeader)
                Spacer()
                Button {
                    store.markAllActivityRead()
                } label: {
                    Label("Mark all as read", systemImage: "envelope.open")
                        .font(.system(size: 13, weight: .semibold))
                        .foregroundStyle(VerbaColor.textSoft)
                }
                .buttonStyle(.plain)
            }
            .padding(.horizontal, 12)
            .frame(minHeight: 56)
            Text(L10n.format("Last 30 days · %1$lld new", store.activity.filter(\.isUnread).count))
                .font(.system(size: 12, weight: .semibold))
                .foregroundStyle(VerbaColor.muted)
                .frame(maxWidth: .infinity, alignment: .leading)
                .padding(.horizontal, 16)
                .padding(.bottom, 6)
            HStack(spacing: 8) {
                Image(systemName: "line.3.horizontal.decrease")
                    .font(.system(size: 14))
                    .foregroundStyle(VerbaColor.muted)
                TextField(L10n.text("Filter activity"), text: $query)
                    .font(.system(size: 15))
                    .autocorrectionDisabled()
                    .textInputAutocapitalization(.never)
                    .accessibilityIdentifier("verba.activity.filter")
                if !query.isEmpty {
                    Button {
                        query = ""
                    } label: {
                        Image(systemName: "xmark.circle.fill")
                            .font(.system(size: 16))
                            .foregroundStyle(VerbaColor.faint)
                            .frame(width: 36, height: 40)
                    }
                    .buttonStyle(.plain)
                    .accessibilityLabel(Text(L10n.text("Clear filter")))
                }
                Button {
                    showsOnlyUnread.toggle()
                } label: {
                    Image(systemName: showsOnlyUnread ? "envelope.fill" : "envelope")
                        .font(.system(size: 15))
                        .foregroundStyle(showsOnlyUnread ? VerbaColor.accent : VerbaColor.muted)
                        .frame(width: 44, height: 40)
                }
                .buttonStyle(.plain)
                .accessibilityLabel(Text(L10n.text("Only unread")))
                .accessibilityAddTraits(showsOnlyUnread ? .isSelected : [])
            }
            .padding(.leading, 12)
            .frame(height: 40)
            .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
            .padding(.horizontal, 12)
            .padding(.bottom, 6)
            HStack(spacing: 18) {
                ForEach(Filter.allCases, id: \.self) { item in
                    Button {
                        filter = item
                    } label: {
                        Text(L10n.text(item.rawValue))
                            .font(.system(size: 14, weight: filter == item ? .bold : .regular))
                            .foregroundStyle(filter == item ? VerbaColor.text : VerbaColor.muted)
                            .frame(minHeight: 36)
                            .overlay(alignment: .bottom) {
                                Rectangle().fill(filter == item ? VerbaColor.accent : .clear).frame(height: 2)
                            }
                    }
                    .buttonStyle(.plain)
                }
                Spacer()
            }
            .padding(.horizontal, 16)
            .overlay(alignment: .bottom) {
                Rectangle().fill(VerbaColor.line).frame(height: 1)
            }
            ScrollView {
                LazyVStack(spacing: 0) {
                    let shown = store.activity.filter(includes)
                    if let problem = store.activityProblem, !store.hasLoadedActivity {
                        VerbaLoadProblem(message: problem) {
                            Task { await store.loadActivity() }
                        }
                    } else if !store.hasLoadedActivity {
                        ProgressView().padding(40)
                    } else if shown.isEmpty {
                        VStack(spacing: 6) {
                            Text("All caught up").font(.system(size: 16, weight: .bold))
                            Text("Mentions, direct messages, thread replies and call summaries from the last 30 days show here.")
                                .font(.system(size: 13))
                                .foregroundStyle(VerbaColor.muted)
                                .multilineTextAlignment(.center)
                        }
                        .padding(32)
                    }
                    ForEach(shown) { item in
                        row(item)
                        Rectangle().fill(VerbaColor.line).frame(height: 1)
                    }
                    if store.nextActivityBefore != nil {
                        VerbaLoadMoreRow(isLoading: store.isLoadingMoreActivity, problem: store.loadMoreProblem) {
                            Task { await store.loadMoreActivity(matching: includes) }
                        }
                    }
                }
            }
            .refreshable { await store.loadActivity() }
            .verbaLiveReload(on: store.liveChannels, events: VerbaLiveEvent.activity) { await store.loadActivity() }
        }
        .background(VerbaColor.surface)
        .verbaSheet(item: $summaryCall) { call in
            VerbaCallSummarySheet(call: call) { summaryCall = nil }
        }
        .task {
            if store.identity == nil {
                await store.refresh()
            }
            await store.loadActivity(kind: filter.serverKind)
        }
        .onChange(of: filter) { _, chosen in
            Task { await store.loadActivity(kind: chosen.serverKind) }
        }
        .verbaStatusBar(onDarkHeader: false)
    }

    private func includes(_ item: VerbaActivityItem) -> Bool {
        if showsOnlyUnread, !item.isUnread {
            return false
        }
        let words = query.trimmingCharacters(in: .whitespacesAndNewlines)
        if !words.isEmpty {
            let name = store.person(item.personID)?.name ?? item.who ?? ""
            guard "\(name) \(item.place ?? "") \(item.text)".localizedCaseInsensitiveContains(words) else { return false }
        }
        switch (filter, item.kind) {
        case (.all, _): return true
        case (.verbs, .direct): return true
        case (.mentions, .mention): return true
        case (.threads, .thread): return true
        default: return false
        }
    }

    private func row(_ item: VerbaActivityItem) -> some View {
        let person = store.person(item.personID)
        return Button {
            store.openActivity(item.id)
            if let ulid = item.summaryCallUlid {
                summaryCall = store.calls.first { $0.callUlid == ulid }
                    ?? VerbaCallEntry(id: item.id, title: item.who ?? L10n.text("Call summary"), initials: "", colourSeed: 0, isVideo: false, outcome: .noAnswer, time: item.time, callUlid: ulid)
            } else if !item.chatID.isEmpty {
                store.jumpTargets[item.chatID] = item.messageID
                router.open(VerbaRoute.chat(id: item.chatID))
            }
        } label: {
            HStack(alignment: .top, spacing: 10) {
                Circle()
                    .fill(item.isUnread ? VerbaColor.accent : .clear)
                    .frame(width: 6, height: 6)
                    .padding(.top, 18)
                if let person {
                    VerbaAvatar(person, size: 40, showsPresence: false)
                        .overlay(alignment: .bottomTrailing) {
                            Image(systemName: kindIcon(item.kind))
                                .font(.system(size: 8, weight: .bold))
                                .foregroundStyle(.white)
                                .frame(width: 16, height: 16)
                                .background(kindColour(item.kind), in: Circle())
                                .overlay(Circle().strokeBorder(VerbaColor.surface, lineWidth: 2))
                                .offset(x: 4, y: 4)
                        }
                }
                VStack(alignment: .leading, spacing: 3) {
                    HStack(alignment: .firstTextBaseline) {
                        headline(item, name: person?.name ?? item.who ?? "")
                            .font(.system(size: 14))
                            .foregroundStyle(VerbaColor.muted)
                            .frame(maxWidth: .infinity, alignment: .leading)
                        Text(L10n.text(item.time))
                            .font(.system(size: 12))
                            .foregroundStyle(VerbaColor.muted)
                    }
                    Text(MessageText.mentions(item.text))
                        .font(.system(size: 14))
                        .foregroundStyle(VerbaColor.text)
                        .multilineTextAlignment(.leading)
                        .lineLimit(2)
                    if case .thread(let replies) = item.kind {
                        Text(L10n.format("%lld replies", replies))
                            .font(.system(size: 12, weight: .bold))
                            .foregroundStyle(VerbaColor.link)
                    }
                }
            }
            .padding(.horizontal, 12)
            .padding(.vertical, 12)
            .background(item.isUnread ? VerbaColor.accentSoft.opacity(0.6) : .clear)
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
    }

    private func headline(_ item: VerbaActivityItem, name: String) -> Text {
        let who = Text(verbatim: name).bold().foregroundColor(VerbaColor.text)
        let place = Text(verbatim: store.shownNames(in: item.place ?? "")).bold().foregroundColor(VerbaColor.text)
        switch item.kind {
        case .direct:
            return who + Text(verbatim: " ") + Text("sent you a message")
        case .mention:
            return who + Text(verbatim: " ") + Text("mentioned you in") + Text(verbatim: " ") + place
        case .thread:
            return who + Text(verbatim: " ") + Text("replied in a thread in") + Text(verbatim: " ") + place
        case .callSummary:
            return who + Text(verbatim: " ") + Text("call summary is ready in") + Text(verbatim: " ") + place
        }
    }

    private func kindIcon(_ kind: VerbaActivityKind) -> String {
        switch kind {
        case .direct: "bubble.left.fill"
        case .mention: "at"
        case .thread: "text.bubble.fill"
        case .callSummary: "phone.fill"
        }
    }

    private func kindColour(_ kind: VerbaActivityKind) -> Color {
        switch kind {
        case .direct: VerbaColor.link
        case .mention: VerbaColor.badge
        case .thread: VerbaColor.accent
        case .callSummary: VerbaColor.primary
        }
    }
}

enum MessageText {
    static func mentions(_ text: String) -> AttributedString {
        VerbaMessageRow.styledMentions(text)
    }
}
