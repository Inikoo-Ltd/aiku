import SwiftUI

struct VerbaCallsView: View {
    @Environment(ToastCenter.self) private var toasts
    @Environment(AppRouter.self) private var router
    @State private var showsMissedOnly = false
    @State private var query = ""
    @State private var summaryCall: VerbaCallEntry?
    @State private var showsNewMeeting = false
    @State private var showsJoinMeeting = false
    @State private var showsNewCall = false
    private let store = VerbaStore.shared
    private let calls = VerbaCallCenter.shared

    var body: some View {
        VStack(spacing: 0) {
            HStack(spacing: 10) {
                VerbaIconButton(systemName: "arrow.left", label: "Back", tint: VerbaColor.text) {
                    router.back()
                }
                Text("Calls")
                    .font(.system(size: 22, weight: .heavy))
                    .foregroundStyle(VerbaColor.text)
                    .accessibilityAddTraits(.isHeader)
                Spacer()
                VerbaIconButton(systemName: "link", label: "Join a meeting", tint: VerbaColor.muted) {
                    showsJoinMeeting = true
                }
                .accessibilityIdentifier("verba.calls.join")
                VerbaIconButton(systemName: "phone.badge.plus", label: "New call", tint: VerbaColor.primary) {
                    showsNewCall = true
                }
                .accessibilityIdentifier("verba.calls.newCall")
                VerbaPrimaryButton(title: "New meeting", systemImage: "plus", isCompact: true) {
                    showsNewMeeting = true
                }
                .accessibilityIdentifier("verba.calls.newMeeting")
            }
            .padding(.horizontal, 12)
            .frame(minHeight: 56)
            HStack(spacing: 8) {
                Image(systemName: "line.3.horizontal.decrease")
                    .font(.system(size: 14))
                    .foregroundStyle(VerbaColor.muted)
                TextField(L10n.text("Filter calls"), text: $query)
                    .font(.system(size: 15))
                    .autocorrectionDisabled()
                    .textInputAutocapitalization(.never)
                    .accessibilityIdentifier("verba.calls.filter")
                if !query.isEmpty {
                    Button {
                        query = ""
                    } label: {
                        Image(systemName: "xmark.circle.fill")
                            .font(.system(size: 16))
                            .foregroundStyle(VerbaColor.faint)
                            .frame(width: 44, height: 40)
                    }
                    .buttonStyle(.plain)
                    .accessibilityLabel(Text(L10n.text("Clear filter")))
                }
            }
            .padding(.leading, 12)
            .frame(height: 40)
            .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
            .padding(.horizontal, 12)
            .padding(.bottom, 6)
            HStack(spacing: 18) {
                filterTab("All", isSelected: !showsMissedOnly) { showsMissedOnly = false }
                filterTab("Missed", isSelected: showsMissedOnly) { showsMissedOnly = true }
                Spacer()
            }
            .padding(.horizontal, 16)
            .overlay(alignment: .bottom) {
                Rectangle().fill(VerbaColor.line).frame(height: 1)
            }
            ScrollView {
                LazyVStack(spacing: 0) {
                    let liveCalls = shownLiveCalls
                    let shown = store.calls.filter { $0.outcome != .live || $0.callUlid.flatMap { calls.live[$0] } == nil }
                    if store.callsEnabled {
                        ForEach(liveCalls, id: \.ulid) { live in
                            liveCard(live)
                        }
                    }
                    if !store.callsEnabled {
                        VStack(spacing: 6) {
                            Text("Calls are turned off").font(.system(size: 16, weight: .bold))
                            Text("Calls are not set up on this Aiku yet.")
                                .font(.system(size: 13))
                                .foregroundStyle(VerbaColor.muted)
                                .multilineTextAlignment(.center)
                        }
                        .padding(32)
                    } else if let problem = store.callsProblem, !store.hasLoadedCalls {
                        VerbaLoadProblem(message: problem) {
                            Task { await store.loadCalls() }
                        }
                    } else if !store.hasLoadedCalls {
                        ProgressView().padding(40)
                    } else if shown.isEmpty {
                        VStack(spacing: 6) {
                            Text(verbatim: emptyText).font(.system(size: 16, weight: .bold))
                            if store.callsQuery.isEmpty, !store.callsMissedOnly {
                                Text("Voice and video calls with colleagues show here.")
                                    .font(.system(size: 13))
                                    .foregroundStyle(VerbaColor.muted)
                            }
                        }
                        .padding(32)
                    }
                    ForEach(Array(shown.enumerated()), id: \.element.id) { index, call in
                        let day = VerbaCallDay.split(call.time).day
                        if index == 0 || VerbaCallDay.split(shown[index - 1].time).day != day {
                            Text(verbatim: day)
                                .font(.system(size: 12, weight: .bold))
                                .foregroundStyle(VerbaColor.muted)
                                .frame(maxWidth: .infinity, alignment: .leading)
                                .padding(.horizontal, 14)
                                .padding(.top, 14)
                                .padding(.bottom, 4)
                                .accessibilityAddTraits(.isHeader)
                        }
                        row(call)
                        Rectangle().fill(VerbaColor.line).frame(height: 1)
                    }
                    if store.callsEnabled, store.nextCallsPage != nil {
                        VerbaLoadMoreRow(isLoading: store.isLoadingMoreCalls, problem: store.loadMoreProblem) {
                            Task { await store.loadMoreCalls() }
                        }
                    }
                }
            }
        }
        .background(VerbaColor.surface)
        .task {
            if store.identity == nil {
                await store.refresh()
            }
            await store.loadCalls()
            await calls.refreshLive()
        }
        .task(id: CallsFilter(query: query, missedOnly: showsMissedOnly)) {
            if !query.isEmpty, query != store.callsQuery {
                try? await Task.sleep(for: .milliseconds(350))
            }
            guard !Task.isCancelled, store.identity != nil else { return }
            await store.filterCalls(query: query, missedOnly: showsMissedOnly)
        }
        .refreshable {
            await store.loadCalls()
            await calls.refreshLive()
        }
        .verbaLiveReload(on: store.liveChannels, events: VerbaLiveEvent.calls) { await store.loadCalls() }
        .verbaStatusBar(onDarkHeader: false)
        .verbaSheet(item: $summaryCall) { call in
            VerbaCallSummarySheet(call: call) { summaryCall = nil }
        }
        .verbaSheet(isPresented: $showsNewMeeting) {
            VerbaNewMeetingSheet { showsNewMeeting = false }
                .environment(toasts)
        }
        .verbaSheet(isPresented: $showsNewCall) {
            VerbaCallPersonSheet(kind: .voice) { showsNewCall = false }
        }
        .verbaSheet(isPresented: $showsJoinMeeting) {
            VerbaJoinMeetingSheet { showsJoinMeeting = false }
        }
    }

