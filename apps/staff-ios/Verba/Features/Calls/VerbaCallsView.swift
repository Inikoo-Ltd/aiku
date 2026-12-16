import SwiftUI

struct VerbaCallsView: View {
    @Environment(ToastCenter.self) private var toasts
    @State private var showsMissedOnly = false
    @State private var summaryCall: VerbaCallEntry?
    @State private var showsNewMeeting = false
    @State private var showsJoinMeeting = false
    private let store = VerbaStore.shared
    private let calls = VerbaCallCenter.shared

    var body: some View {
        VStack(spacing: 0) {
            HStack(spacing: 10) {
                VerbaMeButton(isOnDark: false)
                Text("Calls")
                    .font(.system(size: 22, weight: .heavy))
                    .foregroundStyle(VerbaColor.text)
                    .accessibilityAddTraits(.isHeader)
                Spacer()
                VerbaIconButton(systemName: "link", label: "Join a meeting", tint: VerbaColor.muted) {
                    showsJoinMeeting = true
                }
                .accessibilityIdentifier("verba.calls.join")
                VerbaPrimaryButton(title: "New meeting", systemImage: "plus", isCompact: true) {
                    showsNewMeeting = true
                }
                .accessibilityIdentifier("verba.calls.newMeeting")
            }
            .padding(.horizontal, 12)
            .frame(minHeight: 56)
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
                    let shown = store.calls.filter (includes)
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
                            Text("No calls yet").font(.system(size: 16, weight: .bold))
                            Text("Voice and video calls with colleagues show here.")
                                .font(.system(size: 13))
                                .foregroundStyle(VerbaColor.muted)
                        }
                        .padding(32)
                    }
                    ForEach(shown) { call in
                        row(call)
                        Rectangle().fill(VerbaColor.line).frame(height: 1)
                    }
                    if store.callsEnabled, store.nextCallsPage != nil {
                        VerbaLoadMoreRow(isLoading: store.isLoadingMoreCalls, problem: store.loadMoreProblem) {
                            Task { await store.loadMoreCalls(matching: includes) }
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
        }
        .refreshable { await store.loadCalls() }
        .verbaLiveReload(on: store.liveChannels, events: VerbaLiveEvent.calls) { await store.loadCalls() }
        .verbaStatusBar(onDarkHeader: false)
        .verbaSheet(item: $summaryCall) { call in
            VerbaCallSummarySheet(call: call) { summaryCall = nil }
        }
        .verbaSheet(isPresented: $showsNewMeeting) {
            VerbaNewMeetingSheet { showsNewMeeting = false }
                .environment(toasts)
        }
        .verbaSheet(isPresented: $showsJoinMeeting) {
            VerbaJoinMeetingSheet { showsJoinMeeting = false }
        }
    }

    private func includes(_ call: VerbaCallEntry) -> Bool {
        !showsMissedOnly || call.outcome == .missed || call.outcome == .noAnswer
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
                    Text(verbatim: call.time)
                        .font(.system(size: 12))
                        .foregroundStyle(VerbaColor.muted)
                }
                Text(outcomeText(call.outcome))
                    .font(.system(size: 13))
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
                    switch call.outcome {
                    case .live:
                        VerbaPrimaryButton(title: "Rejoin", isCompact: true) {
                            calls.rejoin(call)
                        }
                    case .missed, .noAnswer:
                        VerbaSecondaryButton(title: "Call back", systemImage: "phone") {
                            calls.callBack(call)
                        }
                    case .answered:
                        if call.summary != nil {
                            VerbaSecondaryButton(title: call.hasUnreadSummary ? "New summary" : "Summary") { summaryCall = call }
                        } else if call.isSummaryPending {
                            Text("Summary being written")
                                .font(.system(size: 12))
                                .foregroundStyle(VerbaColor.faint)
                            VerbaSecondaryButton(title: "Call back", systemImage: "phone") {
                                calls.callBack(call)
                            }
                        }
                    }
                }
                .padding(.top, 2)
            }
        }
        .padding(.horizontal, 14)
        .padding(.vertical, 12)
    }

    private func outcomeText(_ outcome: VerbaCallOutcome) -> String {
        switch outcome {
        case .live: L10n.text("Live now")
        case .noAnswer: L10n.text("No answer")
        case .missed: L10n.text("Missed")
        case .answered(let minutes): L10n.format("Answered · %lld min", minutes)
        }
    }

    private func outcomeColour(_ outcome: VerbaCallOutcome) -> Color {
        switch outcome {
        case .live, .answered: VerbaColor.primary
        case .noAnswer, .missed: VerbaColor.badge
        }
    }
}