    private struct CallsFilter: Hashable {
        let query: String
        let missedOnly: Bool
    }

    private var emptyText: String {
        if !store.callsQuery.isEmpty {
            return L10n.format("No calls match “%@”", store.callsQuery)
        }
        return L10n.text(store.callsMissedOnly ? "No missed calls" : "No calls yet")
    }

    private func open(_ call: VerbaCallEntry) {
        if call.summary != nil || call.isSummaryPending {
            summaryCall = call
        } else if let chatID = call.conversationUlid.flatMap(store.chatID(forULID:)) {
            router.open(VerbaRoute.chat(id: chatID))
        }
    }

    private var shownLiveCalls: [VerbaAPICall] {
        calls.live.values
            .filter { $0.endedAt == nil && $0.ulid != calls.active?.ulid }
            .sorted { ($0.elapsedSeconds ?? 0) > ($1.elapsedSeconds ?? 0) }
    }

    private func liveCard(_ live: VerbaAPICall) -> some View {
        let title = live.conversationName.flatMap { $0.isEmpty ? nil : store.shownNames(in: $0) } ?? calls.starterName(of: live)
        let present = live.presentUserIds ?? []
        let firstNames = present.compactMap { userID in
            store.identity.flatMap { store.person($0.local(userID)) }.map { VerbaCallDay.firstName(of: store.shownName(for: $0.name)) }
        }
        let people = (firstNames.prefix(3).isEmpty ? [] : [firstNames.prefix(3).joined(separator: ", ")]) + [L10n.format("%lld in the call", present.count)]
        return HStack(spacing: 12) {
            Image(systemName: live.isVideo ? "video.fill" : "phone.fill")
                .font(.system(size: 20))
                .foregroundStyle(VerbaColor.primary)
                .accessibilityHidden(true)
            VStack(alignment: .leading, spacing: 2) {
                Text(L10n.format("On now · %1$@", VerbaCallDay.clock(seconds: live.elapsedSeconds ?? 0)))
                    .font(.system(size: 12, weight: .semibold))
                    .foregroundStyle(VerbaColor.primary)
                Text(verbatim: title)
                    .font(.system(size: 15, weight: .bold))
                    .foregroundStyle(VerbaColor.text)
                    .lineLimit(1)
                Text(verbatim: people.joined(separator: " · "))
                    .font(.system(size: 12))
                    .foregroundStyle(VerbaColor.textSoft)
                    .lineLimit(1)
            }
            Spacer(minLength: 0)
            VerbaPrimaryButton(title: "Rejoin", isCompact: true) {
                calls.join(live)
            }
            .disabled(calls.active != nil)
        }
        .padding(14)
        .background(VerbaColor.successSoft, in: RoundedRectangle(cornerRadius: 12))
        .overlay(RoundedRectangle(cornerRadius: 12).strokeBorder(VerbaColor.line))
        .padding(.horizontal, 12)
        .padding(.top, 10)
        .accessibilityElement(children: .combine)
        .accessibilityIdentifier("verba.calls.live")
    }

    private func filterTab(_ title: String, isSelected: Bool, action: @escaping () -> Void) -> some View {
        Button(action: action) {
            Text(L10n.text(title))
                .font(.system(size: 14, weight: isSelected ? .bold : .regular))
                .foregroundStyle(isSelected ? VerbaColor.text : VerbaColor.muted)
                .frame(minHeight: 36)
                .overlay(alignment: .bottom) {
                    Rectangle().fill(isSelected ? VerbaColor.accent : .clear).frame(height: 2)
                }
        }
        .buttonStyle(.plain)
    }

    private func row(_ call: VerbaCallEntry) -> some View {
        HStack(alignment: .top, spacing: 12) {
            VerbaAvatar(initials: call.initials, colourSeed: call.colourSeed, size: 40)
                .overlay(alignment: .bottomTrailing) {
                    Image(systemName: call.isVideo ? "video.fill" : "phone.fill")
                        .font(.system(size: 8))
                        .foregroundStyle(.white)
                        .frame(width: 16, height: 16)
                        .background(outcomeColour(call.outcome), in: Circle())
                        .overlay(Circle().strokeBorder(VerbaColor.surface, lineWidth: 2))
                        .offset(x: 4, y: 4)
                }
            VStack(alignment: .leading, spacing: 4) {
                HStack(alignment: .firstTextBaseline) {
                    Text(verbatim: call.title)
                        .font(.system(size: 15, weight: .bold))
                        .foregroundStyle(VerbaColor.text)
                    Spacer()
                    Text(verbatim: VerbaCallDay.split(call.time).clock)
                        .font(.system(size: 12))
                        .foregroundStyle(VerbaColor.muted)
                }
                HStack(spacing: 4) {
                    Image(systemName: call.isIncoming ? "arrow.down.left" : "arrow.up.right")
                        .font(.system(size: 11, weight: .semibold))
                        .accessibilityLabel(Text(L10n.text(call.isIncoming ? "Called you" : "You called")))
                    Text(outcomeText(call.outcome))
                        .font(.system(size: 13))
                }
                .foregroundStyle(outcomeColour(call.outcome))
                if let people = call.people {
                    Text(verbatim: people)
                        .font(.system(size: 13))
                        .foregroundStyle(VerbaColor.textSoft)
                }
                if let summary = call.summary {
                    Text(verbatim: summary)
                        .font(.system(size: 13))
                        .foregroundStyle(VerbaColor.textSoft)
                        .lineLimit(2)
                    if call.actionItemsCount > 0 {
                        Text(L10n.format("%lld action items", call.actionItemsCount))
                            .font(.system(size: 12, weight: .semibold))
                            .foregroundStyle(VerbaColor.muted)
                    }
                }
                HStack(spacing: 8) {
                    if call.summary != nil {
                        VerbaSecondaryButton(title: call.hasUnreadSummary ? "New summary" : "Summary") { summaryCall = call }
                    } else if call.isSummaryPending {
                        Text("Summary being written")
                            .font(.system(size: 12))
                            .foregroundStyle(VerbaColor.faint)
                    }
                    if call.outcome == .live, call.canJoin {
                        VerbaPrimaryButton(title: "Rejoin", isCompact: true) {
                            calls.rejoin(call)
                        }
                    } else if call.canCallBack, let chatID = call.conversationUlid.flatMap(store.chatID(forULID:)) {
                        VerbaSecondaryButton(title: "Call back", systemImage: "phone") {
                            router.open(VerbaRoute.chat(id: chatID))
                        }
                    }
                }
                .padding(.top, 2)
            }
        }
        .padding(.horizontal, 14)
        .padding(.vertical, 12)
        .contentShape(Rectangle())
        .onTapGesture { open(call) }
    }

    private func outcomeText(_ outcome: VerbaCallOutcome) -> String {
        switch outcome {
        case .live: L10n.text("Live now")
        case .noAnswer: L10n.text("No answer")
        case .missed: L10n.text("Missed")
        case .declined: L10n.text("Declined")
        case .cancelled: L10n.text("Cancelled")
        case .answered(let minutes): L10n.format("Answered · %lld min", minutes)
        }
    }

    private func outcomeColour(_ outcome: VerbaCallOutcome) -> Color {
        switch outcome {
        case .live, .answered: VerbaColor.primary
        case .noAnswer, .missed, .declined: VerbaColor.badge
        case .cancelled: VerbaColor.muted
        }
    }
}

enum VerbaCallDay {
    static func split(_ time: String) -> (day: String, clock: String) {
        guard let space = time.lastIndex(of: " ") else { return (time, "") }
        let clock = String(time[time.index(after: space)...])
        guard clock.contains(":") else { return (time, "") }
        return (String(time[..<space]), clock)
    }

    static func clock(seconds: Int) -> String {
        let total = max(0, seconds)
        return String(format: "%d:%02d", total / 60, total % 60)
    }

    static func firstName(of name: String) -> String {
        name.split(separator: " ").first.map(String.init) ?? name
    }
}
